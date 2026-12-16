<?php

declare(strict_types=1);

namespace App\Modules\Sports\Libraries;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * NBA, soccer and college football from API-Sports (api-sports.io), using the
 * one account key in API_SPORTS_KEY. Read-only.
 *
 * The free plan allows 100 requests a day per sport API, so each import is
 * sized to stay well under it: NBA about 31 calls, soccer 2, college 1.
 * API-Sports reports plan limits (for example a season the plan does not
 * cover) in an "errors" field; those are raised as-is so the reason is clear.
 *
 * Saving goes through KeyedLeagueImporter, so the tables, demo-banner
 * handling and all-or-nothing replacement are the same for every source.
 */
final class ApiSportsLeagueImporter
{
    public const ENV_KEY = 'API_SPORTS_KEY';
    public const PROVIDER = 'apisports';
    public const ATTRIBUTION = 'Stats: API-Sports (api-sports.io)';
    public const SOCCER_ATTRIBUTION = 'Data: API-Sports (api-sports.io), goals, not xG';
    public const CFB_ATTRIBUTION = 'Data: API-Sports (api-sports.io), scoring margin per game';

    private const NBA_BASE = 'https://v2.nba.api-sports.io/';
    private const SOCCER_BASE = 'https://v3.football.api-sports.io/';
    private const AF_BASE = 'https://v1.american-football.api-sports.io/';

    /** API-Sports league id => our league code */
    public const SOCCER_LEAGUES = [39 => 'EPL', 2 => 'UCL', 48 => 'EFL'];
    private const NCAA_LEAGUE = 2;

    private const SOCCER_FINISHED = ['FT', 'AET', 'PEN'];
    private const SOCCER_UPCOMING = ['NS', 'TBD'];
    private const AF_FINISHED = ['FT', 'AOT'];

    /** @var callable(string, array<string,string>):array */
    private $fetch;

    private string $key;

    private KeyedLeagueImporter $saver;

    public function __construct(private readonly BaseConnection $db, ?callable $fetch = null, ?string $key = null, private readonly int $pauseMs = 300)
    {
        $this->key = trim($key ?? (string) env(self::ENV_KEY, ''));
        $this->fetch = $fetch ?? static function (string $url, array $headers): array {
            $client = \Config\Services::curlrequest(['timeout' => 30, 'connect_timeout' => 10, 'http_errors' => false]);
            $res = $client->get($url, ['headers' => $headers + ['User-Agent' => 'MyMIWallet-SportsImport/1.0', 'Accept' => 'application/json']]);
            if ($res->getStatusCode() !== 200) {
                throw new RuntimeException('HTTP ' . $res->getStatusCode() . ' from ' . (string) parse_url($url, PHP_URL_HOST));
            }
            $data = json_decode((string) $res->getBody(), true);
            if (! is_array($data)) {
                throw new RuntimeException('Not JSON from ' . (string) parse_url($url, PHP_URL_HOST));
            }

            return $data;
        };
        $this->saver = new KeyedLeagueImporter($db, static fn () => [], [], 0);
    }

    public function hasKey(): bool
    {
        return $this->key !== '';
    }

    /** Short team code from a club name: "Manchester City" => MCI, "Arsenal" => ARS. */
    public static function clubCode(string $name): string
    {
        $words = array_values(array_filter(preg_split('/[^\p{L}]+/u', $name) ?: [], static fn ($w) => $w !== '' && ! in_array(mb_strtoupper($w), ['FC', 'AFC', 'CF', 'SC', 'AC'], true)));
        if ($words === []) {
            return '';
        }
        if (count($words) === 1) {
            return mb_strtoupper(mb_substr($words[0], 0, 3));
        }

        return mb_strtoupper(mb_substr($words[0], 0, 1) . mb_substr($words[count($words) - 1], 0, 2));
    }

    // ---------------------------------------------------------------- NBA

