<?php
/**
 * Paper-trading standings. Built only from users' settled paper trades on
 * real Polymarket and Kalshi markets. Virtual credits; no prizes, no cash.
 *
 * @var list<array> $leaders
 * @var array|null  $userStats
 * @var float       $paperBalance
 */
$leaders ??= [];
$userStats ??= null;
$paperBalance ??= 1000.0;
?>
<?= view('App\\Modules\\Sports\\Views\\nfl\\_responsive') ?>
<section class="container-fluid py-4" id="sports-gamified-leaderboard">
    <?= view('App\\Modules\\Sports\\Views\\_header', [
        'activeTab'    => 'leaderboard',
        'pageTitle'    => 'Paper Trading Leaderboard',
        'pageSubtitle' => 'Ranked by return on settled paper trades. Virtual credits only: nothing is wagered and there are no prizes.',
    ]) ?>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card h-100 shadow-sm border-0"><div class="card-body py-3">
                <div class="text-muted small text-uppercase fw-semibold">My rank</div>
                <div class="fs-4 fw-bold mt-1"><?= ! empty($userStats['rank']) ? '#' . (int) $userStats['rank'] . ' <span class="fs-6 text-muted">of ' . (int) $userStats['ranked_users'] . '</span>' : '—' ?></div>
                <div class="small text-muted mt-1"><?= ! empty($userStats['rank']) ? 'Among traders with a settled trade' : 'Ranked after your first trade settles' ?></div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card h-100 shadow-sm border-0"><div class="card-body py-3">
                <div class="text-muted small text-uppercase fw-semibold">Virtual credits</div>
                <div class="fs-4 fw-bold mt-1 text-success"><?= number_format((float) $paperBalance, 2) ?></div>
                <div class="small text-muted mt-1"><?= (int) ($userStats['open'] ?? 0) ?> open trade(s)</div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card h-100 shadow-sm border-0"><div class="card-body py-3">
                <div class="text-muted small text-uppercase fw-semibold">Return on settled</div>
                <?php $roi = (float) ($userStats['net_roi_pct'] ?? 0); ?>
                <div class="fs-4 fw-bold mt-1 <?= $roi >= 0 ? 'text-success' : 'text-danger' ?>"><?= ($roi > 0 ? '+' : '') . number_format($roi, 1) ?>%</div>
                <div class="small text-muted mt-1"><?= (int) ($userStats['won_predictions'] ?? 0) ?>W - <?= (int) ($userStats['lost_predictions'] ?? 0) ?>L</div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card h-100 shadow-sm border-0"><div class="card-body py-3">
                <div class="text-muted small text-uppercase fw-semibold">XP</div>
                <div class="fs-4 fw-bold mt-1 text-info"><?= number_format((int) ($userStats['xp_points'] ?? 0)) ?></div>
                <div class="small text-muted mt-1">Best streak: <?= (int) ($userStats['best_streak'] ?? 0) ?>W</div>
            </div></div>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-white py-3 border-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 class="h5 mb-0 fw-bold">Standings</h2>
            <a href="<?= site_url('My-Predictions') ?>" class="btn btn-sm btn-primary">Make a paper trade</a>
        </div>
        <?php if ($leaders === []): ?>
            <div class="card-body text-center text-muted py-5">
                No paper trades have settled yet. Standings appear once markets people traded resolve.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 sports-stack" id="community-leaderboard-table">
                    <thead class="table-light small text-uppercase text-muted">
                        <tr>
                            <th class="text-center">Rank</th>
                            <th>Trader</th>
                            <th class="text-center">Record</th>
                            <th class="text-end">Win rate</th>
                            <th class="text-end">Return</th>
                            <th class="text-end">Settled staked</th>
                            <th class="text-end">XP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($leaders as $t): ?>
                            <?php $r = (float) $t['net_roi_pct']; ?>
                            <tr class="<?= ! empty($t['is_viewer']) ? 'table-primary' : '' ?>">
                                <td class="text-center fw-bold" data-label="Rank"><?= (int) $t['rank'] ?></td>
                                <td class="fw-semibold" data-label="Trader"><?= esc($t['username']) ?></td>
                                <td class="text-center font-monospace" data-label="Record"><?= (int) $t['won_predictions'] ?>W - <?= (int) $t['lost_predictions'] ?>L</td>
                                <td class="text-end font-monospace" data-label="Win rate"><?= number_format((float) $t['win_rate_pct'], 1) ?>%</td>
                                <td class="text-end font-monospace fw-bold <?= $r >= 0 ? 'text-success' : 'text-danger' ?>" data-label="Return"><?= ($r > 0 ? '+' : '') . number_format($r, 1) ?>%</td>
                                <td class="text-end font-monospace" data-label="Settled staked"><?= number_format((float) $t['staked'], 2) ?></td>
                                <td class="text-end font-monospace" data-label="XP"><?= number_format((int) $t['xp_points']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <div class="card-footer bg-white small text-muted">Names are masked. Return = (credits paid out − credits staked) ÷ credits staked, on settled trades only.</div>
    </div>
</section>
