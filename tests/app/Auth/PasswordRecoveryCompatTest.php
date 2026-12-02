<?php

declare(strict_types=1);

use App\Legacy\Auth\Config\Auth as LegacyAuth;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * GTM-018 (incident mymi-boot-forgot-20261201): "BOOT FAILURE: Undefined
 * array key "forgot"". The login page links to GET /forgot, which had no app
 * route, so Myth's auto-discovered AuthController answered it and read
 * views['forgot'] from config('Auth') (the Shield config). The app's own
 * forgot page also crashed on an undefined $email in a redundant hidden field.
 *
 * @internal
 */
final class PasswordRecoveryCompatTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testShieldConfigCarriesTheRecoveryViewsMythReads(): void
    {
        $config = config('Auth');
        $legacy = new LegacyAuth();

        foreach (['forgot', 'reset'] as $key) {
            $this->assertArrayHasKey($key, $config->views, "config('Auth')->views is missing {$key}");
            $this->assertSame($legacy->views[$key], $config->views[$key], "views[{$key}] differs from the legacy Myth config");
        }

        $this->assertTrue(property_exists($config, 'viewLayout'), "config('Auth') is missing viewLayout");
        $this->assertSame($legacy->viewLayout, $config->viewLayout);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string}>
     */
    public static function recoveryRoutes(): iterable
    {
        yield 'GET forgot-password' => ['GET', 'forgot-password', 'forgotPassword'];
        yield 'GET forgot' => ['GET', 'forgot', 'forgotPassword'];
        yield 'POST forgot' => ['POST', 'forgot', 'attemptForgot'];
        yield 'GET reset-password' => ['GET', 'reset-password', 'resetPassword'];
        yield 'POST reset-password' => ['POST', 'reset-password', 'attemptReset'];
    }

    /**
     * @dataProvider recoveryRoutes
     */
    public function testRecoveryRoutesAreOwnedByTheAppController(string $verb, string $path, string $method): void
    {
        $routes = service('routes');
        $routes->loadRoutes();
        $handler = $routes->getRoutes($verb)[$path] ?? null;

        $this->assertIsString($handler, "{$verb} {$path} has no route");
        $this->assertSame('\\App\\Controllers\\AuthController::' . $method, '\\' . ltrim($handler, '\\'), "{$verb} {$path} must not fall through to Myth's controller");
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function forgotPages(): iterable
    {
        yield 'forgot-password' => ['forgot-password'];
        yield 'forgot (login page link)' => ['forgot'];
    }

    /**
     * @dataProvider forgotPages
     */
    public function testForgotPageRendersOneEmailInputWithCsrf(string $path): void
    {
        $result = $this->get($path);

        $result->assertStatus(200);
        $html = (string) $result->response()->getBody();

        $this->assertSame(1, preg_match_all('/<input[^>]*name="email"/i', $html), 'exactly one email input is submitted');
        $this->assertStringNotContainsString('type="hidden" name="email"', $html);
        $this->assertMatchesRegularExpression('#<form[^>]*action="[^"]*/forgot"[^>]*method="post"#i', $html);
        $this->assertStringContainsString('name="' . csrf_token() . '"', $html);
    }

    public function testForgotPageKeepsTheTypedEmailAfterAValidationError(): void
    {
        $result = $this->withSession(['_ci_old_input' => ['post' => ['email' => 'member@example.com']]])
            ->get('forgot-password');

        $result->assertStatus(200);
        $this->assertStringContainsString('value="member@example.com"', (string) $result->response()->getBody());
    }

    public function testLoginPageForgotLinkResolvesToTheAppRoute(): void
    {
        $this->assertSame(site_url('forgot'), url_to('forgot'));
    }
}
