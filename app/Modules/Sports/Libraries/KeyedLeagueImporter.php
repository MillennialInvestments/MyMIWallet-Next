<?php

declare(strict_types=1);

namespace App\Modules\Sports\Libraries;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * League feeds that need a (free) account key, read from .env:
 *  - NBA:     balldontlie.io           BALLDONTLIE_API_KEY  (game stats need their paid plan)
 *  - Soccer:  football-data.org        FOOTBALL_DATA_API_KEY (Premier League + Champions League)
 *  - NCAAF:   CollegeFootballData.com  CFBD_API_KEY
 *
 * Read-only. Each import replaces that league's earlier rows only when the
 * source returned enough data; on any failure the old data stays.
 * The free soccer feed has no xG, so team "xG" columns hold goals per game
 * and the page labels them as goals.
 */
final class KeyedLeagueImporter
{
    public const T_FEED_RUNS = 'bf_sports_feed_runs';

    public const NBA_PROVIDER = 'balldontlie';
    public const NBA_ATTRIBUTION = 'Stats: balldontlie.io';

    /** Every NBA source: an import from one replaces rows from the others. */
    public const NBA_SOURCES = [self::NBA_PROVIDER, 'apisports'];
    public const SOCCER_ATTRIBUTION = 'Data: football-data.org (goals, not xG)';
    public const CFB_ATTRIBUTION = 'Data: CollegeFootballData.com (SP+ ratings)';
    public const CBB_ATTRIBUTION = 'Data: CollegeBasketballData.com (adjusted efficiency)';

    public const ENV_KEYS = ['nba' => 'BALLDONTLIE_API_KEY', 'soccer' => 'FOOTBALL_DATA_API_KEY', 'college' => 'CFBD_API_KEY'];

    /** football-data.org competition code => our league code */
    public const SOCCER_COMPETITIONS = ['PL' => 'EPL', 'CL' => 'UCL'];

    private const NBA_BASE = 'https://api.balldontlie.io/v1/';
    private const SOCCER_BASE = 'https://api.football-data.org/v4/';
    private const CFB_BASE = 'https://api.collegefootballdata.com/';
    private const CBB_BASE = 'https://api.collegebasketballdata.com/';

    /** @var callable(string, array<string,string>):array */
    private $fetch;

    /** @var array<string,string> */
    private array $keys;

    /**
     * @param array<string,string>|null $keys feed => key; null reads .env
     */
    public function __construct(private readonly BaseConnection $db, ?callable $fetch = null, ?array $keys = null, private readonly int $pauseMs = 1100)
    {
        $this->keys = $keys ?? array_map(static fn ($env) => trim((string) env($env, '')), self::ENV_KEYS);
        $this->fetch = $fetch ?? static function (string $url, array $headers): array {
            $client = \Config\Services::curlrequest(['timeout' => 30, 'connect_timeout' => 10, 'http_errors' => false]);
            $res = $client->get($url, ['headers' => $headers + ['User-Agent' => 'MyMIWallet-SportsImport/1.0', 'Accept' => 'application/json']]);
            $code = $res->getStatusCode();
            if ($code !== 200) {
                throw new RuntimeException('HTTP ' . $code . ' from ' . (string) parse_url($url, PHP_URL_HOST));
            }
            $data = json_decode((string) $res->getBody(), true);
            if (! is_array($data)) {
                throw new RuntimeException('Not JSON from ' . (string) parse_url($url, PHP_URL_HOST));
            }

            return $data;
        };
    }

    public function hasKey(string $feed): bool
    {
        return ($this->keys[$feed] ?? '') !== '';
    }

