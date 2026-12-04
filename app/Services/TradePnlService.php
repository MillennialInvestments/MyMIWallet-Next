<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Server-side trade math for the Trade Tracker.
 *
 * The browser used to send total_trade_costs and net_gains, and the server
 * stored them as given. These figures are now always computed here from the
 * shares and prices, so a member's history cannot be wrong or edited by hand.
 */
final class TradePnlService
{
    /** Keys a client may not set; they are derived. */
    public const DERIVED_KEYS = ['total_trade_cost', 'total_trade_costs', 'net_gains', 'percent_change', 'user_id'];

    /**
     * @return array{total_trade_cost: float, market_value: float, net_gains: float, percent_change: float}
     */
    public static function compute(float $shares, float $entryPrice, float $currentPrice, float $fees = 0.0, bool $short = false): array
    {
        $cost   = $shares * $entryPrice;
        $value  = $shares * $currentPrice;
        $gross  = $short ? $cost - $value : $value - $cost;
        $net    = $gross - $fees;
        $pct    = $cost > 0 ? ($net / $cost) * 100.0 : 0.0;

        return [
            'total_trade_cost' => round($cost, 2),
            'market_value'     => round($value, 2),
            'net_gains'        => round($net, 2),
            'percent_change'   => round($pct, 2),
        ];
    }

    /**
     * Clean a trade payload from the browser and fill in the derived figures.
     *
     * @param array<string, mixed>      $input    the client's trade object
     * @param array<string, mixed>|null $existing the stored row when updating
     *
     * @return array{ok: bool, error?: string, trade?: array<string, mixed>}
     */
    public static function normalize(array $input, int $userId, ?array $existing = null): array
    {
        foreach (self::DERIVED_KEYS as $key) {
            unset($input[$key]);
        }

        $merged = array_merge($existing ?? [], $input);
        foreach (['shares', 'entry_price', 'current_price'] as $field) {
            $raw = $merged[$field] ?? null;
            if ($raw === null || $raw === '') {
                if ($field === 'current_price') {
                    $merged[$field] = $merged['entry_price'] ?? 0;
                    continue;
                }

                return ['ok' => false, 'error' => "Missing {$field}."];
            }
            if (! is_numeric($raw) || ! is_finite((float) $raw)) {
                return ['ok' => false, 'error' => "{$field} must be a number."];
            }
        }

        $shares  = (float) $merged['shares'];
        $entry   = (float) $merged['entry_price'];
        $current = (float) $merged['current_price'];
        if ($shares <= 0 || $entry <= 0 || $current < 0) {
            return ['ok' => false, 'error' => 'Shares and entry price must be above zero, and price cannot be negative.'];
        }

        $short = strtolower(trim((string) ($merged['position_type'] ?? ''))) === 'short';
        $math  = self::compute($shares, $entry, $current, 0.0, $short);

        $trade                      = $input;
        $trade['user_id']           = $userId;
        $trade['shares']            = $shares;
        $trade['entry_price']       = $entry;
        $trade['current_price']     = $current;
        $trade['total_trade_cost']  = $math['total_trade_cost'];
        // InvestmentModel::addTrade() checks this legacy key before insert.
        $trade['total_trade_costs'] = $math['total_trade_cost'];
        $trade['net_gains']         = $math['net_gains'];

        return ['ok' => true, 'trade' => $trade];
    }
}
