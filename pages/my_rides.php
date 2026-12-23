<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/matching_helper.php';
require_once __DIR__ . '/../includes/http_helper.php';

// Must be logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: /ridesync/pages/login.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];

// ---------- Handle ride actions (close / delete) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ride_action'])) {
    $ride_id = (int) ($_POST['ride_id'] ?? 0);
    $rideAction = $_POST['ride_action'] ?? '';

    if (!ridesync_csrf_is_valid()) {
        $_SESSION['error'] = "Invalid request. Please try again.";
        header("Location: /ridesync/pages/my_rides.php");
        exit();
    }

    if ($ride_id <= 0 || !in_array($rideAction, ['close', 'reopen', 'delete'], true)) {
        $_SESSION['error'] = "Invalid ride action.";
        header("Location: /ridesync/pages/my_rides.php");
        exit();
    }

    mysqli_begin_transaction($conn);

    try {
        $stmt = $conn->prepare("
            SELECT r.*,
                   COALESCE(ls.live_status, 'searching') AS live_status,
                   ls.driver_id,
                   (SELECT COUNT(*) FROM matches WHERE ride_id = r.id) AS match_count,
                   (SELECT COUNT(*) FROM matches WHERE ride_id = r.id AND status = 'accepted') AS accepted_count
            FROM rides r
            LEFT JOIN ride_live_status ls ON ls.ride_id = r.id
            WHERE r.id = ? AND r.user_id = ?
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->bind_param("ii", $ride_id, $user_id);
        $stmt->execute();
        $ride = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$ride) {
            throw new RuntimeException("Ride not found or you do not have permission to manage it.");
        }

        $liveStatus = $ride['live_status'] ?? 'searching';
        $hasStartedLifecycle = in_array($liveStatus, ['driver_assigned', 'arriving', 'active', 'completed', 'cancelled'], true);
        $travelTimestamp = strtotime(($ride['travel_date'] ?? '') . ' ' . ($ride['travel_time'] ?? ''));
        $isPastRide = $travelTimestamp && $travelTimestamp < (time() - 900);

        if ($rideAction === 'close') {
            if ($ride['status'] !== 'open') {
                throw new RuntimeException("Only open rides can be closed.");
            }

            if (in_array($liveStatus, ['active', 'completed', 'cancelled'], true)) {
                throw new RuntimeException("Active, completed, or cancelled rides cannot be manually closed.");
            }

            $stmt = $conn->prepare("UPDATE rides SET status = 'closed' WHERE id = ? AND user_id = ? AND status = 'open'");
            $stmt->bind_param("ii", $ride_id, $user_id);
            $stmt->execute();
            $stmt->close();

            ridesync_reject_pending_matches(
                $conn,
                $ride_id,
                null,
                'Ride closed',
                'That ride was closed by the owner, so your pending request was closed.'
            );

            $nextLiveStatus = !empty($ride['driver_id'])
                ? 'driver_assigned'
                : (((int) $ride['accepted_count'] > 0) ? 'matched' : 'searching');
            ridesync_update_live_status($conn, $ride_id, $nextLiveStatus, 'Ride closed to new join requests.');
            $_SESSION['success'] = "Ride closed to new join requests.";
        } elseif ($rideAction === 'reopen') {
            if ($ride['status'] !== 'closed') {
                throw new RuntimeException("Only closed rides can be reopened.");
            }

            if ($isPastRide) {
                throw new RuntimeException("Past rides cannot be reopened.");
            }

            if ((int) $ride['seats_available'] <= 0) {
                throw new RuntimeException("Add available seats before reopening this ride.");
            }

            if ($hasStartedLifecycle) {
                throw new RuntimeException("Assigned, active, completed, or cancelled rides cannot be reopened.");
            }

            $stmt = $conn->prepare("UPDATE rides SET status = 'open' WHERE id = ? AND user_id = ? AND status = 'closed'");
            $stmt->bind_param("ii", $ride_id, $user_id);
            $stmt->execute();
            $stmt->close();

            ridesync_update_live_status($conn, $ride_id, 'searching', 'Ride reopened for smart matching.');
            $_SESSION['success'] = "Ride reopened for smart matching.";
        } elseif ($rideAction === 'delete') {
            if ((int) $ride['match_count'] > 0 || $hasStartedLifecycle) {
                throw new RuntimeException("This ride already has requests or live activity. Cancel it instead of deleting it.");
            }

            $stmt = $conn->prepare("DELETE FROM rides WHERE id = ? AND user_id = ?");
            $stmt->bind_param("ii", $ride_id, $user_id);
            $stmt->execute();
            $stmt->close();

            $_SESSION['success'] = "Ride deleted.";
        }

        mysqli_commit($conn);
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        $_SESSION['error'] = $e instanceof RuntimeException ? $e->getMessage() : "Could not update the ride. Please try again.";
    }

    // Refresh the page to reflect changes
    header("Location: /ridesync/pages/my_rides.php");
    exit();
}

