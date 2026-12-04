<?php

declare(strict_types=1);

namespace Tests\Unit\TbiChat;

use App\Libraries\TbiChat\TbiChatLink;
use App\Libraries\TbiChat\TbiChatPortfolio;
use PHPUnit\Framework\TestCase;

/**
 * Phase 4 portfolio read for the MyMI AI chat: only a token the chat signed
 * for this host, with scope portfolio.read, used once, names a member; the
 * answer carries totals only.
 *
 * @internal
 */
final class TbiChatPortfolioTest extends TestCase
{
    private const KEY = 'kkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkk';
    private const NOW = 1_800_000_000;
    private const HOST = 'www.mymiwallet.com';

    /** @var array<string, true> */
    private array $used = [];

    private function portfolio(bool $enabled = true, string $key = self::KEY): TbiChatPortfolio
    {
        return new TbiChatPortfolio($enabled, $key, function (string $id): bool {
            if (isset($this->used[$id])) {
                return false;
            }
            $this->used[$id] = true;

            return true;
        });
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function token(array $override = [], string $key = self::KEY, string $alg = 'HS256'): string
    {
        $claims = array_merge([
            'iss' => 'https://chat.mymiwallet.com',
            'aud' => self::HOST,
            'tenant' => 'mymi',
            'scope' => 'portfolio.read',
            'sub' => '4821',
            'iat' => self::NOW,
            'exp' => self::NOW + 60,
            'jti' => bin2hex(random_bytes(16)),
        ], $override);
        $claims = array_filter($claims, static fn ($v): bool => $v !== null);
        $h = self::b64((string) json_encode(['alg' => $alg, 'typ' => 'JWT']));
        $c = self::b64((string) json_encode($claims));

        return $h . '.' . $c . '.' . self::b64(hash_hmac('sha256', $h . '.' . $c, $key, true));
    }

    public function testAValidTokenNamesTheMemberOnce(): void
    {
        $p = $this->portfolio();
        $t = self::token();
        $this->assertSame(['ok' => true, 'user' => 4821], $p->verify('Bearer ' . $t, self::HOST, self::NOW));
        $this->assertSame('replayed', $p->verify('Bearer ' . $t, self::HOST, self::NOW)['reason']);
    }

    public function testOffOrShortKeyRefusesEverything(): void
    {
        $this->assertSame('off', $this->portfolio(false)->verify('Bearer ' . self::token(), self::HOST, self::NOW)['reason']);
        $this->assertSame('off', $this->portfolio(true, 'short')->verify('Bearer ' . self::token(), self::HOST, self::NOW)['reason']);
    }

    public function testWrongTokensAreRefused(): void
    {
        $cases = [
            'bad_signature' => self::token([], str_repeat('x', 40)),
            'alg_refused' => self::token([], self::KEY, 'none'),
            'wrong_token' => self::token(['scope' => 'usage.read']),
            'wrong_audience' => self::token(['aud' => 'chat.mymiwallet.com']),
            'bad_times' => self::token(['exp' => self::NOW + 600]),
            'expired' => self::token(['iat' => self::NOW - 400, 'exp' => self::NOW - 300]),
            'bad_subject' => self::token(['sub' => '0']),
            'bad_jti' => self::token(['jti' => 'short']),
        ];
        foreach ($cases as $reason => $token) {
            $this->assertSame($reason, $this->portfolio()->verify('Bearer ' . $token, self::HOST, self::NOW)['reason'], $reason);
        }
        $this->assertSame('wrong_token', $this->portfolio()->verify('Bearer ' . self::token(['sub' => 'anon:x', 'iss' => 'https://evil.test']), self::HOST, self::NOW)['reason']);
        $this->assertSame('bearer_required', $this->portfolio()->verify('', self::HOST, self::NOW)['reason']);
        $this->assertSame('bearer_required', $this->portfolio()->verify('Basic abc', self::HOST, self::NOW)['reason']);
    }

    public function testMyMIsOwnSignInTokenCannotReadAPortfolio(): void
    {
        $signin = (string) (new TbiChatLink(true, self::KEY))->token(4821, 'premium', self::NOW);
        $this->assertFalse($this->portfolio()->verify('Bearer ' . $signin, self::HOST, self::NOW)['ok']);
        $this->assertFalse($this->portfolio()->verify('Bearer ' . $signin, 'chat.mymiwallet.com', self::NOW)['ok']);
    }

    public function testTheAudienceMustBeTheHostTheRequestReached(): void
    {
        $staging = self::token(['aud' => 'staging.mymiwallet.com']);
        $this->assertSame('wrong_audience', $this->portfolio()->verify('Bearer ' . $staging, self::HOST, self::NOW)['reason']);
        $this->assertTrue($this->portfolio()->verify('Bearer ' . $staging, 'Staging.MyMIWallet.com:443', self::NOW)['ok']);
    }

    public function testSummaryHasTotalsOnly(): void
    {
        $exec = [
            'assets' => ['netWorth' => 12500.555, 'totalAssets' => 20000, 'totalLiabilities' => '7499.5',
                'breakdown' => ['cash' => 3000, 'investments' => 15000, 'crypto' => 2000, 'availableCredit' => 4000], 'trend' => [1, 2, 3]],
            'budget' => ['monthlyIncome' => 5200, 'monthlyExpenses' => 4100, 'monthlyNet' => 1100, 'ytdIncome' => 1],
            'portfolio' => ['totalValue' => 1000, 'positionCount' => 3, 'pnl' => -25.5, 'positions' => [
                ['id' => 9, 'symbol' => 'aapl', 'shares' => 2, 'value' => 600],
                ['id' => 10, 'symbol' => 'BTC-USD', 'value' => 300],
                ['id' => 11, 'symbol' => 'AAPL', 'value' => 100],
                ['id' => 12, 'symbol' => '<script>', 'value' => 50],
            ]],
            'projects' => ['topProjects' => [['name' => 'Secret project']]],
            'alerts' => ['x' => 1],
            'accounts' => [['name' => 'Chase checking', 'account_number' => '123456789']],
        ];
        $s = TbiChatPortfolio::summarize($exec, self::NOW);
        $this->assertTrue($s['ok']);
        $this->assertSame('2027-01-15T08:00:00Z', $s['as_of']);
        $this->assertSame(12500.56, $s['net_worth']);
        $this->assertSame(7499.5, $s['total_liabilities']);
        $this->assertSame(4000.0, $s['breakdown']['available_credit']);
        $this->assertSame(1100.0, $s['monthly']['net']);
        $this->assertSame(3, $s['investments']['positions']);
        $this->assertSame([['symbol' => 'AAPL', 'weight_pct' => 70.0], ['symbol' => 'BTC-USD', 'weight_pct' => 30.0]], $s['investments']['top']);
        $this->assertSame(['ok', 'as_of', 'currency', 'net_worth', 'total_assets', 'total_liabilities', 'breakdown', 'monthly', 'investments'], array_keys($s));
        $flat = (string) json_encode($s);
        foreach (['Chase', '123456789', 'Secret', 'script', 'shares', '"id"'] as $leak) {
            $this->assertStringNotContainsString($leak, $flat, $leak);
        }
    }

    public function testEmptySummaryIsZerosNotAnError(): void
    {
        $s = TbiChatPortfolio::summarize([], self::NOW);
        $this->assertSame(0.0, $s['net_worth']);
        $this->assertSame([], $s['investments']['top']);
    }
}
