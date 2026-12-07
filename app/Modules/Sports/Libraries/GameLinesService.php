<?php

declare(strict_types=1);

namespace App\Modules\Sports\Libraries;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Moneyline, spread and total prices from The Odds API (free plan) for NFL,
 * NBA, NHL and college basketball, and a simple scoring model for each game.
 *
 * Budget: the events list is free, so a sport is only priced when it has a game
 * in the next 36 hours. Each priced sport costs one credit per market (3, or 2
 * for NHL), and the run stops before remaining credits drop under --reserve.
 *
 * Model: each team's points (goals) scored and allowed per game this season.
 * Projected home score = (home scored + away allowed) / 2 + half the home edge,
 * and the same for the away side. Chances come from a normal curve around the
 * projected margin and total, then are blended 50/50 with the books' no-vig
 * price so a simple model can't claim large edges on its own. A pick needs at
 * least a 3-point edge over the price and positive expected value.
 *
 * Team stats (free, no key): ESPN standings for NFL and NBA, the NHL's own
 * standings API, and our CollegeBasketballData ratings for college basketball.
 * Analytics only; nothing places a bet.
 */
final class GameLinesService
{
    public const T_GAMES = 'bf_sports_games';
    public const T_LINES = 'bf_sports_game_lines';
    public const ODDS_BASE = 'https://api.the-odds-api.com/v4/sports/';
    public const BOOKMAKERS = ['draftkings', 'fanduel'];
    public const MIN_EDGE = 0.03;
    public const MODEL_WEIGHT = 0.5;

    /** our code => Odds API key, markets, home edge (points), margin and total spread (sigma) */
    public const SPORTS = [
        'NFL'   => ['key' => 'americanfootball_nfl', 'markets' => ['h2h', 'spreads', 'totals'], 'hfa' => 1.5, 'sd_margin' => 13.5, 'sd_total' => 13.8, 'unit' => 'pts'],
        'NBA'   => ['key' => 'basketball_nba', 'markets' => ['h2h', 'spreads', 'totals'], 'hfa' => 2.5, 'sd_margin' => 12.5, 'sd_total' => 18.0, 'unit' => 'pts'],
        'NHL'   => ['key' => 'icehockey_nhl', 'markets' => ['h2h', 'totals'], 'hfa' => 0.2, 'sd_margin' => 2.4, 'sd_total' => 2.3, 'unit' => 'goals'],
        'NCAAB' => ['key' => 'basketball_ncaab', 'markets' => ['h2h', 'spreads', 'totals'], 'hfa' => 3.0, 'sd_margin' => 11.0, 'sd_total' => 16.0, 'unit' => 'pts'],
    ];

    public const ESPN = [
        'NFL' => 'https://site.api.espn.com/apis/v2/sports/football/nfl/standings',
        'NBA' => 'https://site.api.espn.com/apis/v2/sports/basketball/nba/standings',
    ];

    /** @var callable(string):array{status:int, body:string, headers:array<string,string>} */
    private $http;

    private readonly OddsApiBudget $budget;

    public function __construct(private readonly BaseConnection $db, private readonly string $apiKey = '', ?callable $http = null, ?OddsApiBudget $budget = null)
    {
        $this->budget = $budget ?? OddsApiBudget::fromEnv($db);
        $this->http = $http ?? static function (string $url): array {
            $client = \Config\Services::curlrequest(['timeout' => 30, 'connect_timeout' => 10, 'http_errors' => false]);
            try {
                $res = $client->get($url, ['allow_redirects' => ['max' => 3], 'headers' => ['User-Agent' => 'MyMIWallet-SportsGameLines/1.0', 'Accept' => 'application/json']]);
            } catch (\Throwable $e) {
                // Never echo the URL: it can carry the API key.
                throw new RuntimeException('Request to ' . (string) parse_url($url, PHP_URL_HOST) . ' failed: ' . preg_replace('/apiKey=[^&\s]+/', 'apiKey=***', $e->getMessage()));
            }

            $headers = [];
            foreach (['x-requests-remaining', 'x-requests-used', 'x-requests-last'] as $h) {
                $headers[$h] = $res->hasHeader($h) ? $res->getHeaderLine($h) : '';
            }

            return ['status' => $res->getStatusCode(), 'body' => (string) $res->getBody(), 'headers' => $headers];
        };
    }

