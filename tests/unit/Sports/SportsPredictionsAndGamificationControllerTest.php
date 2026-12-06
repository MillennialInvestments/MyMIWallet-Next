<?php

declare(strict_types=1);

namespace Tests\Unit\Sports;

use App\Database\Migrations\CreatePredictionsAndGamificationTables;
use App\Database\Migrations\CreateSportsBetTrackerAndUserSettingsTables;
use App\Database\Migrations\CreateSportsPaperTradingAndScannerTables;
use App\Database\Migrations\CreateSportsPropAnalyticsTables;
use App\Database\Migrations\CreateSportsPropLinesTable;
use App\Database\Migrations\CreateSportsQbWrMatchupTables;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

require_once APPPATH . 'Database/Migrations/2026-11-27-000100_CreateSportsPropAnalyticsTables.php';
require_once APPPATH . 'Database/Migrations/2026-11-27-000200_CreateSportsPropLinesTable.php';
require_once APPPATH . 'Database/Migrations/2026-11-27-000300_CreateSportsQbWrMatchupTables.php';
require_once APPPATH . 'Database/Migrations/2026-11-27-000400_CreateSportsBetTrackerAndUserSettingsTables.php';
require_once APPPATH . 'Database/Migrations/2026-11-27-000500_CreatePredictionsAndGamificationTables.php';
require_once APPPATH . 'Database/Migrations/2026-11-28-000400_CreateSportsPaperTradingAndScannerTables.php';

final class SportsPredictionsAndGamificationControllerTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private string $prefix = '';

    protected function setUp(): void
    {
        parent::setUp();
        config('Encryption')->key = str_repeat('k', 32);
        \Config\Services::injectMock('authentication', new class {
            public function check(): bool { return true; }
            public function isLoggedIn(): bool { return true; }
            public function id(): int { return 42; }
            public function user(): ?object {
                return (object)['id' => 42, 'username' => 'testuser', 'email' => 'test@example.com'];
            }
        });

        $db = Database::connect();
        $this->prefix = $db->getPrefix();
        $db->setPrefix('');
        $db->resetDataCache();

        (new CreateSportsPropAnalyticsTables(Database::forge()))->up();
        (new CreateSportsPropLinesTable(Database::forge()))->up();
        (new CreateSportsQbWrMatchupTables(Database::forge()))->up();
        (new CreateSportsBetTrackerAndUserSettingsTables(Database::forge()))->up();
        (new CreatePredictionsAndGamificationTables(Database::forge()))->up();
        (new CreateSportsPaperTradingAndScannerTables(Database::forge()))->up();
        $db->resetDataCache();
    }

    protected function tearDown(): void
    {
        try {
            \Config\Services::resetSingle('authentication');
            (new CreateSportsPaperTradingAndScannerTables(Database::forge()))->down();
            (new CreatePredictionsAndGamificationTables(Database::forge()))->down();
            (new CreateSportsBetTrackerAndUserSettingsTables(Database::forge()))->down();
            (new CreateSportsQbWrMatchupTables(Database::forge()))->down();
            (new CreateSportsPropLinesTable(Database::forge()))->down();
            (new CreateSportsPropAnalyticsTables(Database::forge()))->down();
        } finally {
            Database::connect()->setPrefix($this->prefix);
            Database::connect()->resetDataCache();
            parent::tearDown();
        }
    }

    private function seedMarket(string $status = 'active'): int
    {
        $db = Database::connect();
        $db->table('bf_sports_prediction_markets')->insert([
            'provider' => 'polymarket', 'external_id' => 'test-market-' . $status, 'category' => 'Politics',
            'title' => 'Will the test market resolve YES?', 'yes_price' => 0.6200, 'no_price' => 0.3800,
            'volume_usd_24h' => 125000, 'total_liquidity_usd' => 50000, 'resolution_date' => gmdate('Y-m-d H:i:s', time() + 86400 * 30),
            'status' => $status, 'chain' => 'polygon', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return (int) $db->insertID();
    }

    public function testPredictionsRouteShowsRealMarketsAndPaperOnly(): void
    {
        $this->seedMarket();
        $result = $this->withSession(['logged_in' => 42, 'userID' => 42])->get('MyMISports/Predictions');

        $result->assertOK();
        $result->assertSee('Prediction Markets');
        $result->assertSee('Will the test market resolve YES?');
        $result->assertSee('Paper YES 62');
        $result->assertDontSee('Web3 Self-Custody');
        $result->assertDontSee('Construct Unsigned Transaction');
        $result->assertDontSee('Federal Reserve cuts interest rates'); // old invented market is never seeded
    }

    public function testEmptyHubExplainsHowToLoadPrices(): void
    {
        $result = $this->withSession(['logged_in' => 42, 'userID' => 42])->get('My-Predictions');
        $result->assertOK();
        $result->assertSee('Market prices have not been loaded yet');

        $res2 = $this->withSession(['logged_in' => 42, 'userID' => 42])->get('Predictions');
        $this->assertTrue($res2->isOK() || $res2->isRedirect());
    }

    public function testMyBetsRoutesRender(): void
    {
        $res1 = $this->withSession(['logged_in' => 42, 'userID' => 42])->get('My-Bets');
        $res1->assertOK();
        $res1->assertSee('Sports Bet Tracker');

        $res2 = $this->withSession(['logged_in' => 42, 'userID' => 42])->get('My-Bets/Odds');
        $res2->assertOK();
        $res2->assertSee('Line Shopping');
        $res2->assertSee('No upcoming lines are stored right now');
        $res2->assertDontSee('Nikola Jokic');

        $sgp = $this->withSession(['logged_in' => 42, 'userID' => 42])->get('My-Bets/Todays-SGPs?league=NBA');
        $sgp->assertOK();
        $sgp->assertSee('No upcoming NBA games have lines yet');
        $sgp->assertSee('How these are picked');

        $res3 = $this->withSession(['logged_in' => 42, 'userID' => 42])->get('My-Bets/Calculators');
        $res3->assertOK();
        $res3->assertSee('Quantitative Sports Betting');

        $res4 = $this->withSession(['logged_in' => 42, 'userID' => 42, 'user_id' => 42, 'cuID' => 42])->get('My-Bets/Settings');
        $res4->assertOK();
        $res4->assertSee('Bring Your Own Keys');
    }

    public function testLeaderboardHasNoInventedTradersOrPrizes(): void
    {
        $result = $this->withSession(['logged_in' => 42, 'userID' => 42])->get('MyMISports/Leaderboard');

        $result->assertOK();
        $result->assertSee('Paper Trading Leaderboard');
        $result->assertSee('No paper trades have settled yet');
        $result->assertDontSee('AlphaSharp_99');
        $result->assertDontSee('USDC');
    }

    public function testOnrampIsOff(): void
    {
        $result = $this->withSession(['logged_in' => 42, 'userID' => 42])->get('MyMISports/Onramp');
        $this->assertTrue($result->isRedirect());

        $res2 = $this->withSession(['logged_in' => 42, 'userID' => 42, 'user_id' => 42, 'cuID' => 42])
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('My-Predictions/Onramp/Checkout', [csrf_token() => csrf_hash(), 'crypto_asset' => 'USDC',
                'destination_wallet' => '0x9999999999999999999999999999999999999999', 'fiat_amount' => 250.0, 'provider' => 'moonpay']);
        $res2->assertStatus(403);
        $this->assertStringNotContainsString('moonpay.com', (string) $res2->getJSON());
    }

    public function testRealMoneyOrderEndpointsAreOff(): void
    {
        $id = $this->seedMarket();
        foreach (['MyMISports/Predictions/Order', 'My-Predictions/Order', 'My-Predictions/Confirm'] as $url) {
            $res = $this->withSession(['logged_in' => 42, 'userID' => 42, 'user_id' => 42, 'cuID' => 42])
                ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
                ->post($url, [csrf_token() => csrf_hash(), 'market_id' => $id, 'outcome' => 'YES', 'stake_usdc' => 50.0, 'order_id' => 1, 'tx_hash' => '0xabc']);
            $res->assertStatus(403);
            $json = json_decode((string) $res->getJSON(), true);
            $this->assertFalse($json['success']);
        }
        $this->assertSame(0, Database::connect()->table('bf_sports_prediction_orders')->countAllResults());
    }

    public function testPaperTradeEndpoint(): void
    {
        $id = $this->seedMarket();
        $res = $this->withSession(['logged_in' => 42, 'userID' => 42, 'user_id' => 42, 'cuID' => 42])
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('My-Predictions/Paper-Trade', [csrf_token() => csrf_hash(), 'market_id' => $id, 'outcome' => 'NO', 'amount_credits' => 38]);
        $res->assertOK();
        $json = json_decode((string) $res->getJSON(), true);
        $this->assertTrue($json['success']);
        $this->assertEqualsWithDelta(100.0, $json['shares'], 0.01); // 38 credits at 0.38 = 100 shares

        $bad = $this->withSession(['logged_in' => 42, 'userID' => 42, 'user_id' => 42, 'cuID' => 42])
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('My-Predictions/Paper-Trade', [csrf_token() => csrf_hash(), 'market_id' => $this->seedMarket('delisted'), 'outcome' => 'YES', 'amount_credits' => 10]);
        $bad->assertStatus(400);
    }

    public function testPredictionSearchAndTradeStatusFilterPreserveFilterCard(): void
    {
        $id = $this->seedMarket();
        $this->withSession(['logged_in' => 42, 'userID' => 42, 'user_id' => 42, 'cuID' => 42])
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('My-Predictions/Paper-Trade', [csrf_token() => csrf_hash(), 'market_id' => $id, 'outcome' => 'YES', 'amount_credits' => 31]);

        $filtered = $this->withSession(['logged_in' => 42, 'userID' => 42, 'user_id' => 42, 'cuID' => 42])
            ->get('My-Predictions?trade_status=settled&q=NonExistentSlug');
        $filtered->assertOK();
        $filtered->assertSee('No paper trades in this view');
        $filtered->assertSee('No open markets match this filter');

        $matched = $this->withSession(['logged_in' => 42, 'userID' => 42, 'user_id' => 42, 'cuID' => 42])
            ->get('My-Predictions?q=resolve%20YES');
        $matched->assertOK();
        $matched->assertSee('Will the test market resolve YES?');
    }
}
