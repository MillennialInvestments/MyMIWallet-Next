<?php

declare(strict_types=1);

namespace App\Modules\Sports\Controllers;

use App\Controllers\UserController;
use App\Modules\Sports\Libraries\BettingCalculators;
use App\Modules\Sports\Libraries\CollegeMatchupEngine;
use App\Modules\Sports\Libraries\GameLinesService;
use App\Modules\Sports\Libraries\GamificationLeaderboardService;
use App\Modules\Sports\Libraries\GoldilocksEngine;
use App\Modules\Sports\Libraries\LeagueStatsImporter;
use App\Modules\Sports\Libraries\LineShoppingService;
use App\Modules\Sports\Libraries\MlbSplitsCalculator;
use App\Modules\Sports\Libraries\NbaSplitsCalculator;
use App\Modules\Sports\Libraries\NhlSplitsCalculator;
use App\Modules\Sports\Libraries\OnrampRevenueService;
use App\Modules\Sports\Libraries\PredictionMarketsFeed;
use App\Modules\Sports\Libraries\PredictionMarketsService;
use App\Modules\Sports\Libraries\OddsApiBudget;
use App\Modules\Sports\Libraries\PropLinesService;
use App\Modules\Sports\Libraries\SgpCorrelationEngine;
use App\Modules\Sports\Libraries\SoccerSplitsCalculator;
use App\Modules\Sports\Libraries\SportsBetTrackerService;
use App\Modules\Sports\Libraries\SportsPropsService;
use App\Modules\Sports\Libraries\SportsValueFinderService;
use App\Modules\Sports\Libraries\TodaysSgpService;

/**
 * Read-only NFL running back prop analytics. No wagers are placed, stored or
 * brokered; every page and JSON response carries the educational disclaimer.
 */
class SportsController extends UserController
{
    private ?SportsPropsService $sports = null;
    private ?SportsBetTrackerService $betTracker = null;
    private ?PredictionMarketsService $predictionMarkets = null;
    private ?GamificationLeaderboardService $gamification = null;
    private ?OnrampRevenueService $onramp = null;

    protected function sports(): SportsPropsService
    {
        return $this->sports ??= new SportsPropsService(db_connect());
    }

    protected function betTracker(): SportsBetTrackerService
    {
        return $this->betTracker ??= new SportsBetTrackerService(db_connect());
    }

    protected function predictionMarketsService(): PredictionMarketsService
    {
        return $this->predictionMarkets ??= new PredictionMarketsService(db_connect());
    }

    protected function gamificationService(): GamificationLeaderboardService
    {
        return $this->gamification ??= new GamificationLeaderboardService(db_connect());
    }

    protected function onrampService(): OnrampRevenueService
    {
        return $this->onramp ??= new OnrampRevenueService(db_connect());
    }

    protected function activeUserId(): int
    {
        return (int) ($this->getCuID() ?? (function_exists('auth') && auth()->id() ? auth()->id() : 0));
    }

    public function index()
    {
        return redirect()->to(site_url('MyMISports/NFL'));
    }

    public function nfl()
    {
        $svc = $this->sports();
        $ready = $svc->tablesReady();
        $pos = strtoupper(trim((string) ($this->request->getGet('pos') ?? 'ALL')));
        if (! in_array($pos, ['ALL', 'RB', 'QB', 'WR', 'TE', 'MATCHUPS'], true)) {
            $pos = 'ALL';
        }

        $season = $this->seasonParam();
        $players = $ready && $pos !== 'MATCHUPS' ? $svc->listPlayers($season, $pos === 'ALL' ? null : $pos) : [];
        $linesSvc = PropLinesService::fromEnv(db_connect());
        $picks = $ready ? $svc->weeklyPicks($linesSvc) : [];
        $gameSlate = $ready ? SportsPropsService::picksByGame($picks, $linesSvc->upcomingGames()) : [];

        // Teams for matchups tab
        $teams = $ready ? $svc->teams($season ?? \App\Modules\Sports\Libraries\Providers\NflverseStatsProvider::currentSeason(), 'nflverse') : [];
        if ($teams === [] && $ready) {
            $teams = $svc->teams($season ?? 2025, 'sample');
        }

        $pageTitle = match ($pos) {
            'QB'       => 'NFL Quarterback Props & Pass D Splits',
            'WR', 'TE' => 'NFL Receiver Props & Secondary Splits',
            'MATCHUPS' => 'NFL Team vs Team Game Matchups',
            default    => 'NFL Props & Matchup Intelligence',
        };

        return $this->renderTheme('App\Modules\Sports\Views\nfl\index', [
            'pageTitle'    => $pageTitle,
            'activePos'    => $pos,
            'tablesReady'  => $ready,
            'players'      => $players,
            'teams'        => $teams,
            'picks'        => $picks,
            'gameSlate'    => $gameSlate,
            'statsUpdated' => SportsPropsService::statsUpdatedAt($season),
            'notice'       => session()->getFlashdata('sports_notice'),
            'disclaimer'   => SportsPropsService::DISCLAIMER,
        ]);
    }

    /** One game: every player with lines, their Goldilocks verdict, and prices by book. */
    public function game(string $eventId)
    {
        $eventId = strtolower(trim($eventId));
        if (! preg_match('/^[a-z0-9]{8,64}$/', $eventId) || ! $this->sports()->tablesReady()) {
            return redirect()->to(site_url('MyMISports/NFL'));
        }
        $linesSvc = PropLinesService::fromEnv(db_connect());
        $result = $this->sports()->gamePicks($linesSvc, $eventId);
        if ($result['game'] === null) {
            session()->setFlashdata('sports_notice', 'That game has finished or its lines are no longer available.');

            return redirect()->to(site_url('MyMISports/NFL'));
        }

        return $this->renderTheme('App\\Modules\\Sports\\Views\\nfl\\game', [
            'pageTitle'  => $result['game']['away_team'] . ' @ ' . $result['game']['home_team'] . ' | NFL',
            'game'       => $result['game'],
            'games'      => $linesSvc->upcomingGames(),
            'picks'      => $result['picks'],
            'noStats'    => $result['no_stats'],
            'board'      => (new LineShoppingService(db_connect()))->board($eventId),
            'disclaimer' => SportsPropsService::DISCLAIMER,
            'notice'     => session()->getFlashdata('sports_notice'),
        ]);
    }