    /** NBA season label year: October onward is that year's season (2026-27 = 2026). */
    public static function nbaSeason(?\DateTimeInterface $now = null): int
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('America/New_York'));

        return (int) $now->format('n') >= 10 ? (int) $now->format('Y') : (int) $now->format('Y') - 1;
    }

    /** College football season: from August it is that year, before that the previous one. */
    public static function cfbSeason(?\DateTimeInterface $now = null): int
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('America/New_York'));

        return (int) $now->format('n') >= 8 ? (int) $now->format('Y') : (int) $now->format('Y') - 1;
    }

    /** "32:15" or "32" => 32.3 */
    public static function minutes(string $min): float
    {
        [$m, $s] = array_pad(explode(':', trim($min)), 2, '0');

        return round((int) $m + (int) $s / 60, 1);
    }

    // ---------------------------------------------------------------- NBA

    /**
     * Player box scores from the last $days days of this season, and team
     * defense ranks from what opponents scored against each team.
     *
     * @return array<string,mixed>
     */
    public function importNba(?int $season = null, int $days = 30): array
    {
        $this->needKey('nba');
        $season ??= self::nbaSeason();
        $headers = ['Authorization' => $this->keys['nba']];

        $abbr = [];
        foreach ((array) ($this->get(self::NBA_BASE . 'teams', $headers)['data'] ?? []) as $t) {
            if (isset($t['id'], $t['abbreviation'])) {
                $abbr[(int) $t['id']] = substr(strtoupper((string) $t['abbreviation']), 0, 8);
            }
        }
        if (count($abbr) < 20) {
            throw new RuntimeException('balldontlie returned ' . count($abbr) . ' teams; keeping the old data');
        }

        $start = (new \DateTimeImmutable('now', new \DateTimeZone('America/New_York')))->modify('-' . max(1, $days) . ' days')->format('Y-m-d');
        $rows = [];
        $cursor = null;
        for ($page = 0; $page < 200; $page++) {
            $url = self::NBA_BASE . 'stats?seasons[]=' . $season . '&start_date=' . $start . '&per_page=100' . ($cursor !== null ? '&cursor=' . $cursor : '');
            try {
                $res = $this->get($url, $headers);
            } catch (RuntimeException $e) {
                if (str_contains($e->getMessage(), 'HTTP 401') || str_contains($e->getMessage(), 'HTTP 403')) {
                    throw new RuntimeException('balldontlie refused game stats (' . $e->getMessage() . '). Player stats need their paid plan; the free plan only has teams and games.');
                }
                throw $e;
            }
            foreach ((array) ($res['data'] ?? []) as $r) {
                $rows[] = $r;
            }
            $cursor = $res['meta']['next_cursor'] ?? null;
            if ($cursor === null || $cursor === '') {
                break;
            }
        }

        $norm = [];
        foreach ($rows as $r) {
            $teamId = (int) ($r['team']['id'] ?? 0);
            $g = (array) ($r['game'] ?? []);
            $homeId = (int) ($g['home_team_id'] ?? 0);
            $awayId = (int) ($g['visitor_team_id'] ?? 0);
            if (! empty($g['postseason'])) {
                continue;
            }
            $norm[] = [
                'pid' => (int) ($r['player']['id'] ?? 0), 'name' => trim((string) ($r['player']['first_name'] ?? '') . ' ' . (string) ($r['player']['last_name'] ?? '')),
                'pos' => (string) ($r['player']['position'] ?? ''), 'team' => $abbr[$teamId] ?? '', 'opp' => $abbr[$teamId === $homeId ? $awayId : $homeId] ?? '',
                'home' => $teamId === $homeId, 'date' => substr((string) ($g['date'] ?? ''), 0, 10), 'game' => (string) ($g['id'] ?? ''),
                'min' => self::minutes((string) ($r['min'] ?? '0')), 'pts' => (int) ($r['pts'] ?? 0), 'reb' => (int) ($r['reb'] ?? 0),
                'ast' => (int) ($r['ast'] ?? 0), 'threes' => (int) ($r['fg3m'] ?? 0), 'stl' => (int) ($r['stl'] ?? 0), 'blk' => (int) ($r['blk'] ?? 0),
                'tov' => (int) ($r['turnover'] ?? 0),
            ];
        }

        return $this->saveNba($season, $norm, self::NBA_PROVIDER, self::NBA_ATTRIBUTION, 'balldontlie');
    }

    /**
     * Saves normalized NBA box-score rows (one per player per game, including
     * players who did not play) as players, logs and team defense ranks, in
     * one transaction. Shared by every NBA source.
     *
     * @param list<array{pid:int,name:string,pos:string,team:string,opp:string,home:bool,date:string,game:string,min:float,pts:int,reb:int,ast:int,threes:int,stl:int,blk:int,tov:int}> $rows
     * @return array<string,mixed>
     */
    public function saveNba(int $season, array $rows, string $provider, string $attribution, string $sourceName): array
    {
        $players = [];
        $logs = [];
        $allowed = []; // team => game key => [pts, reb, ast, threes]
        foreach ($rows as $r) {
            $team = substr(strtoupper($r['team']), 0, 8);
            $opp = substr(strtoupper($r['opp']), 0, 8);
            $date = $r['date'];
            if ($team === '' || $opp === '' || $date === '') {
                continue;
            }
            $line = ['pts' => $r['pts'], 'reb' => $r['reb'], 'ast' => $r['ast'], 'threes' => $r['threes']];
            $gameKey = $r['game'] !== '' ? $r['game'] : $date . $team . $opp;
            $allowed[$opp][$gameKey] ??= ['pts' => 0, 'reb' => 0, 'ast' => 0, 'threes' => 0];
            foreach ($line as $k => $v) {
                $allowed[$opp][$gameKey][$k] += $v;
            }
            if ($r['min'] <= 0 || $r['pid'] <= 0 || $r['name'] === '') {
                continue; // did not play
            }
            $players[$r['pid']] = [$r['name'], $team, substr(strtoupper($r['pos']), 0, 8), false];
            $logs[$r['pid']][] = ['season' => $season, 'game_date' => $date, 'opponent' => $opp, 'home_away' => $r['home'] ? 'H' : 'A',
                'minutes' => min(99.9, $r['min']), 'steals' => $r['stl'], 'blocks' => $r['blk'], 'turnovers' => $r['tov']] + $line;
        }

        // Rotation players only: three or more games and 12+ minutes a game.
        foreach ($logs as $pid => $l) {
            if (count($l) < 3 || array_sum(array_column($l, 'minutes')) / count($l) < 12) {
                unset($logs[$pid], $players[$pid]);
            }
        }
        if (count($allowed) < 20) {
            throw new RuntimeException($sourceName . ' returned games for only ' . count($allowed) . ' teams; keeping the old data');
        }

        $avg = [];
        foreach ($allowed as $t => $games) {
            foreach (['pts', 'reb', 'ast', 'threes'] as $k) {
                $avg[$k][$t] = array_sum(array_column($games, $k)) / count($games);
            }
        }
        $ranks = array_map(static fn ($vals) => LeagueStatsImporter::rank($vals, true), $avg);
        $now = date('Y-m-d H:i:s');

        // Players, logs and defense ranks are replaced together or not at all.
        $this->db->transStart();
        try {
            $counts = (new LeagueStatsImporter($this->db, static fn () => [], 0))
                ->replaceLeague('NBA', $provider, $players, $logs, static fn () => SportsPropsService::T_NBA_LOGS, self::NBA_SOURCES);
            $this->db->table(SportsPropsService::T_NBA_DEFENSE)->where('season', $season)->delete();
            foreach (array_keys($allowed) as $t) {
                $this->db->table(SportsPropsService::T_NBA_DEFENSE)->insert([
                    'season' => $season, 'team' => $t, 'pts_def_rank' => $ranks['pts'][$t], 'reb_def_rank' => $ranks['reb'][$t],
                    'ast_def_rank' => $ranks['ast'][$t], 'three_def_rank' => $ranks['threes'][$t], 'def_rating_rank' => $ranks['pts'][$t],
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
        $this->db->transComplete();
        if ($this->db->transStatus() === false) {
            throw new RuntimeException('NBA import failed while saving; the old data was kept');
        }
        $this->recordRun('NBA', $provider, $attribution, $counts['logs']);

        return ['status' => 'PASS', 'season' => $season, 'source' => $sourceName] + $counts + ['teams' => count($allowed)];
    }

    // ---------------------------------------------------------------- Soccer

    /**
     * Team form from finished matches and the next two weeks of fixtures, for
     * the Premier League and the Champions League.
     *
     * @return array<string,mixed>
     */
    public function importSoccer(): array
    {
        $this->needKey('soccer');
        $headers = ['X-Auth-Token' => $this->keys['soccer']];
        $out = ['status' => 'PASS'];
        $failed = 0;
        foreach (self::SOCCER_COMPETITIONS as $code => $league) {
            try {
                $out[strtolower($league)] = $this->importSoccerCompetition($code, $league, $headers);
            } catch (\Throwable $e) {
                $out[strtolower($league)] = 'FAIL: ' . $e->getMessage();
                $failed++;
            }
        }
        if ($failed === count(self::SOCCER_COMPETITIONS)) {
            throw new RuntimeException('football-data.org: ' . implode('; ', array_filter(array_diff_key($out, ['status' => 1]), 'is_string')));
        }
        if ($failed > 0) {
            $out['status'] = 'PARTIAL';
        }

        return $out;
    }

    /** @return array{teams:int, fixtures:int} */
    private function importSoccerCompetition(string $code, string $league, array $headers): array
    {
        // One call for the whole season. football-data.org rejects a dateFrom/dateTo
        // range over 10 days with HTTP 400, so upcoming games are picked here instead.
        $matches = (array) ($this->get(self::SOCCER_BASE . 'competitions/' . $code . '/matches', $headers)['matches'] ?? []);
        $until = time() + 14 * 86400;

        $done = [];
        $next = [];
        foreach ($matches as $m) {
            $status = (string) ($m['status'] ?? '');
            if ($status === 'FINISHED') {
                $done[] = ['home' => self::soccerTeam((array) ($m['homeTeam'] ?? [])), 'away' => self::soccerTeam((array) ($m['awayTeam'] ?? [])),
                    'hg' => $m['score']['fullTime']['home'] ?? null, 'ag' => $m['score']['fullTime']['away'] ?? null];

                continue;
            }
            $when = strtotime((string) ($m['utcDate'] ?? ''));
            if (in_array($status, ['SCHEDULED', 'TIMED'], true) && $when !== false && $when >= time() && $when <= $until) {
                $next[] = ['home' => self::soccerTeam((array) ($m['homeTeam'] ?? [])), 'away' => self::soccerTeam((array) ($m['awayTeam'] ?? [])), 'when' => $when];
            }
        }

        return $this->saveSoccer($league, $done, $next, 'footballdata', self::SOCCER_ATTRIBUTION);
    }

    /**
     * Saves one league's team form and upcoming fixtures. Shared by every soccer source.
     *
     * @param list<array{home:?array{code:string,name:string}, away:?array{code:string,name:string}, hg:mixed, ag:mixed}> $finished
     * @param list<array{home:?array{code:string,name:string}, away:?array{code:string,name:string}, when:int|false}> $upcoming only not-yet-started matches
     * @return array{teams:int, fixtures:int}
     */
    public function saveSoccer(string $league, array $finished, array $upcoming, string $provider, string $attribution): array
    {
        $teams = [];
        foreach ($finished as $m) {
            [$h, $a, $hg, $ag] = [$m['home'], $m['away'], $m['hg'], $m['ag']];
            if ($h === null || $a === null || $hg === null || $ag === null) {
                continue;
            }
            foreach ([[$h, (int) $hg, (int) $ag], [$a, (int) $ag, (int) $hg]] as [$t, $for, $against]) {
                $teams[$t['code']] ??= ['name' => $t['name'], 'mp' => 0, 'gf' => 0, 'ga' => 0, 'cs' => 0, 'btts' => 0, 'o25' => 0];
                $r = &$teams[$t['code']];
                $r['mp']++;
                $r['gf'] += $for;
                $r['ga'] += $against;
                $r['cs'] += $against === 0 ? 1 : 0;
                $r['btts'] += ($for > 0 && $against > 0) ? 1 : 0;
                $r['o25'] += ($for + $against) > 2 ? 1 : 0;
                unset($r);
            }
        }
        if (count($teams) < 10) {
            throw new RuntimeException($league . ': only ' . count($teams) . ' teams with finished matches; keeping the old data');
        }

        $now = date('Y-m-d H:i:s');
        $statRows = [];
        foreach ($teams as $t => $r) {
            $mp = max(1, $r['mp']);
            $statRows[$t] = [
                'league' => $league, 'team' => $t, 'team_name' => mb_substr($r['name'], 0, 64), 'matches_played' => min(255, $r['mp']),
                // No xG on these feeds: these hold real goals per game.
                'xg_for_pg' => round($r['gf'] / $mp, 2), 'xg_against_pg' => round($r['ga'] / $mp, 2),
                'goals_for_pg' => round($r['gf'] / $mp, 2), 'goals_against_pg' => round($r['ga'] / $mp, 2),
                'clean_sheet_pct' => round($r['cs'] / $mp * 100, 1), 'btts_pct' => round($r['btts'] / $mp * 100, 1),
                'over_25_pct' => round($r['o25'] / $mp * 100, 1), 'possession_pct' => 0, 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        $fixtures = [];
        foreach ($upcoming as $m) {
            [$h, $a, $when] = [$m['home'], $m['away'], $m['when']];
            if ($h === null || $a === null || $when === false || $when < time()) {
                continue;
            }
            $proj = SoccerSplitsCalculator::projectXg($statRows[$h['code']] ?? [], $statRows[$a['code']] ?? []);
            $sim = SoccerSplitsCalculator::simulateMatch((float) $proj['home_xg'], (float) $proj['away_xg']);
            $fixtures[] = [
                'league' => $league, 'home_team' => $h['code'], 'away_team' => $a['code'], 'fixture_date' => gmdate('Y-m-d H:i:s', $when),
                'home_xg_proj' => $sim['home_xg'], 'away_xg_proj' => $sim['away_xg'], 'btts_prob' => $sim['btts_prob'],
                'over_25_prob' => $sim['over_25_prob'], 'home_win_prob' => $sim['home_win_prob'], 'draw_prob' => $sim['draw_prob'],
                'away_win_prob' => $sim['away_win_prob'], 'fair_home_odds' => $sim['fair_home_odds'], 'fair_draw_odds' => $sim['fair_draw_odds'],
                'fair_away_odds' => $sim['fair_away_odds'], 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        $this->db->transStart();
        $this->db->table(SportsPropsService::T_SOCCER_STATS)->where('league', $league)->delete();
        $this->db->table(SportsPropsService::T_SOCCER_FIXTURES)->where('league', $league)->delete();
        $this->db->table(SportsPropsService::T_SOCCER_STATS)->insertBatch(array_values($statRows));
        if ($fixtures !== []) {
            $this->db->table(SportsPropsService::T_SOCCER_FIXTURES)->insertBatch($fixtures);
        }
        $this->db->transComplete();
        if ($this->db->transStatus() === false) {
            throw new RuntimeException($league . ' import failed while saving; the old data was kept');
        }
        $this->recordRun('SOCCER_' . $league, $provider, $attribution, count($statRows));

        return ['teams' => count($statRows), 'fixtures' => count($fixtures)];
    }

    /** @return array{code:string, name:string}|null */
    public static function soccerTeam(array $t): ?array
    {
        $name = (string) ($t['shortName'] ?? $t['name'] ?? '');
        $code = strtoupper((string) ($t['tla'] ?? ''));
        if ($code === '' && $name !== '') {
            $code = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name) ?? '', 0, 3));
        }

        return ($code === '' || $name === '') ? null : ['code' => substr($code, 0, 16), 'name' => $name];
    }

    // ---------------------------------------------------------------- College football

    /**
     * FBS team ratings (SP+ offense, defense and overall) and the latest AP rank.
     * College basketball is a separate import (importCollegeBasketball).
     *
     * @return array<string,mixed>
     */
    public function importCollegeFootball(?int $year = null): array
    {
        $this->needKey('college');
        $year ??= self::cfbSeason();
        $headers = ['Authorization' => 'Bearer ' . $this->keys['college']];

        $teams = [];
        foreach ((array) $this->get(self::CFB_BASE . 'teams/fbs?year=' . $year, $headers) as $t) {
            $school = (string) ($t['school'] ?? '');
            if ($school !== '') {
                $teams[$school] = ['abbr' => strtoupper((string) ($t['abbreviation'] ?? '')), 'mascot' => (string) ($t['mascot'] ?? ''), 'conf' => (string) ($t['conference'] ?? '')];
            }
        }

        $ap = [];
        $polls = (array) $this->get(self::CFB_BASE . 'rankings?year=' . $year . '&seasonType=regular', $headers);
        usort($polls, static fn ($a, $b) => (int) ($b['week'] ?? 0) <=> (int) ($a['week'] ?? 0));
        foreach ((array) ($polls[0]['polls'] ?? []) as $poll) {
            if (($poll['poll'] ?? '') === 'AP Top 25') {
                foreach ((array) ($poll['ranks'] ?? []) as $rk) {
                    $ap[(string) ($rk['school'] ?? '')] = (int) ($rk['rank'] ?? 0);
                }
            }
        }

        $now = date('Y-m-d H:i:s');
        $rows = [];
        $used = [];
        foreach ((array) $this->get(self::CFB_BASE . 'ratings/sp?year=' . $year, $headers) as $r) {
            $school = (string) ($r['team'] ?? '');
            if ($school === '' || ! isset($teams[$school]) || ! isset($r['rating'])) {
                continue; // FBS only; the feed also returns a national-average row
            }
            $code = $teams[$school]['abbr'] !== '' ? $teams[$school]['abbr'] : strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $school) ?? '', 0, 6));
            $code = substr($code, 0, 16);
            if (isset($used[$code])) {
                $code = substr($code . strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $school) ?? '', 0, 2)), 0, 16);
            }
            $used[$code] = true;
            $rows[] = [
                'sport' => 'NCAAF', 'team' => $code, 'team_name' => mb_substr(trim($school . ' ' . $teams[$school]['mascot']), 0, 64),
                'conference' => mb_substr((string) ($r['conference'] ?? $teams[$school]['conf']), 0, 32), 'ap_rank' => ($ap[$school] ?? 0) ?: null,
                'off_rating' => round((float) ($r['offense']['rating'] ?? 0), 2), 'def_rating' => round((float) ($r['defense']['rating'] ?? 0), 2),
                'net_rating' => round((float) $r['rating'], 2), 'tempo_pace' => 68.5, 'home_court_adv_pts' => 2.5,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        if (count($rows) < 50) {
            throw new RuntimeException('CollegeFootballData returned ' . count($rows) . ' rated FBS teams for ' . $year . '; keeping the old data');
        }

        return ['status' => 'PASS', 'season' => $year] + $this->saveCollegeFootball($rows, 'cfbd', self::CFB_ATTRIBUTION);
    }

    /**
     * Replaces the NCAAF rows (NCAAB is untouched). Shared by every college football source.
     *
     * @param list<array<string,mixed>> $rows bf_sports_college_teams rows with sport NCAAF
     * @return array{teams:int, ap_ranked:int}
     */
    public function saveCollegeFootball(array $rows, string $provider, string $attribution): array
    {
        return $this->saveCollegeSport('NCAAF', $rows, $provider, $attribution);
    }

    // ---------------------------------------------------------------- College basketball

    /** CollegeBasketballData names a season by the year it ends: 2025-26 is 2026. */
    public static function cbbSeason(?int $now = null): int
    {
        $now ??= time();
        $year = (int) gmdate('Y', $now);

        return (int) gmdate('n', $now) >= 10 ? $year + 1 : $year;
    }

    /**
     * Division I adjusted offense, defense and net ratings (points per 100
     * possessions), pace, and the latest AP rank. Uses the same key as
     * CollegeFootballData (CFBD_API_KEY).
     *
     * @return array<string,mixed>
     */
    public function importCollegeBasketball(?int $season = null): array
    {
        $this->needKey('college');
        $season ??= self::cbbSeason();
        $headers = ['Authorization' => 'Bearer ' . $this->keys['college']];

        $teams = [];
        foreach ((array) $this->get(self::CBB_BASE . 'teams?season=' . $season, $headers) as $t) {
            $school = (string) ($t['school'] ?? '');
            if ($school !== '') {
                $teams[$school] = ['abbr' => strtoupper((string) ($t['abbreviation'] ?? '')), 'mascot' => (string) ($t['mascot'] ?? '')];
            }
        }

        $ap = [];
        $latest = -1;
        foreach ((array) $this->get(self::CBB_BASE . 'rankings?season=' . $season, $headers) as $r) {
            if (stripos((string) ($r['pollType'] ?? ''), 'AP') === false || empty($r['ranking'])) {
                continue;
            }
            $week = (int) ($r['week'] ?? 0);
            if ($week > $latest) {
                $latest = $week;
                $ap = [];
            }
            if ($week === $latest) {
                $ap[(string) ($r['team'] ?? '')] = (int) $r['ranking'];
            }
        }

        // Pace is a nice-to-have: without it the default tempo is used.
        $pace = [];
        try {
            foreach ((array) $this->get(self::CBB_BASE . 'stats/team/season?season=' . $season, $headers) as $r) {
                if (isset($r['team'], $r['pace']) && is_numeric($r['pace'])) {
                    $pace[(string) $r['team']] = round((float) $r['pace'], 1);
                }
            }
        } catch (\Throwable) {
        }

        $now = date('Y-m-d H:i:s');
        $rows = [];
        $used = [];
        foreach ((array) $this->get(self::CBB_BASE . 'ratings/adjusted?season=' . $season, $headers) as $r) {
            $school = (string) ($r['team'] ?? '');
            if ($school === '' || ! is_numeric($r['netRating'] ?? null)) {
                continue;
            }
            $abbr = $teams[$school]['abbr'] ?? '';
            $code = $abbr !== '' ? $abbr : strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $school) ?? '', 0, 6));
            $code = substr($code, 0, 16);
            if (isset($used[$code])) {
                $code = substr($code . strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $school) ?? '', 0, 2)), 0, 16);
            }
            $used[$code] = true;
            $rows[] = [
                'sport' => 'NCAAB', 'team' => $code, 'team_name' => mb_substr(trim($school . ' ' . ($teams[$school]['mascot'] ?? '')), 0, 64),
                'conference' => mb_substr((string) ($r['conference'] ?? ''), 0, 32), 'ap_rank' => ($ap[$school] ?? 0) ?: null,
                'off_rating' => round((float) ($r['offensiveRating'] ?? 0), 2), 'def_rating' => round((float) ($r['defensiveRating'] ?? 0), 2),
                'net_rating' => round((float) $r['netRating'], 2), 'tempo_pace' => min(999.9, $pace[$school] ?? 68.5), 'home_court_adv_pts' => 3.5,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        if (count($rows) < 100) {
            throw new RuntimeException('CollegeBasketballData returned ' . count($rows) . ' rated teams for season ' . $season . '; keeping the old data');
        }

        return ['status' => 'PASS', 'season' => $season] + $this->saveCollegeSport('NCAAB', $rows, 'cbbd', self::CBB_ATTRIBUTION);
    }

    /**
     * Replaces the rows of one college sport; the other sport is untouched.
     *
     * @param list<array<string,mixed>> $rows bf_sports_college_teams rows
     * @return array{teams:int, ap_ranked:int}
     */
    private function saveCollegeSport(string $sport, array $rows, string $provider, string $attribution): array
    {
        $this->db->transStart();
        $this->db->table(SportsPropsService::T_COLLEGE_TEAMS)->where('sport', $sport)->delete();
        $this->db->table(SportsPropsService::T_COLLEGE_TEAMS)->insertBatch($rows);
        $this->db->transComplete();
        if ($this->db->transStatus() === false) {
            throw new RuntimeException($sport . ' import failed while saving; the old data was kept');
        }
        $this->recordRun($sport, $provider, $attribution, count($rows));

        return ['teams' => count($rows), 'ap_ranked' => count(array_filter(array_column($rows, 'ap_rank')))];
    }

    // ---------------------------------------------------------------- helpers

    /** @return array{provider:string, attribution:string, row_count:int, ran_at:string}|null */
    public static function lastRun(BaseConnection $db, string $feed): ?array
    {
        if (! $db->tableExists(self::T_FEED_RUNS, false)) {
            return null;
        }
        $row = $db->table(self::T_FEED_RUNS)->where('feed', $feed)->get()->getRowArray();

        return $row ?: null;
    }

    private function recordRun(string $feed, string $provider, string $attribution, int $rows): void
    {
        if (! $this->db->tableExists(self::T_FEED_RUNS, false)) {
            return;
        }
        $data = ['provider' => $provider, 'attribution' => $attribution, 'row_count' => $rows, 'ran_at' => date('Y-m-d H:i:s')];
        if ($this->db->table(self::T_FEED_RUNS)->where('feed', $feed)->countAllResults() > 0) {
            $this->db->table(self::T_FEED_RUNS)->where('feed', $feed)->update($data);
        } else {
            $this->db->table(self::T_FEED_RUNS)->insert($data + ['feed' => $feed]);
        }
    }

    private function needKey(string $feed): void
    {
        if (! $this->hasKey($feed)) {
            throw new RuntimeException(self::ENV_KEYS[$feed] . ' is not set in .env');
        }
    }

    private function get(string $url, array $headers): array
    {
        if ($this->pauseMs > 0) {
            usleep($this->pauseMs * 1000);
        }

        return ($this->fetch)($url, $headers);
    }
}
