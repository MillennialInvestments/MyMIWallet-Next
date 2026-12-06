<?php

declare(strict_types=1);

namespace Tests\Unit\Regression;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Theme assets must stay on the document origin, even if app.baseURL names
 * another host. Do not weaken CSP to permit cross-origin first-party assets.
 *
 * @internal
 */
final class SameOriginThemeAssetsTest extends CIUnitTestCase
{
    public static function themeAssets(): iterable
    {
        yield 'public/layouts/css-links.php' => ['app/Views/themes/public/layouts/css-links.php', ['/assets/vendor/bootstrap5/bootstrap.min.css', '/assets/vendor/bootstrap-select/bootstrap-select.min.css', '/assets/css/dashlite.css', '/assets/css/dashlite3.css?ver=3.0.2', '/assets/vendor/fontawesome/css/all.min.css', '/assets/vendor/aos/aos.css', '/assets/css/responsive-overrides.css', '/assets/vendor/datatables/1.11.5/css/jquery.dataTables.min.css', '/assets/css/inline-fixes.css', '/assets/css/mymiwallet.mobile.css', '/assets/css/website.css', '/assets/css/mymi-homepage.css']];
        yield 'dashboard/layouts/css-links.php' => ['app/Views/themes/dashboard/layouts/css-links.php', ['/assets/vendor/bootstrap5/bootstrap.min.css', '/assets/vendor/datatables/1.11.5/css/jquery.dataTables.min.css', '/assets/css/dashlite.css', '/assets/css/theme.css', '/assets/css/dashlite-new.css', '/assets/css/website.css', '/assets/css/libs/bootstrap-icons.css', '/assets/css/responsive-overrides.css', '/assets/css/inline-fixes.css', '/assets/css/mymi-transaction-modal.css', '/assets/css/mymiwallet.mobile.css']];
        yield 'public/layouts/header.php' => ['app/Views/themes/public/layouts/header.php', ['/assets/js/csrf-shim.js', '/assets/js/dev-html-guard.js']];
        yield 'dashboard/layouts/header.php' => ['app/Views/themes/dashboard/layouts/header.php', ['/assets/js/csrf-shim.js', '/assets/js/dev-html-guard.js']];
        yield 'dashboard/layouts/custom-js.php' => ['app/Views/themes/dashboard/layouts/custom-js.php', ['/assets/js/app/budget-dashboard.js', '/assets/js/dev-html-guard.js']];
    }

    /**
     * @dataProvider themeAssets
     */
    public function testKnownStaticAssetsStayOnDocumentOrigin(string $path, array $assets): void
    {
        $source = (string) file_get_contents(ROOTPATH . $path);
        $this->assertStringNotContainsString("base_url('assets/", $source);

        foreach ($assets as $asset) {
            $this->assertStringContainsString("'" . $asset . "'", $source, $path);
        }
    }

    public function testStylesheetViewsRenderRootRelativeAssetsAndCacheVersions(): void
    {
        foreach (['public', 'dashboard'] as $theme) {
            $html = view('themes/' . $theme . '/layouts/css-links', [
                'nonce' => ['style' => '', 'script' => ''],
                'csp' => ['script' => ''],
                'cspNonce' => '',
            ]);
            preg_match_all('/<link\\b[^>]*\\bhref="([^"]+)"/i', $html, $matches);
            $this->assertNotEmpty($matches[1], $theme);
            $assets = array_values(array_filter($matches[1], static fn (string $url): bool => str_contains($url, '/assets/')));
            $this->assertNotEmpty($assets, $theme);

            foreach ($assets as $url) {
                $this->assertStringStartsWith('/assets/', $url, $theme);
            }

            $this->assertStringContainsString('/assets/css/mymiwallet.mobile.css?v=', $html);
            if ($theme === 'public') {
                $this->assertStringContainsString('/assets/css/mymi-homepage.css?v=', $html);
                $this->assertStringContainsString('/assets/css/dashlite3.css?ver=3.0.2', $html);
            }
        }
    }
}
