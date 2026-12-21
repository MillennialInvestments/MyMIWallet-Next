<?php

declare(strict_types=1);

namespace App\Modules\Sports\Libraries;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Real prediction market prices from the public, keyless read APIs of
 * Polymarket (Gamma) and Kalshi. Read-only: nothing is traded or signed.
 *
 * sync() keeps bf_sports_prediction_markets in step with the most traded open
 * markets, settles paper trades on markets that have resolved, and retires the
 * illustrative markets that earlier builds seeded.
 *
 * Market status values:
 *   active        listed on the hub (in the latest top-N pull)
 *   tracked       still open at the source but no longer top-N; kept only
 *                 because a paper trade references it
 *   closed        past its close time without a result yet
 *   resolved_yes / resolved_no
 *   delisted      an old illustrative market (never real)
 */
final class PredictionMarketsFeed
{
    public const POLYMARKET_URL = 'https://gamma-api.polymarket.com/markets?active=true&closed=false&archived=false&limit=%d&order=volume24hr&ascending=false';
    public const POLYMARKET_ONE = 'https://gamma-api.polymarket.com/markets?slug=%s';
    public const KALSHI_EVENTS  = 'https://api.elections.kalshi.com/trade-api/v2/events?status=open&with_nested_markets=true&limit=200';
    public const KALSHI_ONE     = 'https://api.elections.kalshi.com/trade-api/v2/markets/%s';
    public const ATTRIBUTION    = 'Prices: Polymarket and Kalshi public market data';

    /** Markets seeded by earlier builds with made-up prices. */
    public const ILLUSTRATIVE_IDS = [
        'poly-fed-rate-cut-q1', 'poly-btc-125k', 'kalshi-cpi-yoy-sub25',
        'poly-chiefs-superbowl-repeat', 'poly-celtics-nba-champs', 'poly-ai-swebench-75',
    ];

    public const CATEGORIES = ['Politics', 'Finance & Macro', 'Crypto', 'Sports', 'Esports', 'Tech & AI', 'Culture', 'Other'];

    /** @var callable(string):array{status:int, body:string} */
    private $http;

    private ?array $columns = null;

    public function __construct(private readonly BaseConnection $db, ?callable $http = null)
    {
        $this->http = $http ?? static function (string $url): array {
            $client = \Config\Services::curlrequest(['timeout' => 30, 'connect_timeout' => 10, 'http_errors' => false]);
            $res = $client->get($url, ['headers' => ['User-Agent' => 'MyMIWallet-Markets/1.0', 'Accept' => 'application/json']]);

            return ['status' => $res->getStatusCode(), 'body' => (string) $res->getBody()];
        };
    }

    public function tablesReady(): bool
    {
        return $this->db->tableExists(PredictionMarketsService::T_MARKETS, false)
            && $this->db->tableExists(PredictionMarketsService::T_ORDERS, false);
    }

    /**
     * @return array{polymarket:int, kalshi:int, delisted:int, settled:int, refunded:int, closed:int, errors:list<string>}
     */
    public function sync(int $perProvider = 40): array
    {
        $out = ['polymarket' => 0, 'kalshi' => 0, 'delisted' => 0, 'settled' => 0, 'refunded' => 0, 'closed' => 0, 'errors' => []];
        if (! $this->tablesReady()) {
            $out['errors'][] = 'prediction market tables are missing';

            return $out;
        }
        $perProvider = max(5, min(100, $perProvider));

        (new GamificationLeaderboardService($this->db))->removeSeededRows();
        $r = $this->retireIllustrative();
        $out['delisted'] = $r['delisted'];
        $out['refunded'] = $r['refunded'];

        foreach (['polymarket' => fn () => $this->fetchPolymarket($perProvider), 'kalshi' => fn () => $this->fetchKalshi($perProvider)] as $provider => $fetch) {
            try {
                $markets = $fetch();
            } catch (\Throwable $e) {
                $out['errors'][] = $provider . ': ' . $e->getMessage();
                continue; // keep the previous prices for this provider
            }
            if ($markets === []) {
                $out['errors'][] = $provider . ': no open markets returned';
                continue;
            }
            $seen = [];
            foreach ($markets as $m) {
                $this->upsert($m);
                $seen[] = $m['external_id'];
            }
            $out[$provider] = count($seen);
            // Anything previously listed for this provider but not in the new top list drops off the grid.
            $this->db->table(PredictionMarketsService::T_MARKETS)
                ->where('provider', $provider)->where('status', 'active')->whereNotIn('external_id', $seen)
                ->update(['status' => 'tracked', 'updated_at' => date('Y-m-d H:i:s')]);
        }

        $s = $this->settleOpenPaperTrades();
        $out['settled'] = $s['settled'];
        $out['closed'] = $s['closed'];
        $out['errors'] = array_merge($out['errors'], $s['errors']);

        return $out;
    }