    public function matchups()
    {
        return redirect()->to(site_url('MyMISports/NFL?pos=MATCHUPS'));
    }

    public function matchup(string $home, string $away)
    {
        $svc = $this->sports();
        if (! $svc->tablesReady()) {
            return redirect()->to(site_url('MyMISports/NFL'));
        }

        $home = strtoupper(trim($home));
        $away = strtoupper(trim($away));
        $lines = $this->matchupLinesParam();

        $report = $svc->matchupReport($home, $away, $this->seasonParam(), $lines);

        return $this->renderTheme('App\Modules\Sports\Views\nfl\matchup', [
            'pageTitle' => $away . ' @ ' . $home . ' | NFL Game Matchup',
            'report'    => $report,
            'lines'     => $lines,
            'notice'    => session()->getFlashdata('sports_notice'),
        ]);
    }

    public function player(int $playerId)
    {
        $svc = $this->sports();
        if (! $svc->tablesReady()) {
            return redirect()->to(site_url('MyMISports/NFL'));
        }

        $opponent = $this->opponentParam();
        $lines = $this->linesParam();
        $bookLines = null;

        // No matchup typed in: use the player's next game and the sportsbook
        // lines fetched by sports:lines, when there are any.
        if ($opponent === null && $lines === [] && $this->request->getGet('manual') === null) {
            $player = $svc->findPlayer($playerId);
            if ($player !== null) {
                $bookLines = PropLinesService::fromEnv(db_connect())->upcomingFor((string) $player['full_name'], (string) $player['team']);
                if ($bookLines !== null && $bookLines['opponent'] !== null) {
                    $opponent = $bookLines['opponent'];
                    $lines = $bookLines['lines'];
                } else {
                    $bookLines = null;
                }
            }
        }

        $userId = $this->activeUserId();
        $quantWeights = $userId > 0 ? $this->betTracker()->getUserSettings($userId) : null;
        $report = $svc->playerReport($playerId, $this->seasonParam(), $opponent, $lines, $quantWeights);
        if ($report === null) {
            return $this->response->setStatusCode(404)->setBody('Player not found.');
        }

        return $this->renderTheme('App\Modules\Sports\Views\nfl\player', [
            'pageTitle' => $report['player']['full_name'] . ' | RB Props',
            'report'    => $report,
            'lines'     => $lines,
            'bookLines' => $bookLines,
            'notice'    => session()->getFlashdata('sports_notice'),
        ]);
    }

    /** Minutes between on-demand refreshes (stats for everyone; lines per team). */
    public const STATS_COOLDOWN_MIN = 15;
    public const LINES_COOLDOWN_MIN = 15;

    /**
     * "Refresh stats" button: re-downloads the free nflverse file and
     * re-imports it. One refresh per 15 minutes site-wide; nflverse itself
     * publishes after games, so more often adds nothing.
     */
    public function refreshStats()
    {
        $svc = $this->sports();
        $back = redirect()->to(site_url('MyMISports/NFL'));
        if (! $svc->tablesReady()) {
            return $back;
        }
        $key = 'sports_refresh_stats';
        $last = cache($key);
        if (is_int($last) && time() - $last < self::STATS_COOLDOWN_MIN * 60) {
            return $back->with('sports_notice', sprintf('Stats were refreshed %d min ago. They can be refreshed again in %d min.', intdiv(time() - $last, 60), self::STATS_COOLDOWN_MIN - intdiv(time() - $last, 60)));
        }
        cache()->save($key, time(), self::STATS_COOLDOWN_MIN * 60);

        try {
            $r = $svc->refreshNflverse();
            $msg = $r['ok']
                ? sprintf('Stats refreshed: %d running backs, %d new and %d updated games.', $r['players'], $r['game_logs_inserted'], $r['game_logs_updated'])
                : 'The stats refresh did not finish. Try again later.';
        } catch (\Throwable $e) {
            log_message('error', 'sports refreshStats: ' . $e->getMessage());
            $msg = 'Could not reach the stats source right now. Try again later.';
        }

        return $back->with('sports_notice', $msg);
    }

