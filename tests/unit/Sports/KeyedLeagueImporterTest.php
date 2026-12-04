<?php

declare(strict_types=1);

namespace Tests\Unit\Sports;

use App\Database\Migrations\CreateSportsBetTrackerAndUserSettingsTables;
use App\Database\Migrations\CreateSportsFeedRunsTable;
use App\Database\Migrations\CreateSportsPropAnalyticsTables;
use App\Database\Migrations\CreateSportsSoccerCollegeAndQuantTables;
use App\Modules\Sports\Libraries\KeyedLeagueImporter;
use App\Modules\Sports\Libraries\SportsPropsService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

require_once APPPATH . 'Database/Migrations/2026-11-27-000100_CreateSportsPropAnalyticsTables.php';
require_once APPPATH . 'Database/Migrations/2026-11-27-000400_CreateSportsBetTrackerAndUserSettingsTables.php';
require_once APPPATH . 'Database/Migrations/2026-11-27-000700_CreateSportsSoccerCollegeAndQuantTables.php';
require_once APPPATH . 'Database/Migrations/2026-12-04-000300_CreateSportsFeedRunsTable.php';

/** NBA, soccer and college football imports from faked keyed APIs (no network). */
final class KeyedLeagueImporterTest extends CIUnitTestCase
{
    private string $prefix = '';

    /** @var list<array{0:string,1:array<string,string>}> */
    private array $calls = [];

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
        $this->calls = [];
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

    private function importer(callable $routes, array $keys = ['nba' => 'k1', 'soccer' => 'k2', 'college' => 'k3']): KeyedLeagueImporter
    {
        return new KeyedLeagueImporter(Database::connect(), function (string $url, array $headers) use ($routes): array {
            $this->calls[] = [$url, $headers];

            return $routes($url);
        }, $keys, 0);
    }

    public function testNbaImportReplacesSampleAndRanksDefense(): void
    {
        $svc = new SportsPropsService(Database::connect());
        $svc->ensureNbaSampleData();
        $this->assertTrue($svc->leagueSource('NBA')['is_demo']);

        $teams = range(1, 30);
        $routes = static function (string $url) use ($teams): array {
            if (str_ends_with($url, '/teams')) {
                return ['data' => array_map(static fn ($i) => ['id' => $i, 'abbreviation' => sprintf('N%02d', $i)], $teams)];
            }
            if (str_contains($url, '/stats?')) {
                $page2 = str_contains($url, 'cursor=2');
                $rows = [];
                // 15 games: team 2k-1 hosts team 2k on three dates; one starter each side.
                foreach (range(1, 15) as $g) {
                    foreach (['2026-11-0' . ($page2 ? 7 : 1), '2026-11-0' . ($page2 ? 8 : 2), '2026-11-0' . ($page2 ? 9 : 3)] as $d => $date) {
                        $game = ['id' => $g * 100 + $d + ($page2 ? 50 : 0), 'date' => $date, 'home_team_id' => 2 * $g - 1, 'visitor_team_id' => 2 * $g, 'postseason' => false];
                        foreach ([2 * $g - 1, 2 * $g] as $tid) {
                            $rows[] = ['player' => ['id' => 700 + $tid, 'first_name' => 'P', 'last_name' => (string) $tid, 'position' => $tid % 2 ? 'G' : 'F-C'],
                                'team' => ['id' => $tid], 'game' => $game, 'min' => '30:30', 'pts' => 10 + $tid, 'reb' => 5, 'ast' => 4, 'fg3m' => 2, 'stl' => 1, 'blk' => 0, 'turnover' => 2];
                        }
                        // A bench player who did not play.
                        $rows[] = ['player' => ['id' => 900 + $g, 'first_name' => 'B', 'last_name' => 'Bench'], 'team' => ['id' => 2 * $g], 'game' => $game, 'min' => '00'];
                    }
                }

                return ['data' => $rows, 'meta' => ['next_cursor' => $page2 ? null : 2]];
            }
            throw new \RuntimeException('unexpected ' . $url);
        };

        $r = $this->importer($routes)->importNba(2026);
        $this->assertSame('PASS', $r['status']);
        $this->assertSame(30, $r['players']);
        $this->assertSame(180, $r['logs']);
        $this->assertSame(30, $r['teams']);
        $this->assertGreaterThan(0, $r['removed_sample']);
        $this->assertSame('k1', $this->calls[0][1]['Authorization']);

        $this->assertSame(['is_demo' => false, 'attribution' => KeyedLeagueImporter::NBA_ATTRIBUTION], $svc->leagueSource('NBA'));
        $this->assertSame(2026, $svc->leagueSeason('NBA', 2025));
        $log = Database::connect()->table(SportsPropsService::T_NBA_LOGS)->get()->getRowArray();
        $this->assertEqualsWithDelta(30.5, (float) $log['minutes'], 0.01);
        // Team N02 allows the fewest points (its opponent N01 scores 11).
        $def = Database::connect()->table(SportsPropsService::T_NBA_DEFENSE)->where('season', 2026)->where('team', 'N02')->get()->getRowArray();
        $this->assertSame(1, (int) $def['pts_def_rank']);
        // Real G / F-C positions match the PG and C filters.
        $this->assertCount(15, $svc->listNbaPlayers(2026, 'PG'));
        $this->assertCount(15, $svc->listNbaPlayers(2026, 'C'));
    }