    /** @return list<array<string,mixed>> */
    public function fetchPolymarket(int $limit): array
    {
        $rows = $this->json(sprintf(self::POLYMARKET_URL, min(100, $limit * 2)));
        $out = [];
        foreach ($rows as $m) {
            $n = is_array($m) ? self::normalizePolymarket($m) : null;
            if ($n !== null && $n['resolved_outcome'] === null && $n['status'] === 'active') {
                $out[] = $n;
            }
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /** @return list<array<string,mixed>> */
    public function fetchKalshi(int $limit): array
    {
        $data = $this->json(self::KALSHI_EVENTS);
        $out = [];
        foreach ((array) ($data['events'] ?? []) as $event) {
            if (is_array($event)) {
                foreach (self::normalizeKalshiEvent($event) as $n) {
                    if ($n['status'] === 'active') {
                        $out[] = $n;
                    }
                }
            }
        }
        usort($out, static fn ($a, $b) => $b['volume_usd_24h'] <=> $a['volume_usd_24h']);

        return array_slice($out, 0, $limit);
    }

    /** Gamma market => our row, or null for non-binary or unpriced markets. */
    public static function normalizePolymarket(array $m): ?array
    {
        $outcomes = self::jsonList($m['outcomes'] ?? null);
        $prices = self::jsonList($m['outcomePrices'] ?? null);
        $slug = trim((string) ($m['slug'] ?? ''));
        $question = trim((string) ($m['question'] ?? ''));
        if ($slug === '' || $question === '' || count($outcomes) !== 2 || count($prices) !== 2) {
            return null;
        }
        if (strtolower((string) $outcomes[0]) !== 'yes' || strtolower((string) $outcomes[1]) !== 'no') {
            return null;
        }
        $yes = (float) $prices[0];
        $no = (float) $prices[1];
        $closed = ! empty($m['closed']);
        $resolved = null;
        if ($closed && $yes >= 0.99) {
            $resolved = 'YES';
        } elseif ($closed && $no >= 0.99) {
            $resolved = 'NO';
        }
        if ($resolved === null && ($yes <= 0.0 || $yes >= 1.0)) {
            return null;
        }
        $eventSlug = '';
        if (isset($m['events'][0]['slug']) && is_string($m['events'][0]['slug'])) {
            $eventSlug = $m['events'][0]['slug'];
        }
        $end = self::utc($m['endDate'] ?? null);

        return [
            'provider'            => 'polymarket',
            'external_id'         => substr($slug, 0, 128),
            'category'            => self::categorize($question . ' ' . $slug . ' ' . (string) ($m['category'] ?? '')),
            'title'               => mb_substr($question, 0, 255),
            'description'         => mb_substr(trim((string) ($m['description'] ?? '')), 0, 600),
            'yes_price'           => round($yes, 4),
            'no_price'            => round($no, 4),
            'volume_usd_24h'      => round((float) ($m['volume24hr'] ?? 0), 2),
            'total_liquidity_usd' => round((float) ($m['liquidityNum'] ?? $m['liquidity'] ?? 0), 2),
            'resolution_date'     => $end,
            'chain'               => 'polygon',
            'contract_address'    => isset($m['conditionId']) ? substr((string) $m['conditionId'], 0, 128) : null,
            'source_url'          => 'https://polymarket.com/' . ($eventSlug !== '' ? 'event/' . rawurlencode($eventSlug) : 'market/' . rawurlencode($slug)),
            'resolved_outcome'    => $resolved,
            'status'              => $resolved !== null ? 'resolved_' . strtolower($resolved) : ($closed ? 'closed' : 'active'),
        ];
    }

    /** @return list<array<string,mixed>> */
    public static function normalizeKalshiEvent(array $event): array
    {
        $markets = array_values(array_filter((array) ($event['markets'] ?? []), 'is_array'));
        $eventTitle = trim((string) ($event['title'] ?? ''));
        $series = strtolower(trim((string) ($event['series_ticker'] ?? '')));
        $out = [];
        foreach ($markets as $mk) {
            $n = self::normalizeKalshiMarket($mk, $eventTitle, (string) ($event['category'] ?? ''), $series, count($markets) > 1);
            if ($n !== null) {
                $out[] = $n;
            }
        }

        return $out;
    }

    public static function normalizeKalshiMarket(array $mk, string $eventTitle = '', string $category = '', string $series = '', bool $multi = false): ?array
    {
        $ticker = trim((string) ($mk['ticker'] ?? ''));
        if ($ticker === '' || str_starts_with(strtoupper($ticker), 'KXMVE') || ! empty($mk['mve_collection_ticker'])) {
            return null; // multi-leg parlay bundles, not single events
        }
        $title = trim((string) ($mk['title'] ?? ''));
        $sub = trim((string) ($mk['yes_sub_title'] ?? $mk['subtitle'] ?? ''));
        if ($title === '') {
            $title = $eventTitle;
        }
        if ($multi && $sub !== '' && stripos($title, $sub) === false) {
            $title .= ': ' . $sub;
        }
        if ($title === '') {
            return null;
        }

        $result = strtolower(trim((string) ($mk['result'] ?? '')));
        $state = strtolower(trim((string) ($mk['status'] ?? '')));
        $resolved = in_array($result, ['yes', 'no'], true) && in_array($state, ['settled', 'finalized', 'determined'], true) ? strtoupper($result) : null;

        $bid = self::dollars($mk, 'yes_bid');
        $ask = self::dollars($mk, 'yes_ask');
        $last = self::dollars($mk, 'last_price');
        $yes = ($bid > 0 && $ask > 0 && $ask < 1) ? ($bid + $ask) / 2 : $last;
        if ($resolved !== null) {
            $yes = $resolved === 'YES' ? 1.0 : 0.0;
        } elseif ($yes <= 0.0 || $yes >= 1.0) {
            return null;
        }
        $volContracts = (float) ($mk['volume_24h_fp'] ?? $mk['volume_24h'] ?? 0);
        $liquidity = isset($mk['liquidity_dollars']) ? (float) $mk['liquidity_dollars'] : ((float) ($mk['liquidity'] ?? 0)) / 100;
        if ($series === '') {
            $series = strtolower((string) strtok((string) ($mk['event_ticker'] ?? $ticker), '-'));
        }
        $open = in_array($state, ['active', 'open', ''], true);

        return [
            'provider'            => 'kalshi',
            'external_id'         => substr($ticker, 0, 128),
            'category'            => self::categorize($category . ' ' . $title),
            'title'               => mb_substr($title, 0, 255),
            'description'         => mb_substr(trim((string) ($mk['rules_primary'] ?? '')), 0, 600),
            'yes_price'           => round($yes, 4),
            'no_price'            => round(1 - $yes, 4),
            // Kalshi contracts pay $1, so contracts traded x price approximates dollars traded.
            'volume_usd_24h'      => round($volContracts * max(0.01, min(0.99, $yes)), 2),
            'total_liquidity_usd' => round($liquidity, 2),
            'resolution_date'     => self::utc($mk['close_time'] ?? $mk['expiration_time'] ?? null),
            'chain'               => 'kalshi_cftc',
            'contract_address'    => null,
            'source_url'          => $series !== '' ? 'https://kalshi.com/markets/' . rawurlencode($series) : 'https://kalshi.com/',
            'resolved_outcome'    => $resolved,
            'status'              => $resolved !== null ? 'resolved_' . strtolower($resolved) : ($open ? 'active' : 'closed'),
        ];
    }

    public static function categorize(string $text): string
    {
        $t = ' ' . strtolower($text) . ' ';
        $rules = [
            'Sports'          => ['nfl', 'nba', 'mlb', 'nhl', 'super bowl', 'world series', 'stanley cup', 'premier league', 'champions league', ' fc ', 'ufc', 'f1 ', 'grand prix', 'tennis', 'golf', 'ncaa', 'heisman', ' vs. ', ' vs ', 'match', 'sports'],
            'Crypto'          => ['bitcoin', 'btc', 'ethereum', ' eth ', 'solana', 'crypto', 'xrp', 'dogecoin', 'stablecoin'],
            'Finance & Macro' => ['fed ', 'federal reserve', 'fomc', 'interest rate', 'cpi', 'inflation', 'gdp', 'recession', 'unemployment', 's&p', 'nasdaq', 'stock', 'treasury', 'tariff', 'economics', 'financials', 'companies', 'oil price', 'gas price'],
            'Tech & AI'       => [' ai ', 'openai', 'anthropic', 'gpt', 'gemini', 'apple', 'nvidia', 'tesla', 'spacex', 'science and technology', 'tech'],
            'Politics'        => ['election', 'president', 'trump', 'senate', 'house ', 'congress', 'governor', 'mayor', 'prime minister', 'politics', 'elections', 'supreme court', 'nominee', 'cabinet', 'war', 'ceasefire', 'world'],
            'Culture'         => ['movie', 'oscar', 'grammy', 'album', 'box office', 'song', 'tiktok', 'youtube', 'netflix', 'entertainment', 'time person of the year'],
        ];
        foreach ($rules as $cat => $words) {
            foreach ($words as $w) {
                if (str_contains($t, $w)) {
                    return $cat;
                }
            }
        }

        return 'Other';
    }

    /**
     * Earlier builds seeded six markets with made-up prices. Hide them and give
     * back the virtual credits of any paper trade still open on them.
     *
     * @return array{delisted:int, refunded:int}
     */
    public function retireIllustrative(): array
    {
        $tm = PredictionMarketsService::T_MARKETS;
        $ids = array_map('intval', array_column(
            $this->db->table($tm)->select('id')->whereIn('external_id', self::ILLUSTRATIVE_IDS)->where('status !=', 'delisted')->get()->getResultArray(),
            'id'
        ));
        if ($ids === []) {
            return ['delisted' => 0, 'refunded' => 0];
        }
        $refunded = 0;
        foreach ($this->openPaperOrders($ids) as $o) {
            $this->closeOrder($o, 'void', (float) $o['total_amount_usd']);
            $refunded++;
        }
        $this->db->table($tm)->whereIn('id', $ids)->update(['status' => 'delisted', 'updated_at' => date('Y-m-d H:i:s')]);

        return ['delisted' => count($ids), 'refunded' => $refunded];
    }

    /**
     * Settles open paper trades whose market has resolved at the source.
     *
     * @return array{settled:int, closed:int, errors:list<string>}
     */
    public function settleOpenPaperTrades(int $maxLookups = 40): array
    {
        $out = ['settled' => 0, 'closed' => 0, 'errors' => []];
        $tm = PredictionMarketsService::T_MARKETS;
        $marketIds = array_map('intval', array_column(
            $this->db->table(PredictionMarketsService::T_ORDERS)->distinct()->select('market_id')
                ->where('is_paper_trade', 1)->where('status', 'confirmed')->get()->getResultArray(),
            'market_id'
        ));
        if ($marketIds === []) {
            return $out;
        }
        // Least recently checked first, so a bounded number of lookups per sync
        // still reaches every outstanding market over successive runs.
        $markets = $this->db->table($tm)->whereIn('id', $marketIds)->orderBy('updated_at', 'ASC')->orderBy('id', 'ASC')->get()->getResultArray();
        $lookups = 0;
        foreach ($markets as $market) {
            $resolved = $this->col('resolved_outcome') ? ($market['resolved_outcome'] ?? null) : null;
            $isIllustrative = in_array($market['external_id'], self::ILLUSTRATIVE_IDS, true);
            if ($resolved === null && ! $isIllustrative && $market['status'] !== 'active' && $lookups < $maxLookups) {
                // Off the top list: ask the source for this one market.
                $lookups++;
                // Mark it checked now (prices and synced_at are untouched), so the next run starts further down the list.
                $this->db->table($tm)->where('id', (int) $market['id'])->update(['updated_at' => date('Y-m-d H:i:s')]);
                try {
                    $fresh = $this->fetchOne((string) $market['provider'], (string) $market['external_id']);
                    if ($fresh !== null) {
                        if ($fresh['status'] === 'active') {
                            $fresh['status'] = 'tracked';
                        }
                        $this->upsert($fresh);
                        $resolved = $fresh['resolved_outcome'];
                    }
                } catch (\Throwable $e) {
                    $out['errors'][] = $market['provider'] . ' ' . $market['external_id'] . ': ' . $e->getMessage();
                }
            }
            if ($resolved === null) {
                continue;
            }
            foreach ($this->openPaperOrders([(int) $market['id']]) as $o) {
                $won = strtoupper((string) $o['outcome']) === $resolved;
                $this->closeOrder($o, $won ? 'won' : 'lost', $won ? round((float) $o['shares_count'], 2) : 0.0);
                $out['settled']++;
            }
        }

        return $out;
    }

    /** One market from the source, normalized, or null when it no longer exists. */
    public function fetchOne(string $provider, string $externalId): ?array
    {
        if ($provider === 'polymarket') {
            $rows = $this->json(sprintf(self::POLYMARKET_ONE, rawurlencode($externalId)));
            $m = $rows[0] ?? null;

            return is_array($m) ? self::normalizePolymarket($m) : null;
        }
        if ($provider === 'kalshi') {
            $data = $this->json(sprintf(self::KALSHI_ONE, rawurlencode($externalId)));
            $m = $data['market'] ?? null;

            return is_array($m) ? self::normalizeKalshiMarket($m) : null;
        }

        return null;
    }

    /** @param array<string,mixed> $m */
    private function upsert(array $m): void
    {
        $tm = PredictionMarketsService::T_MARKETS;
        $now = date('Y-m-d H:i:s');
        $row = $m;
        $row['updated_at'] = $now;
        $row['synced_at'] = $now;
        foreach (['source_url', 'resolved_outcome', 'synced_at'] as $c) {
            if (! $this->col($c)) {
                unset($row[$c]);
            }
        }
        $existing = $this->db->table($tm)->select('id')->where('provider', $m['provider'])->where('external_id', $m['external_id'])->get()->getRowArray();
        if ($existing) {
            $this->db->table($tm)->where('id', $existing['id'])->update($row);
        } else {
            $row['created_at'] = $now;
            $this->db->table($tm)->insert($row);
        }
    }

    /** @return list<array<string,mixed>> */
    private function openPaperOrders(array $marketIds): array
    {
        return $this->db->table(PredictionMarketsService::T_ORDERS)
            ->whereIn('market_id', $marketIds)->where('is_paper_trade', 1)->where('status', 'confirmed')
            ->get()->getResultArray();
    }

    /** Marks a paper order final and credits its payout back to the paper balance. */
    private function closeOrder(array $order, string $status, float $payout): void
    {
        $updated = $this->db->table(PredictionMarketsService::T_ORDERS)
            ->where('id', $order['id'])->where('status', 'confirmed')
            ->update(['status' => $status, 'settled_payout' => $payout, 'updated_at' => date('Y-m-d H:i:s')]);
        if ($updated && $this->db->affectedRows() > 0 && $payout > 0) {
            (new SportsBetTrackerService($this->db))->updatePaperBalance((int) $order['user_id'], $payout);
        }
    }

    private function col(string $name): bool
    {
        if ($this->columns === null) {
            $this->columns = array_map(
                static fn ($f) => is_object($f) ? $f->name : $f['name'],
                $this->db->getFieldData(PredictionMarketsService::T_MARKETS)
            );
        }

        return in_array($name, $this->columns, true);
    }

    /**
     * Sync normalized esports market listings deterministically without duplicating (provider, external_id).
     *
     * @param list<array<string,mixed>> $listings
     * @return array{synced:int, skipped:int, errors:list<string>}
     */
    public function syncEsportsEvents(array $listings): array
    {
        $out = ['synced' => 0, 'skipped' => 0, 'errors' => []];
        if (! $this->tablesReady()) {
            $out['errors'][] = 'prediction market tables are missing';
            return $out;
        }

        foreach ($listings as $listing) {
            if (! is_array($listing) || empty($listing['external_id']) || ($listing['provider'] ?? '') !== 'startgg') {
                $out['skipped']++;
                continue;
            }
            $this->upsert($listing);
            $out['synced']++;
        }

        return $out;
    }

    /**
     * Fail-closed, idempotent simulated resolution for an esports prediction market.
     *
     * @param array{verified:bool, outcome:?string, reason?:string} $verification
     * @return array{status:string, settled:int, reason:string}
     */
    public function resolveEsportsMarket(string $externalId, array $verification): array
    {
        if (empty($verification['verified']) || ! in_array($verification['outcome'] ?? null, ['YES', 'NO'], true)) {
            return ['status' => 'rejected', 'settled' => 0, 'reason' => (string) ($verification['reason'] ?? 'unverified_outcome')];
        }

        $tm = PredictionMarketsService::T_MARKETS;
        $market = $this->db->table($tm)
            ->where('provider', 'startgg')
            ->where('external_id', $externalId)
            ->get()
            ->getRowArray();

        if (! $market) {
            return ['status' => 'not_found', 'settled' => 0, 'reason' => 'market_not_found'];
        }

        $outcome = (string) $verification['outcome'];
        $existingOutcome = $market['resolved_outcome'] ?? null;
        if ($existingOutcome !== null && $existingOutcome !== '') {
            if ($existingOutcome !== $outcome) {
                return ['status' => 'rejected', 'settled' => 0, 'reason' => 'conflicting_resolution'];
            }
            return ['status' => 'already_resolved', 'settled' => 0, 'reason' => 'idempotent_noop'];
        }

        $this->db->table($tm)->where('id', (int) $market['id'])->update([
            'status'           => 'resolved_' . strtolower($outcome),
            'resolved_outcome' => $outcome,
            'updated_at'       => date('Y-m-d H:i:s'),
        ]);

        $settled = 0;
        foreach ($this->openPaperOrders([(int) $market['id']]) as $order) {
            $won = strtoupper((string) $order['outcome']) === $outcome;
            $this->closeOrder($order, $won ? 'won' : 'lost', $won ? round((float) $order['shares_count'], 2) : 0.0);
            $settled++;
        }

        return ['status' => 'resolved', 'settled' => $settled, 'reason' => 'official_result_settled'];
    }

    /** @return array<mixed> */
    private function json(string $url): array
    {
        $res = ($this->http)($url);
        $status = (int) ($res['status'] ?? 0);
        if ($status !== 200) {
            throw new RuntimeException('HTTP ' . $status);
        }
        $data = json_decode((string) ($res['body'] ?? ''), true);
        if (! is_array($data)) {
            throw new RuntimeException('response was not JSON');
        }

        return $data;
    }

    /** @return list<mixed> */
    private static function jsonList(mixed $v): array
    {
        if (is_string($v)) {
            $v = json_decode($v, true);
        }

        return is_array($v) ? array_values($v) : [];
    }

    /** Kalshi sends prices as "*_dollars" strings (new) or whole cents (old). */
    private static function dollars(array $mk, string $key): float
    {
        if (isset($mk[$key . '_dollars']) && is_numeric($mk[$key . '_dollars'])) {
            return (float) $mk[$key . '_dollars'];
        }

        return isset($mk[$key]) && is_numeric($mk[$key]) ? ((float) $mk[$key]) / 100 : 0.0;
    }

    private static function utc(mixed $v): ?string
    {
        $ts = is_string($v) && $v !== '' ? strtotime($v) : false;

        return $ts ? gmdate('Y-m-d H:i:s', $ts) : null;
    }
}
