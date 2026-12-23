<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/driver_account_helper.php';
require_once __DIR__ . '/../includes/driver_opportunity_helper.php';

ridesync_require_driver_login();

$driverId = (int) $_SESSION['driver_id'];
$state = ridesync_fetch_driver_state($conn, $driverId);

if (!$state['schema_ready']) {
    $_SESSION['driver_auth_error'] = "Driver database tables are missing.";
    header("Location: /ridesync/pages/driver_login.php");
    exit();
}

if (($state['account']['status'] ?? '') !== 'active') {
    unset($_SESSION['driver_id'], $_SESSION['driver_name']);
    $_SESSION['driver_auth_error'] = "This driver account cannot access the dashboard right now.";
    header("Location: /ridesync/pages/driver_login.php");
    exit();
}

if (!ridesync_driver_onboarding_complete($state)) {
    header("Location: /ridesync/pages/driver_profile.php");
    exit();
}

$isVerifiedDriver = ridesync_driver_is_verified($state);
$activeTrip = ridesync_fetch_driver_active_trip($conn, $driverId);
$recentDashboardTrips = [];
if (ridesync_table_exists($conn, 'driver_ride_history')) {
    $rtStmt = mysqli_prepare($conn,
        "SELECT pickup, drop_location, fare, distance_km, source_type, completed_at
         FROM driver_ride_history
         WHERE driver_id = ?
         ORDER BY completed_at DESC
         LIMIT 5"
    );
    if ($rtStmt) {
        mysqli_stmt_bind_param($rtStmt, "i", $driverId);
        mysqli_stmt_execute($rtStmt);
        $rtRes = mysqli_stmt_get_result($rtStmt);
        while ($rtRow = mysqli_fetch_assoc($rtRes)) {
            $recentDashboardTrips[] = $rtRow;
        }
    }
}

require_once __DIR__ . '/../includes/driver_header.php';
?>

<div data-driver-live>
<div class="driver-page-header driver-cockpit-header">
    <div>
        <h1>Welcome, <?php echo htmlspecialchars($_SESSION['driver_name']); ?></h1>
    </div>
    <div class="driver-header-status-badge driver-status-<?php echo htmlspecialchars($state['availability']); ?>">
        <span class="status-indicator-dot"></span>
        <strong><?php echo $state['availability'] === 'online' ? 'ONLINE & READY' : 'OFFLINE'; ?></strong>
    </div>
</div>

<?php ridesync_flash('driver_success', 'alert-success'); ?>
<?php ridesync_flash('driver_error', 'alert-error'); ?>

<section id="driver-availability" class="driver-home-card driver-cockpit-hero <?php echo $state['availability'] === 'online' ? 'is-live-active' : ''; ?>">
    <div class="driver-availability-info">
        <span class="driver-kicker-label">Availability</span>
        <h2>
            <?php if (!$isVerifiedDriver): ?>
                Verification review required
            <?php else: ?>
                <?php echo $state['availability'] === 'online' ? 'You are visible to passengers & receiving ride requests' : 'You are currently offline and hidden from riders'; ?>
            <?php endif; ?>
        </h2>
        <p>
            <?php if (!$isVerifiedDriver): ?>
                Admin approval keeps RideSync safe. You can update your documents from the profile tab while your review is pending.
            <?php else: ?>
                <?php echo $state['availability'] === 'online' ? 'Switch offline whenever you cannot take new rides.' : 'Switch online when ready to accept incoming trips.'; ?>
            <?php endif; ?>
        </p>
    </div>

    <div class="driver-availability-actions">
        <?php if ($state['availability'] === 'online'): ?>
            <form action="/ridesync/actions/driver_account_action.php" method="POST" data-driver-availability-form class="driver-toggle-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="action_type" value="toggle_availability">
                <input type="hidden" name="current_lat" value="">
                <input type="hidden" name="current_lng" value="">
                <input type="hidden" name="status" value="online">
                <button type="submit" class="btn btn-secondary">Refresh GPS</button>
            </form>
        <?php endif; ?>

        <form action="/ridesync/actions/driver_account_action.php" method="POST" data-driver-availability-form class="driver-toggle-form">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action_type" value="toggle_availability">
            <input type="hidden" name="current_lat" value="">
            <input type="hidden" name="current_lng" value="">
            <?php if ($state['availability'] === 'online'): ?>
                <input type="hidden" name="status" value="offline">
                <button type="submit" class="driver-toggle driver-toggle-off btn-glow-off">
                    <span class="power-icon">&cir;</span> Go Offline
                </button>
            <?php elseif (!$isVerifiedDriver): ?>
                <input type="hidden" name="status" value="online">
                <button type="submit" class="driver-toggle driver-toggle-off" disabled>Pending Review</button>
            <?php else: ?>
                <input type="hidden" name="status" value="online">
                <button type="submit" class="driver-toggle driver-toggle-on btn-glow-on">
                    <span class="power-icon">&bull;</span> Go Online
                </button>
            <?php endif; ?>
        </form>
    </div>