    public function testNbaFreePlanGivesClearReasonAndKeepsData(): void
    {
        $svc = new SportsPropsService(Database::connect());
        $svc->ensureNbaSampleData();
        $before = Database::connect()->table(SportsPropsService::T_PLAYERS)->where('sport', 'NBA')->countAllResults();
        $routes = static function (string $url): array {
            if (str_ends_with($url, '/teams')) {
                return ['data' => array_map(static fn ($i) => ['id' => $i, 'abbreviation' => 'T' . $i], range(1, 30))];
            }
            throw new \RuntimeException('HTTP 401 from api.balldontlie.io');
        };
        try {
            $this->importer($routes)->importNba(2026);
            $this->fail('expected a refusal');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('paid plan', $e->getMessage());
        }
        $this->assertSame($before, Database::connect()->table(SportsPropsService::T_PLAYERS)->where('sport', 'NBA')->countAllResults());
    }

    public function testSoccerImportUsesRealGoalsAndUpcomingFixtures(): void
    {
        $svc = new SportsPropsService(Database::connect());
        $svc->ensureSoccerSampleData();
        $teams = array_map(static fn ($i) => ['tla' => sprintf('S%02d', $i), 'shortName' => 'Club ' . $i], range(1, 20));
        $routes = static function (string $url) use ($teams): array {
            if (str_ends_with($url, '/matches')) {
                $m = [];
                for ($i = 0; $i < 20; $i += 2) {
                    $m[] = ['homeTeam' => $teams[$i], 'awayTeam' => $teams[$i + 1], 'status' => 'FINISHED', 'score' => ['fullTime' => ['home' => 3, 'away' => 0]]];
                    $m[] = ['homeTeam' => $teams[$i + 1], 'awayTeam' => $teams[$i], 'status' => 'FINISHED', 'score' => ['fullTime' => ['home' => 1, 'away' => 1]]];
                }
                $m[] = ['homeTeam' => $teams[0], 'awayTeam' => $teams[2], 'utcDate' => gmdate('Y-m-d\TH:i:s\Z', time() + 86400), 'status' => 'TIMED'];
                // Too far ahead, and postponed: both left out.
                $m[] = ['homeTeam' => $teams[1], 'awayTeam' => $teams[3], 'utcDate' => gmdate('Y-m-d\TH:i:s\Z', time() + 40 * 86400), 'status' => 'SCHEDULED'];
                $m[] = ['homeTeam' => $teams[4], 'awayTeam' => $teams[5], 'utcDate' => gmdate('Y-m-d\TH:i:s\Z', time() + 86400), 'status' => 'POSTPONED'];

                return ['matches' => $m];
            }
            throw new \RuntimeException('unexpected ' . $url);
        };

        $r = $this->importer($routes)->importSoccer();
        $this->assertSame('PASS', $r['status']);
        $this->assertSame(['teams' => 20, 'fixtures' => 1], $r['epl']);
        $this->assertSame('k2', $this->calls[0][1]['X-Auth-Token']);
        $this->assertCount(2, $this->calls); // one call per competition

        $s01 = Database::connect()->table(SportsPropsService::T_SOCCER_STATS)->where('league', 'EPL')->where('team', 'S01')->get()->getRowArray();
        $this->assertEqualsWithDelta(2.0, (float) $s01['goals_for_pg'], 0.001);   // (3 + 1) / 2
        $this->assertEqualsWithDelta(50.0, (float) $s01['clean_sheet_pct'], 0.01);
        $this->assertEqualsWithDelta(50.0, (float) $s01['over_25_pct'], 0.01);
        $this->assertSame(0, Database::connect()->table(SportsPropsService::T_SOCCER_STATS)->where('team', 'ARS')->countAllResults()); // demo rows gone
        $this->assertFalse($svc->leagueSource('SOCCER_EPL')['is_demo']);
        $this->assertCount(1, $svc->listSoccerFixtures('EPL'));
    }

