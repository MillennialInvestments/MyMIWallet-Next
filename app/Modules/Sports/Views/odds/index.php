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

    <p class="small text-muted">Lines last pulled <?= $lastFetched !== null ? esc($lastFetched) . ' UTC' : 'never' ?>. They refresh automatically every Saturday, and from a player's page with "Refresh live lines".</p>
    <?= view('App\\Modules\\Sports\\Views\\_credits', ['credits' => $credits ?? null]) ?>

    <?php if ($games === []): ?>
        <div class="alert alert-info">No upcoming lines are stored right now. Lines appear here once the next games are posted.</div>
    <?php endif; ?>

    <?php $trackBtn = static function (array $row, string $side, string $cls) {
        $best = $row['best_' . $side] ?? null;
        if (empty($best[$side . '_odds'])) {
            return '';
        }
        $book = LineShoppingService::bookName((string) $row['best_' . $side . '_book']);
        $sel = $row['name'] . ' ' . ucfirst($side) . ' ' . number_format((float) $best['line'], 1) . ' ' . $row['market_label'];
        $h = '<form method="post" action="' . site_url('My-Bets/Create') . '" class="d-inline">' . csrf_field();
        foreach (['sport' => 'NFL', 'sportsbook' => $book, 'bet_type' => 'Prop', 'event_description' => (string) $row['event'], 'selection' => $sel, 'line' => (string) $best['line'], 'odds' => (string) (int) $best[$side . '_odds'], 'stake_amount' => '50.00'] as $k => $v) {
            $h .= '<input type="hidden" name="' . $k . '" value="' . esc($v, 'attr') . '">';
        }

        return $h . '<button type="submit" class="btn btn-sm ' . $cls . ' py-0 px-2" title="Track the best ' . $side . ' in My Bets">Track ' . ucfirst($side) . '</button></form>';
    }; ?>
    <?php foreach (\App\Modules\Sports\Libraries\TodaysSgpService::groupByDay($games, static fn ($g) => $g['commence_time']) as $di => $day): ?>
        <h2 class="h6 text-uppercase text-muted fw-bold mt-3 mb-2 sports-day-heading"><?= esc($day['label']) ?> <span class="fw-normal">· <?= count($day['rows']) ?> game<?= count($day['rows']) === 1 ? '' : 's' ?></span></h2>
        <?php foreach ($day['rows'] as $gi => $g): $flags = count(array_filter($g['rows'], static fn ($r) => ! empty($r['discrepancy']))); ?>
        <details class="card shadow-sm border-0 mb-2" <?= $di === 0 && $gi === 0 ? 'open' : '' ?>>
            <summary class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 sports-game-toggle">
                <span><i class="bi bi-chevron-right sports-caret me-1"></i><strong><?= esc($g['event']) ?></strong> <span class="text-muted small ms-1"><?= esc(SportsPropsService::kickoff($g['commence_time'])) ?></span></span>
                <span class="small text-muted"><?= count($g['rows']) ?> lines<?= $flags > 0 ? ' · <span class="badge bg-warning-subtle text-dark border">' . $flags . ' price gap' . ($flags === 1 ? '' : 's') . '</span>' : '' ?></span>
            </summary>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 sports-stack-lg">
                    <thead class="table-light small text-uppercase text-muted">
                        <tr><th>Player</th><th>Best over</th><th>Best under</th><th class="text-end">Track</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($g['rows'] as $row): $dk = $row['books']['draftkings'] ?? null; $fd = $row['books']['fanduel'] ?? null; ?>
                        <tr class="<?= ! empty($row['discrepancy']) ? 'table-warning' : '' ?>">
                            <td class="sports-stack-title">
                                <span class="fw-semibold"><?= esc($row['name']) ?></span> <span class="text-muted small"><?= esc($row['market_label']) ?></span>
                                <div class="small text-muted fw-normal font-monospace">DK <?= esc($cell($dk, 'over')) ?> / <?= esc($cell($dk, 'under')) ?> · FD <?= esc($cell($fd, 'over')) ?> / <?= esc($cell($fd, 'under')) ?></div>
                                <?php if (! empty($row['discrepancy'])): ?><div class="small text-dark fw-normal"><?= esc((string) $row['discrepancy']) ?></div><?php endif; ?>
                            </td>
                            <td class="font-monospace small" data-label="Best over"><?= $row['best_over'] ? esc($cell($row['best_over'], 'over')) . ' <span class="text-muted">' . esc(LineShoppingService::bookName((string) $row['best_over_book'])) . '</span>' : '–' ?></td>
                            <td class="font-monospace small" data-label="Best under"><?= $row['best_under'] ? esc($cell($row['best_under'], 'under')) . ' <span class="text-muted">' . esc(LineShoppingService::bookName((string) $row['best_under_book'])) . '</span>' : '–' ?></td>
                            <td class="text-end text-nowrap sports-stack-action" data-label="Track"><?= $trackBtn($row, 'over', 'btn-outline-success') ?> <?= $trackBtn($row, 'under', 'btn-outline-primary') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white text-end"><a class="btn btn-sm btn-outline-primary" href="<?= site_url('MyMISports/NFL/Game/' . rawurlencode($g['event_id'])) ?>">Game picks</a></div>
        </details>
        <?php endforeach; ?>
    <?php endforeach; ?>

    <p class="small text-muted">Lines: The Odds API. <?= esc(SportsPropsService::DISCLAIMER) ?></p>
</section>
