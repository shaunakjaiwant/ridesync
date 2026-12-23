<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/driver_account_helper.php';
require_once __DIR__ . '/../includes/driver_opportunity_helper.php';

ridesync_require_driver_login();
$driverId = (int) $_SESSION['driver_id'];
$state = ridesync_fetch_driver_state($conn, $driverId);
$isVerifiedDriver = ridesync_driver_is_verified($state);
$activeTrip = ridesync_fetch_driver_active_trip($conn, $driverId);
$communityRideTotal = ridesync_count_driver_community_rides($conn, $driverId);
$communityRides = ridesync_fetch_driver_community_rides($conn, $driverId, 30);
usort($communityRides, static function (array $a, array $b) use ($driverId): int {
    $aAssigned = (int) ($a['assigned_driver_id'] ?? 0) === $driverId ? 0 : 1;
    $bAssigned = (int) ($b['assigned_driver_id'] ?? 0) === $driverId ? 0 : 1;
    return $aAssigned <=> $bAssigned;
});

$stmt = mysqli_prepare($conn,
    "SELECT rr.*, u.name AS rider_name, u.college AS rider_college
     FROM driver_ride_requests rr
     LEFT JOIN users u ON u.id = rr.rider_user_id
     WHERE rr.driver_id = ? AND rr.request_status IN ('pending', 'accepted')
     ORDER BY
        CASE rr.request_status WHEN 'pending' THEN 0 ELSE 1 END,
        COALESCE(rr.responded_at, rr.requested_at) ASC,
        rr.requested_at ASC"
);
mysqli_stmt_bind_param($stmt, "i", $driverId);
mysqli_stmt_execute($stmt);
$requestRows = mysqli_stmt_get_result($stmt);
$requests = [];
$activeRequests = [];
while ($request = mysqli_fetch_assoc($requestRows)) {
    if ($request['request_status'] === 'accepted') {
        $activeRequests[] = $request;
    } else {
        $requests[] = $request;
    }
}
$directRequestCount = count($requests);
$activeRequestCount = count($activeRequests);

$recentDirectHistory = [];
$histStmt = mysqli_prepare($conn,
    "SELECT rr.pickup, rr.drop_location, rr.estimated_fare, rr.request_status, rr.requested_at, rr.responded_at,
            u.name AS rider_name
     FROM driver_ride_requests rr
     LEFT JOIN users u ON u.id = rr.rider_user_id
     WHERE rr.driver_id = ? AND rr.request_status IN ('completed', 'cancelled', 'rejected')
     ORDER BY COALESCE(rr.responded_at, rr.requested_at) DESC
     LIMIT 6"
);
if ($histStmt) {
    mysqli_stmt_bind_param($histStmt, "i", $driverId);
    mysqli_stmt_execute($histStmt);
    $histRes = mysqli_stmt_get_result($histStmt);
    while ($hRow = mysqli_fetch_assoc($histRes)) {
        $recentDirectHistory[] = $hRow;
    }
}

require_once __DIR__ . '/../includes/driver_header.php';
?>

<div class="driver-page-header">
    <div>
        <h1>Requests &amp; Posted Rides</h1>
    </div>
    <span class="driver-status-pill driver-status-<?php echo htmlspecialchars($state['availability']); ?>">
        <?php echo $state['availability'] === 'online' ? 'Online' : 'Offline'; ?>
    </span>
</div>

<?php ridesync_flash('driver_success', 'alert-success'); ?>
<?php ridesync_flash('driver_error', 'alert-error'); ?>

<?php if ($activeTrip !== null): ?>
    <?php echo ridesync_render_driver_active_trip_card($activeTrip, $_SESSION['csrf_token'], '/ridesync/pages/driver_requests.php'); ?>
<?php endif; ?>

<div data-tab-wrapper>
<nav class="segmented-tab-nav" data-tabs aria-label="Driver request categories">
    <button type="button" class="tab-btn is-active" data-tab-target="tab-direct-requests">
        Direct Requests (<?php echo (int) $directRequestCount + (int) $activeRequestCount; ?>)
    </button>
    <button type="button" class="tab-btn" data-tab-target="tab-community-rides">
        Community Rides (<?php echo (int) $communityRideTotal; ?>)
    </button>
</nav>