    public function testCollegeFootballImportKeepsBasketballDemo(): void
    {
        $svc = new SportsPropsService(Database::connect());
        $svc->ensureCollegeSampleData();
        $schools = array_map(static fn ($i) => 'School ' . $i, range(1, 60));
        $routes = static function (string $url) use ($schools): array {
            if (str_contains($url, 'teams/fbs')) {
                return array_map(static fn ($s, $i) => ['school' => $s, 'abbreviation' => 'C' . $i, 'mascot' => 'Owls', 'conference' => 'SEC'], $schools, array_keys($schools));
            }
            if (str_contains($url, 'rankings')) {
                return [
                    ['week' => 3, 'polls' => [['poll' => 'AP Top 25', 'ranks' => [['rank' => 1, 'school' => 'School 5']]]]],
                    ['week' => 14, 'polls' => [['poll' => 'Coaches Poll', 'ranks' => []], ['poll' => 'AP Top 25', 'ranks' => [['rank' => 1, 'school' => 'School 2']]]]],
                ];
            }
            if (str_contains($url, 'ratings/sp')) {
                $rows = array_map(static fn ($s, $i) => ['team' => $s, 'conference' => 'SEC', 'rating' => 30 - $i, 'offense' => ['rating' => 35.5], 'defense' => ['rating' => 18.25]], $schools, array_keys($schools));
                $rows[] = ['team' => 'nationalAverages', 'rating' => 0];

                return $rows;
            }
            throw new \RuntimeException('unexpected ' . $url);
        };

        $r = $this->importer($routes)->importCollegeFootball(2026);
        $this->assertSame('PASS', $r['status']);
        $this->assertSame(60, $r['teams']);
        $this->assertSame(1, $r['ap_ranked']);
        $this->assertSame('Bearer k3', $this->calls[0][1]['Authorization']);
        $top = $svc->listCollegeTeams('NCAAF')[0];
        $this->assertSame('School 1 Owls', $top['team_name']);
        $two = Database::connect()->table(SportsPropsService::T_COLLEGE_TEAMS)->where('team', 'C1')->get()->getRowArray();
        $this->assertSame(1, (int) $two['ap_rank']); // latest week, not week 3
        $this->assertNotEmpty($svc->listCollegeTeams('NCAAB'));
        $this->assertFalse($svc->leagueSource('NCAAF')['is_demo']);
        $this->assertTrue($svc->leagueSource('NCAAB')['is_demo']);
    }