    /**
     * "Refresh lines" button on a player page: pulls current sportsbook lines
     * for that player's next game only (about 3 API credits). One refresh per
     * team per 15 minutes, and never below a 100-credit reserve.
     */
    public function refreshLines(int $playerId)
    {
        $svc = $this->sports();
        $back = redirect()->to(site_url('MyMISports/NFL/Player/' . $playerId));
        $player = $svc->tablesReady() ? $svc->findPlayer($playerId) : null;
        if ($player === null) {
            return redirect()->to(site_url('MyMISports/NFL'));
        }
        $team = strtoupper((string) $player['team']);
        $key = 'sports_refresh_lines_' . preg_replace('/[^A-Z]/', '', $team);
        $last = cache($key);
        if (is_int($last) && time() - $last < self::LINES_COOLDOWN_MIN * 60) {
            return $back->with('sports_notice', sprintf('%s lines were refreshed %d min ago. They can be refreshed again in %d min.', $team, intdiv(time() - $last, 60), self::LINES_COOLDOWN_MIN - intdiv(time() - $last, 60)));
        }
        cache()->save($key, time(), self::LINES_COOLDOWN_MIN * 60);

        try {
            $r = PropLinesService::fromEnv(db_connect())->fetchForTeam($team);
            $msg = match ($r['status']) {
                'PASS'  => sprintf('Lines refreshed for %s\'s next game (%d lines).', $team, $r['lines_saved']),
                default => match ($r['reason'] ?? '') {
                    'ODDS_API_KEY not set' => 'Live sportsbook lines are not switched on.',
                    'credit_reserve'       => 'Live line refreshes are paused until the monthly allowance resets.',
                    'monthly_pace'         => 'Live line refreshes are paused for now to keep this month\'s free sportsbook credits on pace. The scheduled pulls still run.',
                    'no upcoming game'     => $team . ' has no game in the next week with lines posted yet.',
                    default                => 'Lines could not be refreshed right now.',
                },
            };
        } catch (\Throwable $e) {
            log_message('error', 'sports refreshLines: ' . $e->getMessage());
            $msg = 'Could not reach the sportsbook data source right now. Try again later.';
        }

        return $back->with('sports_notice', $msg);
    }

    public function goldilocksApi()
    {
        $svc = $this->sports();
        if (! $svc->tablesReady()) {
            return $this->response->setStatusCode(503)->setJSON(['status' => 'error', 'message' => 'Sports tables are not migrated.']);
        }

        $playerId = (int) ($this->request->getGet('player_id') ?? 0);
        $userId = $this->activeUserId();
        $quantWeights = $userId > 0 ? $this->betTracker()->getUserSettings($userId) : null;
        $report = $playerId > 0 ? $svc->playerReport($playerId, $this->seasonParam(), $this->opponentParam(), $this->linesParam(), $quantWeights) : null;
        if ($report === null) {
            return $this->response->setStatusCode(404)->setJSON(['status' => 'error', 'message' => 'Player not found.']);
        }

        unset($report['teams']);

        return $this->response->setJSON(['status' => 'ok', 'data' => $report]);
    }

    private function seasonParam(): ?int
    {
        $s = $this->request->getGet('season');

        return is_numeric($s) && (int) $s >= 2000 && (int) $s <= 2100 ? (int) $s : null;
    }

    private function opponentParam(): ?string
    {
        $o = strtoupper(trim((string) ($this->request->getGet('opponent') ?? '')));

        return preg_match('/^[A-Z]{2,4}$/', $o) ? $o : null;
    }

    private function linesParam(): array
    {
        $g = fn (string $k) => array_values(array_map('strval', (array) ($this->request->getGet($k) ?? [])));

        return GoldilocksEngine::parseLines(
            is_string($this->request->getGet('lines')) ? $this->request->getGet('lines') : null,
            $g('market'),
            $g('line'),
            $g('over'),
            $g('under'),
        );
    }

    private function matchupLinesParam(): array
    {
        $markets = (array) ($this->request->getGet('market') ?? []);
        $lines = (array) ($this->request->getGet('line') ?? []);
        $overs = (array) ($this->request->getGet('over') ?? []);
        $unders = (array) ($this->request->getGet('under') ?? []);

        $out = [];
        foreach ($markets as $i => $m) {
            $market = (string) $m;
            $line = isset($lines[$i]) && is_numeric($lines[$i]) ? (float) $lines[$i] : null;
            $over = isset($overs[$i]) && is_numeric($overs[$i]) ? (int) $overs[$i] : null;
            $under = isset($unders[$i]) && is_numeric($unders[$i]) ? (int) $unders[$i] : null;

            if ($market !== '') {
                $out[] = [
                    'market'     => $market,
                    'line'       => $line ?? 0.0,
                    'over_odds'  => $over,
                    'under_odds' => $under,
                ];
            }
        }

        return $out;
    }

    public function nba()
    {
        $svc = $this->sports();
        $ready = $svc->nbaTablesReady();
        $pos = strtoupper(trim((string) ($this->request->getGet('pos') ?? 'ALL')));
        if (! in_array($pos, ['ALL', 'PG', 'SG', 'SF', 'PF', 'C'], true)) {
            $pos = 'ALL';
        }

        $nbaSeason = $ready ? $svc->leagueSeason('NBA', 2025) : 2025;
        $players = $ready ? $svc->listNbaPlayers($nbaSeason, $pos === 'ALL' ? null : $pos) : [];
        $picks = [];
        if ($ready && $players !== []) {
            foreach (array_slice($players, 0, 3) as $p) {
                $report = $svc->nbaPlayerReport((int) $p['id'], $nbaSeason, 'WAS');
                if ($report !== null && ! empty($report['evaluation']['goldilocks'])) {
                    $topPick = $report['evaluation']['goldilocks'][0];
                    $topPick['player_name'] = $p['full_name'];
                    $topPick['team'] = $p['team'];
                    $topPick['market_label'] = NbaSplitsCalculator::MARKET_LABELS[$topPick['market']] ?? $topPick['market'];
                    $picks[] = $topPick;
                }
            }
        }

        return $this->renderTheme('App\Modules\Sports\Views\nba\index', [
            'pageTitle'    => 'NBA Props & Matchup Intelligence',
            'activePos'    => $pos,
            'tablesReady'  => $ready,
            'players'      => $players,
            'picks'        => $picks,
            'statsUpdated' => date('M j, Y H:i'),
            'notice'       => session()->getFlashdata('sports_notice'),
            'disclaimer'   => SportsPropsService::DISCLAIMER,
        ]);
    }

