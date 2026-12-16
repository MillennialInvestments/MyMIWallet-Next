<?php

declare(strict_types=1);

namespace App\Commands\Sports;

use App\Commands\SafeBaseCommand;
use App\Modules\Sports\Libraries\ApiSportsLeagueImporter;
use App\Modules\Sports\Libraries\KeyedLeagueImporter;
use App\Modules\Sports\Libraries\LeagueStatsImporter;
use CodeIgniter\CLI\CLI;

/**
 * Imports real league data and replaces the demo rows:
 *  - NHL and MLB from the leagues' free public APIs (no key), a few minutes.
 *  - NBA, soccer (EPL + Champions League) and college football from each
 *    league's own free feed key (BALLDONTLIE_API_KEY, FOOTBALL_DATA_API_KEY,
 *    CFBD_API_KEY). API-Sports (API_SPORTS_KEY) is only used for a league whose
 *    own key is not set, because its free plan does not cover the current
 *    season. With --league=all a league with no key is skipped, not failed.
 */
class SportsLeagues extends SafeBaseCommand
{
    use SportsOptionsTrait;

    protected $group       = 'Sports';
    protected $name        = 'sports:leagues';
    protected $description = 'Import real NHL, MLB, NBA, soccer, college football and college basketball data from the league feeds.';
    protected $usage       = 'sports:leagues [--league=all|nhl|mlb|nba|soccer|college|ncaab] [--season=YYYY] [--json]';
    protected $options     = [
        '--league' => 'all (default), nhl, mlb, nba, soccer, college (football) or ncaab (college basketball, same CFBD_API_KEY).',
        '--season' => 'Season start year (default: the current season of each league).',
        '--json'   => 'JSON output.',
    ];

    public function run(array $params)
    {
        $this->parseParams($params);
        $json = $this->flag($params, 'json');
        $league = strtolower((string) ($this->opt($params, 'league') ?? 'all'));
        $all = ['nhl', 'mlb', 'nba', 'soccer', 'college', 'ncaab'];
        if ($league !== 'all' && ! in_array($league, $all, true)) {
            CLI::error('Unknown --league ' . $league);

            return 64;
        }
        $season = is_numeric($v = $this->opt($params, 'season')) ? (int) $v : null;

        $free = new LeagueStatsImporter(db_connect());
        $keyed = new KeyedLeagueImporter(db_connect());
        $apiSports = new ApiSportsLeagueImporter(db_connect());
        $out = [];
        $code = 0;
        foreach ($all as $l) {
            if ($league !== 'all' && $league !== $l) {
                continue;
            }
            if ($l === 'ncaab') {
                if ($league === 'all' && ! $keyed->hasKey('college')) {
                    $out[$l] = ['status' => 'SKIPPED', 'reason' => KeyedLeagueImporter::ENV_KEYS['college'] . ' not set'];

                    continue;
                }
                try {
                    $out[$l] = $keyed->importCollegeBasketball($season !== null ? $season + 1 : null); // --season is the start year; CBBD names the end year
                } catch (\Throwable $e) {
                    $out[$l] = ['status' => 'FAIL', 'reason' => $e->getMessage()];
                    $code = 1;
                }

                continue;
            }
            $keyedLeague = in_array($l, ['nba', 'soccer', 'college'], true);
            $useApiSports = $keyedLeague && ! $keyed->hasKey($l);
            if ($league === 'all' && $keyedLeague && ! $apiSports->hasKey() && ! $keyed->hasKey($l)) {
                $out[$l] = ['status' => 'SKIPPED', 'reason' => ApiSportsLeagueImporter::ENV_KEY . ' (or ' . KeyedLeagueImporter::ENV_KEYS[$l] . ') not set'];

                continue;
            }
            try {
                $out[$l] = match ($l) {
                    'nhl'     => $free->importNhl($season),
                    'mlb'     => $free->importMlb($season),
                    'nba'     => $useApiSports ? $apiSports->importNba($season) : $keyed->importNba($season),
                    'soccer'  => $useApiSports ? $apiSports->importSoccer($season) : $keyed->importSoccer(),
                    'college' => $useApiSports ? $apiSports->importCollegeFootball($season) : $keyed->importCollegeFootball($season),
                };
                if ($l === 'soccer' && ! $useApiSports && $apiSports->hasKey()) {
                    try {
                        $out[$l]['efl'] = $apiSports->importEflCup($season);
                    } catch (\Throwable $e) {
                        $out[$l]['efl'] = 'FAIL: ' . $e->getMessage();
                        $out[$l]['status'] = 'PARTIAL';
                    }
                }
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
                CLI::write('SEMANTIC_RESULT ' . strtoupper($l) . ' ' . implode(' ', $pairs), in_array($r['status'] ?? '', ['PASS', 'SKIPPED'], true) ? 'green' : (($r['status'] ?? '') === 'PARTIAL' ? 'yellow' : 'red'));
            }
        }

        return $code;
    }
}