// ---------- Fetch all rides by this user ----------
$stmt = $conn->prepare("
    SELECT r.*,
           COALESCE(ls.live_status, 'searching') AS live_status,
           ls.driver_id,
           (SELECT COUNT(*) FROM matches WHERE ride_id = r.id) AS match_count,
           (SELECT COUNT(*) FROM matches WHERE ride_id = r.id AND status = 'accepted') AS accepted_count
    FROM rides r
    LEFT JOIN ride_live_status ls ON ls.ride_id = r.id
    WHERE r.user_id = ?
    ORDER BY r.travel_date DESC, r.travel_time DESC
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$ridesResult = $stmt->get_result();
$rides = [];
while ($row = $ridesResult->fetch_assoc()) {
    $rides[] = $row;
}
$stmt->close();

$matchRequestsByRide = [];
$rideIds = array_map(static fn($ride) => (int) $ride['id'], $rides);
if (count($rideIds) > 0) {
    try {
        $placeholders = implode(',', array_fill(0, count($rideIds), '?'));
        $types = str_repeat('i', count($rideIds));

        $hasSnapped = ridesync_column_exists($conn, 'matches', 'pickup_lat');
        $hasOverlap = ridesync_column_exists($conn, 'matches', 'route_overlap_percent');
        $hasScore = ridesync_column_exists($conn, 'matches', 'match_score');
        $hasDetour = ridesync_column_exists($conn, 'matches', 'detour_distance_km');

        $extraCols = [];
        if ($hasScore) $extraCols[] = "m.match_score";
        if ($hasOverlap) $extraCols[] = "m.route_overlap_percent";
        if ($hasSnapped) $extraCols[] = "m.pickup_lat, m.pickup_lng, m.dropoff_lat, m.dropoff_lng";
        if ($hasDetour) $extraCols[] = "m.detour_distance_km, m.detour_time_minutes";
        if (ridesync_column_exists($conn, 'matches', 'source')) $extraCols[] = "m.source";

        $extraSql = count($extraCols) > 0 ? (', ' . implode(', ', $extraCols)) : '';

        $sql = "SELECT m.ride_id, m.id AS match_id, m.status AS match_status,
                       m.created_at AS requested_at{$extraSql},
                       u.name, u.email, u.college, u.gender
                FROM matches m
                JOIN users u ON m.matched_user_id = u.id
                WHERE m.ride_id IN ({$placeholders})
                ORDER BY m.ride_id ASC, m.created_at DESC";

        $m_stmt = $conn->prepare($sql);
        if ($m_stmt) {
            $bindValues = $rideIds;
            $bindParams = [$types];
            foreach ($bindValues as $index => $value) {
                $bindParams[] = &$bindValues[$index];
            }
            call_user_func_array([$m_stmt, 'bind_param'], $bindParams);
            $m_stmt->execute();
            $matchRows = $m_stmt->get_result();
            while ($match = $matchRows->fetch_assoc()) {
                $matchRequestsByRide[(int) $match['ride_id']][] = $match;
            }
            $m_stmt->close();
        }
    } catch (Throwable $e) {
        error_log("[RideSync My Rides Match Query Warning] " . $e->getMessage());
    }
}

// Calculate total joined and requested count for tab
$requestedCount = 0;
$cntStmt = $conn->prepare("SELECT COUNT(*) AS total FROM matches WHERE matched_user_id = ?");
if ($cntStmt) {
    $cntStmt->bind_param("i", $user_id);
    $cntStmt->execute();
    $requestedCount += (int) ($cntStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $cntStmt->close();
}
if (ridesync_table_exists($conn, 'driver_ride_requests')) {
    $cntStmt2 = $conn->prepare("SELECT COUNT(*) AS total FROM driver_ride_requests WHERE rider_user_id = ?");
    if ($cntStmt2) {
        $cntStmt2->bind_param("i", $user_id);
        $cntStmt2->execute();
        $requestedCount += (int) ($cntStmt2->get_result()->fetch_assoc()['total'] ?? 0);
        $cntStmt2->close();
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1>My Trips</h1>
    <p>Manage rides you've offered and requests to join other campus trips.</p>
</div>

<nav class="segmented-tab-nav" aria-label="Rider trip categories">
    <a href="/ridesync/pages/my_rides.php" class="tab-btn is-active">
        Offered Rides (<?php echo count($rides); ?>)
    </a>
    <a href="/ridesync/pages/my_matches.php" class="tab-btn">
        Joined / Requested Rides (<?php echo $requestedCount; ?>)
    </a>
</nav>

<?php ridesync_flash('success', 'alert-success'); ?>
<?php ridesync_flash('error', 'alert-error'); ?>
<?php ridesync_flash('match_success', 'alert-success'); ?>
<?php ridesync_flash('match_error', 'alert-error'); ?>

<?php if (count($rides) === 0): ?>
    <div class="empty-state">
        <p>You haven't posted any rides yet.</p>
        <a href="/ridesync/pages/post_ride.php" class="btn btn-primary">Post Your First Ride</a>
    </div>
<?php else: ?>
    <?php foreach ($rides as $ride): ?>
        <?php
        $liveStatus = $ride['live_status'] ?? 'searching';
        $hasStartedLifecycle = in_array($liveStatus, ['driver_assigned', 'arriving', 'active', 'completed', 'cancelled'], true);
        $travelTimestamp = strtotime(($ride['travel_date'] ?? '') . ' ' . ($ride['travel_time'] ?? ''));
        $isPastRide = $travelTimestamp && $travelTimestamp < (time() - 900);
        $canCloseRide = $ride['status'] === 'open' && !in_array($liveStatus, ['active', 'completed', 'cancelled'], true);
        $canReopenRide = $ride['status'] === 'closed'
            && !$isPastRide
            && (int) $ride['seats_available'] > 0
            && !$hasStartedLifecycle;
        $canDeleteRide = (int) ($ride['match_count'] ?? 0) === 0 && !$hasStartedLifecycle;
        $canCancelRide = $ride['status'] === 'open' && !in_array($liveStatus, ['active', 'completed', 'cancelled'], true);
        ?>
        <div class="ride-manage-card <?php echo $ride['status'] !== 'open' ? 'ride-closed' : ''; ?>">
            <div class="ride-manage-header">
                <div class="ride-manage-summary">
                    <h2 class="ride-manage-title">
                        <a href="/ridesync/pages/ride_detail.php?id=<?php echo (int) $ride['id']; ?>" title="Open live trip tracking & details">
                            <?php echo ridesync_render_short_address($ride['origin'], 32); ?>
                            <span class="route-arrow" aria-hidden="true">&rarr;</span>
                            <?php echo ridesync_render_short_address($ride['destination'], 32); ?>
                        </a>
                    </h2>
                    <div class="ride-meta-pills" aria-label="Ride schedule and status">
                        <span class="ride-meta-pill">
                            <strong><?php echo date('M j, Y', strtotime($ride['travel_date'])); ?></strong>
                        </span>
                        <span class="ride-meta-pill">
                            <?php echo date('g:i A', strtotime($ride['travel_time'])); ?>
                        </span>
                        <span class="ride-meta-pill">
                            <?php echo (int) $ride['seats_available']; ?> seat<?php echo (int) $ride['seats_available'] === 1 ? '' : 's'; ?> left
                        </span>
                        <span class="status-badge status-<?php echo htmlspecialchars($ride['status']); ?>">
                            <?php echo ucfirst($ride['status']); ?>
                        </span>
                        <span class="ride-meta-pill is-live">
                            Live: <?php echo ucwords(str_replace('_', ' ', htmlspecialchars($liveStatus))); ?>
                        </span>
                    </div>
                </div>
                <div class="ride-manage-actions">
                    <a class="btn btn-secondary btn-sm" href="/ridesync/pages/ride_detail.php?id=<?php echo (int) $ride['id']; ?>">View Details</a>
                    <?php if ($canCloseRide): ?>
                        <form method="POST" style="display:inline;" data-confirm-message="Close this ride to new join requests?">
                            <input type="hidden" name="ride_id" value="<?php echo $ride['id']; ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <button type="submit" name="ride_action" value="close" class="btn btn-small btn-warning">Close Ride</button>
                        </form>
                    <?php elseif ($canReopenRide): ?>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="ride_id" value="<?php echo $ride['id']; ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <button type="submit" name="ride_action" value="reopen" class="btn btn-small btn-secondary">Reopen</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($canDeleteRide): ?>
                        <form method="POST" style="display:inline;" data-confirm-message="Delete this ride permanently?">
                            <input type="hidden" name="ride_id" value="<?php echo $ride['id']; ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <button type="submit" name="ride_action" value="delete" class="btn btn-small btn-danger">Delete</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($canCancelRide): ?>
                        <form action="/ridesync/actions/cancel_ride_action.php" method="POST"
                              data-confirm-message="Cancel this ride? All match requests will be rejected.">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="ride_id" value="<?php echo $ride['id']; ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Cancel Ride</button>
                        </form>
                    <?php endif; ?>
                    <a class="btn btn-secondary btn-sm" href="/ridesync/pages/post_ride.php?rebook_ride_id=<?php echo (int) $ride['id']; ?>">Rebook</a>
                </div>
            </div>

            <!-- Match requests for this ride -->
            <?php $matchRequests = $matchRequestsByRide[(int) $ride['id']] ?? []; ?>

            <?php if (count($matchRequests) > 0): ?>
                <div class="match-requests-section">
                    <h4>Join Requests (<?php echo count($matchRequests); ?>)</h4>
                    <div class="match-list">
                        <?php foreach ($matchRequests as $m): ?>
                            <div class="match-item">
                                <div class="match-info">
                                    <strong><?php echo htmlspecialchars($m['name']); ?></strong>
                                    <span class="match-detail"><?php echo htmlspecialchars($m['college']); ?> · <?php echo $m['gender']; ?></span>
                                    <span class="match-detail"><?php echo htmlspecialchars($m['email']); ?></span>
                                    <span class="match-detail">Requested <?php echo date('M j, g:i A', strtotime($m['requested_at'])); ?></span>
                                    <?php if ($m['match_score'] !== null): ?>
                                        <span class="match-detail">Smart score <?php echo number_format((float) $m['match_score'], 1); ?>% &middot; <?php echo (int) $m['route_overlap_percent']; ?>% overlap</span>
                                    <?php endif; ?>
                                    <?php if ($m['detour_distance_km'] !== null && (float) $m['detour_distance_km'] > 0): ?>
                                        <span class="badge badge-info" style="display:inline-block; margin-top:0.25rem; font-size:0.78rem; background:rgba(37,99,235,0.12); color:#2563eb; padding:2px 8px; border-radius:12px; font-weight:600;">
                                            Partial Path &middot; +<?php echo number_format((float) $m['detour_distance_km'], 1); ?> km detour (+<?php echo (int) ($m['detour_time_minutes'] ?? 0); ?> min)
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="match-actions">
                                    <?php if ($m['match_status'] === 'pending'): ?>
                                        <form method="POST" action="/ridesync/actions/match_action.php" style="display:inline;">
                                            <input type="hidden" name="action" value="accept">
                                            <input type="hidden" name="match_id" value="<?php echo $m['match_id']; ?>">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="return_to" value="/ridesync/pages/my_rides.php">
                                            <button type="submit" class="btn btn-small btn-primary">Accept</button>
                                        </form>
                                        <form method="POST" action="/ridesync/actions/match_action.php" style="display:inline;" data-confirm-message="Reject this join request?">
                                            <input type="hidden" name="action" value="reject">
                                            <input type="hidden" name="match_id" value="<?php echo $m['match_id']; ?>">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="return_to" value="/ridesync/pages/my_rides.php">
                                            <button type="submit" class="btn btn-small btn-danger">Reject</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="status-badge status-<?php echo $m['match_status']; ?>">
                                            <?php echo ucfirst($m['match_status']); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else: ?>
                <p class="no-requests">No join requests yet.</p>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