    public function nbaPlayer(int $playerId)
    {
        $svc = $this->sports();
        if (! $svc->nbaTablesReady()) {
            return redirect()->to(site_url('MyMISports/NBA'));
        }

        $opponent = $this->opponentParam();
        $userId = $this->activeUserId();
        $quantWeights = $userId > 0 ? $this->betTracker()->getUserSettings($userId) : null;
        $nbaSeason = $svc->leagueSeason('NBA', 2025);
        $report = $svc->nbaPlayerReport($playerId, $nbaSeason, $opponent, [], $quantWeights);
        if ($report === null) {
            return redirect()->to(site_url('MyMISports/NBA'));
        }

        $teams = $svc->nbaTeams($nbaSeason);

        return $this->renderTheme('App\Modules\Sports\Views\nba\player', [
            'pageTitle'        => $report['player']['full_name'] . ' | NBA Prop Splits',
            'player'           => $report['player'],
            'report'           => $report,
            'teams'            => $teams,
            'selectedOpponent' => $opponent,
            'disclaimer'       => SportsPropsService::DISCLAIMER,
        ]);
    }

    /** NBA has no free official feed wired yet; say so instead of pretending to refresh. */
    public function refreshNbaStats()
    {
        session()->setFlashdata('sports_notice', 'NBA pages use demo data until a live NBA stats feed is approved. Nothing was refreshed.');

        return redirect()->to(site_url('MyMISports/NBA'));
    }

    public function mlb()
    {
        $svc = $this->sports();
        $ready = $svc->mlbTablesReady();
        $pos = strtoupper(trim((string) ($this->request->getGet('pos') ?? 'ALL')));
        if (! in_array($pos, ['ALL', 'PITCHER', 'BATTER'], true)) {
            $pos = 'ALL';
        }

        $season = $svc->leagueSeason('MLB', LeagueStatsImporter::mlbSeason());
        $players = $ready ? $svc->listMlbPlayers($season, $pos === 'ALL' ? null : $pos) : [];
        $parks = $ready ? $svc->mlbParkFactors() : [];

        return $this->renderTheme('App\Modules\Sports\Views\mlb\index', [
            'pageTitle'    => 'MLB Baseball Analytics & Prop Intelligence',
            'activePos'    => $pos,
            'tablesReady'  => $ready,
            'players'      => $players,
            'parks'        => $parks,
            'statsUpdated' => date('M j, Y H:i'),
            'notice'       => session()->getFlashdata('sports_notice'),
            'disclaimer'   => SportsPropsService::DISCLAIMER,
        ]);
    }

    public function mlbPlayer(int $playerId)
    {
        $svc = $this->sports();
        if (! $svc->mlbTablesReady()) {
            return redirect()->to(site_url('MyMISports/MLB'));
        }

        $opponent = $this->opponentParam() ?: 'COL';
        $userId = $this->activeUserId();
        $quantWeights = $userId > 0 ? $this->betTracker()->getUserSettings($userId) : null;
        $report = $svc->mlbPlayerReport($playerId, $svc->leagueSeason('MLB', LeagueStatsImporter::mlbSeason()), $opponent, $quantWeights);
        if ($report === null) {
            return redirect()->to(site_url('MyMISports/MLB'));
        }

        $parks = $svc->mlbParkFactors();

        return $this->renderTheme('App\Modules\Sports\Views\mlb\player', [
            'pageTitle'        => $report['player']['full_name'] . ' | MLB Prop Splits',
            'player'           => $report['player'],
            'report'           => $report,
            'parks'            => $parks,
            'selectedOpponent' => $opponent,
            'disclaimer'       => SportsPropsService::DISCLAIMER,
        ]);
    }

    /** League stats load automatically each morning (the full pull takes a few minutes). */
    public function refreshMlbStats()
    {
        $svc = $this->sports();
        $msg = $svc->hasRealLeagueData('MLB')
            ? 'MLB stats update automatically every morning from the league\'s own feed. Season ' . $svc->leagueSeason('MLB', 0) . ' is loaded.'
            : 'MLB live stats have not loaded yet. They load automatically each morning; until then this page shows demo data.';
        session()->setFlashdata('sports_notice', $msg);

        return redirect()->to(site_url('MyMISports/MLB'));
    }

    public function nhl()
    {
        $svc = $this->sports();
        $ready = $svc->nhlTablesReady();
        $pos = strtoupper(trim((string) ($this->request->getGet('pos') ?? 'ALL')));
        if (! in_array($pos, ['ALL', 'SKATER', 'GOALIE'], true)) {
            $pos = 'ALL';
        }

        $season = $svc->leagueSeason('NHL', LeagueStatsImporter::nhlSeason());
        $players = $ready ? $svc->listNhlPlayers($season, $pos === 'ALL' ? null : $pos) : [];
        $teamsDefense = $ready ? $svc->nhlTeamsDefense($season) : [];

        return $this->renderTheme('App\Modules\Sports\Views\nhl\index', [
            'pageTitle'    => 'NHL Hockey Analytics & Prop Intelligence',
            'activePos'    => $pos,
            'tablesReady'  => $ready,
            'players'      => $players,
            'teamsDefense' => $teamsDefense,
            'statsUpdated' => date('M j, Y H:i'),
            'notice'       => session()->getFlashdata('sports_notice'),
            'disclaimer'   => SportsPropsService::DISCLAIMER,
        ]);
    }

