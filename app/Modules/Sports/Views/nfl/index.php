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
            <div class="card mb-3" id="sports-weekly-picks">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span><strong>Next games</strong> <span class="text-muted small">soonest first, Goldilocks picks from current sportsbook lines</span></span>
                </div>
                <div class="list-group list-group-flush">
                <?php foreach ($gameSlate as $slate): $g = $slate['game']; $top = array_values(array_filter($slate['picks'], static fn ($p) => $p['best'] !== null)); ?>
                    <div class="list-group-item">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                            <div>
                                <strong><?= esc($g['away_team']) ?> @ <?= esc($g['home_team']) ?></strong>
                                <span class="text-muted small ms-1"><?= esc(\App\Modules\Sports\Libraries\SportsPropsService::kickoff($g['commence_time'])) ?></span>
                                <?php if ($g['started']): ?><span class="badge bg-secondary ms-1">Started</span><?php endif; ?>
                            </div>
                            <a class="btn btn-sm btn-outline-primary" href="<?= site_url('MyMISports/NFL/Game/' . rawurlencode($g['event_id'])) ?>">All selections (<?= (int) $g['players'] ?>)</a>
                        </div>
                        <?php if ($top === []): ?>
                            <div class="small text-muted">No Goldilocks pick in this game at current lines.</div>
                        <?php else: ?>
                            <ul class="list-unstyled small mb-0">
                            <?php foreach (array_slice($top, 0, 3) as $pk): $b = $pk['best']; ?>
                                <li class="py-1">
                                    <a href="<?= site_url('MyMISports/NFL/Player/' . (int) $pk['player']['id']) ?>" class="fw-semibold"><?= esc((string) $pk['player']['full_name']) ?></a>
                                    <span class="text-muted">(<?= esc((string) $pk['player']['team']) ?>)</span>:
                                    <?= esc(ucfirst($b['side']) . ' ' . number_format($b['line'], 1) . ' ' . GoldilocksEngine::marketLabel($b['market']) . ' ' . GoldilocksEngine::formatOdds((int) $b['odds'])) ?>
                                    <span class="text-muted">· <?= esc(number_format($b['model_prob'] * 100, 0)) ?>% model chance · EV <?= esc(number_format($b['ev_per_dollar'], 2)) ?> per $1</span>
                                </li>
                            <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                </div>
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
