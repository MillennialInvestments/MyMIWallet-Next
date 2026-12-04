<?php

declare(strict_types=1);

namespace Tests\Unit\Sports;

use App\Database\Migrations\CreateSportsBetTrackerAndUserSettingsTables;
use App\Database\Migrations\CreateSportsMlbNhlAndSgpTables;
use App\Database\Migrations\CreateSportsPropAnalyticsTables;
use App\Modules\Sports\Libraries\LeagueStatsImporter;
use App\Modules\Sports\Libraries\SportsPropsService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

require_once APPPATH . 'Database/Migrations/2026-11-27-000100_CreateSportsPropAnalyticsTables.php';
require_once APPPATH . 'Database/Migrations/2026-11-27-000400_CreateSportsBetTrackerAndUserSettingsTables.php';
require_once APPPATH . 'Database/Migrations/2026-11-27-000600_CreateSportsMlbNhlAndSgpTables.php';

/** NHL and MLB imports from faked league API responses (no network). */
final class LeagueStatsImporterTest extends CIUnitTestCase
{
    private string $prefix = '';

    protected function setUp(): void
    {
        parent::setUp();
        $db = Database::connect();
        $this->prefix = $db->getPrefix();
        $db->setPrefix('');
        $db->resetDataCache();
        (new CreateSportsPropAnalyticsTables(Database::forge()))->up();
        (new CreateSportsBetTrackerAndUserSettingsTables(Database::forge()))->up();
        (new CreateSportsMlbNhlAndSgpTables(Database::forge()))->up();
        $db->resetDataCache();
    }

    protected function tearDown(): void
    {
        try {
            (new CreateSportsMlbNhlAndSgpTables(Database::forge()))->down();
            (new CreateSportsBetTrackerAndUserSettingsTables(Database::forge()))->down();
            (new CreateSportsPropAnalyticsTables(Database::forge()))->down();
        } finally {
            Database::connect()->setPrefix($this->prefix);
            Database::connect()->resetDataCache();
            parent::tearDown();
        }
    }

    private static function teams(int $n): array
    {
        $out = [];
        for ($i = 1; $i <= $n; $i++) {
            $out[] = sprintf('T%02d', $i);
        }

        return $out;
    }

    private function nhlFetch(): callable
    {
        $teams = self::teams(24);

        return static function (string $url) use ($teams): array {
            if (str_contains($url, '/standings/now')) {
                return ['standings' => array_map(static fn ($t, $i) => ['teamAbbrev' => ['default' => $t], 'teamName' => ['default' => 'Team ' . $t],
                    'gamesPlayed' => 20, 'goalAgainst' => 40 + $i], $teams, array_keys($teams))];
            }
            if (preg_match('#/club-stats/(T\d+)/now#', $url, $m)) {
                $n = (int) substr($m[1], 1);

                return [
                    'skaters' => [['playerId' => 1000 + $n, 'firstName' => ['default' => 'Sk'], 'lastName' => ['default' => $m[1]], 'positionCode' => 'C', 'gamesPlayed' => 20, 'points' => 20]],
                    'goalies' => [['playerId' => 5000 + $n, 'firstName' => ['default' => 'Go'], 'lastName' => ['default' => $m[1]], 'gamesPlayed' => 15, 'shotsAgainst' => 500 + $n]],
                ];
            }
            if (str_contains($url, 'team/summary')) {
                return ['data' => [['teamFullName' => 'Team T01', 'penaltyKillPct' => 0.85, 'powerPlayPct' => 0.25]]];
            }
            if (preg_match('#/player/(\d+)/game-log/now#', $url, $m)) {
                $goalie = (int) $m[1] >= 5000;

                return ['gameLog' => [
                    $goalie
                        ? ['gameDate' => '2026-11-20', 'opponentAbbrev' => 'T02', 'homeRoadFlag' => 'R', 'gameTypeId' => 2, 'shotsAgainst' => 30, 'goalsAgainst' => 2, 'decision' => 'W']
                        : ['gameDate' => '2026-11-20', 'opponentAbbrev' => 'T02', 'homeRoadFlag' => 'H', 'gameTypeId' => 2, 'shots' => 4, 'goals' => 1, 'assists' => 1, 'points' => 2, 'powerPlayPoints' => 1, 'toi' => '18:30'],
                    ['gameDate' => '2026-10-01', 'opponentAbbrev' => 'T03', 'homeRoadFlag' => 'H', 'gameTypeId' => 1, 'shots' => 9],
                ]];
            }

            throw new \RuntimeException('unexpected url ' . $url);
        };
    }

    public function testNhlImportReplacesSampleWithRealPlayers(): void
    {
        $svc = new SportsPropsService(Database::connect());
        $svc->ensureNhlSampleData();
        $this->assertFalse($svc->hasRealLeagueData('NHL'));

        $r = (new LeagueStatsImporter(Database::connect(), $this->nhlFetch(), 0))->importNhl(2026);
        $this->assertSame('PASS', $r['status']);
        $this->assertSame(48, $r['players']);   // one skater + one goalie per team
        $this->assertSame(48, $r['logs']);      // preseason game skipped
        $this->assertGreaterThan(0, $r['removed_sample']);
        $this->assertTrue($svc->hasRealLeagueData('NHL'));
        $this->assertSame(0, Database::connect()->table('bf_sports_players')->where('sport', 'NHL')->where('provider', 'sample')->countAllResults());

        $svc->ensureNhlSampleData(); // must not seed demo rows back in
        $this->assertSame(0, Database::connect()->table('bf_sports_players')->where('sport', 'NHL')->where('provider', 'sample')->countAllResults());
        $this->assertSame(2026, $svc->leagueSeason('NHL', 2000));

        $skater = Database::connect()->table('bf_sports_nhl_skater_logs')->get()->getRowArray();
        $this->assertEqualsWithDelta(18.5, (float) $skater['toi_minutes'], 0.01);
        $goalie = Database::connect()->table('bf_sports_nhl_goalie_logs')->get()->getRowArray();
        $this->assertSame('A', $goalie['home_away']);
        $this->assertEqualsWithDelta(0.933, (float) $goalie['save_pct'], 0.001);

        $def = $svc->nhlTeamsDefense(2026);
        $this->assertCount(24, $def);
        $this->assertSame(1, (int) $def['T01']['ga_def_rank']); // fewest goals against
        $this->assertEqualsWithDelta(85.0, (float) $def['T01']['pk_pct'], 0.01);

        $this->assertSame(['is_demo' => false, 'attribution' => LeagueStatsImporter::NHL_ATTRIBUTION], $svc->leagueSource('NHL'));
    }

