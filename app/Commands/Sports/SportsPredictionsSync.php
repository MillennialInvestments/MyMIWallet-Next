<?php

declare(strict_types=1);

namespace App\Commands\Sports;

use App\Commands\SafeBaseCommand;
use App\Modules\Sports\Libraries\PredictionMarketsFeed;
use CodeIgniter\CLI\CLI;

/**
 * Older name for sports:markets. Syncs real Polymarket and Kalshi prices.
 * When the sources cannot be reached it changes nothing (it used to nudge
 * stored prices at random, which made up numbers).
 */
class SportsPredictionsSync extends SafeBaseCommand
{
    use SportsOptionsTrait;

    protected $group       = 'Sports';
    protected $name        = 'sports:predictions:sync';
    protected $description = 'Sync live event contract pricing and volume from Polymarket and Kalshi.';
    protected $usage       = 'sports:predictions:sync [--limit=20] [--esports-json=PATH] [--json]';
    protected $options     = [
        '--limit'        => 'Markets to list from each source (default 20).',
        '--esports-json' => 'Optional path to normalized StartGG simulated listings JSON.',
        '--json'         => 'JSON output.',
    ];

    public function run(array $params)
    {
        $this->parseParams($params);
        $limit = max(5, min(100, (int) ($this->opt($params, 'limit') ?? 20)));
        $esportsJson = $this->opt($params, 'esports-json');
        try {
            $feed = new PredictionMarketsFeed(db_connect());
            $r = $feed->sync($limit);
            if (is_string($esportsJson) && $esportsJson !== '' && is_file($esportsJson)) {
                $decoded = json_decode((string) file_get_contents($esportsJson), true);
                if (is_array($decoded)) {
                    $r['esports'] = $feed->syncEsportsEvents($decoded);
                }
            }
            $r = ['status' => ($r['polymarket'] + $r['kalshi']) > 0 ? 'PASS' : 'FAIL'] + $r;
        } catch (\Throwable $e) {
            $r = ['status' => 'FAIL', 'reason' => $e->getMessage()];
        }
        CLI::write($this->flag($params, 'json') ? (string) json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : 'SEMANTIC_RESULT=' . $r['status'] . ' ' . json_encode($r, JSON_UNESCAPED_SLASHES));

        return $r['status'] === 'PASS' ? 0 : 1;
    }
}
