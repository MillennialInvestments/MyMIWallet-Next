<?php

declare(strict_types=1);

namespace Tests\Unit\Sports;

use App\Database\Migrations\CreateSportsGameLinesTables;
use App\Modules\Sports\Libraries\GameLinesService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

require_once APPPATH . 'Database/Migrations/2026-12-06-000100_CreateSportsGameLinesTables.php';

/** Game lines + team model from faked Odds API, ESPN and NHL responses (no network). */
final class GameLinesServiceTest extends CIUnitTestCase
{
    private string $prefix = '';

    /** @var list<string> */
    private array $urls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $db = Database::connect();
        $this->prefix = $db->getPrefix();
        $db->setPrefix('');
        $db->resetDataCache();
        (new CreateSportsGameLinesTables(Database::forge()))->up();
        $db->resetDataCache();
        $this->urls = [];
    }

    protected function tearDown(): void
    {
        try {
            (new CreateSportsGameLinesTables(Database::forge()))->down();
        } finally {
            Database::connect()->setPrefix($this->prefix);
            Database::connect()->resetDataCache();
            parent::tearDown();
        }
    }

    private function nbaEvent(string $id, string $home, string $away, int $inSeconds): array
    {
        $book = static fn (string $key, int $hml, int $aml) => ['key' => $key, 'markets' => [
            ['key' => 'h2h', 'outcomes' => [['name' => $home, 'price' => $hml], ['name' => $away, 'price' => $aml]]],
            ['key' => 'spreads', 'outcomes' => [['name' => $home, 'price' => -110, 'point' => -1.5], ['name' => $away, 'price' => -110, 'point' => 1.5]]],
            ['key' => 'totals', 'outcomes' => [['name' => 'Over', 'price' => -110, 'point' => 220.5], ['name' => 'Under', 'price' => -110, 'point' => 220.5]]],
        ]];

        return ['id' => $id, 'home_team' => $home, 'away_team' => $away, 'commence_time' => gmdate('Y-m-d\TH:i:s\Z', time() + $inSeconds),
            'bookmakers' => [$book('draftkings', -120, 100), $book('fanduel', -125, 105)]];
    }

    private function espnStandings(): array
    {
        $entry = static fn (string $name, float $pf, float $pa) => ['team' => ['displayName' => $name], 'stats' => [
            ['name' => 'wins', 'value' => 10], ['name' => 'losses', 'value' => 10], ['name' => 'avgPointsFor', 'value' => $pf], ['name' => 'avgPointsAgainst', 'value' => $pa]]];
        $teams = [$entry('Boston Celtics', 120, 105), $entry('LA Clippers', 108, 114)];
        for ($i = 1; $i <= 10; $i++) {
            $teams[] = $entry('Team ' . $i . ' Squad' . $i, 112, 112);
        }

        // ESPN nests conferences under children.
        return ['children' => [['standings' => ['entries' => array_slice($teams, 0, 6)]], ['standings' => ['entries' => array_slice($teams, 6)]]]];
    }

    private function service(): GameLinesService
    {
        return new GameLinesService(Database::connect(), 'odds-key', function (string $url): array {
            $this->urls[] = $url;
            $json = match (true) {
                str_contains($url, 'basketball_nba/events?')  => [['id' => 'g1', 'commence_time' => gmdate('Y-m-d\TH:i:s\Z', time() + 7200)]],
                str_contains($url, 'basketball_nba/odds?')    => [$this->nbaEvent('g1', 'Boston Celtics', 'Los Angeles Clippers', 7200)],
                str_contains($url, '/events?')                => [], // other leagues: no games, so no paid call
                str_contains($url, 'espn.com')                => $this->espnStandings(),
                default                                       => throw new \RuntimeException('unexpected ' . $url),
            };

            return ['status' => 200, 'body' => (string) json_encode($json), 'headers' => ['x-requests-remaining' => '400']];
        });
    }

    public function testFetchOnlyPaysForLeaguesWithGamesAndProjectsFromTeamStats(): void
    {
        $r = $this->service()->fetch(['NFL', 'NBA', 'NHL', 'NCAAB']);
        $this->assertSame('PASS', $r['status']);
        $this->assertSame(['games' => 1, 'lines' => 6, 'modeled' => 1], $r['nba']);
        $this->assertStringContainsString('no games', $r['nfl']);
        $this->assertCount(1, array_filter($this->urls, static fn ($u) => str_contains($u, '/odds?')));

        $g = Database::connect()->table(GameLinesService::T_GAMES)->get()->getRowArray();
        // Home (120 for, 105 against) vs "Los Angeles Clippers" matched to ESPN's "LA Clippers" (108, 114).
        $this->assertEqualsWithDelta((120 + 114) / 2 + 1.25, (float) $g['proj_home'], 0.01);
        $this->assertEqualsWithDelta((108 + 105) / 2 - 1.25, (float) $g['proj_away'], 0.01);
    }

    public function testLegsBlendModelWithMarketAndKeepBestPrice(): void
    {
        $svc = $this->service();
        $svc->fetch(['NBA']);
        $legs = $svc->legs($svc->upcomingGames());
        $by = array_column($legs, null, 'selection');

        // Projected margin ~ +12 for Boston: Boston moneyline and -1.5 qualify, Clippers do not.
        $this->assertArrayHasKey('Boston Celtics moneyline', $by);
        $this->assertArrayHasKey('Boston Celtics -1.5', $by);
        $this->assertArrayNotHasKey('Los Angeles Clippers moneyline', $by);
        $this->assertSame(-120, $by['Boston Celtics moneyline']['odds']); // DraftKings -120 beats FanDuel -125
        $this->assertSame('DraftKings', $by['Boston Celtics moneyline']['book']);
        foreach ($legs as $l) {
            $this->assertGreaterThan(0, $l['ev_per_dollar']);
            $this->assertGreaterThanOrEqual(GameLinesService::MIN_EDGE - 0.0001, $l['model_prob'] - $l['market_prob']);
            $this->assertLessThan(0.85, $l['model_prob']); // blended, not the raw model
        }
    }

    public function testNoKeyAndNicknameMatching(): void
    {
        $this->assertSame('SKIP', (new GameLinesService(Database::connect(), ''))->fetch(['NBA'])['status']);
        $ratings = ['montrealcanadiens' => ['pf' => 3, 'pa' => 3, 'name' => 'Montréal Canadiens'], 'laclippers' => ['pf' => 1, 'pa' => 1, 'name' => 'LA Clippers']];
        $this->assertNotNull(GameLinesService::findTeam($ratings, 'Montréal Canadiens'));
        $this->assertNotNull(GameLinesService::findTeam($ratings, 'Los Angeles Clippers'));
        $this->assertNull(GameLinesService::findTeam($ratings, 'Boston Bruins'));
    }
    public function testRefreshReplacesWithdrawnMarketsOnlyForRefreshedEvent(): void
    {
        $db = Database::connect();
        $svc = $this->service();
        $a = $this->nbaEvent('g1', 'Boston Celtics', 'Los Angeles Clippers', 7200);
        $b = $this->nbaEvent('g2', 'Boston Celtics', 'Los Angeles Clippers', 10800);
        $svc->store('NBA', [$a, $b], []);
        $this->assertSame(12, $db->table(GameLinesService::T_LINES)->countAllResults());

        $a['bookmakers'] = [$a['bookmakers'][0]];
        $a['bookmakers'][0]['markets'] = [$a['bookmakers'][0]['markets'][0]];
        $svc->store('NBA', [$a], []);
        $rows = $db->table(GameLinesService::T_LINES)->where('event_id', 'g1')->get()->getResultArray();
        $this->assertCount(1, $rows);
        $this->assertSame('draftkings', $rows[0]['bookmaker']);
        $this->assertSame('h2h', $rows[0]['market']);
        $this->assertSame(6, $db->table(GameLinesService::T_LINES)->where('event_id', 'g2')->countAllResults());

        $a['bookmakers'] = [];
        $svc->store('NBA', [$a], []);
        $this->assertSame(0, $db->table(GameLinesService::T_LINES)->where('event_id', 'g1')->countAllResults());
        $this->assertSame(6, $db->table(GameLinesService::T_LINES)->where('event_id', 'g2')->countAllResults());
    }

    public function testMalformedSnapshotPreservesExistingLines(): void
    {
        $db = Database::connect();
        $svc = $this->service();
        $a = $this->nbaEvent('g1', 'Boston Celtics', 'Los Angeles Clippers', 7200);
        $svc->store('NBA', [$a], []);
        unset($a['bookmakers']);

        try {
            $svc->store('NBA', [$a], []);
            $this->fail('Missing snapshot must be rejected');
        } catch (\RuntimeException $error) {
            $this->assertSame('Invalid bookmaker snapshot', $error->getMessage());
        }
        $this->assertSame(6, $db->table(GameLinesService::T_LINES)->where('event_id', 'g1')->countAllResults());
    }

    public function testPerBookCandidatesRetainBookIdentity(): void
    {
        $svc = $this->service();
        $svc->fetch(['NBA']);
        $legs = array_values(array_filter(
            $svc->legs($svc->upcomingGames(), true),
            static fn ($leg) => $leg['selection'] === 'Boston Celtics moneyline'
        ));
        $this->assertEqualsCanonicalizing(['draftkings', 'fanduel'], array_column($legs, 'book_key'));
    }

}