    public function testFailedImportKeepsOldData(): void
    {
        $svc = new SportsPropsService(Database::connect());
        $svc->ensureNhlSampleData();
        $before = Database::connect()->table('bf_sports_players')->where('sport', 'NHL')->countAllResults();
        $broken = static fn (string $url): array => str_contains($url, 'standings') ? ['standings' => []] : [];
        try {
            (new LeagueStatsImporter(Database::connect(), $broken, 0))->importNhl(2026);
            $this->fail('expected the import to refuse');
        } catch (\RuntimeException) {
            $this->assertSame($before, Database::connect()->table('bf_sports_players')->where('sport', 'NHL')->countAllResults());
        }
    }

    public function testMlbImport(): void
    {
        $ids = range(101, 130);
        $fetch = static function (string $url) use ($ids): array {
            if (str_contains($url, '/api/v1/teams?')) {
                return ['teams' => array_map(static fn ($id) => ['id' => $id, 'abbreviation' => 'M' . $id], $ids)];
            }
            if (str_contains($url, '/teams/stats')) {
                return ['stats' => [['splits' => array_map(static fn ($id) => ['team' => ['id' => $id], 'stat' => ['plateAppearances' => 6000, 'strikeOuts' => 1000 + $id]], $ids)]]];
            }
            if (str_contains($url, '/api/v1/stats?')) {
                $pitch = str_contains($url, 'group=pitching');

                return ['stats' => [['splits' => array_map(static fn ($id) => ['player' => ['id' => ($pitch ? 9000 : 8000) + $id, 'fullName' => ($pitch ? 'Pitcher ' : 'Hitter ') . $id],
                    'team' => ['id' => $id], 'position' => ['abbreviation' => $pitch ? 'P' : 'CF'], 'stat' => ['gamesStarted' => $pitch ? 25 : 0]], array_slice($ids, 0, 6))]]];
            }
            if (str_contains($url, '/people/')) {
                $pitch = str_contains($url, 'group=pitching');

                $game = [
                    'date' => '2026-09-20', 'isHome' => true, 'opponent' => ['id' => 101],
                    'stat' => $pitch ? ['inningsPitched' => '6.1', 'strikeOuts' => 8, 'baseOnBalls' => 1, 'hits' => 4, 'earnedRuns' => 2, 'numberOfPitches' => 98]
                                     : ['atBats' => 4, 'hits' => 2, 'doubles' => 1, 'homeRuns' => 1, 'totalBases' => 6, 'rbi' => 2, 'runs' => 1, 'strikeOuts' => 1],
                ];

                // Doubleheader: a second game on the same date must not break the unique key.
                return ['stats' => [['splits' => [$game, ['stat' => ['inningsPitched' => '2.0', 'atBats' => 3]] + $game]]]];
            }

            throw new \RuntimeException('unexpected url ' . $url);
        };

        $r = (new LeagueStatsImporter(Database::connect(), $fetch, 0))->importMlb(2026);
        $this->assertSame('PASS', $r['status']);
        $this->assertSame(12, $r['players']);
        $p = Database::connect()->table('bf_sports_mlb_pitcher_logs')->get()->getRowArray();
        $this->assertEqualsWithDelta(6.1, (float) $p['ip'], 0.001); // baseball notation, as MlbSplitsCalculator reads it
        $this->assertSame(1, Database::connect()->table('bf_sports_mlb_pitcher_logs')->where('player_id', $p['player_id'])->countAllResults()); // doubleheader: one row per date
        $this->assertSame(1, (int) $p['opp_k_rate_rank']); // M101 strikes out least
        $b = Database::connect()->table('bf_sports_mlb_batter_logs')->get()->getRowArray();
        $this->assertSame('U', $b['opp_pitcher_hand']);
        $this->assertSame(6, (int) $b['total_bases']);
    }

    public function testHelpers(): void
    {
        $this->assertSame(2026, LeagueStatsImporter::nhlSeason(new \DateTimeImmutable('2026-12-04')));
        $this->assertSame(2025, LeagueStatsImporter::nhlSeason(new \DateTimeImmutable('2026-05-01')));
        $this->assertSame(2026, LeagueStatsImporter::mlbSeason(new \DateTimeImmutable('2026-12-04')));
        $this->assertSame(2025, LeagueStatsImporter::mlbSeason(new \DateTimeImmutable('2026-02-01')));
        $this->assertSame(6.1, LeagueStatsImporter::innings('6.1'));
        $this->assertSame(6.0, LeagueStatsImporter::innings('6'));
        $this->assertEqualsWithDelta(6.6667, LeagueStatsImporter::trueInnings(6.2), 0.001);
        $this->assertSame(['a' => 1, 'b' => 1, 'c' => 3], LeagueStatsImporter::rank(['c' => 5.0, 'a' => 1.0, 'b' => 1.0], true));
    }
}
