<?php

declare(strict_types=1);

namespace Tests\Unit\Regression;

use CodeIgniter\Test\CIUnitTestCase;

final class InvestmentDashboardInitializationTest extends CIUnitTestCase
{
    public function testDashboardRetainsServerRenderedSectionsWithoutUnwiredAjax(): void
    {
        $view = (string) file_get_contents(APPPATH . 'Modules/User/Views/Investments/index.php');
        foreach (['Action_Center', 'Month_to_Month', 'Insights'] as $section) {
            $this->assertStringContainsString('Investments\\index\\' . $section, $view);
        }
        $this->assertStringNotContainsString('getUserInvestmentData', $view);
        $this->assertStringNotContainsString('renderActionCenter(data.actionCenter)', $view);
        $this->assertStringNotContainsString('fetchInvestmentData()', $view);
    }

    public function testMonthToMonthPartialOwnsItsChartInitialization(): void
    {
        $view = (string) file_get_contents(APPPATH . 'Modules/User/Views/Investments/index.php');
        $partial = (string) file_get_contents(APPPATH . 'Modules/User/Views/Investments/index/Month_to_Month.php');
        $this->assertStringNotContainsString('initInvestmentChart()', $view);
        $this->assertStringNotContainsString('investment-report-chart', $view);
        $this->assertSame(1, substr_count($partial, 'id="investment-report-chart"'));
        $this->assertSame(1, substr_count($partial, 'new Chart(ctx.getContext("2d"),'));
        $this->assertStringContainsString('initInvestmentChart().catch', $partial);
    }
}
