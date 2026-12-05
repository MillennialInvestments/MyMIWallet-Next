<?php

declare(strict_types=1);

namespace Tests\Unit\Ops;

use App\Libraries\Ops\OpsJobRegistry;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * 2026-12-05 deep health: the headers scan averaged per-page scores (one 0/100
 * page hid behind a passing average), only looked for an enforced CSP, and the
 * daily log triage re-read emergency.log since July into a 5.6 MB report.
 */
final class DeepHealthScannerTest extends CIUnitTestCase
{
    private const REQ = ['strict-transport-security', 'content-security-policy', 'x-frame-options', 'x-content-type-options', 'referrer-policy'];

    private function base(): array
    {
        return ['strict-transport-security' => 'x', 'x-frame-options' => 'x', 'x-content-type-options' => 'x', 'referrer-policy' => 'x'];
    }

    public function testCspModesAreDistinguished(): void
    {
        $enforced = OpsJobRegistry::classifyHeaderScan('u', 200, $this->base() + ['content-security-policy' => 'a'], null, self::REQ);
        $ro       = OpsJobRegistry::classifyHeaderScan('u', 200, $this->base() + ['content-security-policy-report-only' => 'a'], null, self::REQ);
        $missing  = OpsJobRegistry::classifyHeaderScan('u', 200, $this->base(), null, self::REQ);

        $this->assertSame('enforced', $enforced['csp_mode']);
        $this->assertSame('report_only', $ro['csp_mode']);
        $this->assertSame('missing', $missing['csp_mode']);
        $this->assertTrue($ro['pass'], 'report-only meets the current report_only policy');
        $this->assertFalse($missing['pass']);
        $this->assertSame([], $ro['missing'], 'CSP is judged by mode, not listed as a missing header');
    }

    public function testReportOnlyIsNotCompliantWhenEnforcementIsRequired(): void
    {
        $ro = OpsJobRegistry::classifyHeaderScan('u', 200, $this->base() + ['content-security-policy-report-only' => 'a'], null, self::REQ, 'enforced');
        $this->assertFalse($ro['csp_ok']);
        $this->assertFalse($ro['pass']);
    }

    public function testTransportAndStatusAreSeparateFromHeaders(): void
    {
        $down = OpsJobRegistry::classifyHeaderScan('u', null, [], 'timeout', self::REQ);
        $nf   = OpsJobRegistry::classifyHeaderScan('u', 404, $this->base() + ['content-security-policy-report-only' => 'a'], null, self::REQ);

        $this->assertFalse($down['transport_ok']);
        $this->assertTrue($nf['transport_ok']);
        $this->assertFalse($nf['http_ok']);
        $this->assertFalse($nf['pass'], 'a 404 never passes even with every header');
    }

    public function testOneFailingPageIsNotAveragedAway(): void
    {
        $good = OpsJobRegistry::classifyHeaderScan('a', 200, $this->base() + ['content-security-policy-report-only' => 'a'], null, self::REQ);
        $bad  = OpsJobRegistry::classifyHeaderScan('b', 404, [], null, self::REQ);
        $sum  = OpsJobRegistry::summarizeHeaderScan([$good, $good, $good, $bad]);

        $this->assertSame('attention', $sum['status']);
        $this->assertSame(1, $sum['count']);
        $this->assertStringContainsString('csp_report_only=3', $sum['message']);
        $this->assertStringContainsString('csp_missing=1', $sum['message']);
        $this->assertSame('ok', OpsJobRegistry::summarizeHeaderScan([$good])['status']);
    }

    public function testFingerprintGroupsRepeatsAndDropsVolatileParts(): void
    {
        $a = '{"timestamp":"2026-12-04T19:25:26+00:00","message":"BOOT FAILURE: Undefined variable $reporting","context":{"trace":"x"}}';
        $b = '{"timestamp":"2026-12-05T01:02:03+00:00","message":"BOOT FAILURE: Undefined variable $reporting","context":{"trace":"y"}}';
        $this->assertSame(OpsJobRegistry::fingerprint($a), OpsJobRegistry::fingerprint($b));

        $c = 'ERROR - 2026-12-05 10:00:00 --> [REQ_ID=9c3743bc45d8] [404_ROUTE] app_route_missing GET /Wallets/12345';
        $d = 'ERROR - 2026-12-05 11:30:00 --> [REQ_ID=418f03f8845b] [404_ROUTE] app_route_missing GET /Wallets/678';
        $this->assertSame(OpsJobRegistry::fingerprint($c), OpsJobRegistry::fingerprint($d));
        $this->assertStringContainsString('/Wallets/N', OpsJobRegistry::fingerprint($c));
    }

    public function testLineTimeReadsBothLogFormats(): void
    {
        $this->assertSame(strtotime('2026-12-05 10:00:00'), OpsJobRegistry::lineTime('ERROR - 2026-12-05 10:00:00 --> x'));
        $this->assertSame(strtotime('2026-07-12T03:05:37+00:00'), OpsJobRegistry::lineTime('{"timestamp":"2026-07-12T03:05:37+00:00"}'));
        $this->assertNull(OpsJobRegistry::lineTime('no time here'));
    }

    public function testTriageSkipsOldLinesInARecentFile(): void
    {
        $dir = sys_get_temp_dir() . '/triage-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $now = strtotime('2026-12-05 13:00:00 UTC');
        $lines = [];
        $lines[] = json_encode(['timestamp' => '2026-07-12T03:05:37+00:00', 'level' => 'ERROR', 'message' => 'old fault']);
        for ($i = 0; $i < 50; $i++) {
            $lines[] = json_encode(['timestamp' => gmdate('c', $now - 60 * $i), 'level' => 'ERROR', 'message' => 'BOOT FAILURE: same fault ' . $i]);
        }
        file_put_contents($dir . '/emergency.log', implode("\n", $lines) . "\n");

        $out = (new OpsJobRegistry())->dispatch('ops.logs.triage_daily', ['logs_dir' => $dir, 'now' => $now]);

        $this->assertSame(1, $out['count'], '50 repeats are one group');
        $this->assertSame(50, $out['total']);
        $this->assertStringNotContainsString('old fault', $out['report_markdown']);
        $this->assertLessThan(4096, strlen($out['report_markdown']));

        @unlink($dir . '/emergency.log');
        @rmdir($dir);
    }

    public function testReportsNameTheRelease(): void
    {
        $dir = sys_get_temp_dir() . '/rel-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir . '/REVISION', "E1D5624153B2ABCDEF\n");
        $this->assertSame('e1d5624153b2', OpsJobRegistry::releaseRevision($dir));
        file_put_contents($dir . '/REVISION', "not-a-sha\n");
        $this->assertNull(OpsJobRegistry::releaseRevision($dir));
        @unlink($dir . '/REVISION');
        @rmdir($dir);
    }
}
