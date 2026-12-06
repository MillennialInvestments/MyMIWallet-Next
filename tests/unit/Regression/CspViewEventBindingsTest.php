<?php

declare(strict_types=1);

namespace Tests\Unit\Regression;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Source contracts for the CSP-compatible deal finder and forecast controls.
 * Browser execution and authenticated workflow testing remain separate gates.
 *
 * @internal
 */
final class CspViewEventBindingsTest extends CIUnitTestCase
{
    public function testDealFinderUsesExplicitActionsForAllExistingControls(): void
    {
        $source = (string) file_get_contents(APPPATH . 'Modules/Management/Views/Projects/_deal_finder.php');
        $pattern = '~\bonclick\s*=~i';
        $this->assertMatchesRegularExpression($pattern, '<button onclick="run()">');
        $this->assertDoesNotMatchRegularExpression($pattern, $source);
        foreach (['max-price' => 4, 'min-sqft' => 3, 'target-zip' => 5, 'search-expanded' => 1, 'queue-static' => 1, 'queue-result' => 1] as $action => $count) {
            $this->assertSame($count, substr_count($source, 'data-df-action="' . $action . '"'), $action);
            $this->assertStringContainsString("case '" . $action . "':", $source);
        }
        $this->assertStringContainsString("document.addEventListener('click'", $source);
        $this->assertStringContainsString('JSON.parse(button.dataset.dfDeal)', $source);
        $this->assertStringContainsString('htmlspecialchars(json_encode($deal)', $source);
        $this->assertStringContainsString('index < renderedDeals.length', $source);
        $this->assertStringContainsString('renderedDeals = deals;', $source);
        $this->assertStringContainsString('queueToInbox(deal);', $source);
        $this->assertStringContainsString('Management/Projects/Quick-Intake', $source);
        $this->assertStringContainsString('Management/Projects/Deal-Finder/Search', $source);
    }

    public function testForecastPeriodRetainsFormSubmissionWithoutInlineHandler(): void
    {
        $source = (string) file_get_contents(APPPATH . 'Modules/User/Views/Budget/Financial_Forecaster.php');
        $this->assertStringNotContainsString('onchange=', $source);
        $this->assertStringContainsString('id="forecastPeriod" name="forecastPeriod"', $source);
        $this->assertStringContainsString("getElementById('forecastPeriod')?.addEventListener('change'", $source);
        $this->assertStringContainsString('this.form?.submit();', $source);
        $this->assertStringContainsString('<form method="get">', $source);
    }

    public function testSharedCalculatorHasSeventeenExplicitKeysAndNoDynamicEvaluation(): void
    {
        $source = (string) file_get_contents(APPPATH . 'Modules/User/Views/Calculator/form.php');
        $this->assertSame(17, substr_count($source, 'data-calculator-key="'));
        $this->assertDoesNotMatchRegularExpression('~\bonclick\s*=~i', $source);
        $this->assertDoesNotMatchRegularExpression('~\beval\s*\(~', $source);
        $this->assertStringContainsString('<script<?= script_nonce_attr() ?>>', $source);
        $this->assertStringContainsString("keypad.addEventListener('click'", $source);
        $this->assertStringContainsString("?? 'keypad'", $source);
        $this->assertStringContainsString('role="status" aria-live="polite"', $source);
    }
}
