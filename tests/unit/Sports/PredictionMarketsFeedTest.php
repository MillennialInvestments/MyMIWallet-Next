<?php

declare(strict_types=1);

namespace Tests\Unit\Sports;

use App\Database\Migrations\AddPredictionMarketSourceFields;
use App\Database\Migrations\CreatePredictionsAndGamificationTables;
use App\Database\Migrations\CreateSportsBetTrackerAndUserSettingsTables;
use App\Database\Migrations\CreateSportsPaperTradingAndScannerTables;
use App\Modules\Sports\Libraries\GamificationLeaderboardService;
use App\Modules\Sports\Libraries\PredictionMarketsFeed;
use App\Modules\Sports\Libraries\PredictionMarketsService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

require_once APPPATH . 'Database/Migrations/2026-11-27-000400_CreateSportsBetTrackerAndUserSettingsTables.php';
require_once APPPATH . 'Database/Migrations/2026-11-27-000500_CreatePredictionsAndGamificationTables.php';
require_once APPPATH . 'Database/Migrations/2026-11-28-000400_CreateSportsPaperTradingAndScannerTables.php';
require_once APPPATH . 'Database/Migrations/2026-12-04-000100_AddPredictionMarketSourceFields.php';

/**
 * Real Polymarket / Kalshi feed parsing, paper trading, settlement and the
 * paper-trading leaderboard. HTTP is faked; no network is used.
 */
final class PredictionMarketsFeedTest extends CIUnitTestCase
{
    private string $prefix = '';

    /** @var array<string,array{status:int,body:string}> URL substring => response */
    private array $responses = [];

    protected function setUp(): void
    {
        parent::setUp();
        $db = Database::connect();
        $this->prefix = $db->getPrefix();
        $db->setPrefix('');
        $db->resetDataCache();
        (new CreateSportsBetTrackerAndUserSettingsTables(Database::forge()))->up();
        (new CreatePredictionsAndGamificationTables(Database::forge()))->up();
        (new CreateSportsPaperTradingAndScannerTables(Database::forge()))->up();
        (new AddPredictionMarketSourceFields(Database::forge()))->up();
        $db->resetDataCache();

        $this->responses = [
            'gamma-api.polymarket.com/markets?active' => ['status' => 200, 'body' => json_encode([
                self::poly('will-x-win-2028', 'Will X win the 2028 presidential election?', '["0.31","0.69"]', 250000),
                self::poly('btc-150k-2026', 'Will Bitcoin hit $150k in 2026?', '["0.12","0.88"]', 90000),
                ['slug' => 'three-way', 'question' => 'Who wins?', 'outcomes' => '["A","B","C"]', 'outcomePrices' => '["0.2","0.3","0.5"]'],
            ])],
            'api.elections.kalshi.com/trade-api/v2/events' => ['status' => 200, 'body' => json_encode(['events' => [
                ['event_ticker' => 'KXFED-26DEC', 'series_ticker' => 'KXFED', 'title' => 'Fed decision in December', 'category' => 'Economics', 'markets' => [
                    ['ticker' => 'KXFED-26DEC-H0', 'title' => 'Fed decision in December', 'yes_sub_title' => 'Hold', 'yes_bid' => 70, 'yes_ask' => 72, 'volume_24h' => 10000, 'status' => 'active', 'close_time' => '2026-12-17T19:00:00Z'],
                    ['ticker' => 'KXFED-26DEC-C25', 'title' => 'Fed decision in December', 'yes_sub_title' => 'Cut 25bp', 'yes_bid_dollars' => '0.2700', 'yes_ask_dollars' => '0.2900', 'volume_24h' => 5000, 'status' => 'active', 'close_time' => '2026-12-17T19:00:00Z'],
                ]],
                ['event_ticker' => 'KXMVESPORTS-1', 'title' => 'Parlay', 'markets' => [['ticker' => 'KXMVESPORTSMULTI-1', 'yes_bid' => 10, 'yes_ask' => 12, 'status' => 'active']]],
            ]])],
        ];
    }

    protected function tearDown(): void
    {
        try {
            (new AddPredictionMarketSourceFields(Database::forge()))->down();
            (new CreateSportsPaperTradingAndScannerTables(Database::forge()))->down();
            (new CreatePredictionsAndGamificationTables(Database::forge()))->down();
            (new CreateSportsBetTrackerAndUserSettingsTables(Database::forge()))->down();
        } finally {
            Database::connect()->setPrefix($this->prefix);
            Database::connect()->resetDataCache();
            parent::tearDown();
        }
    }

