<?php

declare(strict_types=1);

namespace Tests\Unit\Views;

use CodeIgniter\Test\CIUnitTestCase;

final class BudgetFinancialSummaryRenderingTest extends CIUnitTestCase
{
    private function renderFinancialPage(string $page, array $budget, int $stage): string
    {
        helper('url');
        return view('UserModule\\Views\\Budget\\' . $page, [
            'userBudget' => $budget,
            'siteSettings' => (object) ['stage' => $stage],
            'months' => range(1, 12),
            'incomes' => array_fill(0, 12, 100),
            'expenses' => array_fill(0, 12, 50),
            'surpluses' => array_fill(0, 12, 50),
            'totalIncome' => 1200,
            'totalExpenses' => 600,
            'totalSurplus' => 600,
            'forecastYears' => [1, 5],
            'forecastPeriod' => 1,
            'nonce' => [],
        ], ['saveData' => false]);
    }

    public function testBothPagesRenderCanonicalSummaryValues(): void
    {
        $budget = [
            'incomeYTDSummaryFMT' => '$1,234.56',
            'expenseYTDSummaryFMT' => '$654.32',
            'checkingSummaryFMT' => '$0.00',
            'creditAvailableFMT' => '$345.67',
            'creditLimitFMT' => '$789.01',
            'debtSummaryFMT' => '$222.22',
            'investSummaryFMT' => '$333.33',
        ];
        foreach (['Financial_Analysis', 'Financial_Forecaster'] as $page) {
            $html = $this->renderFinancialPage($page, $budget, 3);
            $this->assertStringContainsString('Financial Summary', $html);
            $this->assertStringContainsString('Income YTD:</strong> $1,234.56', $html);
            $this->assertStringContainsString('Expenses YTD:</strong> $654.32', $html);
            $this->assertStringContainsString('Checking:</strong> $0.00', $html);
            $this->assertStringContainsString('Credit Cards:</strong> $345.67 / <small>$789.01</small>', $html);
            $this->assertStringContainsString('Debt:</strong> $222.22', $html);
            $this->assertStringContainsString('Investments:</strong> $333.33', $html);
        }
    }

    public function testBothPagesRenderUnavailableRatherThanInventingBalances(): void
    {
        foreach (['Financial_Analysis', 'Financial_Forecaster'] as $page) {
            $html = $this->renderFinancialPage($page, [], 3);
            $this->assertStringContainsString('Income YTD:</strong> Unavailable', $html);
            $this->assertStringContainsString('Expenses YTD:</strong> Unavailable', $html);
            $this->assertStringContainsString('Checking:</strong> Unavailable', $html);
            $this->assertStringContainsString('Credit Cards:</strong> Unavailable / <small>Unavailable</small>', $html);
            $this->assertStringContainsString('Debt:</strong> Unavailable', $html);
            $this->assertStringContainsString('Investments:</strong> Unavailable', $html);
        }
    }

    public function testBothPagesPreserveExistingStageVisibility(): void
    {
        foreach (['Financial_Analysis', 'Financial_Forecaster'] as $page) {
            $html = $this->renderFinancialPage($page, [], 1);
            $this->assertStringContainsString('Income YTD:</strong> Unavailable', $html);
            $this->assertStringNotContainsString('Credit Cards:</strong>', $html);
            $this->assertStringNotContainsString('Debt:</strong>', $html);
            $this->assertStringNotContainsString('Investments:</strong>', $html);
        }
    }
}
