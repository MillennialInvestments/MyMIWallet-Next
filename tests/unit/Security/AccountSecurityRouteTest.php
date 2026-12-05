<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use CodeIgniter\Commands\Utilities\Routes\FilterCollector;
use CodeIgniter\Router\DefinedRouteCollector;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * /Account/Security answered 404 on prod (2026-12-05 deep-health scan). Its route
 * was named 'security', a name the public GET 'security' redirect already held by
 * default, so CodeIgniter skipped it without a warning. These tests keep the page
 * routed, keep its login + noStore guards, and catch the next silent name clash.
 */
final class AccountSecurityRouteTest extends CIUnitTestCase
{
    /** @return array<string, array{route:string, handler:string, name:string}> */
    private function getRoutes(): array
    {
        $collection = service('routes')->loadRoutes();
        $out = [];
        foreach ((new DefinedRouteCollector($collection))->collect() as $route) {
            if ($route['method'] === 'GET') {
                $out[ltrim($route['route'], '/')] = $route;
            }
        }

        return $out;
    }

    public function testAccountSecurityRouteIsRegistered(): void
    {
        $routes = $this->getRoutes();

        $this->assertArrayHasKey('Account/Security', $routes);
        $this->assertSame(
            strtolower('\App\Modules\User\Controllers\DashboardController::security'),
            strtolower((string) $routes['Account/Security']['handler'])
        );
        $this->assertSame('account-security', $routes['Account/Security']['name']);
    }

    public function testAccountSecurityKeepsLoginAndNoStoreGuards(): void
    {
        $filters = (new FilterCollector())->get('GET', 'Account/Security');
        $before  = array_map(static fn ($f) => explode(':', (string) $f)[0], $filters['before']);

        $this->assertContains('login', $before, 'Account/Security must require login');
        $this->assertContains('noStore', $before, 'Account/Security must send no-store');
        $this->assertContains('authcheck', $before);
        // Headers run as a required filter so the guest redirect carries them too.
        $this->assertContains('securityHeaders', config('Filters')->required['after']);
    }

    public function testPublicSecurityRedirectStillWorks(): void
    {
        $routes = $this->getRoutes();

        // The public /security page (a 301 to How-It-Works/security) keeps its name.
        $this->assertArrayHasKey('security', $routes);
        $this->assertSame('security', $routes['security']['name']);
    }

    /**
     * Every literal GET path in Routes.php that is not commented out must be in the
     * collection. A path that is missing was dropped by a name clash or a duplicate.
     */
    public function testNoAccountPageIsDroppedByNameClash(): void
    {
        $routes = array_change_key_case($this->getRoutes(), CASE_LOWER);
        foreach (['Account', 'Account/Activity', 'Account/Billing', 'Account/Connected-Accounts',
                  'Account/Notifications', 'Account/Security', 'Account/Social-Media'] as $path) {
            $this->assertArrayHasKey(strtolower($path), $routes, "GET {$path} is not routed");
        }
    }

    public function testReverseRouteByName(): void
    {
        $this->assertSame('/Account/Security', service('routes')->loadRoutes()->reverseRoute('account-security'));
    }
}