    /**
     * Box scores for finished regular-season games in the last $days days,
     * one request per team plus one for the schedule.
     *
     * @return array<string,mixed>
     */
    public function importNba(?int $season = null, int $days = 30): array
    {
        $this->needKey();
        $season ??= KeyedLeagueImporter::nbaSeason();
        $since = time() - max(1, $days) * 86400;

        $games = [];
        $teams = [];
        foreach ($this->get(self::NBA_BASE . 'games?league=standard&season=' . $season) as $g) {
            $ts = strtotime((string) ($g['date']['start'] ?? ''));
            $home = $g['teams']['home'] ?? [];
            $away = $g['teams']['visitors'] ?? [];
            if (! isset($g['id'], $home['id'], $away['id'])) {
                continue;
            }
            $teams[(int) $home['id']] = (string) ($home['code'] ?? '');
            $teams[(int) $away['id']] = (string) ($away['code'] ?? '');
            if ($ts === false || $ts < $since || (int) ($g['status']['short'] ?? 0) !== 3 || (int) ($g['stage'] ?? 2) !== 2) {
                continue; // only finished regular-season games in the window
            }
            $games[(int) $g['id']] = ['date' => gmdate('Y-m-d', $ts - 5 * 3600), 'home' => (int) $home['id'], 'away' => (int) $away['id']];
        }
        $teams = array_filter($teams, static fn ($c) => $c !== '');
        if (count($teams) < 20 || $games === []) {
            throw new RuntimeException('API-Sports NBA returned ' . count($teams) . ' teams and ' . count($games) . ' finished games for season ' . $season . '; keeping the old data');
        }

        $rows = [];
        foreach (array_keys($teams) as $teamId) {
            foreach ($this->get(self::NBA_BASE . 'players/statistics?team=' . $teamId . '&season=' . $season) as $r) {
                $gid = (int) ($r['game']['id'] ?? 0);
                if (! isset($games[$gid])) {
                    continue;
                }
                $g = $games[$gid];
                $isHome = $g['home'] === $teamId;
                $rows[] = [
                    'pid' => (int) ($r['player']['id'] ?? 0), 'name' => trim((string) ($r['player']['firstname'] ?? '') . ' ' . (string) ($r['player']['lastname'] ?? '')),
                    'pos' => (string) ($r['pos'] ?? ''), 'team' => $teams[$teamId], 'opp' => $teams[$isHome ? $g['away'] : $g['home']] ?? '',
                    'home' => $isHome, 'date' => $g['date'], 'game' => (string) $gid, 'min' => KeyedLeagueImporter::minutes((string) ($r['min'] ?? '0')),
                    'pts' => (int) ($r['points'] ?? 0), 'reb' => (int) ($r['totReb'] ?? 0), 'ast' => (int) ($r['assists'] ?? 0),
                    'threes' => (int) ($r['tpm'] ?? 0), 'stl' => (int) ($r['steals'] ?? 0), 'blk' => (int) ($r['blocks'] ?? 0), 'tov' => (int) ($r['turnovers'] ?? 0),
                ];
            }
        }

        return $this->saver->saveNba($season, $rows, self::PROVIDER, self::ATTRIBUTION, 'API-Sports NBA');
    }

    // ---------------------------------------------------------------- Soccer

    /**
     * Premier League and Champions League: one request each returns the whole
     * season, which gives both the results and the next fixtures.
     *
     * @return array<string,mixed>
     */
    public function importSoccer(?int $season = null): array
    {
        $this->needKey();
        $season ??= KeyedLeagueImporter::cfbSeason(); // European seasons also start in August
        $out = ['status' => 'PASS', 'season' => $season];
        $failed = 0;
        foreach (self::SOCCER_LEAGUES as $leagueId => $league) {
            try {
                $out[strtolower($league)] = $this->importSoccerLeague($leagueId, $league, $season);
            } catch (\Throwable $e) {
                $out[strtolower($league)] = 'FAIL: ' . $e->getMessage();
                $failed++;
            }
        }
        if ($failed === count(self::SOCCER_LEAGUES)) {
            throw new RuntimeException('API-Sports soccer: ' . implode('; ', array_filter($out, static fn ($v) => is_string($v) && str_starts_with($v, 'FAIL'))));
        }
        if ($failed > 0) {
            $out['status'] = 'PARTIAL';
        }

        return $out;
    }

    /** Import the EFL Cup independently of the football-data.org feed. */
    public function importEflCup(?int $season = null): array
    {
        $this->needKey();
        return $this->importSoccerLeague(48, 'EFL', $season ?? KeyedLeagueImporter::cfbSeason());
    }