    public function nhlPlayer(int $playerId)
    {
        $svc = $this->sports();
        if (! $svc->nhlTablesReady()) {
            return redirect()->to(site_url('MyMISports/NHL'));
        }

        $opponent = $this->opponentParam() ?: 'SJS';
        $userId = $this->activeUserId();
        $quantWeights = $userId > 0 ? $this->betTracker()->getUserSettings($userId) : null;
        $season = $svc->leagueSeason('NHL', LeagueStatsImporter::nhlSeason());
        $report = $svc->nhlPlayerReport($playerId, $season, $opponent, $quantWeights);
        if ($report === null) {
            return redirect()->to(site_url('MyMISports/NHL'));
        }

        $teamsDefense = $svc->nhlTeamsDefense($season);

        return $this->renderTheme('App\Modules\Sports\Views\nhl\player', [
            'pageTitle'        => $report['player']['full_name'] . ' | NHL Prop Splits',
            'player'           => $report['player'],
            'report'           => $report,
            'teamsDefense'     => $teamsDefense,
            'selectedOpponent' => $opponent,
            'disclaimer'       => SportsPropsService::DISCLAIMER,
        ]);
    }

    /** League stats load automatically each morning (the full pull takes a few minutes). */
    public function refreshNhlStats()
    {
        $svc = $this->sports();
        $msg = $svc->hasRealLeagueData('NHL')
            ? 'NHL stats update automatically every morning from the league\'s own feed. Season ' . $svc->leagueSeason('NHL', 0) . ' is loaded.'
            : 'NHL live stats have not loaded yet. They load automatically each morning; until then this page shows demo data.';
        session()->setFlashdata('sports_notice', $msg);

        return redirect()->to(site_url('MyMISports/NHL'));
    }

    public function sgp()
    {
        $sport = strtoupper(trim((string) ($this->request->getGet('sport') ?? 'ALL')));
        $correlations = $this->sports()->getSgpCorrelations($sport === 'ALL' ? null : $sport);

        return $this->renderTheme('App\Modules\Sports\Views\sgp\index', [
            'pageTitle'    => 'Same-Game Parlay (SGP) Correlation & +EV Valuation Engine',
            'activeSport'  => $sport,
            'correlations' => $correlations,
            'disclaimer'   => SportsPropsService::DISCLAIMER,
            'notice'       => session()->getFlashdata('sports_notice'),
        ]);
    }

    public function sgpCalculateApi()
    {
        $post = (array) ($this->request->getPost() ?: $this->request->getJSON(true) ?: []);

        $oddsA = (int) ($post['odds_a'] ?? -110);
        $oddsB = (int) ($post['odds_b'] ?? -110);
        $r = (float) ($post['r'] ?? 0.50);
        $offeredOdds = (int) ($post['offered_odds'] ?? 185);

        $result = SgpCorrelationEngine::evaluateTwoLegSgp($oddsA, $oddsB, $r, $offeredOdds);

        return $this->response->setJSON($result);
    }

    public function soccer()
    {
        $svc = $this->sports();
        $ready = $svc->soccerTablesReady();
        $league = strtoupper(trim((string) ($this->request->getGet('league') ?? 'EPL')));
        if (! in_array($league, ['EPL', 'UCL', 'EFL'], true)) {
            $league = 'EPL';
        }

        $teams = $ready ? $svc->listSoccerTeams($league) : [];
        $fixtures = $ready ? $svc->listSoccerFixtures($league) : [];

        return $this->renderTheme('App\Modules\Sports\Views\soccer\index', [
            'pageTitle'    => 'Soccer Analytics & Poisson Expected Goals (xG) Engine',
            'activeLeague' => $league,
            'goalsOnly'    => $ready && ! $svc->leagueSource('SOCCER_' . $league)['is_demo'],
            'tablesReady'  => $ready,
            'teams'        => $teams,
            'fixtures'     => $fixtures,
            'disclaimer'   => SportsPropsService::DISCLAIMER,
            'notice'       => session()->getFlashdata('sports_notice'),
        ]);
    }

    public function soccerSimulateApi()
    {
        $post = (array) ($this->request->getPost() ?: $this->request->getJSON(true) ?: []);
        $home = (string) ($post['home_team'] ?? 'ARS');
        $away = (string) ($post['away_team'] ?? 'MCI');

        $result = $this->sports()->simulateSoccerMatch($home, $away);
        return $this->response->setJSON($result);
    }

    public function college()
    {
        $svc = $this->sports();
        $ready = $svc->collegeTablesReady();
        $sport = strtoupper(trim((string) ($this->request->getGet('sport') ?? 'NCAAF')));
        if (! in_array($sport, ['NCAAF', 'NCAAB'], true)) {
            $sport = 'NCAAF';
        }

        $teams = $ready ? $svc->listCollegeTeams($sport) : [];

        return $this->renderTheme('App\Modules\Sports\Views\college\index', [
            'pageTitle'    => 'College Sports (NCAAF & NCAAB) Matchup & Spread Intelligence',
            'activeSport'  => $sport,
            'tablesReady'  => $ready,
            'teams'        => $teams,
            'disclaimer'   => SportsPropsService::DISCLAIMER,
            'notice'       => session()->getFlashdata('sports_notice'),
        ]);
    }

    public function collegeSimulateApi()
    {
        $post = (array) ($this->request->getPost() ?: $this->request->getJSON(true) ?: []);
        $home = (string) ($post['home_team'] ?? 'UGA');
        $away = (string) ($post['away_team'] ?? 'TEX');
        $neutral = ! empty($post['neutral_site']);

        $result = $this->sports()->simulateCollegeMatch($home, $away, $neutral);
        return $this->response->setJSON($result);
    }

