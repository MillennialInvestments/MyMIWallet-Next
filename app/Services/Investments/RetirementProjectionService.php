<?php

declare(strict_types=1);

namespace App\Services\Investments;

/**
 * Retirement readiness from the goals saved on Investments/Retirement
 * (2026-12-05 page crawl: the page read $retirementData, which nothing set).
 *
 * Future value of current savings plus a monthly contribution, compounded
 * monthly at the expected annual return, until retirement age. Readiness is
 * that projection as a percentage of the target.
 */
final class RetirementProjectionService
{
    /**
     * @param array<string, mixed> $goals current_age, retirement_age, current_savings,
     *                                    monthly_contribution, target_amount, expected_return (% a year)
     *
     * @return array{totalSavings: float, goalSavings: float, projectedSavings: float, yearsToRetirement: int,
     *               readinessScore: int, readinessStatus: string, readinessMessage: string}
     */
    public static function project(array $goals): array
    {
        $num     = static fn (string $k): float => max(0.0, (float) ($goals[$k] ?? 0));
        $current = $num('current_savings');
        $monthly = $num('monthly_contribution');
        $target  = $num('target_amount');
        $years   = max(0, (int) $num('retirement_age') - (int) $num('current_age'));
        $months  = $years * 12;
        $rate    = $num('expected_return') / 100 / 12;

        if ($rate > 0) {
            $growth    = (1 + $rate) ** $months;
            $projected = $current * $growth + $monthly * (($growth - 1) / $rate);
        } else {
            $projected = $current + $monthly * $months;
        }
        $projected = round($projected, 2);

        if ($target <= 0 || $years <= 0) {
            return [
                'totalSavings'      => $current,
                'goalSavings'       => $target,
                'projectedSavings'  => $projected,
                'yearsToRetirement' => $years,
                'readinessScore'    => 0,
                'readinessStatus'   => 'Add your goals',
                'readinessMessage'  => 'Enter your ages and a retirement target below to see your readiness score.',
            ];
        }

        $score = (int) floor($projected / $target * 100);

        return [
            'totalSavings'      => $current,
            'goalSavings'       => $target,
            'projectedSavings'  => $projected,
            'yearsToRetirement' => $years,
            'readinessScore'    => $score,
            'readinessStatus'   => $score >= 100 ? 'On track' : 'Behind',
            'readinessMessage'  => sprintf(
                'At this pace you would have $%s in %d years, %d%% of your $%s target.',
                number_format($projected, 2),
                $years,
                $score,
                number_format($target, 2)
            ),
        ];
    }
}