    /** @return array{teams:int, fixtures:int} */
    private function importSoccerLeague(int $leagueId, string $league, int $season): array
    {
        $codes = [];
        $team = static function (array $t) use (&$codes): ?array {
            $id = (int) ($t['id'] ?? 0);
            $name = (string) ($t['name'] ?? '');
            if ($id <= 0 || $name === '') {
                return null;
            }
            if (! isset($codes[$id])) {
                $code = self::clubCode($name) ?: 'T' . $id;
                $base = $code;
                for ($n = 2; in_array($code, $codes, true); $n++) {
                    $code = substr($base, 0, 2) . $n;
                }
                $codes[$id] = $code;
            }

            return ['code' => $codes[$id], 'name' => $name];
        };

        $finished = [];
        $upcoming = [];
        $horizon = time() + 14 * 86400;
        foreach ($this->get(self::SOCCER_BASE . 'fixtures?league=' . $leagueId . '&season=' . $season) as $f) {
            $status = (string) ($f['fixture']['status']['short'] ?? '');
            $h = $team((array) ($f['teams']['home'] ?? []));
            $a = $team((array) ($f['teams']['away'] ?? []));
            if (in_array($status, self::SOCCER_FINISHED, true)) {
                $finished[] = ['home' => $h, 'away' => $a, 'hg' => $f['goals']['home'] ?? null, 'ag' => $f['goals']['away'] ?? null];
            } elseif (in_array($status, self::SOCCER_UPCOMING, true)) {
                $ts = (int) ($f['fixture']['timestamp'] ?? 0);
                if ($ts > 0 && $ts <= $horizon) {
                    $upcoming[] = ['home' => $h, 'away' => $a, 'when' => $ts];
                }
            }
        }

        return $this->saver->saveSoccer($league, $finished, $upcoming, self::PROVIDER, self::SOCCER_ATTRIBUTION);
    }

    // ---------------------------------------------------------------- College football

    /**
     * NCAA football team ratings from this season's results: points scored,
     * points allowed and scoring margin per game (one request).
     *
     * @return array<string,mixed>
     */
    public function importCollegeFootball(?int $season = null): array
    {
        $this->needKey();
        $season ??= KeyedLeagueImporter::cfbSeason();

        $teams = [];
        foreach ($this->get(self::AF_BASE . 'games?league=' . self::NCAA_LEAGUE . '&season=' . $season) as $g) {
            if (! in_array((string) ($g['game']['status']['short'] ?? ''), self::AF_FINISHED, true)) {
                continue;
            }
            $hs = $g['scores']['home']['total'] ?? null;
            $as = $g['scores']['away']['total'] ?? null;
            $h = $g['teams']['home'] ?? [];
            $a = $g['teams']['away'] ?? [];
            if ($hs === null || $as === null || ! isset($h['id'], $a['id'])) {
                continue;
            }
            foreach ([[$h, (int) $hs, (int) $as], [$a, (int) $as, (int) $hs]] as [$t, $for, $against]) {
                $id = (int) $t['id'];
                $teams[$id] ??= ['name' => (string) ($t['name'] ?? ''), 'gp' => 0, 'pf' => 0, 'pa' => 0];
                $teams[$id]['gp']++;
                $teams[$id]['pf'] += $for;
                $teams[$id]['pa'] += $against;
            }
        }

        $now = date('Y-m-d H:i:s');
        $rows = [];
        $used = [];
        foreach ($teams as $id => $t) {
            if ($t['gp'] < 4 || $t['name'] === '') {
                continue; // too few games to rate
            }
            $code = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $t['name']) ?? '', 0, 6)) ?: 'T' . $id;
            for ($n = 2; isset($used[$code]); $n++) {
                $code = substr($code, 0, 5) . $n;
            }
            $used[$code] = true;
            $pf = $t['pf'] / $t['gp'];
            $pa = $t['pa'] / $t['gp'];
            $rows[] = [
                'sport' => 'NCAAF', 'team' => $code, 'team_name' => mb_substr($t['name'], 0, 64), 'conference' => '',
                'ap_rank' => null, 'off_rating' => round($pf, 2), 'def_rating' => round($pa, 2), 'net_rating' => round($pf - $pa, 2),
                'tempo_pace' => 68.5, 'home_court_adv_pts' => 2.5, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        if (count($rows) < 50) {
            throw new RuntimeException('API-Sports college football returned ' . count($rows) . ' teams with 4+ finished games for ' . $season . '; keeping the old data');
        }

        return ['status' => 'PASS', 'season' => $season] + $this->saver->saveCollegeFootball($rows, self::PROVIDER, self::CFB_ATTRIBUTION);
    }

    // ---------------------------------------------------------------- helpers

    private function needKey(): void
    {
        if (! $this->hasKey()) {
            throw new RuntimeException(self::ENV_KEY . ' is not set in .env');
        }
    }

    /** @return list<array<string,mixed>> the "response" list */
    private function get(string $url): array
    {
        if ($this->pauseMs > 0) {
            usleep($this->pauseMs * 1000);
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        $data = ($this->fetch)($url, ['x-apisports-key' => $this->key]);
        $errors = $data['errors'] ?? [];
        if (is_array($errors) && $errors !== []) {
            $msg = [];
            foreach ($errors as $k => $v) {
                $msg[] = (is_string($k) ? $k . ': ' : '') . (is_scalar($v) ? (string) $v : (string) json_encode($v));
            }
            throw new RuntimeException('API-Sports (' . $host . ') said: ' . implode('; ', $msg));
        }

        return array_values((array) ($data['response'] ?? []));
    }
}
