<?php

declare(strict_types=1);

namespace App\Services\AIOps;

/**
 * GET-only page crawl for staging (2026-12-04 completeness audit).
 *
 * The form test proves forms submit; it never opens most pages, so blank
 * pages, 500s and missing views reached production. This lists every plain
 * GET route, skips ones that act on GET (logout, cron, sync, delete...), and
 * classifies what each returns.
 */
final class PageCrawlService
{
    /** Route prefixes that are not pages. */
    private const SKIP_PREFIXES = ['API/', 'APIs/', 'api/', 'Apex/', 'cron', 'Cron', 'webhook', 'Webhook', 'Ops/', 'index.php/', 'healthz', 'csp-report', 'sw.js', 'Auth/provider'];

    /**
     * Exact paths that are not pages: uptime probes, the bare API root, and
     * developer-only probes and Shield test forms (Routes.php registers them
     * outside production only).
     */
    private const SKIP_EXACT = ['API', 'health', 'status', 'system/healthz', 'login-shield', 'register-shield'];

    /** Developer-only route prefixes (debug probes, test crashes). */
    private const SKIP_DEV_PREFIXES = ['Debug/', 'debug/', 'Dev/', 'test/'];

    /** Words in a path that mean a GET does something; never crawled. */
    private const ACTION_WORDS = [
        'logout', 'signout', 'sign-out', 'delete', 'remove', 'cancel', 'unsubscribe', 'run', 'sync', 'refresh',
        'generate', 'process', 'send', 'fetch', 'import', 'export', 'download', 'approve', 'reject', 'ban',
        'activate', 'resend', 'reset', 'callback', 'complete', 'confirm', 'execute', 'test', 'purge', 'clear',
        'toggle', 'disconnect', 'unlink', 'link', 'mark', 'update', 'save', 'store', 'submit', 'create', 'add',
        'claim', 'pay', 'purchase', 'withdraw', 'deposit', 'transfer', 'swap', 'trade', 'mint', 'broadcast',
    ];

    /**
     * @param array<string, mixed> $getRoutes path => handler, from RouteCollection::getRoutes('GET')
     *
     * @return list<string> crawlable paths, sorted
     */
    public static function crawlablePaths(array $getRoutes): array
    {
        $out = [];
        foreach (array_keys($getRoutes) as $path) {
            $path = (string) $path;
            if ($path === '' || str_contains($path, '(') || str_contains($path, '[') || str_contains($path, '*')) {
                continue;
            }
            if (in_array($path, self::SKIP_EXACT, true)) {
                continue;
            }
            foreach ([...self::SKIP_PREFIXES, ...self::SKIP_DEV_PREFIXES] as $prefix) {
                if (str_starts_with($path, $prefix)) {
                    continue 2;
                }
            }
            $lower = strtolower($path);
            foreach (self::ACTION_WORDS as $word) {
                if (preg_match('/(^|[\/_\-])' . preg_quote($word, '/') . '/', $lower) || preg_match('/[a-z]' . preg_quote(ucfirst($word), '/') . '/', $path)) {
                    continue 2;
                }
            }
            $out[$path === '/' ? '/' : '/' . ltrim($path, '/')] = true;
        }
        $paths = array_keys($out);
        sort($paths);

        return $paths;
    }

    /**
     * @return array{result: string, reason: string}
     */
    public static function classify(int $status, string $body, string $location = '', string $contentType = ''): array
    {
        if ($status >= 500 || $status === 0) {
            return ['result' => 'FAIL', 'reason' => $status === 0 ? 'no response' : 'server error ' . $status];
        }
        // JSON and plain-text answers are data endpoints called by pages, not
        // pages; a short body there is normal. Their 404s mean "nothing found".
        if (self::isDataResponse($contentType, $body)) {
            return ['result' => 'PASS', 'reason' => 'data endpoint (' . $status . ')'];
        }
        if ($status === 404) {
            return ['result' => 'FAIL', 'reason' => 'route exists but page 404s (missing handler or view)'];
        }
        if ($status >= 300 && $status < 400) {
            return ['result' => 'PASS', 'reason' => 'redirect' . ($location !== '' ? ' to ' . $location : '')];
        }
        if (in_array($status, [401, 403, 405, 429], true)) {
            return ['result' => 'PASS', 'reason' => 'refused (' . $status . ')'];
        }
        if (preg_match('/Fatal error|Uncaught |Whoops!|ErrorException|Stack trace:|Undefined (variable|index|array key)/', $body)) {
            return ['result' => 'FAIL', 'reason' => 'PHP error text in page'];
        }
        if ($status === 200 && strlen(trim($body)) < 200) {
            return ['result' => 'FAIL', 'reason' => 'blank page (' . strlen(trim($body)) . ' bytes)'];
        }
        if ($status >= 400) {
            return ['result' => 'FAIL', 'reason' => 'status ' . $status];
        }

        return ['result' => 'PASS', 'reason' => 'ok'];
    }

    private static function isDataResponse(string $contentType, string $body): bool
    {
        $type = strtolower(trim(explode(';', $contentType)[0]));
        if (in_array($type, ['application/json', 'application/problem+json', 'text/plain'], true)) {
            return true;
        }
        $trim = ltrim($body);
        if ($type === '' && $trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
            return json_decode($trim) !== null || $trim === 'null';
        }

        return false;
    }
}