</section>

<?php if ($activeTrip !== null): ?>
    <?php echo ridesync_render_driver_active_trip_card($activeTrip, $_SESSION['csrf_token'], '/ridesync/pages/driver_dashboard.php'); ?>
<?php elseif ((int) ($state['active_workload'] ?? 0) > 0): ?>
    <section class="driver-notice-card active-trip-banner">
        <div class="active-trip-pulse"></div>
        <div style="flex: 1;">
            <strong>Active trip in progress</strong>
            <span>You are currently on a trip and hidden from new dispatch requests.</span>
        </div>
        <a href="/ridesync/pages/driver_requests.php" class="btn btn-secondary btn-sm">View Active Trip</a>
    </section>
<?php endif; ?>

<div class="driver-metrics-grid">
    <div class="driver-metric metric-accent-emerald">
        <div class="metric-header">
            <span class="metric-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
            </span>
            <span>Earnings Today</span>
        </div>
        <strong data-driver-today><?php echo ridesync_format_money($state['today_earnings']); ?></strong>
        <small><?php echo ridesync_format_money($state['week_earnings']); ?> this week</small>
    </div>
    <div class="driver-metric metric-accent-blue">
        <div class="metric-header">
            <span class="metric-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/></svg>
            </span>
            <span>Pending Requests</span>
        </div>
        <strong data-driver-pending><?php echo (int) $state['pending_requests']; ?></strong>
        <small>Waiting in queue</small>
    </div>
    <div class="driver-metric metric-accent-amber">
        <div class="metric-header">
            <span class="metric-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polygon points="12 6 12 12 16 14"/></svg>
            </span>
            <span>Active Workload</span>
        </div>
        <strong data-driver-active><?php echo (int) ($state['active_workload'] ?? 0); ?></strong>
        <small>Trips ongoing</small>
    </div>
    <div class="driver-metric metric-accent-purple">
        <div class="metric-header">
            <span class="metric-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            </span>
            <span>Completed Trips</span>
        </div>
        <strong data-driver-trips><?php echo (int) $state['completed_trips']; ?></strong>
        <small>Total rides fulfilled</small>
    </div>
</div>

