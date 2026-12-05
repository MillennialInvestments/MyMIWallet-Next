<?php

use App\Filters\SecurityHeadersFilter;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\SecurityHeaders;

/**
 * GTM-030: pages carry security headers and a report-only CSP.
 *
 * @internal
 */
final class SecurityHeadersTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        // Filters elsewhere set JSON on the shared response; start from a clean one
        // so the HTML-only CSP check sees this test's own page.
        \Config\Services::resetSingle('response');
    }

    protected function tearDown(): void
    {
        // AGENTS.md: suites that inject the authentication mock reset it here.
        \Config\Services::resetSingle('authentication');
        parent::tearDown();
    }

    public function testLoginPageHasHeadersAndReportOnlyCsp(): void
    {
        $result = $this->get('login');
        $response = $result->response();

        $this->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->getHeaderLine('Referrer-Policy'));
        $csp = $response->getHeaderLine('Content-Security-Policy-Report-Only');
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString('report-uri /csp-report', $csp);
        $this->assertSame('', $response->getHeaderLine('Content-Security-Policy'), 'CSP must not be enforced yet');
    }

    public function testPolicyIncludesNonceWhenPresent(): void
    {
        $policy = SecurityHeadersFilter::buildPolicy(new SecurityHeaders(), 'abc123def456');
        $this->assertStringContainsString("'nonce-abc123def456'", $policy);
        $this->assertStringNotContainsString("'nonce-'", SecurityHeadersFilter::buildPolicy(new SecurityHeaders(), null));
        $this->assertStringNotContainsString('evil', SecurityHeadersFilter::buildPolicy(new SecurityHeaders(), "x'; script-src evil"));
    }

    public function testCspReportEndpointAcceptsReports(): void
    {
        $body = json_encode(['csp-report' => ['violated-directive' => 'script-src', 'blocked-uri' => 'inline', 'document-uri' => 'https://example.test/login?x=1']]);
        $result = $this->withBody($body)->withHeaders(['Content-Type' => 'application/csp-report'])->post('csp-report');
        $result->assertStatus(204);
    }

    /** 404 pages come from the 404 override, which skips after-filters. */
    public function testNotFoundPageCarriesSecurityHeaders(): void
    {
        config('App')->indexPage = '';
        $result   = $this->get('no-such-page-' . bin2hex(random_bytes(3)));
        $response = $result->response();

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $response->getHeaderLine('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->getHeaderLine('Referrer-Policy'));
        $this->assertStringContainsString("object-src 'none'", $response->getHeaderLine('Content-Security-Policy-Report-Only'));
    }

    public function testGuestIsRedirectedFromAccountSecurityWithHeaders(): void
    {
        config('App')->indexPage = '';
        // A guest: other tests can leave a signed-in session or auth mock behind.
        \Config\Services::injectMock('authentication', new class {
            public function check(): bool { return false; }
            public function id() { return null; }
            public function isLoggedIn(): bool { return false; }
            public function user() { return null; }
        });
        $result   = $this->withSession([])->get('Account/Security');
        $response = $result->response();

        $this->assertTrue($result->isRedirect(), 'guest must be sent to login, not 404/200');
        $this->assertStringContainsStringIgnoringCase('login', $response->getHeaderLine('Location'));
        $this->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
    }

    public function testEnforceSwitchMovesPolicyToEnforcedHeader(): void
    {
        $cfg = config(SecurityHeaders::class);
        $cfg->cspEnforce = true;
        try {
            $response = $this->get('login')->response();
            $this->assertNotSame('', $response->getHeaderLine('Content-Security-Policy'));
            $this->assertSame('', $response->getHeaderLine('Content-Security-Policy-Report-Only'));
        } finally {
            $cfg->cspEnforce = false;
        }
    }
}
