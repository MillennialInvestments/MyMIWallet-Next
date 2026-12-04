<?php

declare(strict_types=1);

namespace Tests\Unit\Investments;

use App\Services\MarketQuoteService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Market price refresh: response parsing, symbol hygiene and the timer hook.
 *
 * @internal
 */
final class MarketQuoteServiceTest extends CIUnitTestCase
{
    public function testParsesYahooChartPrice(): void
    {
        $json = ['chart' => ['result' => [['meta' => ['symbol' => 'SPY', 'regularMarketPrice' => 601.25]]], 'error' => null]];
        $this->assertSame(601.25, MarketQuoteService::parseYahooChart($json));
        $this->assertNull(MarketQuoteService::parseYahooChart(['chart' => ['result' => null, 'error' => ['code' => 'Not Found']]]));
        $this->assertNull(MarketQuoteService::parseYahooChart(null));
        $this->assertNull(MarketQuoteService::parseYahooChart(['chart' => ['result' => [['meta' => ['regularMarketPrice' => 0]]]]]));
    }

    public function testParsesFinnhubQuote(): void
    {
        $this->assertSame(189.5, MarketQuoteService::parseFinnhubQuote(['c' => 189.5, 'pc' => 188.0]));
        // Finnhub answers an unknown symbol with all zeros.
        $this->assertNull(MarketQuoteService::parseFinnhubQuote(['c' => 0, 'd' => null]));
        $this->assertNull(MarketQuoteService::parseFinnhubQuote(['error' => 'Invalid API key']));
    }

    public function testSymbolListKeepsBaseAndCleansExtras(): void
    {
        $list = MarketQuoteService::symbolList(['aapl', 'AAPL', ' msft ', 'BRK.B', '', '../etc', 'A B', "X'; DROP"]);
        $this->assertSame(array_merge(MarketQuoteService::BASE_SYMBOLS, ['AAPL', 'MSFT', 'BRK.B']), $list);
        $this->assertCount(7, MarketQuoteService::symbolList(['AAPL', 'MSFT', 'TSLA'], 7));
    }

    public function testYahooAliases(): void
    {
        $this->assertSame('BTC-USD', MarketQuoteService::yahooSymbol('BTC'));
        $this->assertSame('^VIX', MarketQuoteService::yahooSymbol('VIX'));
        $this->assertSame('AAPL', MarketQuoteService::yahooSymbol('AAPL'));
    }

    public function testCommandNoLongerUsesV7QuoteOrWritesNullPrices(): void
    {
        $src = (string) file_get_contents(APPPATH . 'Commands/Research/MarketDataCompile.php');
        $this->assertStringNotContainsString('v7/finance/quote', $src);
        $this->assertStringNotContainsString('file_get_contents', $src);
        $this->assertStringContainsString('MarketQuoteService', $src);
    }

    public function testAlertTimerRefreshesPricesFirstWithoutBlocking(): void
    {
        $unit = (string) file_get_contents(ROOTPATH . 'scripts/ops/systemd/mymi-alerts-evaluate.service');
        $this->assertMatchesRegularExpression('#^ExecStartPre=-/usr/bin/php spark research:data:compile( |$)#m', $unit);
    }

    public function testMigrationCreatesTheSnapshotTable(): void
    {
        $src = (string) file_get_contents(APPPATH . 'Database/Migrations/2026-12-04-000400_CreateMarketSnapshotsTable.php');
        $this->assertStringContainsString("'bf_market_snapshots'", $src);
        $this->assertStringContainsString('tableExists', $src);
    }
}
