<?php

declare(strict_types=1);

namespace App\Commands\Sports;

use App\Commands\SafeBaseCommand;
use App\Modules\Sports\Libraries\OddsApiBudget;
use CodeIgniter\CLI\CLI;

/**
 * Read-only: how many free Odds API credits are left this month, the pace
 * limit, and what each job spent. Makes no API calls and costs nothing.
 */
class SportsCredits extends SafeBaseCommand
{
    use SportsOptionsTrait;

    protected $group       = 'Sports';
    protected $name        = 'sports:credits';
    protected $description = 'Show Odds API credits left this month, the pace limit, and spend per job (read-only, no API calls).';
    protected $usage       = 'sports:credits [--json]';
    protected $options     = ['--json' => 'JSON output.'];

    public function run(array $params)
    {
        $this->parseParams($params);
        $budget = OddsApiBudget::fromEnv(db_connect());
        if (! $budget->ready()) {
            CLI::write('SEMANTIC_RESULT STATUS=FAIL REASON=table_not_migrated', 'red');

            return 1;
        }
        $st = $budget->status();
        if ($this->flag($params, 'json')) {
            CLI::write((string) json_encode($st, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return 0;
        }
        $spent = [];
        foreach ($st['by_source'] as $src => $v) {
            $spent[] = $src . ':' . $v['spent'] . '/' . $v['calls'] . 'calls';
        }
        CLI::write(sprintf(
            'SEMANTIC_RESULT STATUS=PASS LEVEL=%s REMAINING=%s USED=%s MONTHLY=%d PACE_LIMIT=%d RESETS=%s DAYS_LEFT=%d LAST_CALL=%s SPENT=%s',
            $st['level'],
            $st['remaining'] ?? 'unknown',
            $st['used'] ?? 'unknown',
            $st['monthly'],
            $st['pace_limit'],
            $st['resets_on'],
            $st['days_left'],
            $st['last_call'] ?? 'none',
            $spent === [] ? 'none' : implode(',', $spent),
        ), in_array($st['level'], ['ok', 'unknown'], true) ? 'green' : 'yellow');

        return 0;
    }
}
