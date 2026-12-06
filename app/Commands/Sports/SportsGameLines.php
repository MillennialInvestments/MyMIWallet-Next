<?php

declare(strict_types=1);

namespace App\Commands\Sports;

use App\Commands\SafeBaseCommand;
use App\Modules\Sports\Libraries\GameLinesService;
use CodeIgniter\CLI\CLI;

/**
 * Pulls moneyline, spread and total prices from The Odds API for leagues that
 * play in the next --hours, and projects each game from free team stats.
 * Costs 2-3 credits per league that has games; the events check is free.
 * Does nothing without ODDS_API_KEY. No wagers are placed.
 */
class SportsGameLines extends SafeBaseCommand
{
    use SportsOptionsTrait;

    protected $group       = 'Sports';
    protected $name        = 'sports:gamelines';
    protected $description = 'Fetch moneylines, spreads and totals for NFL, NBA, NHL and college basketball (needs ODDS_API_KEY; 2-3 credits per league with games).';
    protected $usage       = 'sports:gamelines [--sport=all|nfl|nba|nhl|ncaab] [--hours=36] [--reserve=60] [--json]';
    protected $options     = [
        '--sport'   => 'all (default) or one of nfl, nba, nhl, ncaab.',
        '--hours'   => 'Only games starting within this many hours (default 36).',
        '--reserve' => 'Skip a league when remaining credits would drop below this (default 60).',
        '--json'    => 'JSON output.',
    ];

    public function run(array $params)
    {
        $this->parseParams($params);
        $json = $this->flag($params, 'json');
        $sport = strtoupper((string) ($this->opt($params, 'sport') ?? 'all'));
        $sports = $sport === 'ALL' ? array_keys(GameLinesService::SPORTS) : [$sport];
        if (array_diff($sports, array_keys(GameLinesService::SPORTS)) !== []) {
            CLI::error('Unknown --sport ' . strtolower($sport));

            return 64;
        }
        $int = fn (string $k, int $d, int $min, int $max) => is_numeric($v = $this->opt($params, $k)) ? max($min, min($max, (int) $v)) : $d;

        try {
            $r = GameLinesService::fromEnv(db_connect())->fetch($sports, $int('hours', 36, 1, 168), $int('reserve', 60, 0, 100000));
        } catch (\Throwable $e) {
            $r = ['status' => 'FAIL', 'reason' => $e->getMessage()];
        }

        $code = $r['status'] === 'FAIL' ? 1 : 0;
        if ($json) {
            CLI::write((string) json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $pairs = [];
            foreach ($r as $k => $v) {
                $pairs[] = strtoupper((string) $k) . '=' . (is_array($v) ? json_encode($v) : var_export($v, true));
            }
            CLI::write('SEMANTIC_RESULT ' . implode(' ', $pairs), $code === 0 ? 'green' : 'red');
        }

        return $code;
    }
}
