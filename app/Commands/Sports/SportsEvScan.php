<?php

declare(strict_types=1);

namespace App\Commands\Sports;

use App\Commands\SafeBaseCommand;
use App\Modules\Sports\Libraries\LineShoppingService;
use CodeIgniter\CLI\CLI;

/**
 * Lists cross-book edges (arbitrage, better-than-consensus prices, middles)
 * found in the sportsbook lines already stored. Read-only; nothing invented.
 */
class SportsEvScan extends SafeBaseCommand
{
    use SportsOptionsTrait;

    protected $group       = 'Sports';
    protected $name        = 'sports:ev:scan';
    protected $description = 'List cross-book edges found in stored sportsbook lines (read-only).';
    protected $usage       = 'sports:ev:scan [--min-ev=2.0] [--json]';
    protected $options     = [
        '--min-ev' => 'Hide "better than market" prices below this expected value percent (default 2.0).',
        '--json'   => 'JSON output.',
    ];

    public function run(array $params)
    {
        $this->parseParams($params);
        $minEv = (float) ($this->opt($params, 'min-ev') ?? LineShoppingService::MIN_VALUE_EV);
        $edges = array_values(array_filter(
            (new LineShoppingService(db_connect()))->edges(),
            static fn ($e) => $e['type'] !== 'value' || $e['metric'] >= $minEv
        ));

        if ($this->flag($params, 'json')) {
            CLI::write((string) json_encode(['status' => 'PASS', 'count' => count($edges), 'edges' => $edges], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return 0;
        }
        foreach ($edges as $e) {
            CLI::write(sprintf('%-9s %-28s %-22s %s %s', $e['type'], $e['player'], $e['market_label'], $e['metric_label'] . ' ' . $e['metric'], implode(' | ', $e['legs'])));
        }
        CLI::write('SEMANTIC_RESULT=PASS COUNT=' . count($edges), 'green');

        return 0;
    }
}
