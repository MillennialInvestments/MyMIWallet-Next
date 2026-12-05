<?php

declare(strict_types=1);

namespace Tests\Unit\Ops;

use App\Services\AIOps\PageCrawlService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Staging page crawl: only plain pages are opened, and broken pages are named.
 *
 * @internal
 */
final class PageCrawlServiceTest extends CIUnitTestCase
{
    public function testOnlyPlainPagesAreCrawled(): void
    {
        $paths = PageCrawlService::crawlablePaths([
            '/'                       => 'Home::index',
            'Dashboard'               => 'x',
            'Wallets/Details/(:num)'  => 'x',
            'Logout'                  => 'x',
            'Account/Delete'          => 'x',
            'Wallets/syncWallets'     => 'x',
            'API/Budget/list'         => 'x',
            'cron/run'                => 'x',
            'Budget/Add'              => 'x',
            'Investments/Trade-Tracker' => 'x',
            'Memberships'             => 'x',
            'health'                  => 'x',
            'API'                     => 'x',
            'Debug/whoami'            => 'x',
            'login-shield'            => 'x',
        ]);

        $this->assertSame(['/', '/Dashboard', '/Memberships'], $paths);
    }

    public function testRealRouteTableSkipsActionRoutes(): void
    {
        $routes = service('routes');
        $routes->loadRoutes();
        $paths = PageCrawlService::crawlablePaths($routes->getRoutes('GET'));

        $this->assertGreaterThan(50, count($paths));
        foreach ($paths as $p) {
            $this->assertDoesNotMatchRegularExpression('/logout|delete|cron|webhook|\(/i', $p);
        }
    }

    public function testClassify(): void
    {
        $page = str_repeat('<p>content</p>', 30);
        $this->assertSame('PASS', PageCrawlService::classify(200, $page)['result']);
        $this->assertSame('PASS', PageCrawlService::classify(302, '', '/login')['result']);
        $this->assertSame('PASS', PageCrawlService::classify(403, '')['result']);
        $this->assertSame('FAIL', PageCrawlService::classify(500, $page)['result']);
        $this->assertSame('FAIL', PageCrawlService::classify(0, '')['result']);
        $this->assertSame('FAIL', PageCrawlService::classify(404, $page)['result']);
        $this->assertSame('FAIL', PageCrawlService::classify(200, '   ')['result']);
        $this->assertSame('FAIL', PageCrawlService::classify(200, $page . 'Undefined variable $x')['result']);
        $this->assertSame('FAIL', PageCrawlService::classify(400, $page)['result']);
    }

    public function testDataEndpointsAreNotBlankPages(): void
    {
        $this->assertSame('PASS', PageCrawlService::classify(200, '[]', '', 'application/json; charset=UTF-8')['result']);
        $this->assertSame('PASS', PageCrawlService::classify(200, '{"ok":true}')['result']);
        $this->assertSame('PASS', PageCrawlService::classify(200, 'OK', '', 'text/plain')['result']);
        $this->assertSame('PASS', PageCrawlService::classify(404, '{"error":"not found"}', '', 'application/json')['result']);
        $this->assertSame('FAIL', PageCrawlService::classify(500, '{"error":"boom"}', '', 'application/json')['result']);
        $this->assertSame('FAIL', PageCrawlService::classify(200, '<div></div>', '', 'text/html')['result']);
    }

    public function testCommandReadsEqualsStyleOptions(): void
    {
        // Spark passes `--base=https://host` as a single key; CLI::getOption('base') is null for it.
        $src = (string) file_get_contents(APPPATH . 'Commands/AIOps/Pages/PageCrawl.php');
        $this->assertStringContainsString('$this->parseParams($params)', $src);
        $this->assertStringNotContainsString("CLI::getOption('base')", $src);
    }
}
