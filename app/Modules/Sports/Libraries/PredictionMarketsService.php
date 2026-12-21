<?php

declare(strict_types=1);

namespace App\Modules\Sports\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * Service managing Prediction Markets aggregation (Polymarket Web3 & Kalshi CFTC),
 * non-custodial order preparation, and on-chain outcome tracking.
 *
 * Hard Invariant: All mutations and lookups enforce fail-closed user isolation.
 * Transactions are prepared client-side for self-custody wallet signing.
 * MyMI Wallet never takes custody of funds or acts as the counterparty.
 */
class PredictionMarketsService
{
    public const T_MARKETS = 'bf_sports_prediction_markets';
    public const T_ORDERS  = 'bf_sports_prediction_orders';

    public const PLATFORM_FEE_PCT = 0.50; // 0.50% platform routing fee

    /** Paper trades need a price synced within this many hours. */
    public const MAX_PRICE_AGE_HOURS = 24;

    /** Always false until a real, approved order integration exists. */
    public static function liveOrdersEnabled(): bool
    {
        return false;
    }

    public function __construct(private readonly BaseConnection $db)
    {
    }

    public function tablesReady(): bool
    {
        return $this->db->tableExists(self::T_MARKETS, false)
            && $this->db->tableExists(self::T_ORDERS, false);
    }

    /**
     * Kept for callers from earlier builds. Markets now come only from the real
     * Polymarket and Kalshi feeds (PredictionMarketsFeed::sync), so this seeds nothing.
     */
    public function ensureSampleMarkets(): void
    {
    }

    /** Newest sync time across listed markets ("Y-m-d H:i" UTC), or null before the first sync. */
    public function lastSyncedAt(): ?string
    {
        if (! $this->tablesReady() || ! $this->db->fieldExists('synced_at', self::T_MARKETS)) {
            return null;
        }
        $row = $this->db->table(self::T_MARKETS)->selectMax('synced_at', 'last')->get()->getRowArray();

        return ! empty($row['last']) ? substr((string) $row['last'], 0, 16) : null;
    }

    /** Distinct categories among listed markets, for the filter. */
    public function activeCategories(): array
    {
        if (! $this->tablesReady()) {
            return [];
        }
        $rows = $this->db->table(self::T_MARKETS)->distinct()->select('category')->where('status', 'active')->orderBy('category', 'ASC')->get()->getResultArray();

        return array_values(array_filter(array_column($rows, 'category')));
    }

