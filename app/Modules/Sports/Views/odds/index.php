<?php
/**
 * Line shopping: real DraftKings and FanDuel prices for NFL running back
 * yardage props, grouped by game (soonest first).
 *
 * @var list<array{event:string,event_id:string,commence_time:?string,rows:list<array>}> $games
 * @var string|null $lastFetched
 */
use App\Modules\Sports\Libraries\LineShoppingService;
use App\Modules\Sports\Libraries\SportsPropsService;

$games ??= [];
$lastFetched ??= null;
$cell = static function (?array $b, string $side): string {
    if ($b === null || $b[$side . '_odds'] === null) {
        return '–';
    }

    return number_format((float) $b['line'], 1) . ' ' . LineShoppingService::fmtOdds($b[$side . '_odds']);
};
?>
<?= view('App\\Modules\\Sports\\Views\\nfl\\_responsive') ?>
<section class="container-fluid py-4" id="sports-odds-matrix">
    <?= view('App\\Modules\\Sports\\Views\\_header', [
        'activeTab'    => 'odds',
        'pageTitle'    => 'Line Shopping',
        'pageSubtitle' => 'NFL running back prop lines at DraftKings and FanDuel, game by game. The better over and under are marked so you can see where each side is cheapest.',
    ]) ?>

    <p class="small text-muted">Lines last pulled <?= $lastFetched !== null ? esc($lastFetched) . ' UTC' : 'never' ?>. They refresh automatically on Tuesdays and Saturdays, and from a player's page with "Refresh live lines".</p>

    <?php if ($games === []): ?>
        <div class="alert alert-info">No upcoming lines are stored right now. Lines appear here once the next games are posted.</div>
    <?php endif; ?>

    <?php foreach ($games as $g): ?>
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span><strong><?= esc($g['event']) ?></strong> <span class="text-muted small"><?= esc(SportsPropsService::kickoff($g['commence_time'])) ?></span></span>
                <a class="btn btn-sm btn-outline-primary" href="<?= site_url('MyMISports/NFL/Game/' . rawurlencode($g['event_id'])) ?>">Game picks</a>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 sports-stack-lg">
                    <thead class="table-light small text-uppercase text-muted">
                        <tr><th>Player</th><th>Market</th><th class="text-center">DraftKings over / under</th><th class="text-center">FanDuel over / under</th><th>Best over</th><th>Best under</th><th>Note</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($g['rows'] as $row): $dk = $row['books']['draftkings'] ?? null; $fd = $row['books']['fanduel'] ?? null; ?>
                        <tr class="<?= ! empty($row['discrepancy']) ? 'table-warning' : '' ?>">
                            <td class="sports-stack-title fw-semibold"><?= esc($row['name']) ?></td>
                            <td data-label="Market"><?= esc($row['market_label']) ?></td>
                            <td class="text-center font-monospace small" data-label="DraftKings"><?= esc($cell($dk, 'over')) ?> / <?= esc($cell($dk, 'under')) ?></td>
                            <td class="text-center font-monospace small" data-label="FanDuel"><?= esc($cell($fd, 'over')) ?> / <?= esc($cell($fd, 'under')) ?></td>
                            <td class="small" data-label="Best over"><?= $row['best_over'] ? esc($cell($row['best_over'], 'over') . ' ' . LineShoppingService::bookName((string) $row['best_over_book'])) : '–' ?></td>
                            <td class="small" data-label="Best under"><?= $row['best_under'] ? esc($cell($row['best_under'], 'under') . ' ' . LineShoppingService::bookName((string) $row['best_under_book'])) : '–' ?></td>
                            <td class="small" data-label="Note"><?= esc((string) ($row['discrepancy'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endforeach; ?>

    <p class="small text-muted">Lines: The Odds API. <?= esc(SportsPropsService::DISCLAIMER) ?></p>
</section>