<?php if (!$isVerifiedDriver): ?>
<!-- Per-Document Verification Status Card -->
<section class="driver-panel driver-compliance-panel">
    <div class="driver-compliance-header">
        <div>
            <span class="driver-kicker">Compliance &amp; Safety</span>
            <h2>Document Verification Status</h2>
        </div>
        <a href="/ridesync/pages/driver_profile.php" class="btn btn-secondary btn-sm">Manage Docs</a>
    </div>

    <div class="driver-doc-status-grid">
        <?php
        $docLabels = [
            'license' => 'Driving License',
            'aadhaar' => 'Aadhaar Card',
            'pan' => 'PAN Card',
            'vehicle_rc' => 'Vehicle RC'
        ];

        foreach ($docLabels as $docKey => $docTitle):
            $doc = $state['documents'][$docKey] ?? null;
            $status = $doc['verification_status'] ?? 'not_uploaded';
            $badgeClass = [
                'verified' => 'status-accepted',
                'pending' => 'status-pending',
                'rejected' => 'status-rejected',
                'not_uploaded' => 'status-rejected'
            ][$status] ?? 'status-pending';

            $statusText = [
                'verified' => '✓ Verified',
                'pending' => '⏳ Pending Review',
                'rejected' => '❌ Action Needed',
                'not_uploaded' => '⚠️ Not Uploaded'
            ][$status] ?? 'Pending';
        ?>
            <div class="driver-doc-status-card">
                <div>
                    <strong><?php echo htmlspecialchars($docTitle); ?></strong>
                    <?php if ($doc && !empty($doc['document_number'])): ?>
                        <small><?php echo htmlspecialchars($doc['document_number']); ?></small>
                    <?php endif; ?>
                </div>
                <div>
                    <span class="status-badge <?php echo htmlspecialchars($badgeClass); ?>">
                        <?php echo htmlspecialchars($statusText); ?>
                    </span>
                    <?php if ($status === 'rejected' && !empty($doc['rejection_reason'])): ?>
                        <div class="doc-rejection-note">
                            <?php echo htmlspecialchars($doc['rejection_reason']); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
    <a class="panel-action-card is-primary" href="/ridesync/pages/driver_requests.php">
        <div class="action-card-left">
            <span class="action-icon-badge">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
            </span>
            <div class="action-card-body">
                <span class="action-kicker">DISPATCH</span>
                <strong>Ride Queue</strong>
                <small>Requests and active trips.</small>
            </div>
        </div>
        <span class="action-card-arrow">&rarr;</span>
    </a>
    <a class="panel-action-card accent-emerald-card" href="/ridesync/pages/driver_earnings.php">
        <div class="action-card-left">
            <span class="action-icon-badge accent-emerald">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
            </span>
            <div class="action-card-body">
                <span class="action-kicker">SETTLEMENT</span>
                <strong>Earnings</strong>
                <small>Trips and weekly totals.</small>
            </div>
        </div>
        <span class="action-card-arrow">&rarr;</span>
    </a>
    <a class="panel-action-card accent-blue-card" href="/ridesync/pages/driver_profile.php">
        <div class="action-card-left">
            <span class="action-icon-badge accent-blue">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            </span>
            <div class="action-card-body">
                <span class="action-kicker">READINESS</span>
                <strong>Driver Profile</strong>
                <small>Documents and vehicle details.</small>
            </div>
        </div>
        <span class="action-card-arrow">&rarr;</span>
    </a>
</nav>

<div class="driver-dashboard-split">
    <section class="driver-panel">
        <div class="driver-panel-header">
            <div>
                <h2>Latest Completed Trips</h2>
            </div>
            <a href="/ridesync/pages/driver_history.php" class="btn btn-secondary btn-sm">Full History</a>
        </div>
        <?php if (count($recentDashboardTrips) === 0): ?>
            <p class="driver-empty">No completed trips yet. Accept a direct request or community ride to start earning.</p>
        <?php else: ?>
            <div class="driver-list">
                <?php foreach ($recentDashboardTrips as $trip): ?>
                    <div class="driver-list-item">
                        <div>
                            <strong><?php echo ridesync_render_short_address($trip['pickup'], 26); ?> <span class="route-arrow">&rarr;</span> <?php echo ridesync_render_short_address($trip['drop_location'], 26); ?></strong>
                            <span>
                                <?php echo number_format((float) $trip['distance_km'], 1); ?> km &middot; <?php echo date('M j, g:i A', strtotime($trip['completed_at'])); ?>
                                <?php if (!empty($trip['source_type'])): ?>
                                    &middot; <span class="driver-source-pill"><?php echo $trip['source_type'] === 'community_ride' ? 'Community' : 'Direct'; ?></span>
                                <?php endif; ?>
                            </span>
                        </div>
                        <strong><?php echo ridesync_format_money($trip['fare']); ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="driver-panel">
        <div class="driver-panel-header">
            <div>
                <h2>Vehicle &amp; Dispatch Status</h2>
            </div>
            <a href="/ridesync/pages/driver_profile.php" class="btn btn-secondary btn-sm">Edit Profile</a>
        </div>
        <div class="driver-list compact">
            <div class="driver-list-item">
                <span>Verification</span>
                <strong><?php echo $isVerifiedDriver ? 'Verified & Ready' : 'Pending Review'; ?></strong>
            </div>
            <div class="driver-list-item">
                <span>Vehicle</span>
                <strong><?php echo htmlspecialchars($state['vehicle']['vehicle_number'] ?? 'Not set'); ?></strong>
            </div>
            <div class="driver-list-item">
                <span>GPS Location</span>
                <strong><?php echo (!empty($state['current_lat']) && !empty($state['current_lng'])) ? 'Synced' : 'Not synced yet'; ?></strong>
            </div>
            <div class="driver-list-item">
                <span>Total Earnings</span>
                <strong><?php echo ridesync_format_money($state['total_earnings'] ?? 0); ?></strong>
            </div>
        </div>
    </section>
</div>
</div>

<?php require_once __DIR__ . '/../includes/driver_footer.php'; ?>