<div id="tab-direct-requests" data-tab-content="tab-direct-requests" class="is-active">
<section class="driver-panel">
    <div class="driver-panel-header">
        <div>
            <h2><?php echo (int) $directRequestCount; ?> incoming request<?php echo $directRequestCount === 1 ? '' : 's'; ?></h2>
        </div>
    </div>

    <?php if ($directRequestCount === 0): ?>
        <p class="driver-empty">No direct requests right now.</p>
    <?php else: ?>
        <div class="driver-request-grid">
            <?php foreach ($requests as $request): ?>
                <article class="driver-request-card">
                    <span class="driver-kicker">New request</span>
                    <h2><?php echo ridesync_render_short_address($request['pickup'], 30); ?> <span class="route-arrow">&rarr;</span> <?php echo ridesync_render_short_address($request['drop_location'], 30); ?></h2>
                    <?php if (!empty($request['rider_name'])): ?>
                        <p>Rider: <strong><?php echo htmlspecialchars($request['rider_name']); ?></strong> &middot; <?php echo htmlspecialchars($request['rider_college'] ?? ''); ?></p>
                    <?php endif; ?>
                    <p>Estimated fare: <strong><?php echo formatCost($request['estimated_fare']); ?></strong></p>
                    <?php if (!empty($request['route_distance_km']) && !empty($request['fare_rate_per_km'])): ?>
                        <p><?php echo number_format((float) $request['route_distance_km'], 2); ?> km &times; <?php echo formatFareRate($request['fare_rate_per_km']); ?>/km</p>
                    <?php endif; ?>
                    <p>Requested <?php echo date('g:i A', strtotime($request['requested_at'])); ?></p>
                    <div class="driver-request-actions">
                        <form action="/ridesync/actions/driver_account_action.php" method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="action_type" value="respond_request">
                            <input type="hidden" name="request_id" value="<?php echo (int) $request['id']; ?>">
                            <input type="hidden" name="decision" value="accepted">
                            <button type="submit" class="btn btn-primary">Accept</button>
                        </form>
                        <form action="/ridesync/actions/driver_account_action.php" method="POST" data-confirm-message="Are you sure you want to reject this passenger request?">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="action_type" value="respond_request">
                            <input type="hidden" name="request_id" value="<?php echo (int) $request['id']; ?>">
                            <input type="hidden" name="decision" value="rejected">
                            <button type="submit" class="btn btn-danger">Reject</button>
                        </form>
                        <a href="<?php echo htmlspecialchars(ridesync_driver_maps_url($request['pickup'], $request['drop_location']), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">Route</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="driver-panel">
    <div class="driver-panel-header">
        <div>
            <h2><?php echo (int) $activeRequestCount; ?> accepted trip<?php echo $activeRequestCount === 1 ? '' : 's'; ?></h2>
        </div>
    </div>

    <?php if ($activeRequestCount === 0): ?>
        <p class="driver-empty">No accepted direct trips waiting for completion.</p>
    <?php else: ?>
        <div class="driver-request-grid">
            <?php foreach ($activeRequests as $request): ?>
                <article class="driver-request-card">
                    <span class="driver-kicker">Accepted trip</span>
                    <h2><?php echo ridesync_render_short_address($request['pickup'], 30); ?> <span class="route-arrow">&rarr;</span> <?php echo ridesync_render_short_address($request['drop_location'], 30); ?></h2>
                    <?php if (!empty($request['rider_name'])): ?>
                        <p>Rider: <strong><?php echo htmlspecialchars($request['rider_name']); ?></strong> &middot; <?php echo htmlspecialchars($request['rider_college'] ?? ''); ?></p>
                    <?php endif; ?>
                    <p>Estimated fare: <strong><?php echo formatCost($request['estimated_fare']); ?></strong></p>
                    <?php if (!empty($request['route_distance_km']) && !empty($request['fare_rate_per_km'])): ?>
                        <p><?php echo number_format((float) $request['route_distance_km'], 2); ?> km &times; <?php echo formatFareRate($request['fare_rate_per_km']); ?>/km</p>
                    <?php endif; ?>
                    <p>Accepted <?php echo !empty($request['responded_at']) ? date('g:i A', strtotime($request['responded_at'])) : date('g:i A', strtotime($request['requested_at'])); ?></p>
                    <div class="driver-request-actions">
                        <form action="/ridesync/actions/driver_account_action.php" method="POST" data-confirm-message="Mark this direct trip completed?">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="action_type" value="complete_direct_request">
                            <input type="hidden" name="request_id" value="<?php echo (int) $request['id']; ?>">
                            <button type="submit" class="btn btn-primary">Complete Trip</button>
                        </form>
                        <form action="/ridesync/actions/driver_account_action.php" method="POST" data-confirm-message="Are you sure you want to cancel this accepted trip?">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="action_type" value="cancel_direct_request">
                            <input type="hidden" name="request_id" value="<?php echo (int) $request['id']; ?>">
                            <button type="submit" class="btn btn-secondary">Cancel Trip</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="driver-panel">
    <div class="driver-panel-header">
        <div>
            <h2>Past Direct Requests</h2>
        </div>
    </div>
    <?php if (count($recentDirectHistory) === 0): ?>
        <p class="driver-empty">No past direct requests recorded yet.</p>
    <?php else: ?>
        <div class="driver-list">
            <?php foreach ($recentDirectHistory as $hItem): ?>
                <div class="driver-list-item">
                    <div>
                        <strong><?php echo ridesync_render_short_address($hItem['pickup'], 26); ?> <span class="route-arrow">&rarr;</span> <?php echo ridesync_render_short_address($hItem['drop_location'], 26); ?></strong>
                        <span>
                            <?php echo htmlspecialchars($hItem['rider_name'] ?? 'Rider'); ?>
                            &middot; <?php echo date('M j, g:i A', strtotime($hItem['responded_at'] ?? $hItem['requested_at'])); ?>
                        </span>
                    </div>
                    <div style="text-align: right;">
                        <strong><?php echo formatCost($hItem['estimated_fare']); ?></strong>
                        <div><span class="driver-source-pill"><?php echo ucfirst(htmlspecialchars($hItem['request_status'])); ?></span></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
