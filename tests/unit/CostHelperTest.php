<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/cost_helper.php';

class CostHelperTest extends TestCase {
    public function testRidesyncNormalizeDistanceKm(): void {
        // Normal distance passes through unchanged
        $this->assertSame(5.5, ridesync_normalize_distance_km(5.5));

        // Non-numeric string falls back to provided fallback
        $this->assertSame(2.0, ridesync_normalize_distance_km("invalid", 2.0));

        // Negative value is invalid (<= 0), so falls back to default fallback (1.0),
        // then clamped to max(0.1, 1.0) = 1.0
        $this->assertSame(1.0, ridesync_normalize_distance_km(-5));

        // Negative with explicit fallback uses the fallback, clamped to min 0.1
        $this->assertSame(0.1, ridesync_normalize_distance_km(-5, 0.0));

        // Zero is treated as invalid, falls back to default (1.0)
        $this->assertSame(1.0, ridesync_normalize_distance_km(0));

        // Exceeds max 1000 gets clamped down
        $this->assertSame(1000.0, ridesync_normalize_distance_km(2000));

        // Tiny positive value is valid and clamped up to 0.1
        $this->assertSame(0.1, ridesync_normalize_distance_km(0.001));
    }

    public function testCalculateCostSplit(): void {
        // totalCost = (10km * 25.6) = 256
        // costPerPerson = 256 / 2 = 128
        $result = calculateCostSplit(2, 0, 10, 25.6);

        $this->assertSame(256.0, $result['total_cost']);
        $this->assertSame(2, $result['total_riders']);
        $this->assertSame(128.0, $result['cost_per_person']);
        $this->assertSame(128.0, $result['savings']); // 256 - 128
    }

    public function testCalculateCostSplitGuardsNegativeInputsAndFloatDrift(): void {
        $result = calculateCostSplit(2, -50, -10, -25.6);
        $this->assertSame(0.0, $result['total_cost']);
        $this->assertSame(0.0, $result['cost_per_person']);
        $this->assertSame(0.0, $result['savings']);

        // Exact integer result should not round up due to IEEE-754 float drift
        $this->assertSame(256, ridesync_ceil_rupee(10.0 * 25.6));
        $this->assertSame(128, ridesync_ceil_rupee(5.0 * 25.6));
        $this->assertSame(64, ridesync_ceil_rupee(2.5 * 25.6));
        $this->assertSame(257, ridesync_ceil_rupee(10.01 * 25.6));
    }

    public function testFareConsistencyAcrossHelpers(): void {
        $distances = [0.1, 0.5, 1.0, 1.25, 2.5, 5.0, 10.0, 10.01, 10.04, 15.73, 42.38, 120.55];

        foreach ($distances as $d) {
            $totalFare = ridesync_estimate_total_ride_fare($d);
            $soloBreakdown = calculateDynamicFareBreakdown('SDMIT', 'Ujire', 1, $d);

            $this->assertSame(
                ridesync_normalize_distance_km($d),
                $soloBreakdown['direct_distance_km'],
                "Direct distance mismatch for {$d} km"
            );
            $this->assertSame(
                $totalFare,
                $soloBreakdown['solo_cost'],
                "Solo cost mismatch for {$d} km"
            );
            $this->assertSame(
                $totalFare,
                $soloBreakdown['final_fare'],
                "Solo final fare mismatch for {$d} km"
            );
        }
    }

    public function testSharedFareNeverExceedsSoloAndNoTripleCeilOvercharge(): void {
        $distances = [0.5, 1.0, 1.5, 2.0, 5.0, 10.0, 15.0, 30.0, 60.0];
        $routes = [
            ['SDMIT', 'Ujire'],
            ['Mangaluru', 'Surathkal'],
            ['Belthangady', 'Moodabidri'],
        ];

        foreach ($routes as [$origin, $destination]) {
            foreach ($distances as $d) {
                $solo = calculateDynamicFareBreakdown($origin, $destination, 1, $d);
                for ($participants = 2; $participants <= 6; $participants++) {
                    $shared = calculateDynamicFareBreakdown($origin, $destination, $participants, $d);

                    $this->assertLessThanOrEqual(
                        $solo['final_fare'],
                        $shared['final_fare'],
                        "Shared fare ({$shared['final_fare']}) exceeded solo ({$solo['final_fare']}) for {$origin}->{$destination} {$d}km n={$participants}"
                    );
                    $this->assertSame(0, $shared['extra_vs_solo']);
                    $this->assertGreaterThanOrEqual(0, $shared['rounding_adjustment']);
                    $this->assertLessThan(
                        $participants,
                        $shared['rounding_adjustment'],
                        "Rounding adjustment ({$shared['rounding_adjustment']}) too large for n={$participants}"
                    );
                    $this->assertSame(
                        $shared['final_fare'] * $participants,
                        $shared['allocated_total']
                    );
                }
            }
        }
    }
}

