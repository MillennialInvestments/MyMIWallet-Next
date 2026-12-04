<?php

declare(strict_types=1);

namespace App\Modules\Sports\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * Paper-trading standings for the prediction markets hub.
 *
 * Every number comes from users' own settled paper trades (virtual credits
 * only). There are no prizes, entry fees or cash. Names are masked so one
 * user's account id or username is never shown to another user.
 */
class GamificationLeaderboardService
{
    public const TABLE = 'bf_sports_gamified_leaderboard';

    /** Seasonal key used by the XP table since it was created. */
    public const SEASON_KEY = 2025;

    /** Rows an earlier build seeded with invented traders. */
    public const SEEDED_USERNAMES = ['AlphaSharp_99', 'QuantVigCrusher', 'SatoshiProphet', 'GoldilocksTrader', 'CryptoKelly_X'];

    public function __construct(private readonly BaseConnection $db)
    {
    }

    public function tablesReady(): bool
    {
        return $this->db->tableExists(self::TABLE, false);
    }

    /** Removes the invented traders an earlier build seeded. Returns rows removed. */
    public function removeSeededRows(): int
    {
        if (! $this->tablesReady()) {
            return 0;
        }
        $this->db->table(self::TABLE)->whereIn('username', self::SEEDED_USERNAMES)->where('user_id >=', 1001)->where('user_id <=', 1005)->delete();

        return (int) $this->db->affectedRows();
    }

    /** Kept for callers from earlier builds; seeds nothing now. */
    public function ensureSampleLeaderboard(): void
    {
    }

    /**
     * Standings from settled paper trades: best ROI first (minimum one settled
     * trade), then XP.
     *
     * @return list<array<string,mixed>>
     */
    public function getLeaderboard(int $limit = 50, int $viewerId = 0): array
    {
        $rows = $this->standings();
        $rows = array_values(array_filter($rows, static fn ($r) => $r['settled'] > 0));
        usort($rows, static fn ($a, $b) => [$b['net_roi_pct'], $b['xp_points']] <=> [$a['net_roi_pct'], $a['xp_points']]);

        $out = [];
        foreach (array_slice($rows, 0, max(1, $limit)) as $i => $r) {
            $r['rank'] = $i + 1;
            $r['username'] = $r['user_id'] === $viewerId ? 'You' : self::maskName($r['user_id']);
            $r['is_viewer'] = $r['user_id'] === $viewerId;
            $out[] = $r;
        }

        return $out;
    }

    public function getUserPrestige(int $userId, ?string $username = null): array
    {
        return $this->getUserStats($userId, $username);
    }

    /** No tournaments or prizes are offered. */
    public function getWeeklyTournamentInfo(): array
    {
        return [];
    }

    /** No tournaments or prizes are offered. */
    public function getWeeklyContest(): array
    {
        return [];
    }

    /**
     * The viewer's own paper-trading record.
     *
     * @return array<string,mixed>
     */
    public function getUserStats(int $userId, ?string $username = null): array
    {
        $blank = [
            'user_id' => $userId, 'username' => $username ?? 'You', 'trades' => 0, 'open' => 0, 'settled' => 0,
            'won_predictions' => 0, 'lost_predictions' => 0, 'win_rate_pct' => 0.0, 'net_roi_pct' => 0.0,
            'staked' => 0.0, 'returned' => 0.0, 'xp_points' => 0, 'current_streak' => 0, 'best_streak' => 0,
            'rank' => null, 'ranked_users' => 0,
        ];
        if ($userId <= 0) {
            return $blank;
        }
        $all = $this->standings($userId);
        $mine = null;
        foreach ($all as $r) {
            if ($r['user_id'] === $userId) {
                $mine = $r;
            }
        }
        $ranked = array_values(array_filter($this->standings(), static fn ($r) => $r['settled'] > 0));
        $mine = array_merge($blank, $mine ?? [], ['username' => $username ?? 'You']);
        $mine['ranked_users'] = count($ranked);
        if ($mine['settled'] > 0) {
            $better = 0;
            foreach ($ranked as $r) {
                if ([$r['net_roi_pct'], $r['xp_points']] > [$mine['net_roi_pct'], $mine['xp_points']]) {
                    $better++;
                }
            }
            $mine['rank'] = $better + 1;
        }

        return $mine;
    }

    public static function maskName(int $userId): string
    {
        return 'Trader ' . strtoupper(substr(hash('sha256', 'mymi-paper-' . $userId), 0, 5));
    }

    /**
     * Per-user totals from paper orders.
     *
     * @return list<array<string,mixed>>
     */
    private function standings(?int $onlyUser = null): array
    {
        $to = PredictionMarketsService::T_ORDERS;
        if (! $this->db->tableExists($to, false) || ! $this->db->fieldExists('is_paper_trade', $to)) {
            return [];
        }
        $b = $this->db->table($to)->select('user_id, status, total_amount_usd, settled_payout, updated_at')->where('is_paper_trade', 1);
        if ($onlyUser !== null) {
            $b->where('user_id', $onlyUser);
        }
        $orders = $b->orderBy('updated_at', 'ASC')->orderBy('id', 'ASC')->get()->getResultArray();

        $xp = [];
        if ($this->tablesReady()) {
            $xq = $this->db->table(self::TABLE)->select('user_id, xp_points')->where('season_year', self::SEASON_KEY);
            if ($onlyUser !== null) {
                $xq->where('user_id', $onlyUser);
            }
            foreach ($xq->get()->getResultArray() as $r) {
                $xp[(int) $r['user_id']] = (int) $r['xp_points'];
            }
        }

        $users = [];
        foreach ($orders as $o) {
            $u = (int) $o['user_id'];
            $users[$u] ??= ['user_id' => $u, 'trades' => 0, 'open' => 0, 'settled' => 0, 'won_predictions' => 0, 'lost_predictions' => 0,
                'staked' => 0.0, 'returned' => 0.0, 'current_streak' => 0, 'best_streak' => 0];
            $r = &$users[$u];
            $r['trades']++;
            if ($o['status'] === 'confirmed') {
                $r['open']++;
            } elseif (in_array($o['status'], ['won', 'lost'], true)) {
                $r['settled']++;
                $r['staked'] += (float) $o['total_amount_usd'];
                $r['returned'] += (float) $o['settled_payout'];
                if ($o['status'] === 'won') {
                    $r['won_predictions']++;
                    $r['current_streak']++;
                    $r['best_streak'] = max($r['best_streak'], $r['current_streak']);
                } else {
                    $r['lost_predictions']++;
                    $r['current_streak'] = 0;
                }
            }
            unset($r);
        }

        $out = [];
        foreach ($users as $u => $r) {
            $r['win_rate_pct'] = $r['settled'] > 0 ? round($r['won_predictions'] / $r['settled'] * 100, 1) : 0.0;
            $r['net_roi_pct'] = $r['staked'] > 0 ? round(($r['returned'] - $r['staked']) / $r['staked'] * 100, 1) : 0.0;
            $r['xp_points'] = $xp[$u] ?? 0;
            $out[] = $r;
        }

        return $out;
    }
}