    private static function poly(string $slug, string $q, string $prices, float $vol, bool $closed = false): array
    {
        return ['slug' => $slug, 'question' => $q, 'outcomes' => '["Yes","No"]', 'outcomePrices' => $prices, 'volume24hr' => $vol,
            'liquidityNum' => 1000, 'endDate' => '2028-11-07T00:00:00Z', 'closed' => $closed, 'events' => [['slug' => $slug . '-event']]];
    }

    private function feed(): PredictionMarketsFeed
    {
        return new PredictionMarketsFeed(Database::connect(), function (string $url): array {
            foreach ($this->responses as $needle => $res) {
                if (str_contains($url, $needle)) {
                    return $res;
                }
            }

            return ['status' => 404, 'body' => ''];
        });
    }

    public function testSyncLoadsRealBinaryMarketsOnly(): void
    {
        $r = $this->feed()->sync(40);
        $this->assertSame(2, $r['polymarket']);
        $this->assertSame(2, $r['kalshi']); // the parlay bundle is skipped
        $this->assertSame([], $r['errors']);

        $svc = new PredictionMarketsService(Database::connect());
        $markets = $svc->listMarkets();
        $this->assertCount(4, $markets);
        $titles = array_column($markets, 'title');
        $this->assertContains('Fed decision in December: Cut 25bp', $titles);

        $hold = Database::connect()->table('bf_sports_prediction_markets')->where('external_id', 'KXFED-26DEC-H0')->get()->getRowArray();
        $this->assertEqualsWithDelta(0.71, (float) $hold['yes_price'], 0.0001); // mid of 70/72 cents
        $this->assertSame('Finance & Macro', $hold['category']);
        $this->assertSame('https://kalshi.com/markets/kxfed', $hold['source_url']);

        $poly = Database::connect()->table('bf_sports_prediction_markets')->where('external_id', 'will-x-win-2028')->get()->getRowArray();
        $this->assertSame('Politics', $poly['category']);
        $this->assertSame('https://polymarket.com/event/will-x-win-2028-event', $poly['source_url']);
        $this->assertNotNull($svc->lastSyncedAt());
    }

    public function testFailedSourceKeepsOldPrices(): void
    {
        $this->feed()->sync(40);
        $this->responses['api.elections.kalshi.com/trade-api/v2/events'] = ['status' => 503, 'body' => ''];
        $r = $this->feed()->sync(40);
        $this->assertSame(0, $r['kalshi']);
        $this->assertNotEmpty($r['errors']);
        $this->assertSame(2, Database::connect()->table('bf_sports_prediction_markets')->where('provider', 'kalshi')->where('status', 'active')->countAllResults());
    }

    public function testPaperTradeSettlesWhenMarketResolves(): void
    {
        $this->feed()->sync(40);
        $db = Database::connect();
        $svc = new PredictionMarketsService($db);
        $m = $db->table('bf_sports_prediction_markets')->where('external_id', 'btc-150k-2026')->get()->getRowArray();

        $svc->resetPaperBalance(7);
        $trade = $svc->executePaperTrade(7, (int) $m['id'], 'NO', 88.0); // 88 credits at 0.88 = 100 shares
        $this->assertEqualsWithDelta(100.0, $trade['shares'], 0.01);
        $this->assertEqualsWithDelta(912.0, $svc->getPaperBalance(7), 0.01);

        // Market drops out of the top list and resolves NO at the source.
        $this->responses['gamma-api.polymarket.com/markets?active'] = ['status' => 200, 'body' => json_encode([
            self::poly('will-x-win-2028', 'Will X win the 2028 presidential election?', '["0.31","0.69"]', 250000),
        ])];
        $this->responses['gamma-api.polymarket.com/markets?slug=btc-150k-2026'] = ['status' => 200, 'body' => json_encode([
            self::poly('btc-150k-2026', 'Will Bitcoin hit $150k in 2026?', '["0","1"]', 0, true),
        ])];
        $r = $this->feed()->sync(40);
        $this->assertSame(1, $r['settled']);

        $order = $db->table('bf_sports_prediction_orders')->where('user_id', 7)->get()->getRowArray();
        $this->assertSame('won', $order['status']);
        $this->assertEqualsWithDelta(100.0, (float) $order['settled_payout'], 0.01);
        $this->assertEqualsWithDelta(1012.0, $svc->getPaperBalance(7), 0.01);

        // Running sync again does not pay twice.
        $this->feed()->sync(40);
        $this->assertEqualsWithDelta(1012.0, $svc->getPaperBalance(7), 0.01);

        $lb = new GamificationLeaderboardService($db);
        $rows = $lb->getLeaderboard(50, 0);
        $this->assertCount(1, $rows);
        $this->assertEqualsWithDelta(13.6, $rows[0]['net_roi_pct'], 0.05); // (100 - 88) / 88
        $this->assertStringStartsWith('Trader ', $rows[0]['username']);
        $this->assertSame(1, $lb->getUserStats(7)['rank']);
    }

