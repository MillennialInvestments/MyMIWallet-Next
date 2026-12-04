<?php

declare(strict_types=1);

namespace App\Libraries\TbiChat;

/**
 * Phase 4 of the MyMI tenant chat (timothyburks docs/aiops/mymi-tenant-chat.md):
 * the member's own money summary for the AI chat, read-only.
 *
 * Identity comes from MyMI's own login, not from the chat. When a signed-in
 * member opens AI Chat (AIChatController, session user id), MyMI signs a
 * portfolio grant with TBI_CHAT_PORTFOLIO_KEY, a key only MyMI holds (not the
 * shared chat key), and puts it in the sign-in link as the opaque claim "pf".
 * The chat keeps the grant in the member's chat session and sends it back as
 * "Authorization: Bearer <grant>" on GET /API/TbiChat/portfolio. MyMI checks
 * its own signature, so the chat (or anyone holding the shared chat key)
 * cannot read any member MyMI did not sign a grant for, and a grant ends with
 * the chat session (2 hours).
 *
 *   iss https://www.mymiwallet.com   aud mymi-portfolio   scope portfolio.read
 *   sub the member's numeric id      iat/exp at most 2 h apart
 *
 * The answer holds totals only: no account names, numbers, institutions or
 * transactions. Off until TBI_CHAT_ENABLED=on, TBI_CHAT_PORTFOLIO=on and
 * TBI_CHAT_PORTFOLIO_KEY (32+ bytes) is set.
 */
final class TbiChatPortfolio
{
    public const AUDIENCE = 'mymi-portfolio';
    public const SCOPE = 'portfolio.read';
    /** Same as the chat session it rides in. */
    public const TTL = 7200;
    public const SKEW = 60;
    public const TOP_MAX = 10;

    public function __construct(
        private readonly bool $enabled,
        private readonly string $key,
        private readonly string $issuer = TbiChatLink::DEFAULT_ISSUER,
    ) {
    }

    public static function fromEnv(): self
    {
        $read = static function (string $name, string $default = ''): string {
            $value = function_exists('env') ? env($name) : getenv($name);

            return is_string($value) && trim($value) !== '' ? trim($value) : $default;
        };

        return new self(
            strtolower($read('TBI_CHAT_ENABLED', 'off')) === 'on' && strtolower($read('TBI_CHAT_PORTFOLIO', 'off')) === 'on',
            $read('TBI_CHAT_PORTFOLIO_KEY'),
            $read('TBI_CHAT_ISSUER', TbiChatLink::DEFAULT_ISSUER),
        );
    }

    public function enabled(): bool
    {
        return $this->enabled && strlen($this->key) >= TbiChatLink::MIN_KEY_BYTES;
    }

    /** A grant for a member resolved from MyMI's own session; null while off. */
    public function grant(int $userId, int $now): ?string
    {
        if (! $this->enabled() || $userId <= 0) {
            return null;
        }
        $h = self::b64((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $c = self::b64((string) json_encode([
            'iss' => $this->issuer,
            'aud' => self::AUDIENCE,
            'scope' => self::SCOPE,
            'sub' => (string) $userId,
            'iat' => $now,
            'exp' => $now + self::TTL,
        ], JSON_UNESCAPED_SLASHES));

        return $h . '.' . $c . '.' . self::b64(hash_hmac('sha256', $h . '.' . $c, $this->key, true));
    }

    /**
     * The member id a grant names, or the refusal reason.
     *
     * @return array{ok:true, user:int}|array{ok:false, reason:string}
     */
    public function verify(string $authorization, int $now): array
    {
        if (! $this->enabled()) {
            return ['ok' => false, 'reason' => 'off'];
        }
        if (! preg_match('/^Bearer\s+([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)$/', trim($authorization), $m) || strlen($m[1]) > 2048) {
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
        if (($claims['iss'] ?? null) !== $this->issuer || ($claims['aud'] ?? null) !== self::AUDIENCE || ($claims['scope'] ?? null) !== self::SCOPE) {
            return ['ok' => false, 'reason' => 'wrong_token'];
        }
        $iat = $claims['iat'] ?? null;
        $exp = $claims['exp'] ?? null;
        if (! is_int($iat) || ! is_int($exp) || $exp <= $iat || $exp - $iat > self::TTL) {
            return ['ok' => false, 'reason' => 'bad_times'];
        }
        if ($iat > $now + self::SKEW || $exp < $now) {
            return ['ok' => false, 'reason' => 'expired'];
        }
        $sub = $claims['sub'] ?? null;
        if (! is_string($sub) || ! preg_match('/^[1-9][0-9]{0,18}$/', $sub)) {
            return ['ok' => false, 'reason' => 'bad_subject'];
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

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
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
