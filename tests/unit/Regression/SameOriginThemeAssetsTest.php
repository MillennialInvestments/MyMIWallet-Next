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
        yield 'public/layouts/header.php' => ['app/Views/themes/public/layouts/header.php', ['/assets/vendor/jquery/jquery-3.6.0.min.js', '/assets/js/csrf-shim.js', '/assets/js/dev-html-guard.js']];
        yield 'dashboard/layouts/header.php' => ['app/Views/themes/dashboard/layouts/header.php', ['/assets/vendor/jquery/jquery-3.6.0.min.js', '/assets/js/csrf-shim.js', '/assets/js/dev-html-guard.js']];
        yield 'dashboard/layouts/custom-js.php' => ['app/Views/themes/dashboard/layouts/custom-js.php', ['/assets/js/app/budget-dashboard.js', '/assets/js/dev-html-guard.js']];
        yield 'public/layouts/js-links.php' => ['app/Views/themes/public/layouts/js-links.php', ['/assets/vendor/bootstrap5/bootstrap.bundle.min.js', '/assets/js/scripts.js', '/assets/vendor/bootstrap-select/bootstrap-select.min.js', '/assets/vendor/select2/js/select2.min.js', '/assets/vendor/jquery-validation/jquery.validate.min.js', '/assets/vendor/jquery-knob/jquery.knob.min.js', '/assets/vendor/flatpickr/js/flatpickr.min.js', '/assets/js/datatables-helper.js', '/assets/js/navbar-search.js', '/assets/js/charts/gd-invest.js', '/assets/vendor/summernote/js/summernote.min.js', '/assets/vendor/aos/aos.js', '/assets/vendor/aos/aos.css']];
        yield 'dashboard/layouts/js-links.php' => ['app/Views/themes/dashboard/layouts/js-links.php', ['/assets/vendor/bootstrap5/bootstrap.bundle.min.js', '/assets/js/scripts.js', '/assets/js/datatables-helper.js', '/assets/js/sidebar-menu-fix.js', '/assets/js/sidebar-toggle.js', '/assets/vendor/bootstrap-select/bootstrap-select.min.js', '/assets/vendor/select2/js/select2.min.js', '/assets/vendor/jquery-validation/jquery.validate.min.js', '/assets/vendor/jquery-knob/jquery.knob.min.js', '/assets/vendor/flatpickr/js/flatpickr.min.js', '/assets/js/navbar-search.js', '/assets/js/charts/gd-invest.js', '/assets/vendor/summernote/js/summernote.min.js']];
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

    public function testOptionalScriptAssetsPreserveExistenceChecksAndUseDocumentOrigin(): void
    {
        foreach (['public', 'dashboard'] as $theme) {
            $source = (string) file_get_contents(ROOTPATH . 'app/Views/themes/' . $theme . '/layouts/js-links.php');
            preg_match_all("/asset_if_exists\\('([^']+)'([^)]*)\\)/", $source, $matches, PREG_SET_ORDER);
            $this->assertNotEmpty($matches, $theme);

            foreach ($matches as $match) {
                $this->assertStringStartsWith('assets/', $match[1], $theme);
                $this->assertSame(", ''", $match[2], $theme);
            }
            $this->assertStringContainsString('/assets/js/datatables-helper.js', $source);
            $this->assertStringContainsString("'?v=' . \$dataTablesHelperVersion", $source);
        }
    }

    public function testBothBuiltViteImplementationsUseDocumentOrigin(): void
    {
        foreach (['asset_helper.php', 'vite_helper.php'] as $helper) {
            $source = (string) file_get_contents(APPPATH . 'Helpers/' . $helper);
            $this->assertStringNotContainsString("base_url('assets/build/", $source);
            $this->assertStringNotContainsString("site_url('assets/build/", $source);
            $this->assertSame(2, substr_count($source, "'/assets/build/'"), $helper);
        }

        $source = (string) file_get_contents(APPPATH . 'Helpers/asset_helper.php');
        $this->assertStringContainsString('$nonceAttr = $resolveNonce();', $source);
    }

    public function testStylesheetViewsRenderRootRelativeAssetsAndCacheVersions(): void
    {
        foreach (['public', 'dashboard'] as $theme) {
            $html = view('themes/' . $theme . '/layouts/css-links', [
                'nonce' => ['style' => '', 'script' => ''],
                'csp' => ['script' => ''],
                'cspNonce' => '',
            ]);
            // The browser interprets HTML entities in href attributes. Inspect
            // those decoded values, not the serialized PHP-escaped markup.
            $document = new \DOMDocument();
            $this->assertTrue($document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING), $theme);
            $assets = [];
            foreach ($document->getElementsByTagName('link') as $link) {
                if (strtolower($link->getAttribute('rel')) !== 'stylesheet') {
                    continue;
                }
                $url = $link->getAttribute('href');
                $this->assertStringStartsWith('/assets/', $url, $theme);
                $assets[] = $url;
            }
            $this->assertNotEmpty($assets, $theme);

            $stylesheetUrls = implode("\n", $assets);
            $this->assertMatchesRegularExpression('~^/assets/css/mymiwallet\\.mobile\\.css\\?v=[0-9]+$~m', $stylesheetUrls);
            if ($theme === 'public') {
                $this->assertMatchesRegularExpression('~^/assets/css/mymi-homepage\\.css\\?v=[0-9]+$~m', $stylesheetUrls);
                $this->assertContains('/assets/css/dashlite3.css?ver=3.0.2', $assets);
            }
        }
    }

    public function testJqueryLoadsExactlyOnceBeforeBodyViewScripts(): void
    {
        foreach (['public', 'dashboard'] as $theme) {
            $root = APPPATH . 'Views/themes/' . $theme . '/layouts/';
            $header = (string) file_get_contents($root . 'header.php');
            $footerScripts = (string) file_get_contents($root . 'js-links.php');
            $layout = (string) file_get_contents($root . 'index.php');
            $asset = '/assets/vendor/jquery/jquery-3.6.0.min.js';

            $this->assertSame(1, substr_count($header, $asset), $theme);
            $this->assertStringNotContainsString($asset, $footerScripts, $theme);
            $this->assertStringContainsString(
                '<script src="<?= \'/assets/vendor/jquery/jquery-3.6.0.min.js\'; ?>"<?= script_nonce_attr() ?>></script>',
                $header,
                $theme
            );
            $this->assertLessThan(strpos($header, '</head>'), strpos($header, $asset), $theme);
            $head = strpos($layout, "view('themes/" . $theme . "/layouts/header'");
            $body = strpos($layout, '<body');
            $this->assertNotFalse($head, $theme);
            $this->assertNotFalse($body, $theme);
            $this->assertLessThan($body, $head, $theme);
        }
    }


    public function testMinimalPublicHeaderLoadsJqueryBeforeAuthenticationBody(): void
    {
        $header = (string) file_get_contents(APPPATH . 'Views/themes/public/layouts/header_min.php');
        $footerScripts = (string) file_get_contents(APPPATH . 'Views/themes/public/layouts/js-links.php');
        $layout = (string) file_get_contents(APPPATH . 'Views/Auth/layout.php');
        $asset = '/assets/vendor/jquery/jquery-3.6.0.min.js';

        $this->assertSame(1, substr_count($header, $asset));
        $this->assertStringContainsString(
            '<script src="<?= \'/assets/vendor/jquery/jquery-3.6.0.min.js\'; ?>"<?= script_nonce_attr() ?>></script>',
            $header
        );
        $this->assertStringNotContainsString($asset, $footerScripts);
        $this->assertLessThan(strpos($header, '</head>'), strpos($header, $asset));

        $headerCall = strpos($layout, 'layouts\\header_min');
        $body = strpos($layout, '<body');
        $this->assertNotFalse($headerCall);
        $this->assertNotFalse($body);
        $this->assertLessThan($body, $headerCall);
    }

}
