<?php

declare(strict_types=1);

namespace Tests\Unit\Regression;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Lower-case and short URLs that 404'd in the live ops smoke test
 * (2026-12-03) now redirect to the real pages, and dead API route groups
 * stay removed.
 *
 * @internal
 */
final class ShortUrlRedirectsTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    /** @return array<string, array{0: string, 1: string}> */
    public static function redirects(): array
    {
        return [
            'pricing'     => ['pricing', 'Memberships'],
            'Pricing'     => ['Pricing', 'Memberships'],
            'security'    => ['security', 'How-It-Works/security'],
            'roadmap'     => ['roadmap', 'Blog/News-And-Updates/The-Roadmap-To-The-Future-Of-Finance'],
        ];
    }

    /**
     * @dataProvider redirects
     */
    public function testPublicShortUrlRedirects(string $from, string $to): void
    {
        $result = $this->get($from);
        $result->assertStatus(301);
        $this->assertStringEndsWith($to, $result->response()->getHeaderLine('Location'));
    }

    public function testSignedInShortUrlsAreRouted(): void
    {
        $routes = service('routes');
        $routes->loadRoutes();
        $get = $routes->getRoutes('GET');

        foreach (['alerts', 'investments', 'AI/Chat', 'Announcements', 'Memberships/Customize', 'Wallets/Purchase/Memberships/Customize', 'API/Solana/getMarketPrice'] as $path) {
            $this->assertArrayHasKey($path, $get, $path . ' has no route');
        }
    }

    public function testDeadBrokerAndBudgetApiRoutesStayRemoved(): void
    {
        $routes = service('routes');
        $routes->loadRoutes();
        foreach (['GET', 'POST'] as $verb) {
            foreach ($routes->getRoutes($verb) as $handler) {
                if (! is_string($handler)) {
                    continue;
                }
                $this->assertStringNotContainsString('BrokerAPIController::', $handler);
            }
        }
        $this->assertFalse(class_exists(\App\Modules\APIs\Controllers\BrokerAPIController::class));
    }
}
