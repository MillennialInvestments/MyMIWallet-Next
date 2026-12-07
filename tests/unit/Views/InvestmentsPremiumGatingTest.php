<?php

declare(strict_types=1);

namespace Tests\Unit\Views;

use CodeIgniter\Test\CIUnitTestCase;

final class InvestmentsPremiumGatingTest extends CIUnitTestCase
{
    public function testAnalyticsWidgetsAndRequestsUseExistingEntitlement(): void
    {
        $view = (string) file_get_contents(APPPATH . 'Modules/User/Views/Investments/index.php');
        $this->assertStringContainsString("premium_feature_enabled('investments.analytics'", $view);
        $this->assertStringContainsString('$forecastAnalyticsAllowed = false;', $view);
        $this->assertStringContainsString('$showHeatmap = $forecastAnalyticsAllowed &&', $view);
        $this->assertStringContainsString('$showAccuracy = $forecastAnalyticsAllowed &&', $view);
        $this->assertSame(2, substr_count($view, '<?php if ($forecastAnalyticsAllowed): ?>'));
        $start = strpos($view, "<?php if (\$forecastAnalyticsAllowed): ?>\n<script");
        $end = strpos($view, '<?php endif; // forecastAnalyticsAllowed ?>');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        preg_match_all('~/API/Investments/(?:getConfidenceHeatmap|getForecastAccuracySummary|reforecastTicker)~', $view, $matches, PREG_OFFSET_CAPTURE);
        $this->assertCount(5, $matches[0]);
        foreach ($matches[0] as [$url, $offset]) {
            $this->assertGreaterThan($start, $offset, $url);
            $this->assertLessThan($end, $offset, $url);
        }
        $this->assertStringContainsString('Forecast analytics require an eligible membership.', $view);
        foreach (['investmentsHeatmapTable', 'investmentsHeatmapStatus', 'investmentsToggleHeatmapTable', 'investmentsToggleHeatmapStatus'] as $id) {
            $this->assertSame(1, substr_count($view, 'id="' . $id . '"'));
            $this->assertStringContainsString("getElementById('" . $id . "')", $view);
        }
    }

    public function testWatchlistUsesExistingFeatureAndMembershipChecks(): void
    {
        $view = (string) file_get_contents(APPPATH . 'Modules/User/Views/Investments/index/Insights.php');
        $this->assertStringContainsString("feature_enabled('FEATURE_INVESTMENTS')", $view);
        $this->assertStringContainsString("feature_enabled('FEATURE_WATCHLIST')", $view);
        $this->assertStringContainsString("premium_feature_enabled('investments.watchlist'", $view);
        $this->assertStringContainsString('$watchlistAllowed = false;', $view);
        $this->assertStringContainsString('Watchlist access requires an enabled feature and eligible membership.', $view);
        $start = strpos($view, "<?php if (\$watchlistAllowed): ?>\n<script");
        $end = strpos($view, '<?php endif; // watchlistAllowed ?>');
        $url = strpos($view, '/API/Investments/GetUserWatchlist/');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $this->assertNotFalse($url);
        $this->assertGreaterThan($start, $url);
        $this->assertLessThan($end, $url);
        $this->assertSame(1, substr_count($view, '/API/Investments/GetUserWatchlist/'));
        $this->assertStringContainsString('return fetchWatchlistData();', $view);
        $this->assertStringContainsString('!response.ok', $view);
        $this->assertStringContainsString('Array.isArray(response.data)', $view);
    }

    public function testEligibleWidgetsConsumeCanonicalApiEnvelopeAndSnapshotShape(): void
    {
        $view = (string) file_get_contents(APPPATH . 'Modules/User/Views/Investments/index.php');
        $this->assertSame(2, substr_count($view, 'renderHeatmap(json.data)'));
        $this->assertStringContainsString('renderAccuracySummary(json.data)', $view);
        $this->assertStringContainsString('Object.entries(payload)', $view);
        $this->assertStringContainsString('Object.entries(data)', $view);
        $this->assertStringNotContainsString('data.matrix', $view);
        $this->assertStringNotContainsString('payload?.grid', $view);
        $this->assertStringContainsString('data.accuracyByTimeframe', $view);
        $this->assertStringContainsString('data.accuracyByDirection', $view);
        $this->assertStringContainsString('data.confidenceBuckets', $view);
        $this->assertStringContainsString('getForecastAccuracySummary?days=7', $view);
        $this->assertStringNotContainsString('getForecastAccuracySummary?window=7d', $view);
        $this->assertStringContainsString('window=<?= $heatmapWindowMinutes ?>', $view);
        $this->assertStringContainsString('The confidence API does not return separate timeframe values.', $view);
    }

}
