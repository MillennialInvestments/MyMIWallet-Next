<?php
/**
 * +EV radar: cross-book edges found in real stored sportsbook lines.
 *
 * @var list<array> $edges
 * @var string $activeType
 * @var string|null $lastFetched
 */
use App\Modules\Sports\Libraries\SportsPropsService;

$edges ??= [];
$activeType ??= 'all';
$lastFetched ??= null;
$types = [
    'arbitrage' => ['Arbitrage', 'danger', 'Both sides at different books lock in a return, if the prices are still up.'],
    'value'     => ['Better than market', 'success', 'One book is paying more than the books\' combined fair price.'],
    'middle'    => ['Middle', 'warning', 'The over line at one book sits below the under line at another.'],
];
?>
<?= view('App\\Modules\\Sports\\Views\\nfl\\_responsive') ?>
<section class="container-fluid py-4" id="sports-value-finder-hub">
    <?= view('App\\Modules\\Sports\\Views\\_header', [
        'activeTab'    => 'value_finder',
        'pageTitle'    => '+EV Radar',
        'pageSubtitle' => 'Price gaps between DraftKings and FanDuel on NFL running back props, from the lines we store. Soonest games first within each type.',
    ]) ?>

    <form method="get" action="<?= site_url('My-Bets/Value-Finder') ?>" class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <label class="small fw-semibold text-muted mb-0" for="vf-type">Show</label>
        <select name="type" id="vf-type" class="form-select form-select-sm w-auto js-autosubmit">
            <option value="all">All edges</option>
            <?php foreach ($types as $k => [$label]): ?>
                <option value="<?= $k ?>" <?= $activeType === $k ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
        </select>
        <noscript><button class="btn btn-sm btn-secondary" type="submit">Show</button></noscript>
        <span class="small text-muted ms-md-2">Lines last pulled <?= $lastFetched !== null ? esc($lastFetched) . ' UTC' : 'never' ?>.</span>
    </form>

    <?php if ($edges === []): ?>
        <div class="alert alert-info">No edges in the current lines. Books often agree; check again after the next line pull.</div>
    <?php else: ?>
        <div class="row g-3 mb-4">
            <?php foreach ($edges as $e): [$label, $color, $help] = $types[$e['type']]; ?>
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="card h-100 shadow-sm border-0">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center gap-2">
                            <span class="badge bg-<?= $color ?>-subtle text-dark border" title="<?= esc($help, 'attr') ?>"><?= esc($label) ?></span>
                            <span class="small text-muted"><?= esc($e['event']) ?> · <?= esc(SportsPropsService::kickoff($e['commence_time'])) ?></span>
                        </div>
                        <div class="card-body">
                            <h3 class="h6 fw-bold mb-1"><?= esc($e['player'] . ' ' . $e['market_label']) ?></h3>
                            <ul class="list-unstyled small font-monospace mb-2">
                                <?php foreach ($e['legs'] as $leg): ?><li><?= esc($leg) ?></li><?php endforeach; ?>
                            </ul>
                            <div class="fw-bold mb-2"><?= esc($e['metric_label']) ?>:
                                <?= $e['type'] === 'middle' ? esc(number_format($e['metric'], 1)) : esc(number_format($e['metric'], 1)) . '%' ?></div>
                            <p class="small text-muted mb-0"><?= esc($e['rationale']) ?></p>
                            <?php if (($e['type'] ?? '') === 'value' && isset($e['track_odds'])): ?>
                                <form method="post" action="<?= site_url('My-Bets/Create') ?>" class="mt-3">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="sport" value="<?= esc((string) ($e['sport'] ?? 'NFL'), 'attr') ?>">
                                    <input type="hidden" name="sportsbook" value="<?= esc((string) ($e['track_book'] ?? 'DraftKings'), 'attr') ?>">
                                    <input type="hidden" name="bet_type" value="Prop">
                                    <input type="hidden" name="event_description" value="<?= esc((string) ($e['event'] ?? ''), 'attr') ?>">
                                    <input type="hidden" name="selection" value="<?= esc((string) ($e['player'] . ' ' . ($e['track_side'] ?? '') . ' ' . number_format((float) ($e['track_line'] ?? 0), 1) . ' ' . $e['market_label']), 'attr') ?>">
                                    <input type="hidden" name="line" value="<?= esc((string) ($e['track_line'] ?? ''), 'attr') ?>">
                                    <input type="hidden" name="odds" value="<?= (int) $e['track_odds'] ?>">
                                    <input type="hidden" name="stake_amount" value="50.00">
                                    <input type="hidden" name="notes" value="<?= esc('+EV Radar: +' . number_format((float) $e['metric'], 1) . '% EV', 'attr') ?>">
                                    <button type="submit" class="btn btn-outline-success btn-sm w-100">Track in My Bets</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <p class="small text-muted">Prices move quickly and may be gone by the time you look. Lines: The Odds API. <?= esc(SportsPropsService::DISCLAIMER) ?></p>
</section>
<script<?= script_nonce_attr() ?>>
document.querySelectorAll('.js-autosubmit').forEach(function (el) { el.addEventListener('change', function () { el.form.submit(); }); });
</script>
