<?php

declare(strict_types=1);

namespace App\Commands\Sports;

use App\Commands\SafeBaseCommand;
use App\Modules\Sports\Libraries\PredictionMarketsFeed;
use CodeIgniter\CLI\CLI;

/**
 * Pulls the most traded open prediction markets from Polymarket and Kalshi
 * (free public read APIs, no key), settles paper trades on markets that have
 * resolved, and retires the illustrative markets earlier builds seeded.
 * Read-only toward both sources: nothing is traded.
 */
class SportsMarkets extends SafeBaseCommand
{
    use SportsOptionsTrait;

    protected $group       = 'Sports';
    protected $name        = 'sports:markets';
    protected $description = 'Sync Polymarket and Kalshi market prices and settle paper trades (read-only, no key).';
    protected $usage       = 'sports:markets [--per-provider=40] [--json]';
    protected $options     = [
        '--per-provider' => 'Markets to list from each source (default 40, max 100).',
        '--json'         => 'JSON output.',
    ];

    public function run(array $params)
    {
        $this->parseParams($params);
        $json = $this->flag($params, 'json');
        $per = is_numeric($v = $this->opt($params, 'per-provider')) ? max(5, min(100, (int) $v)) : 40;

        try {
            $r = (new PredictionMarketsFeed(db_connect()))->sync($per);
            $ok = ($r['polymarket'] + $r['kalshi']) > 0;
            $r = ['status' => $ok ? ($r['errors'] === [] ? 'PASS' : 'PARTIAL') : 'FAIL'] + $r;
        } catch (\Throwable $e) {
            $r = ['status' => 'FAIL', 'reason' => $e->getMessage()];
        }

        $code = $r['status'] === 'FAIL' ? 1 : 0;
        if ($json) {
            CLI::write((string) json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $pairs = [];
            foreach ($r as $k => $v) {
                $pairs[] = strtoupper((string) $k) . '=' . (is_array($v) ? (string) json_encode($v, JSON_UNESCAPED_SLASHES) : var_export($v, true));
            }
            CLI::write('SEMANTIC_RESULT=' . implode(' ', $pairs), $code === 0 ? 'green' : 'red');
        }

        return $code;
    }
}
