<?php

declare(strict_types=1);

namespace App\Modules\Sports\Libraries;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Real NHL and MLB player game logs from the leagues' own free public APIs
 * (no key): api-web.nhle.com / api.nhle.com and statsapi.mlb.com.
 *
 * Each import replaces that league's earlier rows from the same source,
 * then removes the league's sample players. If the source fails part way,
 * nothing is replaced (the old data stays).
 */
final class LeagueStatsImporter
{
    public const NHL_PROVIDER = 'nhlapi';
    public const MLB_PROVIDER = 'mlbstatsapi';
    public const NHL_ATTRIBUTION = 'Stats: NHL.com public API';
    public const MLB_ATTRIBUTION = 'Stats: MLB Stats API (statsapi.mlb.com)';

    public const NHL_SKATERS_PER_TEAM = 5;
    public const NHL_GOALIES_PER_TEAM = 1;
    public const MLB_PITCHERS = 60;
    public const MLB_HITTERS  = 90;

    /** @var callable(string):array */
    private $fetch;

    public function __construct(private readonly BaseConnection $db, ?callable $fetch = null, private readonly int $pauseMs = 100)
    {
        $this->fetch = $fetch ?? static function (string $url): array {
            $client = \Config\Services::curlrequest(['timeout' => 30, 'connect_timeout' => 10, 'http_errors' => false]);
            $res = $client->get($url, ['allow_redirects' => ['max' => 3], 'headers' => ['User-Agent' => 'MyMIWallet-SportsImport/1.0', 'Accept' => 'application/json']]);
            if ($res->getStatusCode() !== 200) {
                throw new RuntimeException('HTTP ' . $res->getStatusCode() . ' from ' . (string) parse_url($url, PHP_URL_HOST));
            }
            $data = json_decode((string) $res->getBody(), true);
            if (! is_array($data)) {
                throw new RuntimeException('Not JSON from ' . (string) parse_url($url, PHP_URL_HOST));
            }

            return $data;
        };
    }

