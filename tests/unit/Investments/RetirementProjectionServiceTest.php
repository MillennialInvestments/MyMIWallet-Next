<?php

declare(strict_types=1);

namespace Tests\Unit\Investments;

use App\Services\Investments\RetirementProjectionService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class RetirementProjectionServiceTest extends CIUnitTestCase
{
    public function testCompoundsMonthlyAgainstTarget(): void
    {
        // 10,000 now + 500/month for 30 years at 6%/yr, monthly compounding.
        $r = RetirementProjectionService::project([
            'current_age' => 35, 'retirement_age' => 65, 'current_savings' => 10000,
            'monthly_contribution' => 500, 'target_amount' => 1000000, 'expected_return' => 6,
        ]);
        $i = 0.06 / 12;
        $g = (1 + $i) ** 360;
        $expected = round(10000 * $g + 500 * (($g - 1) / $i), 2);
        $this->assertEqualsWithDelta($expected, $r['projectedSavings'], 0.01);
        $this->assertEqualsWithDelta(562506.0, $r['projectedSavings'], 50.0);
        $this->assertSame(30, $r['yearsToRetirement']);
        $this->assertSame((int) floor($expected / 1000000 * 100), $r['readinessScore']);
        $this->assertSame('Behind', $r['readinessStatus']);
    }

    public function testZeroReturnIsSimpleSum(): void
    {
        $r = RetirementProjectionService::project([
            'current_age' => 60, 'retirement_age' => 62, 'current_savings' => 1000,
            'monthly_contribution' => 100, 'target_amount' => 3000, 'expected_return' => 0,
        ]);
        $this->assertSame(3400.0, $r['projectedSavings']);
        $this->assertSame(113, $r['readinessScore']);
        $this->assertSame('On track', $r['readinessStatus']);
    }

    public function testNoGoalsYet(): void
    {
        $r = RetirementProjectionService::project([]);
        $this->assertSame(0, $r['readinessScore']);
        $this->assertSame('Add your goals', $r['readinessStatus']);
    }
}
