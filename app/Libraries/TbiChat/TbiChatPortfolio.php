<?php

declare(strict_types=1);

namespace App\Libraries\TbiChat;

use Closure;

/**
 * Phase 4 of the MyMI tenant chat (timothyburks docs/aiops/mymi-tenant-chat.md):
 * the member's own money summary for the AI chat, read-only.
 *
 * The chat on TBI AIOps calls GET /API/TbiChat/portfolio with
 * "Authorization: Bearer <token>". The token is an HS256 JWT signed with the
 * shared TBI_CHAT_SIGNING_KEY by the chat (timothyburks TenantTools):
 *
 *   iss https://chat.mymiwallet.com   aud the host it was sent to
 *   tenant mymi   scope portfolio.read   sub the member's numeric id
 *   iat/exp at most 120 s apart   jti used once
 *
 * The member id comes only from that signed token, which the chat fills from
 * the member's own chat session (itself started by MyMI's signed link). A
 * MyMI sign-in link token (iss www, aud chat, no scope) is refused here.
 *
 * The answer holds totals only: no account names, numbers, institutions or
 * transactions. Off until TBI_CHAT_ENABLED=on, TBI_CHAT_PORTFOLIO=on and the
 * key is set.
 */
final class TbiChatPortfolio
{
    public const ISSUER = 'https://chat.mymiwallet.com';
    public const SCOPE = 'portfolio.read';
    public const MAX_TTL = 120;
    public const SKEW = 60;
    public const TOP_MAX = 10;

    /** @var Closure(string, int): bool claims a jti once; false when already used */
    private Closure $claimJti;

    public function __construct(
        private readonly bool $enabled,
        private readonly string $key,
        callable $claimJti,
        private readonly string $issuer = self::ISSUER,
    ) {
        $this->claimJti = Closure::fromCallable($claimJti);
    }

    public static function fromEnv(): self
    {
        $read = static function (string $name, string $default = ''): string {
            $value = function_exists('env') ? env($name) : getenv($name);

            return is_string($value) && trim($value) !== '' ? trim($value) : $default;
        };
        $cache = service('cache');

        return new self(
            strtolower($read('TBI_CHAT_ENABLED', 'off')) === 'on' && strtolower($read('TBI_CHAT_PORTFOLIO', 'off')) === 'on',
            $read('TBI_CHAT_SIGNING_KEY'),
            static function (string $id, int $ttl) use ($cache): bool {
                $key = 'tbichat_pf_jti_' . $id;
                if ($cache->get($key) !== null) {
                    return false;
                }
                $cache->save($key, 1, $ttl);

                return true;
            },
            rtrim($read('TBI_CHAT_URL', self::ISSUER), '/'),
        );
    }

    public function enabled(): bool
    {
        return $this->enabled && strlen($this->key) >= TbiChatLink::MIN_KEY_BYTES;
    }

    /**
     * The member id a portfolio token names, or the refusal reason.
     *
     * @return array{ok:true, user:int}|array{ok:false, reason:string}
     */
    public function verify(string $authorization, string $host, int $now): array
    {
        if (! $this->enabled()) {
            return ['ok' => false, 'reason' => 'off'];
        }
        if (! preg_match('/^Bearer\s+([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)$/', trim($authorization), $m) || strlen($m[1]) > 4096) {
            return ['ok' => false, 'reason' => 'bearer_required'];
        }
        [$h64, $c64, $s64] = explode('.', $m[1]);
        $header = self::json($h64);
        $claims = self::json($c64);
        $sig = self::b64decode($s64);
        if ($header === null || $claims === null || $sig === null) {
            return ['ok' => false, 'reason' => 'malformed'];
        }
        if (($header['alg'] ?? null) !== 'HS256') {
            return ['ok' => false, 'reason' => 'alg_refused'];
        }
        if (! hash_equals(hash_hmac('sha256', $h64 . '.' . $c64, $this->key, true), $sig)) {
            return ['ok' => false, 'reason' => 'bad_signature'];
        }
        if (($claims['iss'] ?? null) !== $this->issuer || ($claims['tenant'] ?? null) !== TbiChatLink::TENANT || ($claims['scope'] ?? null) !== self::SCOPE) {
            return ['ok' => false, 'reason' => 'wrong_token'];
        }
        $host = strtolower(trim((string) preg_replace('/:\d+$/', '', $host)));
        if ($host === '' || ($claims['aud'] ?? null) !== $host) {
            return ['ok' => false, 'reason' => 'wrong_audience'];
        }
        $iat = $claims['iat'] ?? null;
        $exp = $claims['exp'] ?? null;
        if (! is_int($iat) || ! is_int($exp) || $exp <= $iat || $exp - $iat > self::MAX_TTL) {
            return ['ok' => false, 'reason' => 'bad_times'];
        }
        if ($iat > $now + self::SKEW || $exp + self::SKEW < $now) {
            return ['ok' => false, 'reason' => 'expired'];
        }
        $sub = $claims['sub'] ?? null;
        if (! is_string($sub) || ! preg_match('/^[1-9][0-9]{0,18}$/', $sub)) {
            return ['ok' => false, 'reason' => 'bad_subject'];
        }
        $jti = $claims['jti'] ?? null;
        if (! is_string($jti) || ! preg_match('/^[A-Za-z0-9_-]{16,128}$/', $jti)) {
            return ['ok' => false, 'reason' => 'bad_jti'];
        }
        if (! ($this->claimJti)(hash('sha256', $jti), self::MAX_TTL + 2 * self::SKEW)) {
            return ['ok' => false, 'reason' => 'replayed'];
        }

        return ['ok' => true, 'user' => (int) $sub];
    }

