<?php

declare(strict_types=1);

namespace Tests\Unit\Sports;

use App\Database\Migrations\AddPredictionMarketSourceFields;
use App\Database\Migrations\CreatePredictionsAndGamificationTables;
use App\Database\Migrations\CreateSportsBetTrackerAndUserSettingsTables;
use App\Database\Migrations\CreateSportsPaperTradingAndScannerTables;
use App\Libraries\MyMIEsports;
use App\Libraries\MyMIEsportsStartGG;
use App\Modules\Sports\Libraries\PredictionMarketsFeed;
use App\Modules\Sports\Libraries\PredictionMarketsService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

require_once APPPATH . 'Database/Migrations/2026-11-27-000400_CreateSportsBetTrackerAndUserSettingsTables.php';
require_once APPPATH . 'Database/Migrations/2026-11-27-000500_CreatePredictionsAndGamificationTables.php';
require_once APPPATH . 'Database/Migrations/2026-11-28-000400_CreateSportsPaperTradingAndScannerTables.php';
require_once APPPATH . 'Database/Migrations/2026-12-04-000100_AddPredictionMarketSourceFields.php';

final class EsportsPredictionIntegrationTest extends CIUnitTestCase
{
    private string $prefix = '';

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

    public function testUnknownStartGGStatusFailsClosed(): void
    {
        $startgg = new MyMIEsportsStartGG();
        $parsed = $startgg->parseEventPayload(json_encode(['event_id' => 'evt-1']));
        $this->assertSame('unknown', $parsed['status']);

        $esports = new MyMIEsports(null, null, null, null, $startgg);
        $this->assertNull($esports->buildSimulatedMarketListing($parsed));

        $verification = $startgg->verifyOfficialResult($parsed);
        $this->assertFalse($verification['verified']);
        $this->assertNull($verification['outcome']);
    }

    public function testAmbiguousOrDisputedOfficialResultIsRejected(): void
    {
        $startgg = new MyMIEsportsStartGG();

        $tied = $startgg->parseEventPayload(json_encode([
            'event_id' => 'evt-tie',
            'status'   => 'COMPLETED',
            'winners'  => [
                ['user_id' => 10, 'placement' => 1],
                ['user_id' => 11, 'placement' => 1],
            ],
        ]));
        $tieCheck = $startgg->verifyOfficialResult($tied);
        $this->assertFalse($tieCheck['verified']);
        $this->assertSame('ambiguous_top_placement', $tieCheck['reason']);

        $disputed = $startgg->parseEventPayload(json_encode([
            'event_id' => 'evt-disputed',
            'status'   => 'COMPLETED',
            'disputed' => true,
            'winners'  => [['user_id' => 10, 'placement' => 1]],
        ]));
        $disputeCheck = $startgg->verifyOfficialResult($disputed);
        $this->assertFalse($disputeCheck['verified']);
        $this->assertSame('event_disputed', $disputeCheck['reason']);
    }

    public function testSimulatedListingPreventsDuplicatesAndSettlesIdempotently(): void
    {
        $this->assertFalse(PredictionMarketsService::liveOrdersEnabled());

        $startgg = new MyMIEsportsStartGG();
        $esports = new MyMIEsports(null, null, null, null, $startgg);
        $active = $esports->normalizeStartGGEvent(json_encode([
            'event_id' => 'sg-9001',
            'title'    => 'Genesis Top 8',
            'status'   => 'ACTIVE',
        ]));
        $this->assertTrue($active['valid']);

        $listing = $esports->buildSimulatedMarketListing($active);
        $this->assertNotNull($listing);

        $feed = new PredictionMarketsFeed(Database::connect());
        $first = $feed->syncEsportsEvents([$listing]);
        $second = $feed->syncEsportsEvents([$listing]);
        $this->assertSame(1, $first['synced']);
        $this->assertSame(1, $second['synced']);

        $count = Database::connect()->table(PredictionMarketsService::T_MARKETS)
            ->where('provider', 'startgg')
            ->where('external_id', 'startgg-sg-9001')
            ->countAllResults();
        $this->assertSame(1, $count);

        $completed = $esports->normalizeStartGGEvent(json_encode([
            'event_id' => 'sg-9001',
            'status'   => 'COMPLETED',
            'winners'  => [['user_id' => 42, 'placement' => 1]],
        ]));
        $verification = $esports->verifyOfficialMatchOutcome($completed);
        $this->assertTrue($verification['verified']);

        $res1 = $feed->resolveEsportsMarket('startgg-sg-9001', $verification);
        $this->assertSame('resolved', $res1['status']);

        $res2 = $feed->resolveEsportsMarket('startgg-sg-9001', $verification);
        $this->assertSame('already_resolved', $res2['status']);

        $conflict = $feed->resolveEsportsMarket('startgg-sg-9001', ['verified' => true, 'outcome' => 'NO']);
        $this->assertSame('rejected', $conflict['status']);
        $this->assertSame('conflicting_resolution', $conflict['reason']);
    }
}