    public function testSettlementLookupsRotateAcrossTrackedMarkets(): void
    {
        $this->feed()->sync(40);
        $db = Database::connect();
        $svc = new PredictionMarketsService($db);
        $svc->resetPaperBalance(7);
        foreach (['will-x-win-2028', 'btc-150k-2026'] as $slug) {
            $id = (int) $db->table('bf_sports_prediction_markets')->where('external_id', $slug)->get()->getRowArray()['id'];
            $svc->executePaperTrade(7, $id, 'YES', 10.0);
        }
        // Both drop off the top list; neither has resolved yet.
        $db->table('bf_sports_prediction_markets')->whereIn('external_id', ['will-x-win-2028', 'btc-150k-2026'])->update(['status' => 'tracked']);
        $db->table('bf_sports_prediction_markets')->where('external_id', 'will-x-win-2028')->update(['updated_at' => '2026-01-01 00:00:00']);
        $db->table('bf_sports_prediction_markets')->where('external_id', 'btc-150k-2026')->update(['updated_at' => '2026-01-02 00:00:00']);

        $asked = [];
        $feed = new PredictionMarketsFeed($db, static function (string $url) use (&$asked): array {
            $asked[] = $url;

            return ['status' => 404, 'body' => ''];
        });
        $feed->settleOpenPaperTrades(1);
        $feed->settleOpenPaperTrades(1);
        $this->assertCount(2, $asked);
        $this->assertStringContainsString('will-x-win-2028', $asked[0]); // least recently checked first
        $this->assertStringContainsString('btc-150k-2026', $asked[1]);   // then the next one, not the same again
    }

    public function testIllustrativeMarketsAreRetiredAndRefunded(): void
    {
        $db = Database::connect();
        $db->table('bf_sports_prediction_markets')->insert(['provider' => 'polymarket', 'external_id' => 'poly-btc-125k', 'category' => 'Crypto',
            'title' => 'Old invented market', 'yes_price' => 0.64, 'no_price' => 0.36, 'status' => 'active', 'chain' => 'polygon']);
        $id = (int) $db->insertID();
        $svc = new PredictionMarketsService($db);
        $svc->resetPaperBalance(9);
        $db->table('bf_sports_prediction_markets')->where('id', $id)->update(['resolution_date' => gmdate('Y-m-d H:i:s', time() + 86400)]);
        $svc->executePaperTrade(9, $id, 'YES', 64.0);

        $r = $this->feed()->sync(40);
        $this->assertSame(1, $r['delisted']);
        $this->assertSame(1, $r['refunded']);
        $this->assertEqualsWithDelta(1000.0, $svc->getPaperBalance(9), 0.01);
        $this->assertNotContains('Old invented market', array_column($svc->listMarkets(), 'title'));
    }

    public function testPaperTradeGuards(): void
    {
        $this->feed()->sync(40);
        $db = Database::connect();
        $svc = new PredictionMarketsService($db);
        $id = (int) $db->table('bf_sports_prediction_markets')->where('external_id', 'will-x-win-2028')->get()->getRowArray()['id'];

        foreach ([[0, 'YES', 10.0], [5, 'MAYBE', 10.0], [5, 'YES', 0.0], [5, 'YES', 5000.0]] as [$user, $side, $amt]) {
            try {
                $svc->executePaperTrade($user, $id, $side, $amt);
                $this->fail('expected a refusal for ' . $side . ' ' . $amt);
            } catch (\InvalidArgumentException|\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }

        $db->table('bf_sports_prediction_markets')->where('id', $id)->update(['synced_at' => date('Y-m-d H:i:s', time() - 2 * 86400)]);
        $this->expectException(\RuntimeException::class);
        $svc->executePaperTrade(5, $id, 'YES', 10.0);
    }

    public function testRealMoneyOrdersStayOff(): void
    {
        $this->assertFalse(PredictionMarketsService::liveOrdersEnabled());
        $this->expectException(\RuntimeException::class);
        (new PredictionMarketsService(Database::connect()))->prepareOrder(1, 1, 'YES', 50.0, '0xabc');
    }

    public function testSeededLeaderboardRowsAreRemoved(): void
    {
        $db = Database::connect();
        $db->table('bf_sports_gamified_leaderboard')->insert(['user_id' => 1001, 'username' => 'AlphaSharp_99', 'season_year' => 2025, 'net_roi_pct' => 173.62]);
        $lb = new GamificationLeaderboardService($db);
        $this->assertSame(1, $lb->removeSeededRows());
        $this->assertSame([], $lb->getLeaderboard());
        $this->assertSame([], $lb->getWeeklyContest());
    }
}