    /**
     * Totals only, from the dashboard's executive summary
     * (MyMIDashboard::getExecutiveDashboardSummary). Account lists, names
     * and transactions are never copied.
     */
    public static function summarize(array $exec, int $now): array
    {
        $assets = is_array($exec['assets'] ?? null) ? $exec['assets'] : [];
        $breakdown = is_array($assets['breakdown'] ?? null) ? $assets['breakdown'] : [];
        $budget = is_array($exec['budget'] ?? null) ? $exec['budget'] : [];
        $portfolio = is_array($exec['portfolio'] ?? null) ? $exec['portfolio'] : [];

        $total = self::num($portfolio['totalValue'] ?? null);
        $bySymbol = [];
        foreach (is_array($portfolio['positions'] ?? null) ? $portfolio['positions'] : [] as $p) {
            $symbol = is_array($p) ? strtoupper(trim((string) ($p['symbol'] ?? ''))) : '';
            $value = is_array($p) ? self::num($p['value'] ?? null) : 0.0;
            if ($symbol === '' || ! preg_match('/^[A-Z0-9][A-Z0-9.\/-]{0,14}$/', $symbol) || $value <= 0) {
                continue;
            }
            $bySymbol[$symbol] = ($bySymbol[$symbol] ?? 0.0) + $value;
        }
        arsort($bySymbol);
        $top = [];
        if ($total > 0) {
            foreach (array_slice($bySymbol, 0, self::TOP_MAX, true) as $symbol => $value) {
                $top[] = ['symbol' => (string) $symbol, 'weight_pct' => round(min(100.0, $value / $total * 100), 1)];
            }
        }

        return [
            'ok' => true,
            'as_of' => gmdate('Y-m-d\TH:i:s\Z', $now),
            'currency' => 'USD',
            'net_worth' => self::num($assets['netWorth'] ?? null),
            'total_assets' => self::num($assets['totalAssets'] ?? null),
            'total_liabilities' => self::num($assets['totalLiabilities'] ?? null),
            'breakdown' => [
                'cash' => self::num($breakdown['cash'] ?? null),
                'investments' => self::num($breakdown['investments'] ?? null),
                'crypto' => self::num($breakdown['crypto'] ?? null),
                'available_credit' => self::num($breakdown['availableCredit'] ?? null),
            ],
            'monthly' => [
                'income' => self::num($budget['monthlyIncome'] ?? null),
                'expenses' => self::num($budget['monthlyExpenses'] ?? null),
                'net' => self::num($budget['monthlyNet'] ?? null),
            ],
            'investments' => [
                'total_value' => $total,
                'positions' => (int) ($portfolio['positionCount'] ?? 0),
                'pnl' => self::num($portfolio['pnl'] ?? null),
                'top' => $top,
            ],
        ];
    }

    private static function num(mixed $v): float
    {
        if (is_string($v) && is_numeric($v)) {
            $v = (float) $v;
        }

        return (is_int($v) || is_float($v)) && is_finite((float) $v) ? round((float) $v, 2) : 0.0;
    }

    private static function b64decode(string $s): ?string
    {
        if ($s === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $s)) {
            return null;
        }
        $raw = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);

        return $raw === false ? null : $raw;
    }

    private static function json(string $part): ?array
    {
        $raw = self::b64decode($part);
        $data = $raw === null ? null : json_decode($raw, true);

        return is_array($data) ? $data : null;
    }
}