    /** Today's SGPs: the best same-game parlays and single bets on the next slate, across leagues. */
    public function todaysSgps()
    {
        $league = strtoupper(trim((string) ($this->request->getGet('league') ?? 'ALL')));
        if ($league !== 'ALL' && ! isset(TodaysSgpService::LEAGUES[$league])) {
            $league = 'ALL';
        }
        $svc = $this->sports();
        $linesSvc = PropLinesService::fromEnv(db_connect());
        $gameLines = new GameLinesService(db_connect());
        $games = $gameLines->upcomingGames();
        $legs = $gameLines->legs($games, true);
        // NFL games that only have player props (no game lines pulled yet) still count.
        $known = array_flip(array_map(static fn ($g) => $g['sport'] . ':' . $g['event_id'], $games));
        foreach ($linesSvc->upcomingGames() as $g) {
            if (! isset($known['NFL:' . $g['event_id']])) {
                $games[] = ['sport' => 'NFL', 'event_id' => $g['event_id'], 'home_team' => $g['home_team'], 'away_team' => $g['away_team'], 'commence_time' => $g['commence_time']];
            }
        }
        if ($svc->tablesReady()) {
            foreach ($svc->weeklyPicks($linesSvc) as $pk) {
                if (($leg = TodaysSgpService::fromPropPick($pk)) !== null) {
                    $legs[] = $leg;
                }
            }
        }
        $board = TodaysSgpService::build($legs, $games, null, $league);
        $all = $league === 'ALL' ? $board : TodaysSgpService::build($legs, $games);

        return $this->renderTheme('App\\Modules\\Sports\\Views\\sgp\\today', [
            'pageTitle'  => "Today's SGPs",
            'league'     => $league,
            'board'      => $board,
            'counts'     => $all['counts'],
            'credits'    => OddsApiBudget::fromEnv(db_connect())->status(),
            'disclaimer' => SportsPropsService::DISCLAIMER,
        ]);
    }

    public function tracker()
    {
        $userId = $this->activeUserId();
        if ($userId <= 0) {
            return redirect()->to(site_url('login'));
        }

        $tracker = $this->betTracker();
        $status = strtolower(trim((string) ($this->request->getGet('status') ?? 'all')));
        $sport = strtoupper(trim((string) ($this->request->getGet('sport') ?? 'all')));
        $sportsbook = trim((string) ($this->request->getGet('sportsbook') ?? 'all'));

        $filters = [
            'status'     => $status,
            'sport'      => $sport,
            'sportsbook' => $sportsbook,
        ];

        $summary = $tracker->getSummary($userId);
        $bets = $tracker->listBets($userId, $filters);
        $settings = $tracker->getUserSettings($userId);

        return $this->renderTheme('App\Modules\Sports\Views\tracker\index', [
            'pageTitle'  => 'Sports Bet Tracker & Bankroll Intelligence',
            'summary'    => $summary,
            'bets'       => $bets,
            'filters'    => $filters,
            'settings'   => $settings,
            'disclaimer' => SportsPropsService::DISCLAIMER,
            'notice'     => session()->getFlashdata('sports_notice'),
        ]);
    }

    public function createBet()
    {
        $userId = $this->activeUserId();
        if ($userId <= 0) {
            return redirect()->to(site_url('login'));
        }

        $post = (array) ($this->request->getPost() ?: $this->request->getJSON(true) ?: []);
        $this->betTracker()->createBet($userId, $post);
        session()->setFlashdata('sports_notice', 'Bet slip successfully recorded to your ledger.');

        return redirect()->to($this->safeReturnUrl());
    }

    public function updateBetStatus(int $betId)
    {
        $userId = $this->activeUserId();
        if ($userId <= 0) {
            return redirect()->to(site_url('login'));
        }

        $status = (string) ($this->request->getPost('status') ?? 'won');
        $this->betTracker()->updateStatus($userId, $betId, $status);
        session()->setFlashdata('sports_notice', 'Bet slip updated.');

        return redirect()->to($this->safeReturnUrl());
    }

    /** Back to the page the form came from, but only on this site. */
    private function safeReturnUrl(): string
    {
        $fallback = site_url('My-Bets');
        $ref = (string) ($this->request->getServer('HTTP_REFERER') ?? '');
        if ($ref === '') {
            return $fallback;
        }
        $refHost = strtolower((string) parse_url($ref, PHP_URL_HOST));
        $ourHost = strtolower((string) parse_url(site_url('/'), PHP_URL_HOST));

        return $refHost !== '' && $refHost === $ourHost ? $ref : $fallback;
    }

    public function deleteBet(int $betId)
    {
        $userId = $this->activeUserId();
        if ($userId <= 0) {
            return redirect()->to(site_url('login'));
        }

        $this->betTracker()->deleteBet($userId, $betId);
        session()->setFlashdata('sports_notice', 'Bet slip deleted.');

        return redirect()->to(site_url('MyMISports/Tracker'));
    }

    public function importBets()
    {
        $userId = $this->activeUserId();
        if ($userId <= 0) {
            return redirect()->to(site_url('login'));
        }

        $file = $this->request->getFile('csv_file');
        if ($file && $file->isValid() && ! $file->hasMoved()) {
            $content = (string) file_get_contents($file->getRealPath());
            $res = $this->betTracker()->importCsv($userId, $content);
            session()->setFlashdata('sports_notice', "Imported {$res['imported']} slips ({$res['skipped']} skipped).");
        } else {
            session()->setFlashdata('sports_notice', 'Failed to upload CSV file.');
        }

        return redirect()->to(site_url('MyMISports/Tracker'));
    }

    public function exportBets()
    {
        $userId = $this->activeUserId();
        if ($userId <= 0) {
            return redirect()->to(site_url('login'));
        }

        $csv = $this->betTracker()->exportCsv($userId);
        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="mymi-bets-' . date('Y-m-d') . '.csv"')
            ->setBody($csv);
    }

