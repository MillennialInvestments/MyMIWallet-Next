<?php

declare(strict_types=1);

namespace App\Commands\AIOps\Pages;

use App\Commands\SafeBaseCommand;
use App\Services\AIOps\FormSubmissionPolicy;
use App\Services\AIOps\FormTestSession;
use App\Services\AIOps\PageCrawlService;
use CodeIgniter\CLI\CLI;
use Config\Services;

/**
 * GET every plain page on an allow-listed non-production host and report
 * blank pages, 404s on defined routes, 500s and PHP error text.
 */
class PageCrawl extends SafeBaseCommand
{
    protected $group       = 'AIOps - QA';
    protected $name        = 'aiops:page:crawl';
    protected $description = 'GET every plain page on an allow-listed non-production host (signed in when AIOPS_FORM_TEST_LOGIN is set) and report broken pages.';
    protected $usage       = 'aiops:page:crawl --base=https://staging.example [--limit=N] [--json]';
    protected $options     = [
        '--base'  => 'Base URL; its host must be in AIOPS_FORM_TEST_ALLOWED_HOSTS.',
        '--limit' => 'Max pages to open (default all).',
        '--json'  => 'Print JSON.',
        '--list'  => 'Only print the paths that would be opened; no requests.',
    ];

    public function run(array $params)
    {
        // `--base=https://x` arrives as one key, which CLI::getOption() misses;
        // parseParams() splits it (staging run 2026-12-04 refused the host).
        [, $flags] = $this->parseParams($params);
        $opt = static fn (string $k) => $flags[$k] ?? CLI::getOption($k);
        $routes = Services::routes();
        $routes->loadRoutes();
        $paths = PageCrawlService::crawlablePaths($routes->getRoutes('GET'));
        $limit = (int) ($opt('limit') ?? 0);
        if ($limit > 0) {
            $paths = array_slice($paths, 0, $limit);
        }

        if ($opt('list') !== null) {
            foreach ($paths as $p) {
                CLI::write($p);
            }
            CLI::write(count($paths) . ' pages');

            return EXIT_SUCCESS;
        }

        if (ENVIRONMENT === 'production') {
            CLI::error('Refusing to crawl from a production environment.');

            return EXIT_ERROR;
        }
        $base = rtrim((string) ($opt('base') ?? ''), '/');
        $host = (string) parse_url($base, PHP_URL_HOST);
        if ($host === '' || ! in_array(strtolower($host), array_map('strtolower', FormSubmissionPolicy::allowedHostsFromEnv()), true)) {
            CLI::error('Base host must be listed in AIOPS_FORM_TEST_ALLOWED_HOSTS.');

            return EXIT_ERROR;
        }

        $session = FormTestSession::fromEnv() ?? new FormTestSession();
        $session->ensureLoggedIn();
        $client  = Services::curlrequest(['timeout' => 25, 'http_errors' => false, 'allow_redirects' => false], null, null, false);

        $rows = [];
        $fail = 0;
        foreach ($paths as $path) {
            $status = 0;
            $body   = '';
            $loc    = '';
            $type   = '';
            try {
                $resp   = $client->request('GET', $base . $path, $session->requestOptions());
                $session->absorb($resp);
                $status = $resp->getStatusCode();
                $body   = (string) $resp->getBody();
                $loc    = $resp->getHeaderLine('Location');
                $type   = $resp->getHeaderLine('Content-Type');
            } catch (\Throwable $e) {
                $body = $e->getMessage();
            }
            $c = PageCrawlService::classify($status, $body, $loc, $type);
            if ($c['result'] === 'FAIL') {
                $fail++;
            }
            $rows[] = ['path' => $path, 'status' => $status] + $c;
        }

        if ($opt('json') !== null) {
            CLI::write((string) json_encode(['signed_in' => $session->isLoggedIn(), 'pages' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            foreach ($rows as $r) {
                if ($r['result'] === 'FAIL') {
                    CLI::write(sprintf('FAIL %3d %s  (%s)', $r['status'], $r['path'], $r['reason']), 'red');
                }
            }
        }
        CLI::write(sprintf('Pages: %d checked, PASS %d, FAIL %d (signed in: %s)', count($rows), count($rows) - $fail, $fail, $session->isLoggedIn() ? 'yes' : 'no'));

        return $fail > 0 ? EXIT_ERROR : EXIT_SUCCESS;
    }

    protected function isDestructive(): bool
    {
        return false;
    }
}
