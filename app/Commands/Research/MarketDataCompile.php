<?php

namespace App\Commands\Research;

use App\Commands\SafeBaseCommand;
use App\Services\MarketQuoteService;
use CodeIgniter\CLI\CLI;
use Config\Database;

/**
 * Refresh latest prices into bf_market_snapshots: the research board symbols
 * plus every symbol with an open trade alert, so alerts:evaluate sees fresh
 * prices. Runs right before each alert check (mymi-alerts-evaluate.service).
 */
class MarketDataCompile extends SafeBaseCommand
{
    protected $group       = 'research';
    protected $name        = 'research:data:compile';
    protected $description = 'Refresh latest prices for research symbols and open trade alerts into bf_market_snapshots.';
    protected $usage       = 'research:data:compile [--limit=60] [--dry-run]';
    protected $options     = [
        '--limit'   => 'Max symbols per run (default 60).',
        '--dry-run' => 'Fetch and print prices; write nothing.',
    ];

    public function run(array $params)
    {
        [, $flags] = $this->parseParams($params);
        $dryRun = $this->optBool($flags, 'dry-run');
        $limit  = $this->optInt($flags, 'limit', 60);

        $db = Database::connect();
        if (! $dryRun && ! $db->tableExists('bf_market_snapshots')) {
            CLI::error('bf_market_snapshots is missing; run migration 2026-12-04-000400_CreateMarketSnapshotsTable first.');

            return EXIT_ERROR;
        }

        // Production's bf_market_snapshots predates the 000400 migration and has
        // no `source` column (that migration skips an existing table), so write
        // only the columns the table really has. Inserting a missing column
        // logged one "Unknown column 'source'" error per symbol per run.
        $columns = [];
        if (! $dryRun) {
            $columns = $db->getFieldNames('bf_market_snapshots');
            if (! in_array('symbol', $columns, true) || ! in_array('price', $columns, true)) {
                CLI::error('bf_market_snapshots has no symbol/price columns; nothing written.');

                return EXIT_ERROR;
            }
        }

        $alertSymbols = [];
        if ($db->tableExists('bf_investment_trade_alerts')) {
            $rows = $db->table('bf_investment_trade_alerts')
                ->select('ticker')->distinct()
                ->where('status', 'Opened')
                ->limit(200)
                ->get()->getResultArray();
            $alertSymbols = array_column($rows, 'ticker');
        }

        $service = new MarketQuoteService();
        $ok = 0;
        $missed = [];
        $now = date('Y-m-d H:i:s');
        foreach (MarketQuoteService::symbolList($alertSymbols, $limit > 0 ? $limit : 60) as $symbol) {
            $quote = $service->fetch($symbol);
            if ($quote === null) {
                $missed[] = $symbol;
                continue;
            }
            $ok++;
            if ($dryRun) {
                CLI::write(sprintf('%-10s %12.4f  %s', $symbol, $quote['price'], $quote['source']));
                continue;
            }
            $db->table('bf_market_snapshots')->insert(
                MarketQuoteService::snapshotRow($columns, $symbol, $quote, $now)
            );
        }

        CLI::write(sprintf('Market snapshots: %d updated, %d missed%s%s', $ok, count($missed), $missed ? ' (' . implode(', ', $missed) . ')' : '', $dryRun ? ' [dry run]' : ''));

        return $ok > 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }

    protected function isDestructive(): bool
    {
        return false;
    }
}
