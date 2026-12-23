<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/driver_account_helper.php';

ridesync_require_driver_login();
$driverId = (int) $_SESSION['driver_id'];
$state = ridesync_fetch_driver_state($conn, $driverId, ['documents' => false]);

$sourceStats = [];
$srcStmt = mysqli_prepare($conn,
    "SELECT COALESCE(source_type, 'direct_request') AS source_type,
            COUNT(*) AS trips,
            COALESCE(SUM(distance_km), 0) AS distance_km,
            COALESCE(SUM(fare), 0) AS earnings
     FROM driver_ride_history
     WHERE driver_id = ?
     GROUP BY COALESCE(source_type, 'direct_request')"
);
if ($srcStmt) {
    mysqli_stmt_bind_param($srcStmt, "i", $driverId);
    mysqli_stmt_execute($srcStmt);
    $srcRes = mysqli_stmt_get_result($srcStmt);
    while ($srcRow = mysqli_fetch_assoc($srcRes)) {
        $sourceStats[] = $srcRow;
    }
}

$stmt = mysqli_prepare($conn,
    "SELECT DATE(completed_at) AS ride_day, COUNT(*) AS trips, COALESCE(SUM(fare), 0) AS earnings
     FROM driver_ride_history
     WHERE driver_id = ?
     GROUP BY DATE(completed_at)
     ORDER BY ride_day DESC
     LIMIT 14"
);
mysqli_stmt_bind_param($stmt, "i", $driverId);
mysqli_stmt_execute($stmt);
$dailyRows = mysqli_stmt_get_result($stmt);

$sourceStats = [];
$srcStmt = mysqli_prepare($conn,
    "SELECT COALESCE(source_type, 'direct_request') AS source_type,
            COUNT(*) AS trips,
            COALESCE(SUM(distance_km), 0) AS distance_km,
            COALESCE(SUM(fare), 0) AS earnings
     FROM driver_ride_history
     WHERE driver_id = ?
     GROUP BY COALESCE(source_type, 'direct_request')"
);
if ($srcStmt) {
    mysqli_stmt_bind_param($srcStmt, "i", $driverId);
    mysqli_stmt_execute($srcStmt);
    $srcRes = mysqli_stmt_get_result($srcStmt);
    while ($srcRow = mysqli_fetch_assoc($srcRes)) {
        $sourceStats[] = $srcRow;
    }
}

$stmt = mysqli_prepare($conn,
    "SELECT COUNT(*) AS total_trips,
            COALESCE(SUM(distance_km), 0) AS total_distance,
            COALESCE(AVG(fare), 0) AS avg_fare
     FROM driver_ride_history
     WHERE driver_id = ?"
);
mysqli_stmt_bind_param($stmt, "i", $driverId);
mysqli_stmt_execute($stmt);
$summaryRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: [];

$sourceStats = [];
$srcStmt = mysqli_prepare($conn,
    "SELECT COALESCE(source_type, 'direct_request') AS source_type,
            COUNT(*) AS trips,
            COALESCE(SUM(distance_km), 0) AS distance_km,
            COALESCE(SUM(fare), 0) AS earnings
     FROM driver_ride_history
     WHERE driver_id = ?
     GROUP BY COALESCE(source_type, 'direct_request')"
);
if ($srcStmt) {
    mysqli_stmt_bind_param($srcStmt, "i", $driverId);
    mysqli_stmt_execute($srcStmt);
    $srcRes = mysqli_stmt_get_result($srcStmt);
    while ($srcRow = mysqli_fetch_assoc($srcRes)) {
        $sourceStats[] = $srcRow;
    }
}

$stmt = mysqli_prepare($conn,
    "SELECT pickup, drop_location, fare, distance_km, source_type, completed_at
     FROM driver_ride_history
     WHERE driver_id = ?
     ORDER BY completed_at DESC
     LIMIT 8"
);
mysqli_stmt_bind_param($stmt, "i", $driverId);
mysqli_stmt_execute($stmt);
$recentTrips = mysqli_stmt_get_result($stmt);

require_once __DIR__ . '/../includes/driver_header.php';
?>

