<?php

declare(strict_types=1);

namespace Tests\Unit\TbiChat;

use App\Libraries\TbiChat\TbiChatLink;
use App\Libraries\TbiChat\TbiChatPortfolio;
use PHPUnit\Framework\TestCase;

/**
 * Phase 4 portfolio read for the MyMI AI chat: MyMI signs a grant for the
 * member from its own session with a MyMI-only key; only that grant names a
 * member, and the answer carries totals only.
 *
 * @internal
 */
final class TbiChatPortfolioTest extends TestCase
{
    private const KEY = 'pppppppppppppppppppppppppppppppppppppppp';
    private const CHAT_KEY = 'kkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkk';
    private const NOW = 1_800_000_000;

    private function portfolio(bool $enabled = true, string $key = self::KEY): TbiChatPortfolio
    {
        return new TbiChatPortfolio($enabled, $key);
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function token(array $override = [], string $key = self::KEY, string $alg = 'HS256'): string
    {
        $claims = array_merge([
            'iss' => 'https://www.mymiwallet.com',
            'aud' => 'mymi-portfolio',
            'scope' => 'portfolio.read',
            'sub' => '4821',
            'iat' => self::NOW,
            'exp' => self::NOW + 7200,
        ], $override);
        $claims = array_filter($claims, static fn ($v): bool => $v !== null);
        $h = self::b64((string) json_encode(['alg' => $alg, 'typ' => 'JWT']));
        $c = self::b64((string) json_encode($claims));

        return $h . '.' . $c . '.' . self::b64(hash_hmac('sha256', $h . '.' . $c, $key, true));
    }

    public function testAGrantNamesTheMemberForTheWholeChatSession(): void
    {
        $p = $this->portfolio();
        $grant = (string) $p->grant(4821, self::NOW);
        $this->assertSame(['ok' => true, 'user' => 4821], $p->verify('Bearer ' . $grant, self::NOW));
        $this->assertSame(['ok' => true, 'user' => 4821], $p->verify('Bearer ' . $grant, self::NOW + 3600));
        $this->assertSame('expired', $p->verify('Bearer ' . $grant, self::NOW + 7201)['reason']);
    }

    public function testOffOrShortKeyRefusesEverythingAndGrantsNothing(): void
    {
        $this->assertSame('off', $this->portfolio(false)->verify('Bearer ' . self::token(), self::NOW)['reason']);
        $this->assertSame('off', $this->portfolio(true, 'short')->verify('Bearer ' . self::token(), self::NOW)['reason']);
        $this->assertNull($this->portfolio(false)->grant(4821, self::NOW));
        $this->assertNull($this->portfolio(true, 'short')->grant(4821, self::NOW));
        $this->assertNull($this->portfolio()->grant(0, self::NOW));
    }

    public function testWrongTokensAreRefused(): void
    {
        $cases = [
            'bad_signature' => self::token([], str_repeat('x', 40)),
            'alg_refused' => self::token([], self::KEY, 'none'),
            'wrong_token' => self::token(['scope' => 'usage.read']),
            'bad_times' => self::token(['exp' => self::NOW + 7201]),
            'expired' => self::token(['iat' => self::NOW - 8000, 'exp' => self::NOW - 1000]),
            'bad_subject' => self::token(['sub' => '0']),
        ];
        foreach ($cases as $reason => $token) {
            $this->assertSame($reason, $this->portfolio()->verify('Bearer ' . $token, self::NOW)['reason'], $reason);
        }
        $this->assertSame('wrong_token', $this->portfolio()->verify('Bearer ' . self::token(['aud' => 'chat.mymiwallet.com']), self::NOW)['reason']);
        $this->assertSame('wrong_token', $this->portfolio()->verify('Bearer ' . self::token(['iss' => 'https://chat.mymiwallet.com']), self::NOW)['reason']);
        $this->assertSame('expired', $this->portfolio()->verify('Bearer ' . self::token(['iat' => self::NOW + 120, 'exp' => self::NOW + 600]), self::NOW)['reason']);
        $this->assertSame('bearer_required', $this->portfolio()->verify('', self::NOW)['reason']);
        $this->assertSame('bearer_required', $this->portfolio()->verify('Basic abc', self::NOW)['reason']);
        $this->assertSame('bearer_required', $this->portfolio()->verify('Bearer ' . str_repeat('a', 2050) . '.b.c', self::NOW)['reason']);
    }

    public function testTheSharedChatKeyCannotMintAGrant(): void
    {
        // Whoever holds the chat signing key (the chat, a leak) signs a
        // perfect-looking grant: MyMI still refuses it.
        $forged = self::token([], self::CHAT_KEY);
        $this->assertSame('bad_signature', $this->portfolio()->verify('Bearer ' . $forged, self::NOW)['reason']);
    }

    public function testMyMIsOwnSignInTokenCannotReadAPortfolio(): void
    {
        $signin = (string) (new TbiChatLink(true, self::KEY))->token(4821, 'premium', self::NOW);
        $this->assertFalse($this->portfolio()->verify('Bearer ' . $signin, self::NOW)['ok']);
    }

    public function testTheSignInLinkCarriesAValidGrantAsPf(): void
    {
        $grant = (string) $this->portfolio()->grant(4821, self::NOW);
        $link = new TbiChatLink(true, self::CHAT_KEY);
        $claims = static function (?string $t): array {
            $parts = explode('.', (string) $t);

            return (array) json_decode((string) base64_decode(strtr($parts[1] ?? '', '-_', '+/')), true);
        };
        $this->assertSame($grant, $claims($link->token(4821, 'premium', self::NOW, null, $grant))['pf'] ?? null);
        $this->assertArrayNotHasKey('pf', $claims($link->token(4821, 'premium', self::NOW)));
        $this->assertArrayNotHasKey('pf', $claims($link->token(4821, 'premium', self::NOW, null, 'not a jwt')));
        $this->assertArrayNotHasKey('pf', $claims($link->token(4821, 'premium', self::NOW, null, str_repeat('a', 2050) . '.b.c')));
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
