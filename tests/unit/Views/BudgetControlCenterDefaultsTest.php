<?php

declare(strict_types=1);

namespace Tests\Unit\Views;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Financial_Analysis and Financial_Forecaster render the budget control
 * center without its summary variables; that was an HTTP 500 for every
 * member allowed into those premium pages (staging crawl 2026-12-09).
 */
final class BudgetControlCenterDefaultsTest extends CIUnitTestCase
{
    public function testPartialRendersWithNoData(): void
    {
        $html = view('UserModule\Views\Budget\index\control_center', [], ['saveData' => false]);

        $this->assertStringContainsString('Income YTD:</strong> $0.00', $html);
        $this->assertStringContainsString('Expenses YTD:</strong> $0.00', $html);
        $this->assertStringContainsString('Checking:</strong> $0.00', $html);
    }

    public function testPartialUsesSharedUserBudget(): void
    {
        $html = view('UserModule\Views\Budget\index\control_center', [
            'userBudget' => ['incomeYTDSummaryFMT' => '$1,234.00', 'checkingSummaryFMT' => '$50.00'],
        ], ['saveData' => false]);

        $this->assertStringContainsString('Income YTD:</strong> $1,234.00', $html);
        $this->assertStringContainsString('Checking:</strong> $50.00', $html);
    }

    public function testExplicitValuesStillWin(): void
    {
        $html = view('UserModule\Views\Budget\index\control_center', [
            'incomeYTDSummaryFMT' => '$9.00',
            'userBudget'          => ['incomeYTDSummaryFMT' => '$1.00'],
            'stage'               => 0,
        ], ['saveData' => false]);

        $this->assertStringContainsString('Income YTD:</strong> $9.00', $html);
    }

    public function testFinancialAnalysisPageRenders(): void
    {
        $months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        $zeros  = array_fill(0, 12, 0);
        $html   = view('App\Modules\User\Views\Budget\Financial_Analysis', [
            'months' => $months, 'incomes' => $zeros, 'expenses' => $zeros, 'surpluses' => $zeros,
            'totalIncome' => 0, 'totalExpenses' => 0, 'totalSurplus' => 0,
        ], ['saveData' => false]);

        $this->assertStringContainsString('Income YTD:', $html);
    }

    public function testFinancialForecasterPageRenders(): void
    {
        $html = view('App\Modules\User\Views\Budget\Financial_Forecaster', [
            'forecastYears' => [1, 5], 'forecastPeriod' => 1,
            'months' => ['Jan 2027', 'Feb 2027'], 'incomes' => [0, 0], 'expenses' => [0, 0], 'surpluses' => [0, 0],
            'totalIncome' => 0, 'totalExpenses' => 0, 'totalSurplus' => 0, 'historicalData' => [],
        ], ['saveData' => false]);

        $this->assertStringContainsString('Income YTD:', $html);
    }
}