<div class="driver-page-header">
    <div>
        <h1>Trips &amp; Earnings</h1>
    </div>
</div>

<div class="driver-metrics-grid">
    <div class="driver-metric metric-accent-emerald"><span>Today</span><strong><?php echo ridesync_format_money($state['today_earnings']); ?></strong></div>
    <div class="driver-metric metric-accent-blue"><span>This Week</span><strong><?php echo ridesync_format_money($state['week_earnings']); ?></strong></div>
    <div class="driver-metric metric-accent-purple"><span>Total Earnings</span><strong><?php echo ridesync_format_money($state['total_earnings']); ?></strong></div>
    <div class="driver-metric metric-accent-amber"><span>Avg. Fare</span><strong><?php echo ridesync_format_money($summaryRow['avg_fare'] ?? 0); ?></strong><small><?php echo (int) ($summaryRow['total_trips'] ?? 0); ?> trips &middot; <?php echo number_format((float) ($summaryRow['total_distance'] ?? 0), 1); ?> km</small></div>
</div>

<section class="driver-panel">
    <div class="driver-panel-header">
        <div>
            <h2>Earnings by Trip Type</h2>
        </div>
    </div>
    <?php if (count($sourceStats) === 0): ?>
        <p class="driver-empty">Complete trips to see earnings by source.</p>
    <?php else: ?>
        <div class="driver-list">
            <?php foreach ($sourceStats as $src): ?>
                <div class="driver-list-item">
                    <div>
                        <strong><?php echo $src['source_type'] === 'community_ride' ? 'Community Rides' : 'Direct Requests'; ?></strong>
                        <span><?php echo (int) $src['trips']; ?> trip<?php echo (int) $src['trips'] === 1 ? '' : 's'; ?> &middot; <?php echo number_format((float) $src['distance_km'], 1); ?> km</span>
                    </div>
                    <strong><?php echo ridesync_format_money($src['earnings']); ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="driver-panel">
    <h2>Recent breakdown</h2>
    <?php if (mysqli_num_rows($dailyRows) === 0): ?>
        <p class="driver-empty">No completed trips yet.</p>
    <?php else: ?>
        <div class="driver-list">
            <?php while ($row = mysqli_fetch_assoc($dailyRows)): ?>
                <div class="driver-list-item">
                    <div>
                        <strong><?php echo date('M j, Y', strtotime($row['ride_day'])); ?></strong>
                        <span><?php echo (int) $row['trips']; ?> trip<?php echo (int) $row['trips'] === 1 ? '' : 's'; ?></span>
                    </div>
                    <strong><?php echo ridesync_format_money($row['earnings']); ?></strong>
                </div>
            <?php endwhile; ?>
        </div>
    <?php endif; ?>
</section>

<section class="driver-panel">
    <div class="driver-panel-header">
        <div>
            <h2>Completed rides</h2>
        </div>
        <a href="/ridesync/pages/driver_history.php" class="btn btn-secondary btn-sm">Full history</a>
    </div>
    <?php if (mysqli_num_rows($recentTrips) === 0): ?>
        <p class="driver-empty">No completed trips yet.</p>
    <?php else: ?>
        <div class="driver-list">
            <?php while ($trip = mysqli_fetch_assoc($recentTrips)): ?>
                <div class="driver-list-item">
                    <div>
                        <strong><?php echo ridesync_render_short_address($trip['pickup'], 28); ?> <span class="route-arrow">&rarr;</span> <?php echo ridesync_render_short_address($trip['drop_location'], 28); ?></strong>
                        <span>
                            <?php echo number_format((float) $trip['distance_km'], 1); ?> km &middot; <?php echo date('M j, g:i A', strtotime($trip['completed_at'])); ?>
                            <?php if (!empty($trip['source_type'])): ?>
                                &middot; <span class="driver-source-pill"><?php echo $trip['source_type'] === 'community_ride' ? 'Community' : 'Direct'; ?></span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <strong><?php echo ridesync_format_money($trip['fare']); ?></strong>
                </div>
            <?php endwhile; ?>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/driver_footer.php'; ?>
