<?php

declare(strict_types=1);

namespace Tests\Unit\Sports;

use App\Database\Migrations\CreateSportsBetTrackerAndUserSettingsTables;
use App\Database\Migrations\CreateSportsFeedRunsTable;
use App\Database\Migrations\CreateSportsPropAnalyticsTables;
use App\Database\Migrations\CreateSportsSoccerCollegeAndQuantTables;
use App\Modules\Sports\Libraries\ApiSportsLeagueImporter;
use App\Modules\Sports\Libraries\SportsPropsService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

require_once APPPATH . 'Database/Migrations/2026-11-27-000100_CreateSportsPropAnalyticsTables.php';
require_once APPPATH . 'Database/Migrations/2026-11-27-000400_CreateSportsBetTrackerAndUserSettingsTables.php';
require_once APPPATH . 'Database/Migrations/2026-11-27-000700_CreateSportsSoccerCollegeAndQuantTables.php';
require_once APPPATH . 'Database/Migrations/2026-12-04-000300_CreateSportsFeedRunsTable.php';

/** NBA, soccer and college football from faked API-Sports responses (no network). */
final class ApiSportsLeagueImporterTest extends CIUnitTestCase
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
        (new CreateSportsPropAnalyticsTables(Database::forge()))->up();
        (new CreateSportsBetTrackerAndUserSettingsTables(Database::forge()))->up();
        (new CreateSportsSoccerCollegeAndQuantTables(Database::forge()))->up();
        (new CreateSportsFeedRunsTable(Database::forge()))->up();
        $db->resetDataCache();
        $this->urls = [];
    }

    protected function tearDown(): void
    {
        try {
            (new CreateSportsFeedRunsTable(Database::forge()))->down();
            (new CreateSportsSoccerCollegeAndQuantTables(Database::forge()))->down();
            (new CreateSportsBetTrackerAndUserSettingsTables(Database::forge()))->down();
            (new CreateSportsPropAnalyticsTables(Database::forge()))->down();
        } finally {
            Database::connect()->setPrefix($this->prefix);
            Database::connect()->resetDataCache();
            parent::tearDown();
        }
    }

    private function importer(callable $routes, string $key = 'ask'): ApiSportsLeagueImporter
    {
        return new ApiSportsLeagueImporter(Database::connect(), function (string $url, array $headers) use ($routes): array {
            $this->urls[] = $url;
            $this->assertSame('ask', $headers['x-apisports-key']);

            return ['errors' => [], 'response' => $routes($url)];
        }, $key, 0);
    }

    public function testNbaUsesOneCallPerTeamAndReplacesDemo(): void
    {
        $svc = new SportsPropsService(Database::connect());
        $svc->ensureNbaSampleData();
        // Rows from an earlier balldontlie import are replaced, not kept alongside.
        Database::connect()->table(SportsPropsService::T_PLAYERS)->insert(['provider' => 'balldontlie', 'external_id' => '77', 'full_name' => 'Old Source', 'team' => 'OLD', 'position' => 'G', 'sport' => 'NBA']);
        $recent = gmdate('Y-m-d\T00:00:00.000\Z', time() - 3 * 86400);
        $routes = static function (string $url) use ($recent): array {
            if (str_contains($url, '/games?')) {
                $g = [];
                foreach (range(1, 15) as $i) {
                    foreach ([1, 2, 3] as $n) {
                        $g[] = ['id' => $i * 10 + $n, 'stage' => 2, 'status' => ['short' => 3], 'date' => ['start' => gmdate('Y-m-d\T20:00:00.000\Z', time() - $n * 2 * 86400)],
                            'teams' => ['home' => ['id' => 2 * $i - 1, 'code' => 'H' . $i], 'visitors' => ['id' => 2 * $i, 'code' => 'V' . $i]]];
                    }
                }
                // Old and unfinished games are ignored.
                $g[] = ['id' => 999, 'stage' => 2, 'status' => ['short' => 1], 'date' => ['start' => $recent], 'teams' => ['home' => ['id' => 1, 'code' => 'H1'], 'visitors' => ['id' => 2, 'code' => 'V1']]];

                return $g;
            }
            if (preg_match('/players\/statistics\?team=(\d+)/', $url, $m)) {
                $t = (int) $m[1];
                $i = intdiv($t + 1, 2);

                return array_map(static fn ($n) => ['player' => ['id' => 500 + $t, 'firstname' => 'P', 'lastname' => (string) $t], 'pos' => $t % 2 ? 'PG' : 'C',
                    'game' => ['id' => $i * 10 + $n], 'min' => '31', 'points' => 20, 'totReb' => 6, 'assists' => 5, 'tpm' => 2, 'steals' => 1, 'blocks' => 1, 'turnovers' => 2],
                    [1, 2, 3]) + [3 => ['player' => ['id' => 500 + $t], 'game' => ['id' => 999], 'min' => '30', 'points' => 50]];
            }
            throw new \RuntimeException('unexpected ' . $url);
        };

        $r = $this->importer($routes)->importNba(2026);
        $this->assertSame('PASS', $r['status']);
        $this->assertSame(30, $r['players']);
        $this->assertSame(90, $r['logs']);
        $this->assertCount(31, $this->urls); // schedule + one per team: inside the 100/day free limit
        $this->assertSame(['is_demo' => false, 'attribution' => ApiSportsLeagueImporter::ATTRIBUTION], $svc->leagueSource('NBA'));
        $this->assertSame(0, Database::connect()->table(SportsPropsService::T_PLAYERS)->where('sport', 'NBA')->where('provider', 'sample')->countAllResults());
        $this->assertCount(15, $svc->listNbaPlayers(2026, 'PG'));
        $this->assertSame(0, Database::connect()->table(SportsPropsService::T_PLAYERS)->where('provider', 'balldontlie')->countAllResults());
    }

    public function testPlanErrorIsReportedAndOldDataKept(): void
    {
        $svc = new SportsPropsService(Database::connect());
        $svc->ensureNbaSampleData();
        $imp = new ApiSportsLeagueImporter(Database::connect(), static fn () => ['errors' => ['plan' => 'Free plans do not have access to this season, try from 2022 to 2024.'], 'response' => []], 'ask', 0);
        try {
            $imp->importNba(2026);
            $this->fail('expected the plan error');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Free plans do not have access to this season', $e->getMessage());
        }
        $this->assertTrue($svc->leagueSource('NBA')['is_demo']);
    }

    public function testSoccerOneCallPerLeagueGivesFormAndFixtures(): void
    {
        $clubs = ['Arsenal', 'Manchester City', 'Manchester United', 'Liverpool', 'Chelsea', 'Aston Villa', 'Tottenham', 'Newcastle', 'Brighton', 'Fulham', 'Brentford', 'Everton'];
        $routes = static function (string $url) use ($clubs): array {
            $out = [];
            foreach ($clubs as $i => $c) {
                $opp = $clubs[($i + 1) % count($clubs)];
                $out[] = ['fixture' => ['status' => ['short' => 'FT'], 'timestamp' => time() - 86400], 'teams' => ['home' => ['id' => $i + 1, 'name' => $c], 'away' => ['id' => ($i + 1) % count($clubs) + 1, 'name' => $opp]], 'goals' => ['home' => 2, 'away' => 1]];
            }
            $out[] = ['fixture' => ['status' => ['short' => 'NS'], 'timestamp' => time() + 2 * 86400], 'teams' => ['home' => ['id' => 1, 'name' => 'Arsenal'], 'away' => ['id' => 2, 'name' => 'Manchester City']], 'goals' => ['home' => null, 'away' => null]];
            $out[] = ['fixture' => ['status' => ['short' => 'NS'], 'timestamp' => time() + 40 * 86400], 'teams' => ['home' => ['id' => 3, 'name' => 'Manchester United'], 'away' => ['id' => 4, 'name' => 'Liverpool']], 'goals' => []];

            return $out;
        };

        $r = $this->importer($routes)->importSoccer(2026);
        $this->assertSame('PASS', $r['status']);
        $this->assertSame(['teams' => 12, 'fixtures' => 1], $r['epl']);
        $this->assertCount(3, $this->urls);
        $this->assertStringContainsString('league=48&season=2026', $this->urls[2]);
        $this->assertSame(['teams' => 12, 'fixtures' => 1], $r['efl']);
        $codes = array_column((new SportsPropsService(Database::connect()))->listSoccerTeams('EPL'), 'team');
        $this->assertContains('MCI', $codes);
        $this->assertContains('MUN', $codes);
        $this->assertSame('ARS', (new SportsPropsService(Database::connect()))->listSoccerFixtures('EPL')[0]['home_team']);
    }

    public function testCollegeFootballRatingsFromScoringMargin(): void
    {
        $routes = static function (string $url): array {
            $g = [];
            for ($i = 1; $i <= 60; $i++) {
                for ($w = 0; $w < 4; $w++) {
                    $g[] = ['game' => ['status' => ['short' => 'FT']], 'teams' => ['home' => ['id' => $i, 'name' => 'State ' . $i], 'away' => ['id' => 1000 + $w, 'name' => 'Opp ' . $w]],
                        'scores' => ['home' => ['total' => 30 + $i % 10], 'away' => ['total' => 20]]];
                }
            }
            $g[] = ['game' => ['status' => ['short' => 'NS']], 'teams' => ['home' => ['id' => 1], 'away' => ['id' => 2]], 'scores' => ['home' => ['total' => null], 'away' => ['total' => null]]];

            return $g;
        };

        $r = $this->importer($routes)->importCollegeFootball(2026);
        $this->assertSame('PASS', $r['status']);
        $this->assertSame(64, $r['teams']); // 60 schools + 4 opponents with 4+ games
        $this->assertCount(1, $this->urls);
        $row = Database::connect()->table(SportsPropsService::T_COLLEGE_TEAMS)->where('team_name', 'State 9')->get()->getRowArray();
        $this->assertEqualsWithDelta(39.0, (float) $row['off_rating'], 0.01);
        $this->assertEqualsWithDelta(20.0, (float) $row['def_rating'], 0.01);
        $this->assertEqualsWithDelta(19.0, (float) $row['net_rating'], 0.01);
        $this->assertFalse((new SportsPropsService(Database::connect()))->leagueSource('NCAAF')['is_demo']);
    }

    public function testClubCodes(): void
    {
        $this->assertSame('ARS', ApiSportsLeagueImporter::clubCode('Arsenal'));
        $this->assertSame('MCI', ApiSportsLeagueImporter::clubCode('Manchester City'));
        $this->assertSame('MUN', ApiSportsLeagueImporter::clubCode('Manchester United'));
        $this->assertSame('BMÜ', ApiSportsLeagueImporter::clubCode('FC Bayern München'));
    }

    public function testMissingKey(): void
    {
        $imp = new ApiSportsLeagueImporter(Database::connect(), static fn () => [], '', 0);
        $this->assertFalse($imp->hasKey());
        $this->expectExceptionMessage('API_SPORTS_KEY is not set');
        $imp->importSoccer();
    }
}