    /** Line shopping from real stored sportsbook lines (NFL running back props). */
    public function odds()
    {
        $shop = new LineShoppingService(db_connect());
        $board = $shop->board();

        $games = [];
        foreach ($board as $row) {
            $games[$row['event_id']] ??= ['event' => $row['event'], 'event_id' => $row['event_id'], 'commence_time' => $row['commence_time'], 'rows' => []];
            $games[$row['event_id']]['rows'][] = $row;
        }

        return $this->renderTheme('App\Modules\Sports\Views\odds\index', [
            'pageTitle'   => 'Line Shopping',
            'games'       => array_values($games),
            'lastFetched' => $shop->lastFetched(),
            'credits'     => OddsApiBudget::fromEnv(db_connect())->status(),
            'disclaimer'  => SportsPropsService::DISCLAIMER,
            'notice'      => session()->getFlashdata('sports_notice'),
        ]);
    }

    public function calculators()
    {
        $userId = $this->activeUserId();
        $settings = $this->betTracker()->getUserSettings($userId);

        return $this->renderTheme('App\Modules\Sports\Views\calculators\index', [
            'pageTitle'       => 'Quantitative Sports Betting & Bankroll Calculators',
            'defaultBankroll' => (float) ($settings['default_bankroll'] ?? 2500.0),
            'defaultUnit'     => (float) ($settings['default_unit_size'] ?? 50.0),
            'disclaimer'      => SportsPropsService::DISCLAIMER,
            'notice'          => session()->getFlashdata('sports_notice'),
        ]);
    }

    public function calculateApi()
    {
        $post = (array) ($this->request->getPost() ?: $this->request->getJSON(true) ?: []);
        $type = (string) ($post['type'] ?? 'kelly');

        $result = match ($type) {
            'kelly' => BettingCalculators::kelly(
                (float) ($post['bankroll'] ?? 1000.0),
                (int) ($post['odds'] ?? -110),
                (float) ($post['win_prob'] ?? 0.55),
                (float) ($post['fraction'] ?? 0.5)
            ),
            'arbitrage' => BettingCalculators::arbitrage(
                (float) ($post['total_stake'] ?? 1000.0),
                (int) ($post['odds_a'] ?? 120),
                (int) ($post['odds_b'] ?? -105)
            ),
            'no_vig' => BettingCalculators::noVig(
                (int) ($post['odds_a'] ?? -110),
                (int) ($post['odds_b'] ?? -110),
                isset($post['model_prob']) ? (float) $post['model_prob'] : null
            ),
            default => ['error' => 'Unknown calculator type: ' . $type],
        };

        return $this->response->setJSON($result);
    }

    public function settings()
    {
        $userId = $this->activeUserId();
        if ($userId <= 0) {
            return redirect()->to(site_url('login'));
        }

        $settings = $this->betTracker()->getUserSettings($userId);

        return $this->renderTheme('App\Modules\Sports\Views\settings\index', [
            'pageTitle'  => 'Sports Integrations & BYOK Settings',
            'settings'   => $settings,
            'disclaimer' => SportsPropsService::DISCLAIMER,
            'notice'     => session()->getFlashdata('sports_notice'),
        ]);
    }

    public function saveSettings()
    {
        $userId = $this->activeUserId();
        if ($userId <= 0) {
            return redirect()->to(site_url('login'));
        }

        $post = (array) ($this->request->getPost() ?: $this->request->getJSON(true) ?: []);
        $this->betTracker()->saveUserSettings($userId, $post);
        session()->setFlashdata('sports_notice', 'Settings and encrypted BYOK credentials saved successfully.');

        return redirect()->to(site_url('MyMISports/Settings'));
    }

    public function predictions()
    {
        $userId = $this->activeUserId();
        $svc = $this->predictionMarketsService();
        $category = trim((string) ($this->request->getGet('category') ?? 'all'));
        $provider = strtolower(trim((string) ($this->request->getGet('provider') ?? 'all')));
        if (! in_array($provider, ['all', 'polymarket', 'kalshi'], true)) {
            $provider = 'all';
        }
        $searchQuery = trim((string) ($this->request->getGet('q') ?? ''));
        $tradeStatus = strtolower(trim((string) ($this->request->getGet('trade_status') ?? 'all')));
        if (! in_array($tradeStatus, ['all', 'open', 'settled'], true)) {
            $tradeStatus = 'all';
        }

        $markets = $svc->listMarkets(
            $category === 'all' || $category === '' ? null : $category,
            $provider === 'all' ? null : $provider,
            $searchQuery === '' ? null : $searchQuery
        );
        $allPaperOrders = $userId > 0 ? $svc->listUserOrders($userId, 'paper', 'all') : [];
        $userOrders = $tradeStatus === 'all'
            ? $allPaperOrders
            : ($userId > 0 ? $svc->listUserOrders($userId, 'paper', $tradeStatus) : []);
        $paperBalance = $userId > 0 ? $svc->getPaperBalance($userId) : 1000.00;

        return $this->renderTheme('App\Modules\Sports\Views\predictions\index', [
            'pageTitle'         => 'Prediction Markets',
            'markets'           => $markets,
            'userOrders'        => $userOrders,
            'hasAnyPaperOrders' => $allPaperOrders !== [],
            'totalPaperOrders'  => count($allPaperOrders),
            'categories'        => $svc->activeCategories(),
            'activeCategory'    => $category,
            'activeProvider'    => $provider,
            'activeTradeStatus' => $tradeStatus,
            'searchQuery'       => $searchQuery,
            'paperBalance'      => $paperBalance,
            'lastSynced'        => $svc->lastSyncedAt(),
            'attribution'       => PredictionMarketsFeed::ATTRIBUTION,
            'disclaimer'        => SportsPropsService::DISCLAIMER,
            'notice'            => session()->getFlashdata('sports_notice'),
        ]);
    }

