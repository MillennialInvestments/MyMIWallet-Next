<?php
/** @var bool $tablesReady @var array $players @var array $teams @var string $disclaimer @var array $picks @var string $activePos */
use App\Modules\Sports\Libraries\GoldilocksEngine;
use App\Modules\Sports\Libraries\Providers\NflverseStatsProvider;

$picks ??= [];
$gameSlate ??= [];
$notice ??= null;
$statsUpdated ??= null;
$activePos ??= 'ALL';
$teams ??= [];
$hasReal = in_array(NflverseStatsProvider::NAME, array_column($players, 'provider'), true);
?>
<?= view('App\\Modules\\Sports\\Views\\nfl\\_responsive') ?>
<section class="container-fluid py-4" id="sports-props-index">
    <?= view('App\\Modules\\Sports\\Views\\_header', [
        'activeTab'    => 'nfl',
        'pageTitle'    => $pageTitle ?? 'NFL Props & Matchup Analytics',
        'pageSubtitle' => 'Player prop distributions by defensive tier (QBs, RBs, Receivers) and team-vs-team spread/total simulations.',
        'notice'       => $notice ?? null,
    ]) ?>

    <!-- Category Navigation Pills -->
    <ul class="nav nav-pills mb-3" id="sports-nav-pills">
        <li class="nav-item">
            <a class="nav-link <?= $activePos === 'ALL' ? 'active' : '' ?>" href="<?= site_url('MyMISports/NFL?pos=ALL') ?>">All Players</a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activePos === 'RB' ? 'active' : '' ?>" href="<?= site_url('MyMISports/NFL?pos=RB') ?>">Running Backs</a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activePos === 'QB' ? 'active' : '' ?>" href="<?= site_url('MyMISports/NFL?pos=QB') ?>">Quarterbacks</a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activePos === 'WR' ? 'active' : '' ?>" href="<?= site_url('MyMISports/NFL?pos=WR') ?>">Wide Receivers / TEs</a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activePos === 'MATCHUPS' ? 'active' : '' ?>" href="<?= site_url('MyMISports/NFL?pos=MATCHUPS') ?>">Game Matchups (Spreads &amp; Totals)</a>
        </li>
    </ul>

    <?php if ($tablesReady): ?>
        <form method="post" action="<?= site_url('MyMISports/NFL/Refresh') ?>" class="d-flex flex-wrap align-items-center gap-2 mb-3" id="sports-refresh-form">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline-primary btn-sm">Refresh stats now</button>
            <span class="text-muted small"><?= $statsUpdated ? 'Stats last pulled ' . esc($statsUpdated) . ' UTC. They update automatically every morning.' : 'Stats update automatically every morning.' ?></span>
        </form>
    <?php endif; ?>

    <?php if (! $tablesReady): ?>
        <div class="alert alert-info">Sports tables are not set up yet. An operator runs the migration <code>2026-11-27-000100_CreateSportsPropAnalyticsTables</code>, then <code>php spark sports:import --provider=sample</code>.</div>
    <?php elseif ($activePos === 'MATCHUPS'): ?>
        <!-- Team Matchup Simulator View -->
        <div class="card mb-4 border-primary">
            <div class="card-header bg-primary text-white">
                <h2 class="h5 mb-0">Head-to-Head Game Matchup Analyzer</h2>
            </div>
            <div class="card-body">
                <p class="text-muted">Select upcoming opponent teams to simulate final scores, point spread probability, game total, and check for Goldilocks edge.</p>
                <form method="get" class="row g-2 align-items-end" id="sports-matchup-launcher" onsubmit="event.preventDefault(); var away=document.getElementById('m-away').value; var home=document.getElementById('m-home').value; if(away && home && away !== home) { window.location.href='<?= site_url('MyMISports/NFL/Matchup') ?>/' + encodeURIComponent(home) + '/' + encodeURIComponent(away); } else { alert('Please select two distinct teams.'); }">
                    <div class="col-12 col-md-5">
                        <label for="m-away" class="form-label fw-bold">Away Team (Visitor)</label>
                        <select class="form-select" id="m-away" required>
                            <option value="">Select Away Team</option>
                            <?php foreach ($teams as $t): ?>
                                <option value="<?= esc($t) ?>"><?= esc($t) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-2 text-center pb-2">
                        <span class="badge bg-secondary fs-6">AT</span>
                    </div>
                    <div class="col-12 col-md-5">
                        <label for="m-home" class="form-label fw-bold">Home Team (Host)</label>
                        <select class="form-select" id="m-home" required>
                            <option value="">Select Home Team</option>
                            <?php foreach ($teams as $t): ?>
                                <option value="<?= esc($t) ?>"><?= esc($t) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 mt-3">
                        <button type="submit" class="btn btn-primary w-100">Simulate Matchup &amp; Goldilocks Odds</button>
                    </div>
                </form>
            </div>
        </div>
    <?php elseif ($players === []): ?>
        <div class="alert alert-info">No game logs found for this filter. Load stats with <code>php spark sports:import --provider=nflverse</code> or sample data with <code>php spark sports:import --provider=sample</code>.</div>
    <?php else: ?>
        <?php if ($gameSlate !== []): ?>
            <?php $days = \App\Modules\Sports\Libraries\TodaysSgpService::groupByDay($gameSlate, static fn ($s) => $s['game']['commence_time']); ?>
            <div class="mb-4" id="sports-weekly-picks">
                <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-2">
                    <h2 class="h5 fw-bold mb-0">Next games</h2>
                    <a class="small" href="<?= site_url('My-Bets/Todays-SGPs?league=NFL') ?>">Best parlays on the slate &rarr;</a>
                </div>
                <?php foreach ($days as $day): ?>
                    <h3 class="h6 text-uppercase text-muted fw-bold mt-3 mb-2 sports-day-heading"><?= esc($day['label']) ?> <span class="fw-normal">· <?= count($day['rows']) ?> game<?= count($day['rows']) === 1 ? '' : 's' ?></span></h3>
                    <div class="row g-3">
                    <?php foreach ($day['rows'] as $slate): $g = $slate['game']; $top = array_values(array_filter($slate['picks'], static fn ($p) => $p['best'] !== null)); ?>
                        <div class="col-12 col-md-6 col-xxl-4">
                            <div class="card h-100 shadow-sm border-0 sports-game-card">
                                <div class="card-header bg-white d-flex justify-content-between align-items-center gap-2">
                                    <div>
                                        <div class="fw-bold"><?= esc($g['away_team']) ?> <span class="text-muted fw-normal">@</span> <?= esc($g['home_team']) ?></div>
                                        <div class="small text-muted"><?= esc(\App\Modules\Sports\Libraries\SportsPropsService::kickoff($g['commence_time'])) ?><?php if ($g['started']): ?> <span class="badge bg-secondary ms-1">Started</span><?php endif; ?></div>
                                    </div>
                                    <span class="badge <?= $top === [] ? 'bg-light text-muted border' : 'bg-success' ?>"><?= count($top) ?> pick<?= count($top) === 1 ? '' : 's' ?></span>
                                </div>
                                <div class="card-body py-2">
                                <?php if ($top === []): ?>
                                    <p class="small text-muted mb-0 py-1">No pick beats its price in this game right now.</p>
                                <?php else: ?>
                                    <?php foreach (array_slice($top, 0, 3) as $pk): $b = $pk['best']; ?>
                                        <div class="d-flex justify-content-between gap-2 py-1 border-bottom sports-pick-row">
                                            <div class="min-w-0">
                                                <a href="<?= site_url('MyMISports/NFL/Player/' . (int) $pk['player']['id']) ?>" class="fw-semibold"><?= esc((string) $pk['player']['full_name']) ?></a>
                                                <span class="text-muted small">(<?= esc((string) $pk['player']['team']) ?>)</span>
                                                <div class="small"><?= esc(ucfirst($b['side']) . ' ' . number_format($b['line'], 1) . ' ' . GoldilocksEngine::marketLabel($b['market'])) ?></div>
                                            </div>
                                            <div class="text-end text-nowrap small">
                                                <div class="fw-semibold font-monospace"><?= esc(GoldilocksEngine::formatOdds((int) $b['odds'])) ?></div>
                                                <div class="text-muted"><?= esc(number_format($b['model_prob'] * 100, 0)) ?>% · <span class="text-success">+$<?= esc(number_format($b['ev_per_dollar'], 2)) ?></span></div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                </div>
                                <div class="card-footer bg-white border-0 pt-0">
                                    <a class="btn btn-sm btn-outline-primary w-100" href="<?= site_url('MyMISports/NFL/Game/' . rawurlencode($g['event_id'])) ?>">All <?= (int) $g['players'] ?> players in this game</a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
                <p class="small text-muted mt-2 mb-0">Each pick shows the price, our model's chance, and the expected profit per $1. Soonest games first.</p>
            </div>
        <?php endif; ?>

        <div class="mb-2">
            <label class="visually-hidden" for="sports-player-filter">Find a player or team</label>
            <input type="search" class="form-control" id="sports-player-filter" placeholder="Find a player or team" autocomplete="off">
        </div>
        <div class="card">
            <div class="table-responsive">
                <table class="table table-striped mb-0 sports-stack" id="sports-player-table">
                    <thead>
                        <tr>
                            <th>Player</th>
                            <th>Team</th>
                            <th>Pos</th>
                            <th>Season</th>
                            <th class="text-end">Games</th>
                            <?php if ($activePos === 'QB'): ?>
                                <th class="text-end">Pass yds / g</th>
                                <th class="text-end">Rush yds / g</th>
                            <?php elseif ($activePos === 'WR' || $activePos === 'TE'): ?>
                                <th class="text-end">Rec yds / g</th>
                                <th class="text-end">Rush yds / g</th>
                            <?php else: ?>
                                <th class="text-end">Rush yds / g</th>
                                <th class="text-end">Rec yds / g</th>
                                <th class="text-end">Pass yds / g</th>
                            <?php endif; ?>
                            <th><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($players as $p): ?>
                        <tr>
                            <td class="sports-stack-title"><?= esc((string) $p['full_name']) ?><?php if ($p['provider'] === 'sample'): ?> <span class="badge bg-secondary">sample data</span><?php endif; ?></td>
                            <td data-label="Team"><?= esc((string) $p['team']) ?></td>
                            <td data-label="Pos"><span class="badge bg-light text-dark border"><?= esc((string) ($p['position'] ?? 'RB')) ?></span></td>
                            <td data-label="Season"><?= (int) $p['season'] ?></td>
                            <td class="text-end" data-label="Games"><?= (int) $p['games'] ?></td>
                            <?php if ($activePos === 'QB'): ?>
                                <td class="text-end" data-label="Pass yds / game"><strong><?= esc(number_format((float) ($p['pass_avg'] ?? 0), 1)) ?></strong></td>
                                <td class="text-end" data-label="Rush yds / game"><?= esc(number_format((float) $p['rush_avg'], 1)) ?></td>
                            <?php elseif ($activePos === 'WR' || $activePos === 'TE'): ?>
                                <td class="text-end" data-label="Rec yds / game"><strong><?= esc(number_format((float) $p['rec_avg'], 1)) ?></strong></td>
                                <td class="text-end" data-label="Rush yds / game"><?= esc(number_format((float) $p['rush_avg'], 1)) ?></td>
                            <?php else: ?>
                                <td class="text-end" data-label="Rush yds / game"><?= esc(number_format((float) $p['rush_avg'], 1)) ?></td>
                                <td class="text-end" data-label="Rec yds / game"><?= esc(number_format((float) $p['rec_avg'], 1)) ?></td>
                                <td class="text-end" data-label="Pass yds / game"><?= esc(number_format((float) ($p['pass_avg'] ?? 0), 1)) ?></td>
                            <?php endif; ?>
                            <td class="sports-stack-action"><a class="btn btn-sm btn-primary text-nowrap" href="<?= site_url('MyMISports/NFL/Player/' . (int) $p['id']) ?>">Splits &amp; Goldilocks</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php if ($hasReal): ?><p class="small text-muted mt-2 mb-0"><?= esc(NflverseStatsProvider::ATTRIBUTION) ?>, <a href="https://github.com/nflverse/nflverse-data" rel="noopener" target="_blank">github.com/nflverse</a>. Defense ranks are computed from weekly game performances.</p><?php endif; ?>
        <script<?= script_nonce_attr() ?>>
        (function () {
            var input = document.getElementById('sports-player-filter');
            var rows = document.querySelectorAll('#sports-player-table tbody tr');
            if (!input) { return; }
            input.addEventListener('input', function () {
                var q = input.value.trim().toLowerCase();
                rows.forEach(function (tr) { tr.style.display = !q || tr.textContent.toLowerCase().indexOf(q) !== -1 ? '' : 'none'; });
            });
        })();
        </script>
    <?php endif; ?>
</section>
