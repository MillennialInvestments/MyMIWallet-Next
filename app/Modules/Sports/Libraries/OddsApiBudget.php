<?php

declare(strict_types=1);

namespace App\Modules\Sports\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * Keeps The Odds API inside its free monthly allowance (500 credits, reset on
 * the 1st of each month, UTC).
 *
 * Every Odds API call, free or paid, is logged with the credits it cost and
 * what the account had left (the x-requests-* headers). Before a paid call,
 * allows() checks two things:
 *  - Reserve: the call must leave at least $reserve credits.
 *  - Pace: credits used this month must stay under a straight line from 0 on
 *    the 1st to the full allowance at month end, plus a BURST so one Saturday
 *    prop pull or a busy game day still fits. This stops the allowance from
 *    running out in week two and leaving the rest of the month with no lines.
 *
 * Page views never call the Odds API; they only read status().
 */
final class OddsApiBudget
{
    public const TABLE   = 'bf_sports_odds_credits';
    public const MONTHLY = 500;
    public const BURST   = 120;
    public const LOW     = 100;

    private ?bool $ready = null;

    public function __construct(private readonly BaseConnection $db, private readonly int $monthly = self::MONTHLY, private readonly ?int $now = null)
    {
    }

    public static function fromEnv(BaseConnection $db): self
    {
        $m = (int) env('ODDS_API_MONTHLY_CREDITS', self::MONTHLY);

        return new self($db, $m > 0 ? $m : self::MONTHLY);
    }

    public function ready(): bool
    {
        return $this->ready ??= $this->db->tableExists(self::TABLE, false);
    }

    /** Logs one Odds API response. Does nothing without the credit header or the table. */
    public function record(string $source, ?string $sport, array $headers): void
    {
        $rem = $headers['x-requests-remaining'] ?? '';
        if (! is_numeric($rem) || ! $this->ready()) {
            return;
        }
        $used = $headers['x-requests-used'] ?? '';
        $last = $headers['x-requests-last'] ?? '';
        try {
            $this->db->table(self::TABLE)->insert([
                'called_at' => gmdate('Y-m-d H:i:s', $this->time()),
                'source'    => substr($source, 0, 16),
                'sport'     => $sport === null ? null : substr($sport, 0, 8),
                'cost'      => is_numeric($last) ? (int) $last : 0,
                'remaining' => (int) $rem,
                'used'      => is_numeric($used) ? (int) $used : null,
            ]);
        } catch (\Throwable $e) {
            log_message('warning', 'OddsApiBudget record failed: ' . $e->getMessage());
        }
    }

    /**
     * Whether a paid call of $cost credits is within the reserve and the monthly pace.
     *
     * @return array{ok:bool, reason:?string}
     */
    public function allows(int $cost, int $reserve = 0): array
    {
        $s = $this->latest();
        if ($s === null) {
            return ['ok' => true, 'reason' => null]; // nothing logged this month yet: the live header check still applies
        }
        if ($s['remaining'] - $cost < $reserve) {
            return ['ok' => false, 'reason' => 'credit_reserve'];
        }
        if ($this->used($s) + $cost > $this->paceLimit()) {
            return ['ok' => false, 'reason' => 'monthly_pace'];
        }

        return ['ok' => true, 'reason' => null];
    }

    /** Most credits that may be used by now this month. */
    public function paceLimit(): int
    {
        $start = $this->periodStart();
        $end = (int) strtotime('+1 month', $start);
        $frac = max(0.0, min(1.0, ($this->time() - $start) / max(1, $end - $start)));

        return (int) min($this->monthly, ceil($this->monthly * $frac) + self::BURST);
    }

    /**
     * For pages and sports:credits.
     *
     * @return array<string,mixed>
     */
    public function status(): array
    {
        $start = $this->periodStart();
        $resets = (int) strtotime('+1 month', $start);
        $s = $this->latest();
        $out = [
            'monthly'     => $this->monthly,
            'known'       => $s !== null,
            'remaining'   => $s['remaining'] ?? null,
            'used'        => $s === null ? null : $this->used($s),
            'last_call'   => $s['called_at'] ?? null,
            'pace_limit'  => $this->paceLimit(),
            'resets_on'   => gmdate('Y-m-d', $resets),
            'days_left'   => (int) ceil(($resets - $this->time()) / 86400),
            'level'       => 'unknown',
            'by_source'   => [],
        ];
        if ($s === null) {
            return $out;
        }
        $out['level'] = match (true) {
            $s['remaining'] <= 0                       => 'out',
            $s['remaining'] < self::LOW                => 'low',
            $out['used'] > $out['pace_limit']          => 'ahead',
            default                                    => 'ok',
        };
        $rows = $this->db->table(self::TABLE)->select('source, SUM(cost) AS spent, COUNT(*) AS calls')
            ->where('called_at >=', gmdate('Y-m-d H:i:s', $start))->groupBy('source')->get()->getResultArray();
        foreach ($rows as $r) {
            $out['by_source'][(string) $r['source']] = ['spent' => (int) $r['spent'], 'calls' => (int) $r['calls']];
        }

        return $out;
    }

    /** One short line for the pages, or null when nothing is logged yet. */
    public static function summary(array $st): ?string
    {
        if (empty($st['known'])) {
            return null;
        }
        $line = sprintf('Odds API credits: %d of %d left this month, resets %s.', $st['remaining'], $st['monthly'], date('M j', (int) strtotime((string) $st['resets_on'])));

        return $line . match ($st['level']) {
            'out'   => ' Lines are paused until then.',
            'low'   => ' Running low, so only the scheduled pulls run.',
            'ahead' => ' Ahead of pace, so some pulls are held back.',
            default => '',
        };
    }

    /** @return array{remaining:int, used:?int, called_at:string}|null latest row this month */
    private function latest(): ?array
    {
        if (! $this->ready()) {
            return null;
        }
        $r = $this->db->table(self::TABLE)->where('called_at >=', gmdate('Y-m-d H:i:s', $this->periodStart()))
            ->orderBy('called_at', 'DESC')->orderBy('id', 'DESC')->limit(1)->get()->getRowArray();

        return $r ? ['remaining' => (int) $r['remaining'], 'used' => $r['used'] === null ? null : (int) $r['used'], 'called_at' => (string) $r['called_at']] : null;
    }

    private function used(array $s): int
    {
        return $s['used'] ?? max(0, $this->monthly - $s['remaining']);
    }

    private function periodStart(): int
    {
        return (int) strtotime(gmdate('Y-m-01 00:00:00', $this->time()) . ' UTC');
    }

    private function time(): int
    {
        return $this->now ?? time();
    }
}