    /** POST: pull fresh Polymarket and Kalshi prices now (shared 15-minute cooldown). */
    public function refreshPredictionMarkets()
    {
        $back = redirect()->to(site_url('My-Predictions'));
        $cache = cache();
        $key = 'sports_refresh_prediction_markets';
        if ($cache !== null && $cache->get($key)) {
            session()->setFlashdata('sports_notice', 'Prices were refreshed in the last 15 minutes. They also update automatically every hour.');

            return $back;
        }
        $cache?->save($key, 1, 900);

        try {
            $r = (new PredictionMarketsFeed(db_connect()))->sync(40);
            $msg = sprintf('Prices refreshed: %d Polymarket and %d Kalshi markets.', $r['polymarket'], $r['kalshi']);
            if ($r['settled'] > 0) {
                $msg .= sprintf(' %d paper trade(s) settled.', $r['settled']);
            }
            if ($r['errors'] !== []) {
                log_message('warning', 'Prediction markets refresh: {e}', ['e' => implode('; ', $r['errors'])]);
                $msg .= ' Some sources did not respond, so their last prices are kept.';
            }
        } catch (\Throwable $e) {
            log_message('error', 'Prediction markets refresh failed: {m}', ['m' => $e->getMessage()]);
            $msg = 'Prices could not be refreshed right now. Try again later.';
        }
        session()->setFlashdata('sports_notice', $msg);

        return $back;
    }

    /** Real-money orders are off: there is no approved order integration. */
    public function placePredictionOrder()
    {
        return $this->liveOrdersOff();
    }

    public function confirmPredictionOrder()
    {
        return $this->liveOrdersOff();
    }

    private function liveOrdersOff()
    {
        return $this->response->setStatusCode(403)->setJSON([
            'success' => false,
            'message' => 'Real-money prediction orders are not available. Use paper trading with virtual credits.',
        ]);
    }

    public function paperTradePredictionOrder()
    {
        $userId = $this->activeUserId();
        if ($userId <= 0) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Please sign in again.']);
        }

        $post = (array) ($this->request->getPost() ?: $this->request->getJSON(true) ?: []);
        $marketId = (int) ($post['market_id'] ?? 0);
        $outcome = (string) ($post['outcome'] ?? '');
        $amountCredits = (float) ($post['amount_credits'] ?? 0.0);

        try {
            $result = $this->predictionMarketsService()->executePaperTrade($userId, $marketId, $outcome, $amountCredits);
            session()->setFlashdata('sports_notice', sprintf('Paper trade placed: %s on "%s" for %.2f credits.', $result['outcome'], $result['market_title'], $result['amount_credits']));

            return $this->response->setJSON(array_merge(['success' => true], $result));
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return $this->response->setStatusCode(400)->setJSON(['success' => false, 'message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            log_message('error', 'Paper trade failed: {m}', ['m' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'The trade could not be saved. Try again.']);
        }
    }

    public function resetPaperBalance()
    {
        $userId = $this->activeUserId();
        if ($userId <= 0) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Please sign in again.']);
        }

        $newBal = $this->predictionMarketsService()->resetPaperBalance($userId);
        session()->setFlashdata('sports_notice', 'Virtual credits reset to 1,000.');

        return $this->response->setJSON([
            'success' => true,
            'balance' => $newBal,
            'message' => 'Virtual credits reset to 1,000.',
        ]);
    }

    /** Cross-book edges found in real stored lines. Nothing is invented. */
    public function valueFinder()
    {
        $type = strtolower(trim((string) ($this->request->getGet('type') ?? 'all')));
        if (! in_array($type, ['all', 'arbitrage', 'value', 'middle'], true)) {
            $type = 'all';
        }
        $shop = new LineShoppingService(db_connect());
        $edges = $shop->edges();
        if ($type !== 'all') {
            $edges = array_values(array_filter($edges, static fn ($e) => $e['type'] === $type));
        }

        return $this->renderTheme('App\Modules\Sports\Views\value_finder\index', [
            'pageTitle'   => '+EV Radar',
            'activeType'  => $type,
            'edges'       => $edges,
            'lastFetched' => $shop->lastFetched(),
            'disclaimer'  => SportsPropsService::DISCLAIMER,
            'notice'      => session()->getFlashdata('sports_notice'),
        ]);
    }

    /** Kept for old clients: edges are computed on page load, so this only reports counts. */
    public function valueFinderScanApi()
    {
        $edges = (new LineShoppingService(db_connect()))->edges();
        $count = static fn (string $t) => count(array_filter($edges, static fn ($e) => $e['type'] === $t));

        return $this->response->setJSON(['success' => true, 'arbitrage' => $count('arbitrage'), 'value' => $count('value'), 'middle' => $count('middle'), 'total' => count($edges)]);
    }

    public function leaderboard()
    {
        $userId = $this->activeUserId();
        $svc = $this->gamificationService();

        return $this->renderTheme('App\Modules\Sports\Views\leaderboard\index', [
            'pageTitle'    => 'Paper Trading Leaderboard',
            'leaders'      => $svc->getLeaderboard(50, $userId),
            'userStats'    => $userId > 0 ? $svc->getUserStats($userId) : null,
            'paperBalance' => $userId > 0 ? $this->predictionMarketsService()->getPaperBalance($userId) : 1000.0,
            'disclaimer'   => SportsPropsService::DISCLAIMER,
            'notice'       => session()->getFlashdata('sports_notice'),
        ]);
    }

    /**
     * The crypto on-ramp is off. It pointed at placeholder MoonPay and Stripe
     * partner ids, and buying crypto needs its own money and legal approval.
     */
    public function onramp()
    {
        session()->setFlashdata('sports_notice', 'Buying crypto from the sports area is not available yet.');

        return redirect()->to(site_url('My-Predictions'));
    }

    public function onrampCheckout()
    {
        return $this->response->setStatusCode(403)->setJSON([
            'success' => false,
            'message' => 'Buying crypto from the sports area is not available yet.',
        ]);
    }
}
