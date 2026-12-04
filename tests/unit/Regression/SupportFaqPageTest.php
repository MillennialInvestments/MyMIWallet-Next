<?php

declare(strict_types=1);

namespace Tests\Unit\Regression;

use App\Controllers\BaseController;
use CodeIgniter\Test\CIUnitTestCase;
use ReflectionMethod;

/**
 * /Support/FAQ was a 404 (the controller asks for SupportModule/Support/faq,
 * the file sat one folder up) and the old file said only "Coming soon".
 *
 * @internal
 */
final class SupportFaqPageTest extends CIUnitTestCase
{
    public function testFaqViewExistsWhereTheControllerLooks(): void
    {
        $controller = (string) file_get_contents(APPPATH . 'Modules/Support/Controllers/SupportController.php');
        $this->assertStringContainsString("'SupportModule/Support/faq'", $controller);
        $this->assertFileExists(APPPATH . 'Modules/Support/Views/Support/faq.php');
    }

    public function testFaqRendersRealContentWithLiveLinks(): void
    {
        $controller = (new \ReflectionClass(new class () extends BaseController {}))->newInstanceWithoutConstructor();
        $resolve    = new ReflectionMethod(BaseController::class, 'resolveView');
        $resolve->setAccessible(true);
        $name = $resolve->invoke($controller, 'SupportModule/Support/faq');
        $this->assertNotNull($name, 'SupportModule/Support/faq does not resolve');
        $html = view($name, ['nonce' => ['style' => '']]);
        $this->assertStringNotContainsString('Coming soon', $html);
        $this->assertGreaterThanOrEqual(8, substr_count($html, '<details class="faq-item">'));

        $routes = service('routes');
        $routes->loadRoutes();
        $get = array_map('strtolower', array_keys($routes->getRoutes('GET')));
        preg_match_all('#href="([^"]+)"#', $html, $m);
        $paths = [];
        foreach ($m[1] as $href) {
            $path = (string) parse_url(html_entity_decode($href, ENT_QUOTES | ENT_HTML5), PHP_URL_PATH);
            $paths[] = preg_replace('#^/(index\.php/)?#', '', $path);
        }
        $this->assertNotEmpty($paths);
        foreach ($paths as $path) {
            $this->assertContains(strtolower(trim($path, '/')), $get, 'FAQ links to a route that does not exist: ' . $path);
        }
    }
}