</div>

<div id="tab-community-rides" data-tab-content="tab-community-rides" style="display: none;">
<section class="driver-panel driver-community-panel" id="community-rides">
    <div class="driver-panel-header">
        <div>
            <span class="driver-kicker">User Posted Rides</span>
            <h2><?php echo (int) $communityRideTotal; ?> community ride<?php echo $communityRideTotal === 1 ? '' : 's'; ?> available</h2>
            <p>Rides posted by students/users are shown here so drivers can support them without waiting for a separate request.</p>
        </div>
    </div>

    <?php if (!$isVerifiedDriver): ?>
        <div class="driver-notice-card">
            <strong>Verification required</strong>
            <span>You can view posted rides now, but admin approval is required before driving one.</span>
        </div>
    <?php elseif ($state['availability'] !== 'online'): ?>
        <div class="driver-notice-card">
            <strong>You are offline</strong>
            <span>Go online from the Home tab to claim a posted ride.</span>
        </div>
    <?php endif; ?>

    <?php if (count($communityRides) === 0): ?>
        <p class="driver-empty">No open user-posted rides are waiting right now.</p>
    <?php else: ?>
        <div class="driver-opportunity-list">
            <?php foreach ($communityRides as $ride): ?>
                <?php
                    $isAssignedToDriver = (int) ($ride['assigned_driver_id'] ?? 0) === $driverId;
                    $etaMinutes = ridesync_driver_community_eta($ride, $state);
                    $fareEstimate = ridesync_driver_community_fare($ride);
                    $distanceKm = ridesync_float_or_null($ride['route_distance_km'] ?? null);
                ?>
                <article class="driver-opportunity-card">
                    <div class="driver-opportunity-main">
                        <span class="driver-opportunity-status <?php echo $isAssignedToDriver ? 'is-assigned' : ''; ?>">
                            <?php echo $isAssignedToDriver ? 'Assigned to you' : 'Open ride'; ?>
                        </span>
                        <h3><?php echo ridesync_render_short_address($ride['origin'], 30); ?> <span class="route-arrow">&rarr;</span> <?php echo ridesync_render_short_address($ride['destination'], 30); ?></h3>
                        <p>
                            <?php echo htmlspecialchars(ridesync_driver_community_time_label($ride)); ?>
                            &middot; <?php echo (int) $ride['seats_available']; ?> seat<?php echo (int) $ride['seats_available'] === 1 ? '' : 's'; ?>
                            <?php if ($distanceKm !== null): ?>
                                &middot; <?php echo number_format($distanceKm, 1); ?> km
                            <?php endif; ?>
                        </p>
                        <p>
                            Posted by <strong><?php echo htmlspecialchars($ride['poster_name'] ?? 'RideSync user'); ?></strong>
                            <?php if (!empty($ride['poster_college'])): ?>
                                &middot; <?php echo htmlspecialchars($ride['poster_college']); ?>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="driver-opportunity-side">
                        <span>Estimated ride value</span>
                        <strong><?php echo formatCost($fareEstimate); ?></strong>
                        <span>
                            <?php echo $etaMinutes !== null ? $etaMinutes . ' min pickup ETA' : 'ETA appears after location update'; ?>
                        </span>

                        <?php if ($isAssignedToDriver): ?>
                            <?php $liveStatus = (string) ($ride['live_status'] ?? 'driver_assigned'); ?>
                            <div class="driver-request-actions">
                                <?php if ($liveStatus === 'driver_assigned'): ?>
                                    <form action="/ridesync/actions/driver_account_action.php" method="POST">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="action_type" value="update_community_ride_status">
                                        <input type="hidden" name="ride_id" value="<?php echo (int) $ride['id']; ?>">
                                        <input type="hidden" name="next_status" value="arriving">
                                        <input type="hidden" name="return_to" value="/ridesync/pages/driver_requests.php#community-rides">
                                        <button type="submit" class="btn btn-secondary">Mark Arriving</button>
                                    </form>
                                <?php endif; ?>
                                <?php if (in_array($liveStatus, ['driver_assigned', 'arriving'], true)): ?>
                                    <form action="/ridesync/actions/driver_account_action.php" method="POST">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="action_type" value="update_community_ride_status">
                                        <input type="hidden" name="ride_id" value="<?php echo (int) $ride['id']; ?>">
                                        <input type="hidden" name="next_status" value="active">
                                        <input type="hidden" name="return_to" value="/ridesync/pages/driver_requests.php#community-rides">
                                        <button type="submit" class="btn btn-primary">Start Trip</button>
                                    </form>
                                <?php endif; ?>
                                <form action="/ridesync/actions/driver_account_action.php" method="POST" data-confirm-message="Mark this community ride completed?">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                    <input type="hidden" name="action_type" value="complete_community_ride">
                                    <input type="hidden" name="ride_id" value="<?php echo (int) $ride['id']; ?>">
                                    <input type="hidden" name="return_to" value="/ridesync/pages/driver_requests.php#community-rides">
                                    <button type="submit" class="btn btn-primary">Complete Trip</button>
                                </form>
                                <form action="/ridesync/actions/driver_account_action.php" method="POST" data-confirm-message="Are you sure you want to cancel this assigned ride?">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                    <input type="hidden" name="action_type" value="cancel_community_ride">
                                    <input type="hidden" name="ride_id" value="<?php echo (int) $ride['id']; ?>">
                                    <input type="hidden" name="return_to" value="/ridesync/pages/driver_requests.php#community-rides">
                                    <button type="submit" class="btn btn-secondary">Cancel Ride</button>
                                </form>
                            </div>
                        <?php elseif (!$isVerifiedDriver): ?>
                            <button type="button" class="btn btn-secondary" disabled>Verification Needed</button>
                        <?php elseif ($state['availability'] !== 'online'): ?>
                            <a href="/ridesync/pages/driver_dashboard.php" class="btn btn-secondary">Go Online</a>
                        <?php else: ?>
                            <form action="/ridesync/actions/driver_account_action.php" method="POST">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                <input type="hidden" name="action_type" value="claim_community_ride">
                                <input type="hidden" name="ride_id" value="<?php echo (int) $ride['id']; ?>">
                                <input type="hidden" name="return_to" value="/ridesync/pages/driver_requests.php#community-rides">
                                <button type="submit" class="btn btn-primary">Drive This Ride</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="driver-panel">
    <div class="driver-panel-header">
        <div>
            <h2>Past Direct Requests</h2>
        </div>
    </div>
    <?php if (count($recentDirectHistory) === 0): ?>
        <p class="driver-empty">No past direct requests recorded yet.</p>
    <?php else: ?>
        <div class="driver-list">
            <?php foreach ($recentDirectHistory as $hItem): ?>
                <div class="driver-list-item">
                    <div>
                        <strong><?php echo ridesync_render_short_address($hItem['pickup'], 26); ?> <span class="route-arrow">&rarr;</span> <?php echo ridesync_render_short_address($hItem['drop_location'], 26); ?></strong>
                        <span>
                            <?php echo htmlspecialchars($hItem['rider_name'] ?? 'Rider'); ?>
                            &middot; <?php echo date('M j, g:i A', strtotime($hItem['responded_at'] ?? $hItem['requested_at'])); ?>
                        </span>
                    </div>
                    <div style="text-align: right;">
                        <strong><?php echo formatCost($hItem['estimated_fare']); ?></strong>
                        <div><span class="driver-source-pill"><?php echo ucfirst(htmlspecialchars($hItem['request_status'])); ?></span></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
</div>
</div>

<?php require_once __DIR__ . '/../includes/driver_footer.php'; ?>