    public static function fromEnv(BaseConnection $db): self
    {
        return new self($db, trim((string) env('ODDS_API_KEY', '')));
    }

    public function tablesReady(): bool
    {
        return $this->db->tableExists(self::T_GAMES, false) && $this->db->tableExists(self::T_LINES, false);
    }

    /**
     * Prices the sports that play in the next $hours and saves lines plus projections.
     *
     * @param list<string> $sports
     * @return array<string,mixed>
     */
    public function fetch(array $sports, int $hours = 36, int $reserve = 60): array
    {
        if ($this->apiKey === '') {
            return ['status' => 'SKIP', 'reason' => 'ODDS_API_KEY not set'];
        }
        if (! $this->tablesReady()) {
            return ['status' => 'FAIL', 'reason' => 'tables_not_migrated'];
        }
        $out = ['status' => 'PASS', 'credits_remaining' => ''];
        $remaining = null;
        $to = gmdate('Y-m-d\TH:i:s\Z', time() + $hours * 3600);
        foreach ($sports as $sport) {
            $cfg = self::SPORTS[$sport] ?? null;
            if ($cfg === null) {
                continue;
            }
            try {
                $events = $this->json(self::ODDS_BASE . $cfg['key'] . '/events?' . http_build_query(['apiKey' => $this->apiKey, 'dateFormat' => 'iso', 'commenceTimeTo' => $to]), $sport);
                $soon = array_filter((array) $events['data'], static fn ($e) => strtotime((string) ($e['commence_time'] ?? '')) > time());
                if ($soon === []) {
                    $out[strtolower($sport)] = 'no games in the next ' . $hours . 'h';

                    continue;
                }
                $rem = $events['remaining'] !== '' ? (float) $events['remaining'] : $remaining;
                if ($rem !== null && $rem - count($cfg['markets']) < $reserve) {
                    $out[strtolower($sport)] = 'skipped: credit reserve';
                    $out['credits_remaining'] = (string) $rem;

                    continue;
                }
                $ok = $this->budget->allows(count($cfg['markets']), $reserve);
                if (! $ok['ok']) {
                    $out[strtolower($sport)] = 'skipped: ' . ($ok['reason'] === 'monthly_pace' ? 'monthly credit pace' : 'credit reserve');

                    continue;
                }
                $odds = $this->json(self::ODDS_BASE . $cfg['key'] . '/odds?' . http_build_query([
                    'apiKey' => $this->apiKey, 'markets' => implode(',', $cfg['markets']), 'bookmakers' => implode(',', self::BOOKMAKERS),
                    'oddsFormat' => 'american', 'dateFormat' => 'iso', 'commenceTimeTo' => $to,
                ]), $sport);
                if ($odds['remaining'] !== '') {
                    $remaining = (float) $odds['remaining'];
                    $out['credits_remaining'] = $odds['remaining'];
                }
                $ratings = [];
                try {
                    $ratings = $this->ratings($sport);
                } catch (\Throwable $e) {
                    $out[strtolower($sport) . '_model'] = 'team stats unavailable: ' . $e->getMessage();
                }
                $out[strtolower($sport)] = $this->store($sport, (array) $odds['data'], $ratings);
            } catch (\Throwable $e) {
                $out[strtolower($sport)] = 'FAIL: ' . $e->getMessage();
                $out['status'] = 'PARTIAL';
            }
        }

        return $out;
    }

