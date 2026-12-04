<?php

declare(strict_types=1);

namespace Tests\Unit\Regression;

use App\Controllers\BaseController;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;

/**
 * Public Blog and Features pages must return a real page.
 *
 * Found in the 2026-12-04 completeness audit:
 * - handlers that built the page but never returned it (blank 200),
 * - views requested as "Modules\..." (no such namespace: 500, and the
 *   "BOOT FAILURE: Invalid file" entries in the live log),
 * - a wrapper layout "themes/default/layouts/index" that does not exist,
 * - three Blog/Investing article routes with no handler,
 * - /Features rendering a "replace this stub" placeholder.
 *
 * The test database has no app schema, so these checks prove the wiring
 * (returned output, resolvable view names, routes, redirects) without
 * rendering pages that read analytics tables.
 *
 * @internal
 */
final class PublicContentPagesRenderTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    /** Controllers whose literal view names must all resolve. */
    private const CONTROLLERS = [
        'app/Modules/Advertise/Controllers/FeaturesController.php',
        'app/Modules/Blog/Controllers/EarningsController.php',
        'app/Modules/Blog/Controllers/HowItWorks.php',
        'app/Modules/Blog/Controllers/InvestingController.php',
        'app/Modules/Blog/Controllers/IRSController.php',
        'app/Modules/Blog/Controllers/NewsAndUpdates.php',
        'app/Modules/Blog/Controllers/PersonalBudgetingController.php',
        'app/Modules/Blog/Controllers/UpdatesController.php',
    ];

    /** Views these controllers name that were already missing; shrink only. */
    private const KNOWN_MISSING = [
        'App\Modules\Advertise\Views\Features\Brokerage_Integrations', // route now redirects
        'App\Modules\Advertise\Views\Features\MyMI_Gold',              // route served by HowItWorks
        'App\Modules\Blog\Views\NewsAndUpdates\index',                 // route served by UpdatesController
        'App\Modules\Blog\Views\IRS\index',                     // Blog/IRS is served by InvestingController::index
    ];

    public function testNoControllerDropsItsRenderedPage(): void
    {
        $offenders = [];
        foreach ($this->phpFiles(['app/Controllers', 'app/Modules']) as $file) {
            if (! str_contains($file, '/Controllers/')) {
                continue;
            }
            foreach (file($file) as $i => $line) {
                if (preg_match('/^\s*\$this->renderTheme\(/', $line)) {
                    $offenders[] = $this->rel($file) . ':' . ($i + 1);
                }
            }
        }

        $this->assertSame([], $offenders, 'renderTheme() returns the page; a bare call sends a blank response');
    }

    public function testNoViewUsesTheMissingModulesNamespaceOrDefaultTheme(): void
    {
        $offenders = [];
        foreach ($this->phpFiles(['app/Controllers', 'app/Modules', 'app/Libraries', 'app/Services']) as $file) {
            foreach (file($file) as $i => $line) {
                if (preg_match("/\\bview\\(\\s*'Modules\\\\/", $line) || str_contains($line, "'themes/default/layouts/index'")) {
                    $offenders[] = $this->rel($file) . ':' . ($i + 1);
                }
            }
        }

        $this->assertSame([], $offenders);
    }

    public function testEveryLiteralViewInPublicContentControllersResolves(): void
    {
        $controller = (new \ReflectionClass(new class () extends BaseController {}))->newInstanceWithoutConstructor();
        $resolve    = new ReflectionMethod(BaseController::class, 'resolveView');
        $resolve->setAccessible(true);

        $missing = [];
        foreach (self::CONTROLLERS as $rel) {
            $source = (string) file_get_contents(ROOTPATH . $rel);
            preg_match_all("/(?:\\bview|renderTheme)\\(\\s*'([^'\$]+)'\\s*[,)]/", $source, $m);
            foreach (array_unique($m[1]) as $raw) {
                $name = str_replace('\\\\', '\\', $raw);
                if (in_array($name, self::KNOWN_MISSING, true)) {
                    continue;
                }
                if ($resolve->invoke($controller, $name) === null) {
                    $missing[] = $rel . ': ' . $name;
                }
            }
        }

        $this->assertSame([], $missing);
        foreach (self::KNOWN_MISSING as $name) {
            $this->assertNull($resolve->invoke($controller, $name), $name . ' now exists: remove it from KNOWN_MISSING');
        }
    }

    public function testInvestingArticleRoutesHaveHandlersAndViews(): void
    {
        $routes = service('routes');
        $routes->loadRoutes();
        $get = $routes->getRoutes('GET');

        foreach ([
            'TheBeginnersGuideToOptionTrading'              => 'The_Beginners_Guide_To_Option_Trading',
            'TheFundamentalsOfInvesting'                    => 'The_Fundamentals_Of_Investing',
            'TipsForEffectiveInvestmentPortfolioManagement' => 'Tips_For_Effective_Investment_Portfolio_Management',
        ] as $method => $view) {
            $this->assertTrue(method_exists(\App\Modules\Blog\Controllers\InvestingController::class, $method), $method);
            $this->assertFileExists(APPPATH . 'Modules/Blog/Views/Investing/' . $view . '.php');
            $handlers = array_filter($get, static fn ($h) => is_string($h) && str_ends_with($h, 'InvestingController::' . $method));
            $this->assertNotSame([], $handlers, $method . ' is not routed');
        }
    }

    public function testFeaturesStubUrlsRedirectToTheFeaturesPage(): void
    {
        foreach (['Features', 'Features/Brokerage-Integrations', 'Features/Brokerage-Integration'] as $path) {
            $result = $this->get($path);
            $result->assertStatus(301);
            $this->assertStringEndsWith('How-It-Works/features-and-plans', $result->response()->getHeaderLine('Location'), $path);
        }
    }

    public function testGoldControllersInitializeMyMIGoldModelAndRenderSafeGoldView(): void
    {
        foreach ([
            'app/Modules/Blog/Controllers/HowItWorks.php',
            'app/Modules/Blog/Controllers/EarningsController.php',
            'app/Modules/Advertise/Controllers/FeaturesController.php',
            'app/Modules/Blog/Controllers/HowItWorksController.php',
        ] as $rel) {
            $src = (string) file_get_contents(ROOTPATH . $rel);
            $this->assertStringNotContainsString('//         $this->MyMIGoldModel', $src, $rel . ' leaves MyMIGoldModel commented out');
            $this->assertStringNotContainsString('// $this->MyMIGoldModel = new MyMIGoldModel()', $src, $rel . ' leaves MyMIGoldModel commented out');
        }

        $html = view('App\Modules\Blog\Views\HowItWorks\MyMI_Gold', [
            'getCoinValue'        => ['current_value' => '0.01'],
            'getInitialCoinValue' => null,
            'siteSettings'        => config('SiteSettings'),
        ]);
        $this->assertStringContainsString('MyMI', $html);
    }

    public function testPublicLayoutAndRenderPagePassRequiredThemeVariables(): void
    {
        $db = db_connect();
        $db->query('CREATE TABLE IF NOT EXISTS bf_marketing_page_seo (id INTEGER PRIMARY KEY AUTOINCREMENT, page_name TEXT, page_title TEXT, page_description TEXT, page_url TEXT, page_internal_url TEXT, page_image TEXT, status TEXT, source TEXT, created_at TEXT, updated_at TEXT)');
        try {
            $layoutHtml = view('themes/public/layouts/index', [
                'content' => '<p>Gold Content</p>',
            ]);
            $this->assertStringContainsString('Gold Content', $layoutHtml);
        } finally {
            $db->query('DROP TABLE IF EXISTS bf_marketing_page_seo');
        }

        foreach ([
            'app/Modules/Blog/Controllers/HowItWorks.php',
            'app/Modules/Blog/Controllers/EarningsController.php',
            'app/Modules/Advertise/Controllers/FeaturesController.php',
        ] as $rel) {
            $src = (string) file_get_contents(ROOTPATH . $rel);
            $this->assertStringContainsString("'siteSettings'", $src, $rel . ' must pass siteSettings to themes/public/layouts/index');
            $this->assertStringContainsString("'uri'", $src, $rel . ' must pass uri to themes/public/layouts/index');
            $this->assertStringContainsString("'userAgent'", $src, $rel . ' must pass userAgent to themes/public/layouts/index');
        }
    }

    public function testHowItWorksDiscordSlugDelegatesWithoutUndefinedSharingGuideUrl(): void
    {
        $controller = new class extends \App\Modules\Blog\Controllers\HowItWorksController {
            public function commonData(): array
            {
                return [];
            }

            protected function renderPublic(string $view, array $data = []): \CodeIgniter\HTTP\ResponseInterface
            {
                return $this->response->setStatusCode(200)->setBody(view($view, $data));
            }
        };

        $request = \Config\Services::incomingrequest(new \Config\App(), false);
        $request->setMethod('get');
        $controller->initController($request, \Config\Services::response(), \Config\Services::logger());

        $response = $controller->show('discord');
        $this->assertSame(200, $response->getStatusCode());
        $body = (string) $response->getBody();
        $this->assertStringContainsString('How The MyMI Discord Works', $body);
        $this->assertStringContainsString('API/Discord/sharingGuide', $body);
        $this->assertStringNotContainsString('<h1 class="mb-3">Discord</h1>', $body);

        $viewHtml = view('App\Modules\Blog\Views\HowItWorks\Discord');
        $this->assertStringContainsString('API/Discord/sharingGuide', $viewHtml);
    }

    public function testPublicBlogViewsRenderSafelyWithoutReportingOrUri(): void
    {
        service('session');
        foreach ([
            'App\Modules\Blog\Views\NewsAndUpdates\Integrating_With_Plaid',
            'App\Modules\Blog\Views\NewsAndUpdates\The_Roadmap_To_The_Future_Of_Finance',
            'App\Modules\Blog\Views\Investing\The_Beginners_Guide_To_Option_Trading',
            'App\Modules\Blog\Views\Investing\The_Fundamentals_Of_Investing',
            'App\Modules\Blog\Views\Investing\Tips_For_Effective_Investment_Portfolio_Management',
            'App\Modules\Blog\Views\HowItWorks\Registering_An_Account',
            'App\Modules\Blog\Views\HowItWorks\Determining_Your_Financial_Goals',
            'App\Modules\Blog\Views\HowItWorks\Setting_Financial_Goals',
            'App\Modules\Blog\Views\HowItWorks\Personal_Budgeting',
            'App\Modules\Blog\Views\HowItWorks\Investment_Portfolio_Management',
            'App\Modules\Blog\Views\HowItWorks\MyMI_Gold',
            'App\Modules\Blog\Views\HowItWorks\Purchase_MyMI_Gold',
            'App\Modules\Blog\Views\HowItWorks\Daily_Financial_News',
            'App\Modules\Blog\Views\HowItWorks\Features_And_Plans',
            'App\Modules\Blog\Views\HowItWorks\Manage_Finances',
            'App\Modules\Blog\Views\HowItWorks\Discord',
            'App\Modules\Blog\Views\HowItWorks\Streaming',
            'App\Modules\Blog\Views\PersonalBudgeting\Importance_Of_Personal_Financial_Budgeting',
            'App\Modules\Blog\Views\IRS\IRS_Expanded_Home_Energy_Tax_Credits',
        ] as $viewName) {
            $html = view($viewName);
            $this->assertNotSame('', trim($html), $viewName . ' rendered empty');
        }
    }

    /**
     * @param list<string> $dirs
     * @return list<string>
     */
    private function phpFiles(array $dirs): array
    {
        $out = [];
        foreach ($dirs as $dir) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOTPATH . $dir, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $path = $f->getPathname();
                if (str_ends_with($path, '.php') && ! str_contains($path, '/Views/') && ! str_contains($path, '/Deprecated/')) {
                    $out[] = $path;
                }
            }
        }
        sort($out);

        return $out;
    }

    private function rel(string $path): string
    {
        return substr($path, strlen(ROOTPATH));
    }
}
