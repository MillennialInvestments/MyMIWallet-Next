<?php

declare(strict_types=1);

namespace Tests\Unit\Investments;

use App\Services\TradePnlService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Trade Tracker profit and loss is computed by the app, not the browser.
 *
 * The earlier version of this test checked a copy of the formula written
 * inside the test, so it could not catch a bug in the app. These tests call
 * App\Services\TradePnlService, which saveTradeData() now uses for every save.
 *
 * @internal
 */
final class TradeTrackerPnlTest extends CIUnitTestCase
{
    public function testGainLossAndBreakeven(): void
    {
        $gain = TradePnlService::compute(10, 100, 125);
        $this->assertSame(1000.0, $gain['total_trade_cost']);
        $this->assertSame(1250.0, $gain['market_value']);
        $this->assertSame(250.0, $gain['net_gains']);
        $this->assertSame(25.0, $gain['percent_change']);

        $loss = TradePnlService::compute(10, 100, 75);
        $this->assertSame(-250.0, $loss['net_gains'], 'losses stay negative');
        $this->assertSame(-25.0, $loss['percent_change']);

        $flat = TradePnlService::compute(10, 100, 100);
        $this->assertSame(0.0, $flat['net_gains']);
    }

    public function testFeesAndShortPositions(): void
    {
        $this->assertSame(487.0, TradePnlService::compute(15, 100, 133.3333334, 13.0)['net_gains']);

        $short = TradePnlService::compute(10, 100, 80, 0.0, true);
        $this->assertSame(200.0, $short['net_gains'], 'a short gains when the price falls');
        $this->assertSame(-200.0, TradePnlService::compute(10, 100, 120, 0.0, true)['net_gains']);
    }

    public function testFractionalSharesRoundToCents(): void
    {
        $r = TradePnlService::compute(0.3333, 152.17, 160.01);
        $this->assertSame(50.72, $r['total_trade_cost']);
        $this->assertSame(2.61, $r['net_gains']);
    }

    public function testClientSuppliedFiguresAndUserAreIgnored(): void
    {
        $r = TradePnlService::normalize([
            'symbol'            => 'AAPL',
            'shares'            => '10',
            'entry_price'       => '100',
            'current_price'     => '110',
            'total_trade_costs' => 1,
            'total_trade_cost'  => 1,
            'net_gains'         => 999999,
            'percent_change'    => 5000,
            'user_id'           => 777,
        ], 42);

        $this->assertTrue($r['ok']);
        $t = $r['trade'];
        $this->assertSame(42, $t['user_id']);
        $this->assertSame(1000.0, $t['total_trade_cost']);
        $this->assertSame(1000.0, $t['total_trade_costs']);
        $this->assertSame(100.0, $t['net_gains']);
        $this->assertArrayNotHasKey('percent_change', $t);
        $this->assertSame('AAPL', $t['symbol']);
    }

    public function testUpdateRecomputesFromStoredValues(): void
    {
        $existing = ['id' => 5, 'user_id' => 42, 'shares' => 4, 'entry_price' => 50, 'current_price' => 50, 'position_type' => 'Long'];
        $r        = TradePnlService::normalize(['id' => 5, 'current_price' => 60, 'net_gains' => -1], 42, $existing);

        $this->assertTrue($r['ok']);
        $this->assertSame(200.0, $r['trade']['total_trade_cost']);
        $this->assertSame(40.0, $r['trade']['net_gains']);
    }

    public function testRejectsBadInput(): void
    {
        $this->assertFalse(TradePnlService::normalize(['entry_price' => 10], 1)['ok'], 'missing shares');
        $this->assertFalse(TradePnlService::normalize(['shares' => 'ten', 'entry_price' => 10], 1)['ok'], 'non-numeric');
        $this->assertFalse(TradePnlService::normalize(['shares' => 0, 'entry_price' => 10], 1)['ok'], 'zero shares');
        $this->assertFalse(TradePnlService::normalize(['shares' => 1, 'entry_price' => 10, 'current_price' => -1], 1)['ok'], 'negative price');
        $this->assertFalse(TradePnlService::normalize(['shares' => 'INF', 'entry_price' => 10], 1)['ok'], 'infinite');
    }

    public function testMissingCurrentPriceFallsBackToEntry(): void
    {
        $r = TradePnlService::normalize(['shares' => 2, 'entry_price' => 10], 1);
        $this->assertTrue($r['ok']);
        $this->assertSame(0.0, $r['trade']['net_gains']);
    }

    public function testSaveTradeDataUsesTheServiceOnBothPaths(): void
    {
        $src  = (string) file_get_contents(APPPATH . 'Modules/User/Controllers/InvestmentsController.php');
        $body = substr($src, (int) strpos($src, 'function saveTradeData'));
        $body = substr($body, 0, (int) strpos($body, 'function importTradesCsv'));

        $this->assertSame(2, substr_count($body, 'TradePnlService::normalize('), 'insert and update both recompute');
        $this->assertLessThan(strpos($body, '->updateTrade('), strpos($body, 'TradePnlService::normalize('));
    }
}