    /**
     * Saves an /odds payload for one sport. Lines are replaced per game and book.
     *
     * @param array<string,array{pf:float,pa:float}> $ratings normalized team name => per-game scored/allowed
     * @return array{games:int, lines:int, modeled:int}
     */
    public function store(string $sport, array $events, array $ratings): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $cfg = self::SPORTS[$sport];
        $res = ['games' => 0, 'lines' => 0, 'modeled' => 0];
        foreach ($events as $e) {
            $id = (string) ($e['id'] ?? '');
            $home = (string) ($e['home_team'] ?? '');
            $away = (string) ($e['away_team'] ?? '');
            if ($id === '' || $home === '' || $away === '') {
                continue;
            }
            $h = self::findTeam($ratings, $home);
            $a = self::findTeam($ratings, $away);
            $proj = $h !== null && $a !== null ? self::project($h, $a, (float) $cfg['hfa']) : null;
            $game = [
                'sport' => $sport, 'event_id' => $id, 'home_team' => mb_substr($home, 0, 80), 'away_team' => mb_substr($away, 0, 80),
                'commence_time' => gmdate('Y-m-d H:i:s', strtotime((string) ($e['commence_time'] ?? '')) ?: time()),
                'proj_home' => $proj['home'] ?? null, 'proj_away' => $proj['away'] ?? null, 'updated_at' => $now,
            ];
            // An explicit event snapshot is required before replacing stored lines.
            if (! is_array($e['bookmakers'] ?? null) || ! array_is_list($e['bookmakers'])) {
                throw new RuntimeException('Invalid bookmaker snapshot');
            }
            $snapshot = [];
            foreach ($e['bookmakers'] as $bk) {
                if (! is_array($bk) || ! is_string($bk['key'] ?? null) || trim($bk['key']) === ''
                    || ! is_array($bk['markets'] ?? null) || ! array_is_list($bk['markets'])) {
                    throw new RuntimeException('Invalid bookmaker data');
                }
                $book = $bk['key'];
                foreach ($bk['markets'] as $m) {
                    if (! is_array($m) || ! is_string($m['key'] ?? null) || ! is_array($m['outcomes'] ?? null)) {
                        throw new RuntimeException('Invalid market data');
                    }
                    $row = self::lineRow($m['key'], $m['outcomes'], $home, $away);
                    if ($row === null) {
                        continue;
                    }
                    $snapshot[$book . ':' . $row['market']] = $row + [
                        'sport' => $sport, 'event_id' => $id, 'bookmaker' => $book, 'fetched_at' => $now,
                    ];
                }
            }

            if (! $this->db->transBegin()) {
                throw new RuntimeException('Cannot begin game snapshot transaction');
            }
            try {
                // Update the game row first, so concurrent writers serialize on the same event.
                $this->upsert(self::T_GAMES, ['sport' => $sport, 'event_id' => $id], $game);
                if (! $this->db->table(self::T_LINES)->where('sport', $sport)->where('event_id', $id)->delete()) {
                    throw new RuntimeException('Cannot replace game lines');
                }
                foreach ($snapshot as $row) {
                    if (! $this->db->table(self::T_LINES)->insert($row)) {
                        throw new RuntimeException('Cannot insert game line');
                    }
                }
                if (! $this->db->transStatus() || ! $this->db->transCommit()) {
                    throw new RuntimeException('Game snapshot transaction failed');
                }
            } catch (\Throwable $error) {
                $this->db->transRollback();
                throw $error;
            }

            $res['games']++;
            $res['modeled'] += $proj !== null ? 1 : 0;
            $res['lines'] += count($snapshot);
        }
        // Finished games are no longer needed.
        $old = gmdate('Y-m-d H:i:s', time() - 2 * 86400);
        $gone = array_column($this->db->table(self::T_GAMES)->select('event_id')->where('sport', $sport)->where('commence_time <', $old)->get()->getResultArray(), 'event_id');
        if ($gone !== []) {
            $this->db->table(self::T_LINES)->where('sport', $sport)->whereIn('event_id', $gone)->delete();
            $this->db->table(self::T_GAMES)->where('sport', $sport)->whereIn('event_id', $gone)->delete();
        }

