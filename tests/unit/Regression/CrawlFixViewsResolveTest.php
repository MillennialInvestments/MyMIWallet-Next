<?php

declare(strict_types=1);

namespace Tests\Unit\Regression;

use App\Controllers\BaseController;
use CodeIgniter\Test\CIUnitTestCase;
use ReflectionMethod;

/**
 * 2026-12-05 staging page crawl: these pages 404'd or 500'd because the view
 * name a controller asked for did not resolve. Each must resolve now, and the
 * controllers must ask for these exact names.
 *
 * @internal
 */
final class CrawlFixViewsResolveTest extends CIUnitTestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function views(): iterable
    {
        $u = 'app/Modules/User/Controllers/';
        yield 'auctions index' => ['UserModule\Views\Auctions\index', $u . 'AuctionsController.php'];
        yield 'auctions item'  => ['UserModule\Views\Auctions\item', $u . 'AuctionsController.php'];
        yield 'predictions markets' => ['UserModule\Views\Predictions\markets', $u . 'PredictionsController.php'];
        yield 'options dashboard' => ['UserModule\Views\Investments\Options_Momentum_Dashboard', $u . 'OptionsController.php'];
        yield 'referral share' => ['UserModule\Views\Referral_Program\share', $u . 'ReferralController.php'];
        yield 'two-factor' => ['UserModule\Views\Account\twofactor', $u . 'AccountController.php'];
        yield 'coin offering' => ['UserModule\Views\MyMICoin\offering', $u . 'MyMICoinOfferingController.php'];
        yield 'swaps' => ['UserModule\Views\Swaps\index', $u . 'SwapsController.php'];
        yield 'paper exchange' => ['ExchangeModule\Views\Paper\index', 'app/Modules/Exchange/Controllers/PaperExchangeController.php'];
        yield 'subscribe' => ['BlogModule\Views\Subscribe\index', 'app/Modules/Blog/Controllers/SubscribeController.php'];
        yield 'support tickets' => ['SupportModule\Views\Support\tickets', 'app/Modules/Support/Controllers/SupportTicketController.php'];
        yield 'wallet add fields' => ['UserModule\Views\Wallets\Add\user_fields', 'app/Modules/User/Views/Wallets/Add.php'];
        yield 'referral overview' => ['UserModule\Views\Referral_Program\My_Referrals\referral_overview', 'app/Modules/User/Views/Referral_Program/My_Referrals.php'];
    }

    /**
     * @dataProvider views
     */
    public function testViewResolvesAndIsRequested(string $view, string $caller): void
    {
        $controller = (new \ReflectionClass(new class () extends BaseController {}))->newInstanceWithoutConstructor();
        $resolve    = new ReflectionMethod(BaseController::class, 'resolveView');
        $resolve->setAccessible(true);
        $this->assertNotNull($resolve->invoke($controller, $view), $view . ' does not resolve');

        $source = (string) file_get_contents(ROOTPATH . $caller);
        $this->assertStringContainsString("'" . $view . "'", str_replace('\\\\', '\\', $source), $caller . ' does not ask for ' . $view);
        $this->assertStringNotContainsString("view('template/layout'", $source);
    }

    public function testDeadPagesRedirect(): void
    {
        $routes = service('routes');
        $routes->loadRoutes();
        foreach (['MyMI-Wallet' => 'Wallets', 'Assets' => 'Wallets', 'Wallets/Wallet-Selection' => 'Wallets', 'Predictions/Portfolio' => 'My-Predictions', 'Predictions/Settlements' => 'My-Predictions'] as $from => $to) {
            $this->assertTrue($routes->isRedirect($from), $from . ' should redirect');
            $this->assertSame($to, $routes->getRoutes('GET')[$from] ?? null, $from);
        }
    }

    public function testAdminAssetsConsoleIsNotOnAMemberRoute(): void
    {
        $routes = service('routes');
        $routes->loadRoutes();
        foreach ($routes->getRoutes('GET') as $path => $handler) {
            if (is_string($handler) && str_contains($handler, 'AssetsAdminController')) {
                $this->assertStringStartsWith('Management/', (string) $path, 'Admin assets console reachable at /' . $path);
            }
        }
    }
}