    public function testCollegeBasketballImportKeepsFootballAndUsesLatestApPoll(): void
    {
        $svc = new SportsPropsService(Database::connect());
        $svc->ensureCollegeSampleData();
        $footballBefore = count($svc->listCollegeTeams('NCAAF'));
        $schools = array_map(static fn ($i) => 'Hoops ' . $i, range(1, 120));
        $routes = static function (string $url) use ($schools): array {
            if (str_contains($url, 'collegebasketballdata.com/teams?season=2026')) {
                return array_map(static fn ($s, $i) => ['id' => $i, 'school' => $s, 'abbreviation' => 'B' . $i, 'mascot' => 'Hawks'], $schools, array_keys($schools));
            }
            if (str_contains($url, 'collegebasketballdata.com/rankings?season=2026')) {
                return [
                    ['week' => 2, 'pollType' => 'AP Top 25', 'team' => 'Hoops 9', 'ranking' => 1],
                    ['week' => 5, 'pollType' => 'AP Top 25', 'team' => 'Hoops 3', 'ranking' => 1],
                    ['week' => 5, 'pollType' => 'Coaches Poll', 'team' => 'Hoops 7', 'ranking' => 1],
                ];
            }
            if (str_contains($url, 'collegebasketballdata.com/stats/team/season')) {
                return [['team' => 'Hoops 1', 'pace' => 72.34]];
            }
            if (str_contains($url, 'collegebasketballdata.com/ratings/adjusted?season=2026')) {
                return array_map(static fn ($s, $i) => ['team' => $s, 'conference' => 'Big East', 'offensiveRating' => 115.25, 'defensiveRating' => 95.5, 'netRating' => 25 - $i / 10], $schools, array_keys($schools));
            }
            throw new \RuntimeException('unexpected ' . $url);
        };

        $r = $this->importer($routes)->importCollegeBasketball(2026);
        $this->assertSame('PASS', $r['status']);
        $this->assertSame(120, $r['teams']);
        $this->assertSame(1, $r['ap_ranked']);
        $this->assertSame('Bearer k3', $this->calls[0][1]['Authorization']);
        $top = $svc->listCollegeTeams('NCAAB')[0];
        $this->assertSame('Hoops 1 Hawks', $top['team_name']);
        $this->assertEqualsWithDelta(72.3, (float) $top['tempo_pace'], 0.01);
        $three = Database::connect()->table(SportsPropsService::T_COLLEGE_TEAMS)->where('team', 'B2')->get()->getRowArray();
        $this->assertSame(1, (int) $three['ap_rank']); // latest AP week, not the coaches poll
        $this->assertSame(0, Database::connect()->table(SportsPropsService::T_COLLEGE_TEAMS)->where('team', 'UCONN')->countAllResults()); // demo rows gone
        $this->assertCount($footballBefore, $svc->listCollegeTeams('NCAAF'));
        $this->assertFalse($svc->leagueSource('NCAAB')['is_demo']);
        $this->assertTrue($svc->leagueSource('NCAAF')['is_demo']);
    }

    public function testCollegeBasketballSeasonIsTheEndingYear(): void
    {
        $this->assertSame(2026, KeyedLeagueImporter::cbbSeason(gmmktime(0, 0, 0, 12, 4, 2025)));
        $this->assertSame(2026, KeyedLeagueImporter::cbbSeason(gmmktime(0, 0, 0, 3, 20, 2026)));
    }

    /** Import before anyone opened the college page: basketball still gets its demo rows. */
    public function testCollegeImportOnFreshDatabaseLeavesBasketballDemo(): void
    {
        $schools = array_map(static fn ($i) => 'School ' . $i, range(1, 60));
        $routes = static function (string $url) use ($schools): array {
            if (str_contains($url, 'teams/fbs')) {
                return array_map(static fn ($s, $i) => ['school' => $s, 'abbreviation' => 'C' . $i], $schools, array_keys($schools));
            }
            if (str_contains($url, 'ratings/sp')) {
                return array_map(static fn ($s) => ['team' => $s, 'rating' => 1.0], $schools);
            }

            return [];
        };
        $this->importer($routes)->importCollegeFootball(2026);

        $svc = new SportsPropsService(Database::connect());
        $this->assertNotEmpty($svc->listCollegeTeams('NCAAB'));
        $this->assertCount(60, $svc->listCollegeTeams('NCAAF')); // no demo football mixed in
    }

    public function testMissingKeyRefusesWithoutCalling(): void
    {
        $imp = $this->importer(static fn () => [], ['nba' => '', 'soccer' => '', 'college' => '']);
        $this->assertFalse($imp->hasKey('soccer'));
        $this->expectExceptionMessage('FOOTBALL_DATA_API_KEY is not set');
        $imp->importSoccer();
    }

    public function testHelpers(): void
    {
        $this->assertSame(2026, KeyedLeagueImporter::nbaSeason(new \DateTimeImmutable('2026-12-04')));
        $this->assertSame(2025, KeyedLeagueImporter::nbaSeason(new \DateTimeImmutable('2026-04-04')));
        $this->assertSame(2026, KeyedLeagueImporter::cfbSeason(new \DateTimeImmutable('2026-12-04')));
        $this->assertSame(2025, KeyedLeagueImporter::cfbSeason(new \DateTimeImmutable('2026-01-10')));
        $this->assertSame(32.3, KeyedLeagueImporter::minutes('32:15'));
        $this->assertSame(0.0, KeyedLeagueImporter::minutes('00'));
    }
}