    /** NHL season start year on a date: September onward is that year. */
    public static function nhlSeason(?\DateTimeInterface $now = null): int
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return (int) $now->format('n') >= 9 ? (int) $now->format('Y') : (int) $now->format('Y') - 1;
    }

    /** MLB season on a date: the current year from March, otherwise last year. */
    public static function mlbSeason(?\DateTimeInterface $now = null): int
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return (int) $now->format('n') >= 3 ? (int) $now->format('Y') : (int) $now->format('Y') - 1;
    }

    /** @return array{status:string, season:int, players:int, logs:int, teams:int, removed_sample:int} */
    public function importNhl(?int $season = null): array
    {
        $season ??= self::nhlSeason();
        $standings = (array) (($this->get('https://api-web.nhle.com/v1/standings/now'))['standings'] ?? []);
        $teams = [];
        $nameToAbbr = [];
        foreach ($standings as $s) {
            $abbr = strtoupper((string) ($s['teamAbbrev']['default'] ?? ''));
            if ($abbr === '') {
                continue;
            }
            $teams[$abbr] = ['gp' => (int) ($s['gamesPlayed'] ?? 0), 'ga' => (int) ($s['goalAgainst'] ?? 0)];
            foreach (['teamName', 'teamCommonName'] as $k) {
                if (! empty($s[$k]['default'])) {
                    $nameToAbbr[strtolower((string) $s[$k]['default'])] = $abbr;
                }
            }
        }
        if (count($teams) < 20) {
            throw new RuntimeException('NHL standings returned ' . count($teams) . ' teams; not importing');
        }

        $players = [];   // nhl id => [name, team, pos, goalie]
        $shotsAgainst = [];
        foreach (array_keys($teams) as $abbr) {
            $club = $this->get('https://api-web.nhle.com/v1/club-stats/' . rawurlencode($abbr) . '/now');
            $sk = array_values(array_filter((array) ($club['skaters'] ?? []), static fn ($p) => (int) ($p['gamesPlayed'] ?? 0) >= 5));
            usort($sk, static fn ($a, $b) => (int) ($b['points'] ?? 0) <=> (int) ($a['points'] ?? 0));
            foreach (array_slice($sk, 0, self::NHL_SKATERS_PER_TEAM) as $p) {
                $players[(int) $p['playerId']] = [self::name($p), $abbr, (string) ($p['positionCode'] ?? 'C'), false];
            }
            $go = (array) ($club['goalies'] ?? []);
            $shotsAgainst[$abbr] = array_sum(array_map(static fn ($g) => (int) ($g['shotsAgainst'] ?? 0), $go));
            usort($go, static fn ($a, $b) => (int) ($b['gamesPlayed'] ?? 0) <=> (int) ($a['gamesPlayed'] ?? 0));
            foreach (array_slice($go, 0, self::NHL_GOALIES_PER_TEAM) as $g) {
                if ((int) ($g['gamesPlayed'] ?? 0) >= 3) {
                    $players[(int) $g['playerId']] = [self::name($g), $abbr, 'G', true];
                }
            }
        }

        // PK / PP from the stats API, matched to abbreviations by team name.
        $special = [];
        try {
            $sid = $season . ($season + 1);
            $sum = $this->get('https://api.nhle.com/stats/rest/en/team/summary?cayenneExp=' . rawurlencode('seasonId=' . $sid . ' and gameTypeId=2'));
            foreach ((array) ($sum['data'] ?? []) as $t) {
                $abbr = $nameToAbbr[strtolower((string) ($t['teamFullName'] ?? ''))] ?? null;
                if ($abbr !== null) {
                    $special[$abbr] = ['pk' => (float) ($t['penaltyKillPct'] ?? 0) * 100, 'pp' => (float) ($t['powerPlayPct'] ?? 0) * 100];
                }
            }
        } catch (\Throwable) {
            // Special-teams numbers are optional; shots and goals against still import.
        }

        $logs = [];
        foreach ($players as $id => [$name, $team, $pos, $isGoalie]) {
            $gl = (array) (($this->get('https://api-web.nhle.com/v1/player/' . $id . '/game-log/now'))['gameLog'] ?? []);
            foreach ($gl as $g) {
                if (isset($g['gameTypeId']) && (int) $g['gameTypeId'] !== 2) {
                    continue;
                }
                $base = [
                    'season'    => $season,
                    'game_date' => substr((string) ($g['gameDate'] ?? ''), 0, 10),
                    'opponent'  => substr(strtoupper((string) ($g['opponentAbbrev'] ?? '')), 0, 8),
                    'home_away' => strtoupper((string) ($g['homeRoadFlag'] ?? 'H')) === 'R' ? 'A' : 'H',
                ];
                if ($base['game_date'] === '' || $base['opponent'] === '') {
                    continue;
                }
                if ($isGoalie) {
                    $sa = (int) ($g['shotsAgainst'] ?? 0);
                    $ga = (int) ($g['goalsAgainst'] ?? 0);
                    if ($sa === 0) {
                        continue; // dressed but did not play
                    }
                    $logs[$id][] = $base + ['shots_faced' => min(255, $sa), 'saves' => max(0, $sa - $ga), 'goals_against' => $ga,
                        'save_pct' => round(($sa - $ga) / $sa, 3), 'xga' => null, 'decision' => substr((string) ($g['decision'] ?? ''), 0, 8)];
                } else {
                    $logs[$id][] = $base + ['toi_minutes' => self::toi((string) ($g['toi'] ?? '0:00')), 'shots_on_goal' => (int) ($g['shots'] ?? 0),
                        'shot_attempts' => (int) ($g['shots'] ?? 0), 'goals' => (int) ($g['goals'] ?? 0), 'assists' => (int) ($g['assists'] ?? 0),
                        'points' => (int) ($g['points'] ?? 0), 'powerplay_points' => (int) ($g['powerPlayPoints'] ?? 0), 'blocked_shots' => 0];
                }
            }
        }

        // Team defense ranks (1 = fewest allowed / best).
        $sog = $gapg = [];
        foreach ($teams as $abbr => $t) {
            if ($t['gp'] > 0) {
                $sog[$abbr] = $shotsAgainst[$abbr] / $t['gp'];
                $gapg[$abbr] = $t['ga'] / $t['gp'];
            }
        }
        $sogRank = self::rank($sog, true);
        $gaRank = self::rank($gapg, true);
        $pkRank = self::rank(array_map(static fn ($s) => $s['pk'], $special), false);
        $ppRank = self::rank(array_map(static fn ($s) => $s['pp'], $special), false);
        $defense = [];
        foreach ($sog as $abbr => $v) {
            $defense[] = ['season' => $season, 'team' => $abbr, 'sog_allowed_pg' => round($v, 1), 'sog_def_rank' => $sogRank[$abbr],
                'ga_pg' => round($gapg[$abbr], 2), 'ga_def_rank' => $gaRank[$abbr],
                'pk_pct' => round($special[$abbr]['pk'] ?? 80.0, 1), 'pk_def_rank' => $pkRank[$abbr] ?? 16,
                'pp_pct' => round($special[$abbr]['pp'] ?? 20.0, 1), 'pp_rank' => $ppRank[$abbr] ?? 16];
        }

        $counts = $this->replaceLeague('NHL', self::NHL_PROVIDER, $players, $logs, static fn (array $p) => $p[3] ? SportsPropsService::T_NHL_GOALIE_LOGS : SportsPropsService::T_NHL_SKATER_LOGS);
        $now = date('Y-m-d H:i:s');
        $this->db->table(SportsPropsService::T_NHL_DEFENSE)->where('season', $season)->delete();
        foreach ($defense as $d) {
            $this->db->table(SportsPropsService::T_NHL_DEFENSE)->insert($d + ['created_at' => $now, 'updated_at' => $now]);
        }

        return ['status' => 'PASS', 'season' => $season] + $counts + ['teams' => count($defense)];
    }

    /** @return array{status:string, season:int, players:int, logs:int, teams:int, removed_sample:int} */
    public function importMlb(?int $season = null): array
    {
        $season ??= self::mlbSeason();
        $teamAbbr = [];
        foreach ((array) (($this->get('https://statsapi.mlb.com/api/v1/teams?sportId=1&season=' . $season))['teams'] ?? []) as $t) {
            $teamAbbr[(int) $t['id']] = strtoupper((string) ($t['abbreviation'] ?? ''));
        }
        if (count($teamAbbr) < 25) {
            throw new RuntimeException('MLB teams returned ' . count($teamAbbr) . '; not importing');
        }

        // Opponent strikeout rate rank (1 = fewest strikeouts, the hardest lineup for a pitcher).
        $kRate = [];
        $ts = $this->get('https://statsapi.mlb.com/api/v1/teams/stats?stats=season&group=hitting&sportId=1&season=' . $season);
        foreach ((array) ($ts['stats'][0]['splits'] ?? []) as $s) {
            $pa = (int) ($s['stat']['plateAppearances'] ?? 0);
            $abbr = $teamAbbr[(int) ($s['team']['id'] ?? 0)] ?? null;
            if ($abbr !== null && $pa > 0) {
                $kRate[$abbr] = (int) ($s['stat']['strikeOuts'] ?? 0) / $pa;
            }
        }
        $kRank = self::rank($kRate, true);

        $players = [];
        foreach (['pitching' => self::MLB_PITCHERS, 'hitting' => self::MLB_HITTERS] as $group => $limit) {
            $url = 'https://statsapi.mlb.com/api/v1/stats?stats=season&group=' . $group . '&playerPool=qualified&sportId=1&limit=' . $limit . '&season=' . $season;
            foreach ((array) (($this->get($url))['stats'][0]['splits'] ?? []) as $s) {
                $id = (int) ($s['player']['id'] ?? 0);
                $team = $teamAbbr[(int) ($s['team']['id'] ?? 0)] ?? '';
                if ($id <= 0 || $team === '') {
                    continue;
                }
                $pos = $group === 'pitching' ? (((int) ($s['stat']['gamesStarted'] ?? 0)) >= 5 ? 'SP' : 'RP') : substr(strtoupper((string) ($s['position']['abbreviation'] ?? 'DH')), 0, 8);
                $players[$id] = [(string) ($s['player']['fullName'] ?? ''), $team, $pos, $group === 'pitching'];
            }
        }

        $logs = [];
        foreach ($players as $id => [, , , $isPitcher]) {
            $group = $isPitcher ? 'pitching' : 'hitting';
            $gl = $this->get('https://statsapi.mlb.com/api/v1/people/' . $id . '/stats?stats=gameLog&group=' . $group . '&season=' . $season);
            foreach ((array) ($gl['stats'][0]['splits'] ?? []) as $g) {
                $st = (array) ($g['stat'] ?? []);
                $opp = $teamAbbr[(int) ($g['opponent']['id'] ?? 0)] ?? '';
                $date = substr((string) ($g['date'] ?? ''), 0, 10);
                if ($opp === '' || $date === '') {
                    continue;
                }
                $base = ['season' => $season, 'game_date' => $date, 'opponent' => $opp, 'home_away' => ! empty($g['isHome']) ? 'H' : 'A'];
                if ($isPitcher) {
                    $logs[$id][] = $base + ['ip' => self::innings((string) ($st['inningsPitched'] ?? '0')), 'strikeouts' => (int) ($st['strikeOuts'] ?? 0),
                        'walks' => (int) ($st['baseOnBalls'] ?? 0), 'hits_allowed' => (int) ($st['hits'] ?? 0), 'er' => (int) ($st['earnedRuns'] ?? 0),
                        'pitches' => (int) ($st['numberOfPitches'] ?? $st['pitchesThrown'] ?? 0), 'swings_misses' => 0, 'opp_k_rate_rank' => $kRank[$opp] ?? null];
                } else {
                    $logs[$id][] = $base + ['opp_pitcher_hand' => 'U', 'at_bats' => (int) ($st['atBats'] ?? 0), 'hits' => (int) ($st['hits'] ?? 0),
                        'doubles' => (int) ($st['doubles'] ?? 0), 'triples' => (int) ($st['triples'] ?? 0), 'home_runs' => (int) ($st['homeRuns'] ?? 0),
                        'total_bases' => (int) ($st['totalBases'] ?? 0), 'rbi' => (int) ($st['rbi'] ?? 0), 'runs' => (int) ($st['runs'] ?? 0),
                        'strikeouts' => (int) ($st['strikeOuts'] ?? 0), 'walks' => (int) ($st['baseOnBalls'] ?? 0)];
                }
            }
        }

        $counts = $this->replaceLeague('MLB', self::MLB_PROVIDER, $players, $logs, static fn (array $p) => $p[3] ? SportsPropsService::T_MLB_PITCHER_LOGS : SportsPropsService::T_MLB_BATTER_LOGS);

        return ['status' => 'PASS', 'season' => $season] + $counts + ['teams' => count($kRank)];
    }

    /**
     * Swaps a league's rows from this provider for the new set, in one transaction,
     * and drops the league's sample players. Also used by KeyedLeagueImporter.
     *
     * @param array<int,array{0:string,1:string,2:string,3:bool}> $players
     * @param array<int,list<array<string,mixed>>> $logs
     * @return array{players:int, logs:int, removed_sample:int}
     */
    /** @param list<string> $alsoReplace other providers of this league whose rows go too (a source switch) */
    public function replaceLeague(string $sport, string $provider, array $players, array $logs, callable $tableFor, array $alsoReplace = []): array
    {
        $players = array_filter($players, static fn ($p, $id) => ($logs[$id] ?? []) !== [] && $p[0] !== '', ARRAY_FILTER_USE_BOTH);
        if (count($players) < 10) {
            throw new RuntimeException($sport . ' import found only ' . count($players) . ' players with games; keeping the old data');
        }
        $tp = SportsPropsService::T_PLAYERS;
        $logTables = array_unique(array_map($tableFor, $players));
        $now = date('Y-m-d H:i:s');
        $nLogs = 0;

        $this->db->transStart();
        $removedSample = 0;
        foreach (array_unique([$provider, 'sample', ...$alsoReplace]) as $prov) {
            $old = array_map('intval', array_column($this->db->table($tp)->select('id')->where('sport', $sport)->where('provider', $prov)->get()->getResultArray(), 'id'));
            if ($old !== []) {
                foreach ($logTables as $t) {
                    $this->db->table($t)->whereIn('player_id', $old)->delete();
                }
                foreach ([SportsPropsService::T_MLB_PITCHER_LOGS, SportsPropsService::T_MLB_BATTER_LOGS, SportsPropsService::T_NHL_SKATER_LOGS, SportsPropsService::T_NHL_GOALIE_LOGS, SportsPropsService::T_NBA_LOGS] as $t) {
                    if (! in_array($t, $logTables, true) && $this->db->tableExists($t, false)) {
                        $this->db->table($t)->whereIn('player_id', $old)->delete();
                    }
                }
                $this->db->table($tp)->whereIn('id', $old)->delete();
                if ($prov === 'sample') {
                    $removedSample = count($old);
                }
            }
        }
        foreach ($players as $extId => $p) {
            $this->db->table($tp)->insert(['provider' => $provider, 'external_id' => (string) $extId, 'full_name' => mb_substr($p[0], 0, 120),
                'team' => substr($p[1], 0, 8), 'position' => substr($p[2], 0, 8), 'sport' => $sport, 'created_at' => $now, 'updated_at' => $now]);
            $pid = (int) $this->db->insertID();
            $table = $tableFor($p);
            $seen = [];
            foreach ($logs[$extId] as $row) {
                // The log tables allow one row per player and date. On a
                // doubleheader the second game that day is skipped.
                if (isset($seen[$row['game_date']])) {
                    continue;
                }
                $seen[$row['game_date']] = true;
                $this->db->table($table)->insert($row + ['player_id' => $pid, 'created_at' => $now, 'updated_at' => $now]);
                $nLogs++;
            }
        }
        $this->db->transComplete();
        if ($this->db->transStatus() === false) {
            throw new RuntimeException($sport . ' import failed while saving; the old data was kept');
        }

        return ['players' => count($players), 'logs' => $nLogs, 'removed_sample' => $removedSample];
    }

    private function get(string $url): array
    {
        if ($this->pauseMs > 0) {
            usleep($this->pauseMs * 1000);
        }

        return ($this->fetch)($url);
    }

    private static function name(array $p): string
    {
        return trim((string) ($p['firstName']['default'] ?? '') . ' ' . (string) ($p['lastName']['default'] ?? ''));
    }

    /** "18:32" => 18.5 */
    public static function toi(string $mmss): float
    {
        [$m, $s] = array_pad(explode(':', $mmss), 2, '0');

        return round((int) $m + (int) $s / 60, 1);
    }

    /**
     * Keeps baseball notation ("6.1" = 6 innings and 1 out => 6.1), which is
     * what the stored `ip` column and MlbSplitsCalculator expect. Use
     * trueInnings() to turn it into real innings for rate stats like ERA.
     */
    public static function innings(string $ip): float
    {
        [$w, $f] = array_pad(explode('.', trim($ip)), 2, '0');

        return (int) $w + min(2, (int) substr($f, 0, 1)) / 10;
    }

    /** Baseball notation to real innings: 6.1 => 6.333 */
    public static function trueInnings(float $notation): float
    {
        $whole = (int) floor($notation);

        return $whole + (int) round(($notation - $whole) * 10) / 3;
    }

    /**
     * Ranks 1..n; $lowIsBest true gives rank 1 to the smallest value. Ties share a rank.
     *
     * @param array<string,float> $values
     * @return array<string,int>
     */
    public static function rank(array $values, bool $lowIsBest): array
    {
        $lowIsBest ? asort($values) : arsort($values);
        $out = [];
        $pos = 0;
        $rank = 0;
        $prev = null;
        foreach ($values as $k => $v) {
            $pos++;
            if ($prev === null || abs($v - $prev) > 1e-9) {
                $rank = $pos;
                $prev = $v;
            }
            $out[$k] = $rank;
        }

        return $out;
    }
}
