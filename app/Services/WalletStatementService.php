<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Monthly wallet statement built from the wallet ledger.
 *
 * Owner-only: the wallet must belong to the signed-in member, or nothing is
 * returned. Balances are reconstructed from the stored wallet balance and the
 * ledger rows after each point in time, so the statement always agrees with
 * the balance the member sees.
 */
final class WalletStatementService
{
    private const OUTFLOW_WORDS = ['withdraw', 'debit', 'fee', 'purchase', 'payment', 'transfer out', 'sell'];

    private BaseConnection $db;

    public function __construct(
        ?BaseConnection $db = null,
        private readonly string $walletTable = 'bf_users_wallet',
        private readonly string $ledgerTable = 'bf_users_wallet_transactions',
        private readonly int $maxRows = 1000,
    ) {
        $this->db = $db ?? db_connect();
    }

    /**
     * @return array<string, mixed>|null null when the wallet is not the member's or the month is invalid
     */
    public function monthly(int $userId, int $walletId, string $month): ?array
    {
        if ($userId <= 0 || $walletId <= 0 || ! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month)) {
            return null;
        }

        $wallet = $this->db->table($this->walletTable)
            ->select('id, amount')
            ->where('id', $walletId)
            ->where('user_id', $userId)
            ->limit(1)
            ->get()
            ->getRowArray();
        if (! $wallet) {
            return null;
        }

        $start = strtotime($month . '-01 00:00:00');
        $end   = strtotime('+1 month', $start);

        $after = $this->signedSum($this->rows($userId, $walletId, $end, null));
        $rows  = $this->rows($userId, $walletId, $start, $end);

        $closing = round((float) $wallet['amount'] - $after, 2);
        $in      = 0.0;
        $out     = 0.0;
        $lines   = [];
        foreach ($rows as $row) {
            $signed = $this->signed($row);
            $signed >= 0 ? $in += $signed : $out += -$signed;
            $lines[] = [
                'date'        => date('Y-m-d H:i', $this->timestamp($row)),
                'type'        => (string) ($row['trans_type'] ?? $row['type'] ?? ''),
                'status'      => (string) ($row['status'] ?? ''),
                'reference'   => (string) ($row['transaction_id'] ?? ''),
                'amount'      => round($signed, 2),
            ];
        }
        $opening = round($closing - ($in - $out), 2);

        $running = $opening;
        foreach ($lines as &$line) {
            $running         = round($running + $line['amount'], 2);
            $line['balance'] = $running;
        }
        unset($line);

        return [
            'wallet_id'       => $walletId,
            'month'           => $month,
            'period_start'    => date('Y-m-d', $start),
            'period_end'      => date('Y-m-d', $end - 1),
            'opening_balance' => $opening,
            'money_in'        => round($in, 2),
            'money_out'       => round($out, 2),
            'closing_balance' => $closing,
            'lines'           => $lines,
            'truncated'       => count($rows) >= $this->maxRows,
        ];
    }

    /**
     * @return list<array<string, mixed>> ledger rows in [from, to), oldest first
     */
    private function rows(int $userId, int $walletId, int $from, ?int $to): array
    {
        $builder = $this->db->table($this->ledgerTable)
            ->where('wallet_id', $walletId)
            ->where('user_id', $userId)
            ->where('unix_timestamp >=', $from);
        if ($to !== null) {
            $builder->where('unix_timestamp <', $to);
        }

        return $builder->orderBy('unix_timestamp', 'ASC')->orderBy('id', 'ASC')->limit($this->maxRows)->get()->getResultArray();
    }

    /** @param list<array<string, mixed>> $rows */
    private function signedSum(array $rows): float
    {
        return array_sum(array_map(fn (array $r): float => $this->signed($r), $rows));
    }

    /** @param array<string, mixed> $row */
    private function signed(array $row): float
    {
        $status = strtolower((string) ($row['status'] ?? 'completed'));
        if (in_array($status, ['failed', 'cancelled', 'canceled', 'rejected', 'pending'], true)) {
            return 0.0;
        }

        $amount = (float) ($row['amount'] ?? 0);
        $type   = strtolower((string) ($row['trans_type'] ?? $row['type'] ?? ''));
        foreach (self::OUTFLOW_WORDS as $word) {
            if (str_contains($type, $word)) {
                return -abs($amount);
            }
        }

        return $amount;
    }

    /** @param array<string, mixed> $row */
    private function timestamp(array $row): int
    {
        $ts = (int) ($row['unix_timestamp'] ?? 0);

        return $ts > 0 ? $ts : (int) strtotime((string) ($row['submitted_date'] ?? 'now'));
    }
}