        return $res;
    }

    /**
     * Upcoming games with lines, any sport, soonest first.
     *
     * @return list<array{sport:string, event_id:string, home_team:string, away_team:string, commence_time:?string, proj_home:?float, proj_away:?float}>
     */
    public function upcomingGames(): array
    {
        if (! $this->tablesReady()) {
            return [];
        }
        $rows = $this->db->table(self::T_GAMES)->where('commence_time >=', gmdate('Y-m-d H:i:s', time() - 4 * 3600))
            ->orderBy('commence_time', 'ASC')->get()->getResultArray();

        return array_map(static fn ($r) => [
            'sport' => (string) $r['sport'], 'event_id' => (string) $r['event_id'], 'home_team' => (string) $r['home_team'], 'away_team' => (string) $r['away_team'],
            'commence_time' => $r['commence_time'], 'proj_home' => $r['proj_home'] !== null ? (float) $r['proj_home'] : null, 'proj_away' => $r['proj_away'] !== null ? (float) $r['proj_away'] : null,
        ], $rows);
    }

    /**
     * Picks from stored lines: one leg per game and bet (best price across books)
     * where the blended chance beats the price by MIN_EDGE with positive EV.
     *
     * @param list<array> $games from upcomingGames()
     * @return list<array<string,mixed>>
     */
    public function legs(array $games, bool $perBook = false): array
    {
        if (! $this->tablesReady() || $games === []) {
            return [];
        }
        $lines = [];
        foreach ($this->db->table(self::T_LINES)->whereIn('event_id', array_column($games, 'event_id'))->get()->getResultArray() as $l) {
            $lines[$l['sport'] . ':' . $l['event_id']][] = $l;
        }
        $out = [];
        foreach ($games as $g) {
            if ($g['proj_home'] === null || $g['proj_away'] === null) {
                continue;
            }
            foreach (self::pickLegs($g, $lines[$g['sport'] . ':' . $g['event_id']] ?? [], $perBook) as $leg) {
                $out[] = $leg;
            }
        }

        return $out;
    }

    /**
     * @param list<array> $rows bf_sports_game_lines rows for one game
     * @return list<array<string,mixed>>
     */
    public static function pickLegs(array $g, array $rows, bool $perBook = false): array
    {
        $cfg = self::SPORTS[$g['sport']];
        $margin = $g['proj_home'] - $g['proj_away'];
        $total = $g['proj_home'] + $g['proj_away'];
        $event = $g['away_team'] . ' @ ' . $g['home_team'];

        // Every priced outcome: [kind, subject, side label, point, price, model chance, other side price, book]
        $cands = [];
        foreach ($rows as $r) {
            $hp = $r['home_price'] !== null ? (int) $r['home_price'] : null;
            $ap = $r['away_price'] !== null ? (int) $r['away_price'] : null;
            $pt = $r['point'] !== null ? (float) $r['point'] : null;
            switch ($r['market']) {
                case 'h2h':
                    $pHome = self::cdf($margin / $cfg['sd_margin']);
                    $cands[] = ['side', $g['home_team'] . ' moneyline', null, $hp, $pHome, $ap, $r['bookmaker'], 'Moneyline'];
                    $cands[] = ['side', $g['away_team'] . ' moneyline', null, $ap, 1 - $pHome, $hp, $r['bookmaker'], 'Moneyline'];
                    break;
                case 'spreads':
                    if ($pt === null) {
                        break;
                    }
                    // $pt is the home team's spread (e.g. -3.5): home covers when margin + pt > 0.
                    $pHome = self::cdf(($margin + $pt) / $cfg['sd_margin']);
                    $cands[] = ['side', $g['home_team'] . ' ' . self::signed($pt), $pt, $hp, $pHome, $ap, $r['bookmaker'], 'Spread'];
                    $cands[] = ['side', $g['away_team'] . ' ' . self::signed(-$pt), -$pt, $ap, 1 - $pHome, $hp, $r['bookmaker'], 'Spread'];
                    break;
                case 'totals':
                    if ($pt === null) {
                        break;
                    }
                    // home_price holds Over, away_price holds Under.
                    $pOver = 1 - self::cdf(($pt + 0.0 - $total) / $cfg['sd_total']);
                    $cands[] = ['total', 'Over ' . number_format($pt, 1), $pt, $hp, $pOver, $ap, $r['bookmaker'], 'Total'];
                    $cands[] = ['total', 'Under ' . number_format($pt, 1), $pt, $ap, 1 - $pOver, $hp, $r['bookmaker'], 'Total'];
                    break;
            }
        }

        $best = [];
        foreach ($cands as [$kind, $sel, $point, $price, $pModel, $other, $book, $type]) {
            if ($price === null) {
                continue;
            }
            $implied = self::implied($price);
            $fair = $other !== null ? $implied / ($implied + self::implied($other)) : $implied;
            $p = self::MODEL_WEIGHT * $pModel + (1 - self::MODEL_WEIGHT) * $fair;
            $ev = $p * LineShoppingService::decimal($price) - 1;
            if ($p - $implied < self::MIN_EDGE || $ev <= 0 || $p < 0.2 || $p > 0.85) {
                continue;
            }
            $key = $perBook ? $sel . ':' . $book : $sel;
            if (isset($best[$key]) && $best[$key]['odds'] >= $price) {
                continue; // keep the better price within the selected grouping
            }
            $best[$key] = [
                'sport'         => $g['sport'],
                'event_id'      => $g['event_id'],
                'event'         => $event,
                'commence_time' => $g['commence_time'],
                'kind'          => $kind,
                'subject'       => $kind === 'side' ? 'side:' . $g['event_id'] : 'total:' . $g['event_id'],
                'selection'     => $sel,
                'bet_type'      => $type,
                'line'          => $point,
                'odds'          => $price,
                'book'          => LineShoppingService::bookName($book),
                'book_key'      => strtolower(trim($book)),
                'model_prob'    => round($p, 4),
                'market_prob'   => round($implied, 4),
                'ev_per_dollar' => round($ev, 4),
                'why'           => sprintf('Projected %s %.1f, %s %.1f %s', $g['away_team'], $g['proj_away'], $g['home_team'], $g['proj_home'], $cfg['unit']),
                'url'           => null,
            ];
        }

        return array_values($best);
    }

    /**
     * Per-game scored/allowed for every team in a league, keyed by normalized name.
     *
     * @return array<string,array{pf:float,pa:float,name:string}>
     */
    public function ratings(string $sport): array
    {
        $out = [];
        if (isset(self::ESPN[$sport])) {
            $data = $this->json(self::ESPN[$sport])['data'];
            foreach (self::espnEntries((array) $data) as $en) {
                $stats = [];
                foreach ((array) ($en['stats'] ?? []) as $s) {
                    if (isset($s['name'])) {
                        $stats[(string) $s['name']] = is_numeric($s['value'] ?? null) ? (float) $s['value'] : null;
                    }
                }
                $games = $stats['gamesPlayed'] ?? (($stats['wins'] ?? 0) + ($stats['losses'] ?? 0) + ($stats['ties'] ?? 0));
                $pf = $stats['avgPointsFor'] ?? ($games > 0 && isset($stats['pointsFor']) ? $stats['pointsFor'] / $games : null);
                $pa = $stats['avgPointsAgainst'] ?? ($games > 0 && isset($stats['pointsAgainst']) ? $stats['pointsAgainst'] / $games : null);
                $name = (string) ($en['team']['displayName'] ?? '');
                if ($name !== '' && $pf !== null && $pa !== null && $games >= 1) {
                    $out[self::key($name)] = ['pf' => (float) $pf, 'pa' => (float) $pa, 'name' => $name];
                }
            }
        } elseif ($sport === 'NHL') {
            foreach ((array) ($this->json('https://api-web.nhle.com/v1/standings/now')['data']['standings'] ?? []) as $t) {
                $gp = (int) ($t['gamesPlayed'] ?? 0);
                $name = (string) ($t['teamName']['default'] ?? '');
                if ($gp > 0 && $name !== '') {
                    $out[self::key($name)] = ['pf' => (float) ($t['goalFor'] ?? 0) / $gp, 'pa' => (float) ($t['goalAgainst'] ?? 0) / $gp, 'name' => $name];
                }
            }
        } elseif ($sport === 'NCAAB' && $this->db->tableExists(SportsPropsService::T_COLLEGE_TEAMS, false)) {
            $rows = $this->db->table(SportsPropsService::T_COLLEGE_TEAMS)->where('sport', 'NCAAB')->get()->getResultArray();
            foreach ($rows as $r) {
                $pace = (float) ($r['tempo_pace'] ?: 68.5) / 100;
                $out[self::key((string) $r['team_name'])] = ['pf' => (float) $r['off_rating'] * $pace, 'pa' => (float) $r['def_rating'] * $pace, 'name' => (string) $r['team_name']];
            }
        }
        if (count($out) < 8) {
            throw new RuntimeException('only ' . count($out) . ' teams with stats');
        }

        return $out;
    }

    /** @return array{home:float, away:float} */
    public static function project(array $home, array $away, float $hfa): array
    {
        return [
            'home' => round(($home['pf'] + $away['pa']) / 2 + $hfa / 2, 2),
            'away' => round(($away['pf'] + $home['pa']) / 2 - $hfa / 2, 2),
        ];
    }

    /** Lowercase letters and digits only, accents removed: "Montréal Canadiens" => "montrealcanadiens". */
    public static function key(string $name): string
    {
        $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) : $name;

        return (string) preg_replace('/[^a-z0-9]/', '', strtolower($ascii !== '' ? $ascii : $name));
    }

    /** Exact name, else a unique match on the nickname ("LA Clippers" vs "Los Angeles Clippers"). */
    public static function findTeam(array $ratings, string $name): ?array
    {
        $k = self::key($name);
        if (isset($ratings[$k])) {
            return $ratings[$k];
        }
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $nick = self::key((string) end($parts));
        if ($nick === '') {
            return null;
        }
        $hits = array_filter($ratings, static fn ($r) => str_ends_with(self::key($r['name']), $nick));

        return count($hits) === 1 ? reset($hits) : null;
    }

    public static function cdf(float $z): float
    {
        return TeamMatchupCalculator::stdNormCdf($z);
    }

    private static function implied(int $american): float
    {
        return $american > 0 ? 100 / ($american + 100) : abs($american) / (abs($american) + 100);
    }

    private static function signed(float $v): string
    {
        return ($v > 0 ? '+' : '') . rtrim(rtrim(number_format($v, 1), '0'), '.');
    }

    /** @return array{market:string, point:?float, home_price:?int, away_price:?int}|null */
    private static function lineRow(string $market, array $outcomes, string $home, string $away): ?array
    {
        $by = [];
        foreach ($outcomes as $o) {
            $by[(string) ($o['name'] ?? '')] = $o;
        }
        $price = static fn ($o) => isset($o['price']) && is_numeric($o['price']) ? (int) $o['price'] : null;

        return match ($market) {
            'h2h'     => isset($by[$home], $by[$away]) ? ['market' => 'h2h', 'point' => null, 'home_price' => $price($by[$home]), 'away_price' => $price($by[$away])] : null,
            'spreads' => isset($by[$home], $by[$away], $by[$home]['point']) ? ['market' => 'spreads', 'point' => (float) $by[$home]['point'], 'home_price' => $price($by[$home]), 'away_price' => $price($by[$away])] : null,
            'totals'  => isset($by['Over'], $by['Under'], $by['Over']['point']) ? ['market' => 'totals', 'point' => (float) $by['Over']['point'], 'home_price' => $price($by['Over']), 'away_price' => $price($by['Under'])] : null,
            default   => null,
        };
    }

    /** @return list<array> every standings entry, however deep ESPN nests conferences/divisions */
    private static function espnEntries(array $node): array
    {
        $out = [];
        if (isset($node['standings']['entries']) && is_array($node['standings']['entries'])) {
            $out = $node['standings']['entries'];
        }
        foreach ((array) ($node['children'] ?? []) as $child) {
            if (is_array($child)) {
                array_push($out, ...self::espnEntries($child));
            }
        }

        return $out;
    }

    private function upsert(string $table, array $where, array $row): void
    {
        if ($this->db->table($table)->where($where)->countAllResults() > 0) {
            $ok = $this->db->table($table)->where($where)->update($row);
        } else {
            $ok = $this->db->table($table)->insert($row);
        }
        if (! $ok) {
            throw new RuntimeException('Game snapshot write failed');
        }
    }

    /** @return array{data:mixed, remaining:string} */
    private function json(string $url, ?string $sport = null): array
    {
        $res = ($this->http)($url);
        $host = (string) parse_url($url, PHP_URL_HOST);
        if ($host === (string) parse_url(self::ODDS_BASE, PHP_URL_HOST)) {
            $this->budget->record('gamelines', $sport, (array) ($res['headers'] ?? []));
        }
        if ($res['status'] !== 200) {
            throw new RuntimeException('HTTP ' . $res['status'] . ' from ' . $host);
        }
        $data = json_decode($res['body'], true);
        if (! is_array($data)) {
            throw new RuntimeException('response from ' . $host . ' was not JSON');
        }

        return ['data' => $data, 'remaining' => (string) ($res['headers']['x-requests-remaining'] ?? '')];
    }
}
