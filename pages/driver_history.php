<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/driver_account_helper.php';

ridesync_require_driver_login();
$driverId = (int) $_SESSION['driver_id'];

$sourceFilter = $_GET['source'] ?? 'all';
if (!in_array($sourceFilter, ['all', 'direct_request', 'community_ride'], true)) {
    $sourceFilter = 'all';
}

$summaryStmt = mysqli_prepare($conn,
    "SELECT COUNT(*) AS total_trips,
            COALESCE(SUM(distance_km), 0) AS total_distance,
            COALESCE(SUM(fare), 0) AS total_earnings
     FROM driver_ride_history
     WHERE driver_id = ?"
);
mysqli_stmt_bind_param($summaryStmt, "i", $driverId);
mysqli_stmt_execute($summaryStmt);
$historySummary = mysqli_fetch_assoc(mysqli_stmt_get_result($summaryStmt)) ?: [];

$topRoutes = [];
$routeStmt = mysqli_prepare($conn,
    "SELECT pickup, drop_location, COUNT(*) AS trips, COALESCE(SUM(fare), 0) AS earnings
     FROM driver_ride_history
     WHERE driver_id = ?
     GROUP BY pickup, drop_location
     ORDER BY trips DESC, earnings DESC
     LIMIT 4"
);
if ($routeStmt) {
    mysqli_stmt_bind_param($routeStmt, "i", $driverId);
    mysqli_stmt_execute($routeStmt);
    $routeRes = mysqli_stmt_get_result($routeStmt);
    while ($rRow = mysqli_fetch_assoc($routeRes)) {
        $topRoutes[] = $rRow;
    }
}

if ($sourceFilter === 'all') {
    $stmt = mysqli_prepare($conn,
        "SELECT *
         FROM driver_ride_history
         WHERE driver_id = ?
         ORDER BY completed_at DESC
         LIMIT 100"
    );
    mysqli_stmt_bind_param($stmt, "i", $driverId);
} else {
    $stmt = mysqli_prepare($conn,
        "SELECT *
         FROM driver_ride_history
         WHERE driver_id = ? AND source_type = ?
         ORDER BY completed_at DESC
         LIMIT 100"
    );
    mysqli_stmt_bind_param($stmt, "is", $driverId, $sourceFilter);
}
mysqli_stmt_execute($stmt);
$history = mysqli_stmt_get_result($stmt);

require_once __DIR__ . '/../includes/driver_header.php';
?>

<div class="driver-page-header">
    <div>
        <h1>Past Trips</h1>
    </div>
    <div class="driver-filter-pills" role="navigation" aria-label="Filter trip history">
        <a href="/ridesync/pages/driver_history.php?source=all" class="btn btn-sm <?php echo $sourceFilter === 'all' ? 'btn-primary' : 'btn-secondary'; ?>">All</a>
        <a href="/ridesync/pages/driver_history.php?source=direct_request" class="btn btn-sm <?php echo $sourceFilter === 'direct_request' ? 'btn-primary' : 'btn-secondary'; ?>">Direct</a>
        <a href="/ridesync/pages/driver_history.php?source=community_ride" class="btn btn-sm <?php echo $sourceFilter === 'community_ride' ? 'btn-primary' : 'btn-secondary'; ?>">Community</a>
    </div>
</div>

<div class="driver-metrics-grid">
    <div class="driver-metric metric-accent-blue"><span>Total Trips</span><strong><?php echo (int) ($historySummary['total_trips'] ?? 0); ?></strong></div>
    <div class="driver-metric metric-accent-amber"><span>Distance Driven</span><strong><?php echo number_format((float) ($historySummary['total_distance'] ?? 0), 1); ?> km</strong></div>
    <div class="driver-metric metric-accent-emerald"><span>Total Earned</span><strong><?php echo ridesync_format_money($historySummary['total_earnings'] ?? 0); ?></strong></div>
</div>

<?php if (count($topRoutes) > 0): ?>
<section class="driver-panel">
    <div class="driver-panel-header">
        <div>
            <h2>Top Routes Driven</h2>
        </div>
    </div>
    <div class="driver-list">
        <?php foreach ($topRoutes as $route): ?>
            <div class="driver-list-item">
                <div>
                    <strong><?php echo htmlspecialchars($route['pickup']); ?> <span class="route-arrow">&rarr;</span> <?php echo htmlspecialchars($route['drop_location']); ?></strong>
                    <span><?php echo (int) $route['trips']; ?> trip<?php echo (int) $route['trips'] === 1 ? '' : 's'; ?></span>
                </div>
                <strong><?php echo ridesync_format_money($route['earnings']); ?></strong>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section class="driver-panel">
    <?php if (mysqli_num_rows($history) === 0): ?>
        <p class="driver-empty">No completed trips match this filter yet.</p>
    <?php else: ?>
        <div class="driver-list">
            <?php while ($trip = mysqli_fetch_assoc($history)): ?>
                <div class="driver-list-item">
                    <div>
                        <strong><?php echo htmlspecialchars($trip['pickup']); ?> <span class="route-arrow">&rarr;</span> <?php echo htmlspecialchars($trip['drop_location']); ?></strong>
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
