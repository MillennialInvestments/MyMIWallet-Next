<?php

declare(strict_types=1);

namespace Tests\Unit\Wallets;

use App\Libraries\MyMIWallet;
use App\Models\WalletModel;
use CodeIgniter\Test\CIUnitTestCase;
use ReflectionClass;

/**
 * Savings summed into 'balance' and utilities into a per-row list, but the total
 * read ['amount'], so both were always left out.
 *
 * @internal
 */
final class WalletSummaryTotalsTest extends CIUnitTestCase
{
    public function testSavingsAndUtilitiesCountTowardTotals(): void
    {
        $model = $this->createMock(WalletModel::class);
        $model->method('getCheckingWalletsSummary')->willReturn(['amount' => '100.00']);
        $model->method('getCreditAccountsSummary')->willReturn(['available_balance' => '50.00']);
        $model->method('getSavingsAccountsSummary')->willReturn(['balance' => '25.00']);
        $model->method('getDebtAccountsSummary')->willReturn(['amount' => '10.00']);
        $model->method('getLoanAccountsSummary')->willReturn(['amount' => null]);
        $model->method('getUtilityAccountsSummary')->willReturn(['amount' => 5.0]);

        $lib = (new ReflectionClass(MyMIWallet::class))->newInstanceWithoutConstructor();
        $prop = new \ReflectionProperty(MyMIWallet::class, 'walletModel');
        $prop->setValue($lib, $model);

        $summary = $lib->getWalletSummaries(1);
        $this->assertEqualsWithDelta(175.0, $summary['walletSummaryTotal'], 0.001);
        $this->assertEqualsWithDelta(190.0, $summary['totalWalletSummaries'], 0.001);
    }

    public function testUtilitySummaryHasNoBareGroupedColumn(): void
    {
        $src = (string) file_get_contents(APPPATH . 'Models/WalletModel.php');
        $start = (int) strpos($src, 'public function getUtilityAccountsSummary');
        $body = substr($src, $start, 900);
        $this->assertStringNotContainsString("->select('source_type')", $body);
    }
}
