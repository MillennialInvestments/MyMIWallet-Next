<?php

declare(strict_types=1);

namespace App\Commands\Sports;

use App\Commands\SafeBaseCommand;
use App\Modules\Sports\Libraries\LeagueStatsImporter;
use CodeIgniter\CLI\CLI;

/**
 * Imports real NHL and MLB player game logs from the leagues' free public
 * APIs (no key) and replaces the sample players for those leagues. Takes a
 * few minutes: one request per player game log.
 */
class SportsLeagues extends SafeBaseCommand
{
    use SportsOptionsTrait;

    protected $group       = 'Sports';
    protected $name        = 'sports:leagues';
    protected $description = 'Import real NHL and MLB game logs from the leagues\' free public APIs.';
    protected $usage       = 'sports:leagues [--league=all|nhl|mlb] [--season=YYYY] [--json]';
    protected $options     = [
        '--league' => 'all (default), nhl or mlb.',
        '--season' => 'Season start year (default: current NHL season, latest MLB season).',
        '--json'   => 'JSON output.',
    ];

    public function run(array $params)
    {
        $this->parseParams($params);
        $json = $this->flag($params, 'json');
        $league = strtolower((string) ($this->opt($params, 'league') ?? 'all'));
        if (! in_array($league, ['all', 'nhl', 'mlb'], true)) {
            CLI::error('Unknown --league ' . $league);

            return 64;
        }
        $season = is_numeric($v = $this->opt($params, 'season')) ? (int) $v : null;

        $importer = new LeagueStatsImporter(db_connect());
        $out = [];
        $code = 0;
        foreach (['nhl', 'mlb'] as $l) {
            if ($league !== 'all' && $league !== $l) {
                continue;
            }
            try {
                $out[$l] = $l === 'nhl' ? $importer->importNhl($season) : $importer->importMlb($season);
            } catch (\Throwable $e) {
                $out[$l] = ['status' => 'FAIL', 'reason' => $e->getMessage()];
                $code = 1;
            }
        }

        if ($json) {
            CLI::write((string) json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            foreach ($out as $l => $r) {
                $pairs = [];
                foreach ($r as $k => $v) {
                    $pairs[] = strtoupper((string) $k) . '=' . var_export($v, true);
                }
                CLI::write('SEMANTIC_RESULT ' . strtoupper($l) . ' ' . implode(' ', $pairs), ($r['status'] ?? '') === 'PASS' ? 'green' : 'red');
            }
        }

        return $code;
    }
}
