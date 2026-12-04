<?php
/**
 * One game: every player with sportsbook lines, the Goldilocks verdict for
 * each, and the book-by-book prices. Analytics only; nothing is wagered.
 *
 * @var array       $game     from PropLinesService::upcomingGames()
 * @var list<array> $picks    from SportsPropsService::gamePicks()
 * @var list<string> $noStats players with lines but no stats on file
 * @var list<array> $board    LineShoppingService::board() rows for this game
 */
use App\Modules\Sports\Libraries\GoldilocksEngine;
use App\Modules\Sports\Libraries\LineShoppingService;
use App\Modules\Sports\Libraries\SportsPropsService;

$picks ??= [];
$noStats ??= [];
$board ??= [];
$games ??= [];
?>
<?= view('App\\Modules\\Sports\\Views\\nfl\\_responsive') ?>
<section class="container-fluid py-4" id="sports-nfl-game">
    <?= view('App\\Modules\\Sports\\Views\\_header', [
        'activeTab'    => 'nfl',
        'pageTitle'    => $game['away_team'] . ' @ ' . $game['home_team'],
        'pageSubtitle' => SportsPropsService::kickoff($game['commence_time']) . ' · every player with sportsbook lines in this game',
    ]) ?>

    <?php if ($games !== []): ?>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3" id="sports-game-switch">
            <label for="sports-game-select" class="small fw-semibold text-muted mb-0">Game</label>
            <select id="sports-game-select" class="form-select form-select-sm w-auto">
                <?php foreach ($games as $g): ?>
                    <option value="<?= site_url('MyMISports/NFL/Game/' . rawurlencode($g['event_id'])) ?>" <?= $g['event_id'] === $game['event_id'] ? 'selected' : '' ?>>
                        <?= esc($g['away_team'] . ' @ ' . $g['home_team'] . ' · ' . SportsPropsService::kickoff($g['commence_time'])) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <a class="small" href="<?= site_url('MyMISports/NFL') ?>">All games</a>
        </div>
    <?php endif; ?>

    <div class="card mb-3">
        <div class="card-header"><strong>Goldilocks verdicts</strong> <span class="text-muted small">best value first</span></div>
        <?php if ($picks === []): ?>
            <div class="card-body text-muted">We don't have stats for the players with lines in this game yet.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm mb-0 sports-stack-lg" id="sports-game-picks">
                    <thead><tr><th>Player</th><th>Lines</th><th>Pick</th><th class="text-end">Model chance</th><th class="text-end">EV per $1</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
                    <tbody>
                    <?php foreach ($picks as $pk): $b = $pk['best']; ?>
                        <tr class="<?= $b ? 'table-success' : '' ?>">
                            <td class="sports-stack-title"><?= esc((string) $pk['player']['full_name']) ?> <span class="text-muted small"><?= esc((string) $pk['player']['team']) ?> <?= esc((string) ($pk['player']['position'] ?? '')) ?></span></td>
                            <td data-label="Lines" class="small">
                                <?php foreach ($pk['lines'] as $ln): ?>
                                    <div><?= esc(GoldilocksEngine::marketLabel($ln['market']) . ' ' . number_format((float) $ln['line'], 1)) ?>
                                        <span class="text-muted">o<?= esc(GoldilocksEngine::formatOdds((int) ($ln['over_odds'] ?? -110))) ?> / u<?= esc(GoldilocksEngine::formatOdds((int) ($ln['under_odds'] ?? -110))) ?></span></div>
                                <?php endforeach; ?>
                            </td>
                            <td data-label="Pick"><?= $b ? esc(ucfirst($b['side']) . ' ' . number_format($b['line'], 1) . ' ' . GoldilocksEngine::marketLabel($b['market']) . ' (' . GoldilocksEngine::formatOdds((int) $b['odds']) . ')') : 'Pass' ?></td>
                            <td class="text-end" data-label="Model chance"><?= $b ? esc(number_format($b['model_prob'] * 100, 1)) . '%' : '–' ?></td>
                            <td class="text-end" data-label="EV per $1"><?= $b ? esc(number_format($b['ev_per_dollar'], 3)) : '–' ?></td>
                            <td class="sports-stack-action"><a class="btn btn-sm btn-outline-primary text-nowrap" href="<?= site_url('MyMISports/NFL/Player/' . (int) $pk['player']['id']) ?>">Details</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php if ($noStats !== []): ?>
            <div class="card-footer small text-muted">Lines but no running back stats on file: <?= esc(implode(', ', $noStats)) ?>.</div>
        <?php endif; ?>
    </div>

    <?php if ($board !== []): ?>
        <div class="card mb-3">
            <div class="card-header"><strong>Prices by book</strong> <span class="text-muted small">best over and under highlighted</span></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 sports-stack" id="sports-game-books">
                    <thead><tr><th>Player</th><th>Market</th><th>Best over</th><th>Best under</th><th>Note</th></tr></thead>
                    <tbody>
                    <?php foreach ($board as $row): $o = $row['best_over']; $u = $row['best_under']; ?>
                        <tr>
                            <td class="sports-stack-title"><?= esc($row['name']) ?></td>
                            <td data-label="Market"><?= esc($row['market_label']) ?></td>
                            <td data-label="Best over"><?= $o ? esc(number_format($o['line'], 1) . ' ' . LineShoppingService::fmtOdds($o['over_odds']) . ' ' . LineShoppingService::bookName((string) $row['best_over_book'])) : '–' ?></td>
                            <td data-label="Best under"><?= $u ? esc(number_format($u['line'], 1) . ' ' . LineShoppingService::fmtOdds($u['under_odds']) . ' ' . LineShoppingService::bookName((string) $row['best_under_book'])) : '–' ?></td>
                            <td data-label="Note" class="small"><?= esc((string) ($row['discrepancy'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <p class="small text-muted"><?= esc(\App\Modules\Sports\Libraries\Providers\NflverseStatsProvider::ATTRIBUTION) ?>. Lines: The Odds API. <?= esc(SportsPropsService::DISCLAIMER) ?></p>
</section>
<script<?= script_nonce_attr() ?>>
(function () {
    var sel = document.getElementById('sports-game-select');
    if (sel) { sel.addEventListener('change', function () { window.location.href = sel.value; }); }
})();
</script>