    /**
     * Lists prediction markets with optional category and provider filters.
     *
     * @return list<array<string,mixed>>
     */
    public function listMarkets(?string $category = null, ?string $provider = 'all', ?string $search = null): array
    {
        if (! $this->tablesReady()) {
            return [];
        }

        $b = $this->db->table(self::T_MARKETS)->where('status', 'active');
        if ($category !== null && $category !== 'all' && $category !== '') {
            $b->where('category', $category);
        }
        if ($provider !== null && $provider !== 'all' && $provider !== '') {
            $b->where('provider', strtolower(trim($provider)));
        }
        $cleanSearch = trim((string) ($search ?? ''));
        if ($cleanSearch !== '') {
            $b->groupStart()
                ->like('title', $cleanSearch)
                ->orLike('description', $cleanSearch)
                ->groupEnd();
        }

        return $b->orderBy('volume_usd_24h', 'DESC')->get()->getResultArray();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getMarket(int $marketId): ?array
    {
        if ($marketId <= 0 || ! $this->tablesReady()) {
            return null;
        }

        return $this->db->table(self::T_MARKETS)
            ->where('id', $marketId)
            ->get()
            ->getRowArray() ?: null;
    }

    public function prepareOrderPayload(int $userId, int $marketId, string $outcome, float $amountUsd, ?string $userWallet = null, ?float $odds = null): array
    {
        $payload = $this->prepareOrder($userId, $marketId, $outcome, $amountUsd, $userWallet);
        $payload['platform_fee_usdc'] = $payload['platform_fee_usd'];
        $payload['user_wallet'] = $userWallet ?? '';
        return $payload;
    }

    public function confirmOrderExecution(int $userId, int $orderId, string $txSignature): bool
    {
        return $this->confirmOrder($userId, $orderId, $txSignature);
    }

    /**
     * Prepares an unsigned non-custodial order payload for self-custody wallet signing.
     *
     * @return array<string,mixed>
     */
    public function prepareOrder(int $userId, int $marketId, string $outcome, float $amountUsd, ?string $userWallet = null): array
    {
        // Real-money orders stay off: this path never had a real Polymarket or
        // Kalshi integration, and it would need its own legal and money approval.
        if (! self::liveOrdersEnabled()) {
            throw new \RuntimeException('Real-money prediction orders are not available. Use paper trading with virtual credits.');
        }
        if ($userId <= 0) {
            throw new \InvalidArgumentException('Unauthenticated user cannot place prediction orders.');
        }

        $market = $this->getMarket($marketId);
        if ($market === null) {
            throw new \InvalidArgumentException('Market not found.');
        }

        $outcome = strtoupper(trim($outcome));
        if (! in_array($outcome, ['YES', 'NO'], true)) {
            $outcome = 'YES';
        }

        $price = $outcome === 'YES' ? (float) $market['yes_price'] : (float) $market['no_price'];
        $price = max(0.01, min(0.99, $price));

        $amountUsd = max(1.0, round($amountUsd, 2));
        $platformFee = round($amountUsd * (self::PLATFORM_FEE_PCT / 100.0), 4);
        $netInvestment = $amountUsd - $platformFee;
        $sharesCount = round($netInvestment / $price, 4);
        $potentialPayout = round($sharesCount * 1.00, 2); // Each winning share pays $1.00 USDC
        $potentialRoi = $amountUsd > 0 ? round((($potentialPayout - $amountUsd) / $amountUsd) * 100.0, 1) : 0.0;

        $now = date('Y-m-d H:i:s');
        $orderData = [
            'user_id'          => $userId,
            'market_id'        => $marketId,
            'outcome'          => $outcome,
            'shares_count'     => $sharesCount,
            'share_price'      => $price,
            'total_amount_usd' => $amountUsd,
            'platform_fee_usd' => $platformFee,
            'tx_signature'     => null,
            'wallet_address'   => $userWallet,
            'status'           => 'pending',
            'settled_payout'   => 0.00,
            'created_at'       => $now,
            'updated_at'       => $now,
        ];

        $this->db->table(self::T_ORDERS)->insert($orderData);
        $orderId = (int) $this->db->insertID();

        // Construct non-custodial Web3 payload for client-side signing
        $web3Payload = [
            'order_id'         => $orderId,
            'market_title'     => $market['title'],
            'chain'            => $market['chain'],
            'contract_address' => $market['contract_address'],
            'outcome'          => $outcome,
            'price_cents'      => (int) round($price * 100),
            'shares'           => $sharesCount,
            'amount_usdc'      => $amountUsd,
            'platform_fee_usd' => $platformFee,
            'payout_usdc'      => $potentialPayout,
            'potential_roi'    => $potentialRoi,
            'unsigned_tx'      => [
                'type'             => 'prediction_order_v1',
                'to'               => $market['contract_address'] ?? '0x4bFb41d5B3570DeFd03C39a9A4D8dE6Bd8B8982E',
                'asset'            => 'USDC',
                'value_raw'        => (int) ($amountUsd * 1_000_000), // 6 decimals USDC
                'fee_recipient'    => '0x71C83D946D60dEc8B41e57c6b93EbB0bDb45A775', // MyMI Treasury
                'fee_raw'          => (int) ($platformFee * 1_000_000),
                'outcome_index'    => $outcome === 'YES' ? 0 : 1,
                'deadline'         => time() + 3600,
            ],
            'instructions'     => 'Unsigned transaction prepared. Sign and broadcast directly in self-custody wallet (Phantom/MetaMask). MyMI never touches private keys.',
        ];

        return $web3Payload;
    }

    /**
     * Confirms on-chain transaction broadcast from user self-custody wallet.
     */
    public function confirmOrder(int $userId, int $orderId, string $txSignature): bool
    {
        if ($userId <= 0 || $orderId <= 0) {
            return false;
        }

        $order = $this->db->table(self::T_ORDERS)
            ->where('id', $orderId)
            ->where('user_id', $userId)
            ->get()
            ->getRowArray();

        if ($order === null) {
            return false;
        }

        return $this->db->table(self::T_ORDERS)
            ->where('id', $orderId)
            ->where('user_id', $userId)
            ->update([
                'tx_signature' => trim($txSignature),
                'status'       => 'confirmed',
                'updated_at'   => date('Y-m-d H:i:s'),
            ]);
    }

    /**
     * Executes a virtual paper-trading order on a prediction market.
     * Deducts virtual credits, records order with is_paper_trade=1, and awards Gamification XP.
     *
     * @return array<string,mixed>
     */
    public function executePaperTrade(int $userId, int $marketId, string $outcome, float $amountCredits): array
    {
        if ($userId <= 0) {
            throw new \InvalidArgumentException('Unauthenticated user cannot place prediction orders.');
        }

        $market = $this->getMarket($marketId);
        if ($market === null) {
            throw new \InvalidArgumentException('Market not found.');
        }

        $outcome = strtoupper(trim($outcome));
        if (! in_array($outcome, ['YES', 'NO'], true)) {
            throw new \InvalidArgumentException('Pick YES or NO.');
        }

        if (! in_array((string) ($market['status'] ?? ''), ['active', 'tracked'], true)) {
            throw new \RuntimeException('This market is closed to new paper trades.');
        }
        if (! empty($market['resolution_date']) && strtotime((string) $market['resolution_date'] . ' UTC') <= time()) {
            throw new \RuntimeException('This market has passed its close time.');
        }
        if (! empty($market['synced_at']) && strtotime((string) $market['synced_at']) < time() - self::MAX_PRICE_AGE_HOURS * 3600) {
            throw new \RuntimeException('Prices for this market are out of date. Refresh prices and try again.');
        }

        $price = $outcome === 'YES' ? (float) $market['yes_price'] : (float) $market['no_price'];
        $price = max(0.01, min(0.99, $price));

        if (! is_finite($amountCredits) || $amountCredits < 1.0) {
            throw new \InvalidArgumentException('Enter at least 1 credit.');
        }
        $amountCredits = round(min($amountCredits, 100000.0), 2);

        $tracker = new SportsBetTrackerService($this->db);
        $currentBalance = $tracker->getPaperBalance($userId);

        if ($currentBalance < $amountCredits) {
            throw new \RuntimeException(sprintf('Not enough virtual credits (%.2f available, %.2f requested).', $currentBalance, $amountCredits));
        }

        $sharesCount = round($amountCredits / $price, 4);
        $potentialPayout = round($sharesCount * 1.00, 2);
        $potentialRoi = round((($potentialPayout - $amountCredits) / $amountCredits) * 100.0, 1);

        $newBalance = $tracker->updatePaperBalance($userId, -$amountCredits);

        $now = date('Y-m-d H:i:s');
        $orderData = [
            'user_id'          => $userId,
            'market_id'        => $marketId,
            'outcome'          => $outcome,
            'shares_count'     => $sharesCount,
            'share_price'      => $price,
            'total_amount_usd' => $amountCredits,
            'platform_fee_usd' => 0.0000,
            'tx_signature'     => 'PAPER_' . strtoupper(bin2hex(random_bytes(6))),
            'wallet_address'   => 'virtual://paper-account',
            'is_paper_trade'   => 1,
            'status'           => 'confirmed',
            'settled_payout'   => 0.00,
            'created_at'       => $now,
            'updated_at'       => $now,
        ];

        $this->db->table(self::T_ORDERS)->insert($orderData);
        $orderId = (int) $this->db->insertID();

        // Award Gamification XP points (15 XP per paper trade)
        $this->awardPredictionXp($userId, 15);

        return [
            'order_id'         => $orderId,
            'market_title'     => $market['title'],
            'outcome'          => $outcome,
            'price_cents'      => (int) round($price * 100),
            'shares'           => $sharesCount,
            'amount_credits'   => $amountCredits,
            'payout_credits'   => $potentialPayout,
            'potential_roi'    => $potentialRoi,
            'new_balance'      => $newBalance,
            'xp_awarded'       => 15,
            'is_paper_trade'   => true,
            'status'           => 'confirmed',
        ];
    }

    /**
     * Resolves the user's available paper trading balance.
     */
    public function getPaperBalance(int $userId): float
    {
        $tracker = new SportsBetTrackerService($this->db);
        return $tracker->getPaperBalance($userId);
    }

    /**
     * Resets paper trading balance to 1,000 virtual credits.
     */
    public function resetPaperBalance(int $userId): float
    {
        $tracker = new SportsBetTrackerService($this->db);
        return $tracker->resetPaperBalance($userId, 1000.00);
    }

    /**
     * Awards social gamification XP points to user profile.
     */
    public function awardPredictionXp(int $userId, int $xp): void
    {
        if ($userId <= 0 || ! $this->db->tableExists(GamificationLeaderboardService::TABLE, false)) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $row = $this->db->table(GamificationLeaderboardService::TABLE)
            ->where('user_id', $userId)
            ->where('season_year', GamificationLeaderboardService::SEASON_KEY)
            ->get()
            ->getRowArray();

        if ($row === null) {
            $this->db->table(GamificationLeaderboardService::TABLE)->insert([
                'user_id'           => $userId,
                'username'          => 'User_' . $userId,
                'avatar_badge'      => 'rookie',
                'tier_level'        => 1,
                'season_year'       => GamificationLeaderboardService::SEASON_KEY,
                'virtual_bankroll'  => 2500.00,
                'total_predictions' => 1,
                'won_predictions'   => 0,
                'lost_predictions'  => 0,
                'win_rate_pct'      => 0.00,
                'net_roi_pct'       => 0.00,
                'current_streak'    => 0,
                'best_streak'       => 0,
                'xp_points'         => $xp,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
        } else {
            $newXp = (int) ($row['xp_points'] ?? 0) + $xp;
            $tier = $newXp >= 15000 ? 5 : ($newXp >= 10000 ? 4 : ($newXp >= 5000 ? 3 : ($newXp >= 2000 ? 2 : 1)));
            $this->db->table(GamificationLeaderboardService::TABLE)
                ->where('id', $row['id'])
                ->update([
                    'xp_points'         => $newXp,
                    'tier_level'        => $tier,
                    'total_predictions' => (int) ($row['total_predictions'] ?? 0) + 1,
                    'updated_at'        => $now,
                ]);
        }
    }

    /**
     * Lists user prediction orders with fail-closed isolation.
     *
     * @return list<array<string,mixed>>
     */
    public function listUserOrders(int $userId, ?string $mode = 'all', ?string $tradeStatus = 'all'): array
    {
        if ($userId <= 0 || ! $this->tablesReady()) {
            return [];
        }

        $b = $this->db->table(self::T_ORDERS . ' o')
            ->select('o.*, m.title as market_title, m.category as market_category, m.provider as market_provider, m.chain as market_chain, m.yes_price as market_yes, m.no_price as market_no, m.status as market_status')
            ->join(self::T_MARKETS . ' m', 'm.id = o.market_id', 'left')
            ->where('o.user_id', $userId);

        if ($mode === 'paper') {
            $b->where('o.is_paper_trade', 1);
        } elseif ($mode === 'web3') {
            $b->where('o.is_paper_trade', 0);
        }

        if ($tradeStatus === 'open') {
            $b->where('o.status', 'confirmed');
        } elseif ($tradeStatus === 'settled') {
            $b->whereIn('o.status', ['won', 'lost', 'void']);
        }

        return $b->orderBy('o.id', 'DESC')
            ->limit(50)
            ->get()
            ->getResultArray();
    }

    /** @return list<array<string,mixed>> */
    public function listEsportsMarkets(?string $search = null): array
    {
        return $this->listMarkets('Esports', 'all', $search);
    }

    /**
     * Fail-closed guard for simulated esports market resolution.
     * Preserves liveOrdersEnabled() === false.
     *
     * @param array{verified?:bool, outcome?:?string, reason?:string} $verification
     * @return array{allowed:bool, reason:string}
     */
    public function validateSimulatedResolution(int $marketId, array $verification): array
    {
        if (self::liveOrdersEnabled()) {
            return ['allowed' => false, 'reason' => 'live_orders_must_remain_disabled'];
        }

        $market = $this->getMarket($marketId);
        if ($market === null) {
            return ['allowed' => false, 'reason' => 'market_not_found'];
        }

        if (empty($verification['verified']) || ! in_array($verification['outcome'] ?? null, ['YES', 'NO'], true)) {
            return ['allowed' => false, 'reason' => (string) ($verification['reason'] ?? 'unverified_outcome')];
        }

        $existing = $market['resolved_outcome'] ?? null;
        if ($existing !== null && $existing !== '' && $existing !== $verification['outcome']) {
            return ['allowed' => false, 'reason' => 'conflicting_resolution'];
        }

        return ['allowed' => true, 'reason' => 'ok'];
    }
}
