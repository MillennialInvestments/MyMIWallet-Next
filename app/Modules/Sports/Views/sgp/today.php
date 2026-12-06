<?php
/**
 * Today's SGPs: the best two-leg same-game parlays and single bets on the next
 * slate of games, across leagues. Analytics only.
 *
 * @var string $league ALL or a TodaysSgpService::LEAGUES key
 * @var array  $board  TodaysSgpService::build() result
 * @var array<string,int> $counts games on the slate per league (unfiltered)
 */
use App\Modules\Sports\Libraries\LineShoppingService;
use App\Modules\Sports\Libraries\SportsPropsService;
use App\Modules\Sports\Libraries\TodaysSgpService;

$league ??= 'ALL';
$counts ??= [];
$parlays = $board['parlays'] ?? [];
$singles = $board['singles'] ?? [];
$pct = static fn (float $p): string => number_format($p * 100, 0) . '%';
$ev = static fn (float $e): string => ($e >= 0 ? '+' : '−') . '$' . number_format(abs($e), 2);
$leagueLabel = $league === 'ALL' ? 'All games' : TodaysSgpService::LEAGUES[$league]['label'];
$trackForm = static function (array $bet): string {
    $fields = '';
    foreach ($bet as $k => $v) {
        $fields .= '<input type="hidden" name="' . esc($k, 'attr') . '" value="' . esc((string) $v, 'attr') . '">';
    }

    return '<form method="post" action="' . site_url('My-Bets/Create') . '" class="mb-0">' . csrf_field() . $fields
        . '<button type="submit" class="btn btn-sm btn-outline-success w-100">Track in My Bets</button></form>';
};
?>
<?= view('App\\Modules\\Sports\\Views\\nfl\\_responsive') ?>
<style <?= csp_style_nonce() ?>>
.sgp-chip { border-radius: 999px; }
.sgp-chip.disabled { opacity: .55; }
.sgp-rank { width: 2rem; height: 2rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; }
.sgp-leg + .sgp-leg { border-top: 1px dashed var(--bs-border-color, #dee2e6); }
.sgp-stat { font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; color: var(--bs-secondary-color, #6c757d); }
.sgp-stat-val { font-weight: 700; font-size: 1.05rem; }
</style>
<section class="container-fluid py-4" id="sports-todays-sgps">
    <?= view('App\\Modules\\Sports\\Views\\_header', [
        'activeTab'    => 'todays_sgps',
        'pageTitle'    => "Today's SGPs",
        'pageSubtitle' => 'The best same-game parlays and single bets on the next slate, ranked by expected value. Built from real sportsbook lines and our models.',
    ]) ?>

    <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="League" id="sgp-league-chips">
        <a class="btn btn-sm sgp-chip <?= $league === 'ALL' ? 'btn-dark' : 'btn-outline-dark' ?>" href="<?= site_url('My-Bets/Todays-SGPs') ?>">All games <span class="badge bg-light text-dark ms-1"><?= array_sum($counts) ?></span></a>
        <?php foreach (TodaysSgpService::LEAGUES as $code => $info): $n = $counts[$code] ?? 0; ?>
            <?php if ($info['lines'] === null): ?>
                <span class="btn btn-sm sgp-chip btn-outline-secondary disabled" title="No sportsbook lines for this league on the free odds plan yet"><?= esc($info['label']) ?></span>
            <?php else: ?>
                <a class="btn btn-sm sgp-chip <?= $league === $code ? 'btn-dark' : 'btn-outline-dark' ?>" href="<?= site_url('My-Bets/Todays-SGPs?league=' . $code) ?>" title="<?= esc($info['lines'], 'attr') ?>"><?= esc($info['label']) ?> <span class="badge bg-light text-dark ms-1"><?= $n ?></span></a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <?= view('App\\Modules\\Sports\\Views\\_credits', ['credits' => $credits ?? null]) ?>

    <?php if ($board['slate_day'] === null): ?>
        <div class="alert alert-info">
            No upcoming <?= $league === 'ALL' ? '' : esc($leagueLabel) . ' ' ?>games have lines yet. Game lines are pulled every morning at 9 AM Central and NFL player props every Saturday.
        </div>
    <?php else: ?>
        <div class="d-flex flex-wrap align-items-baseline gap-2 mb-3">
            <h2 class="h5 fw-bold mb-0"><?= esc($board['slate_label']) ?>'s slate</h2>
            <span class="text-muted small"><?= esc($leagueLabel) ?> · <?= count($board['games']) ?> game<?= count($board['games']) === 1 ? '' : 's' ?> with lines<?= $board['is_today'] ? '' : ' (no games left today, so this is the next game day)' ?></span>
        </div>

        <h3 class="h6 fw-bold text-uppercase text-muted mb-2">Top same-game parlays</h3>
        <?php if ($parlays === []): ?>
            <div class="alert alert-light border">No two picks in the same game both beat their prices right now. Check the single bets below, or come back after the next line pull.</div>
        <?php else: ?>
            <div class="row g-3 mb-4">
            <?php foreach ($parlays as $i => $p): ?>
                <div class="col-12 col-md-6 col-xxl-4">
                    <div class="card h-100 shadow-sm border-0">
                        <div class="card-header bg-white d-flex align-items-center gap-2">
                            <span class="sgp-rank bg-success-subtle text-success"><?= $i + 1 ?></span>
                            <div class="flex-grow-1 min-w-0">
                                <div class="fw-semibold text-truncate"><?= esc($p['event']) ?></div>
                                <div class="small text-muted"><span class="badge bg-light text-dark border me-1"><?= esc(TodaysSgpService::LEAGUES[$p['sport']]['label'] ?? $p['sport']) ?></span><?= esc(SportsPropsService::kickoff($p['commence_time'])) ?></div>
                            </div>
                        </div>
                        <div class="card-body py-2">
                            <?php foreach ($p['legs'] as $leg): ?>
                                <div class="sgp-leg py-2 d-flex justify-content-between gap-2">
                                    <div class="min-w-0">
                                        <div class="fw-semibold"><?= $leg['url'] ? '<a href="' . esc($leg['url'], 'attr') . '">' . esc($leg['selection']) . '</a>' : esc($leg['selection']) ?></div>
                                        <div class="small text-muted"><?= esc($leg['bet_type']) ?> · <?= esc($leg['why']) ?></div>
                                    </div>
                                    <div class="text-end text-nowrap">
                                        <div class="fw-semibold font-monospace"><?= esc(LineShoppingService::fmtOdds($leg['odds'])) ?></div>
                                        <div class="small text-muted"><?= esc($leg['book']) ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="card-footer bg-white">
                            <div class="row text-center g-0 mb-2">
                                <div class="col"><div class="sgp-stat">Parlay odds</div><div class="sgp-stat-val font-monospace"><?= esc(LineShoppingService::fmtOdds($p['odds'])) ?></div></div>
                                <div class="col"><div class="sgp-stat">Both hit</div><div class="sgp-stat-val"><?= $pct($p['hit_prob']) ?></div></div>
                                <div class="col"><div class="sgp-stat">EV per $1</div><div class="sgp-stat-val text-success"><?= $ev($p['ev_per_dollar']) ?></div></div>
                            </div>
                            <?= $trackForm([
                                'sport' => $p['sport'], 'sportsbook' => $p['legs'][0]['book'], 'bet_type' => 'SGP', 'event_description' => $p['event'],
                                'selection' => $p['legs'][0]['selection'] . ' + ' . $p['legs'][1]['selection'], 'odds' => $p['odds'], 'stake_amount' => '10.00',
                                'notes' => "Today's SGPs: " . $pct($p['hit_prob']) . ' model chance, EV ' . $ev($p['ev_per_dollar']) . ' per $1. Check the book\'s own SGP price.',
                            ]) ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <h3 class="h6 fw-bold text-uppercase text-muted mb-2">Top single bets</h3>
        <?php if ($singles === []): ?>
            <div class="alert alert-light border">No single bet on this slate beats its price by enough right now.</div>
        <?php else: ?>
            <div class="card border-0 shadow-sm mb-4">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 sports-stack">
                        <thead class="table-light small text-uppercase text-muted">
                            <tr><th>#</th><th>Bet</th><th>Game</th><th class="text-end">Odds</th><th class="text-end">Model chance</th><th class="text-end">EV per $1</th><th></th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($singles as $i => $s): ?>
                            <tr>
                                <td data-label="#" class="text-muted"><?= $i + 1 ?></td>
                                <td class="sports-stack-title">
                                    <?= $s['url'] ? '<a href="' . esc($s['url'], 'attr') . '">' . esc($s['selection']) . '</a>' : esc($s['selection']) ?>
                                    <div class="small text-muted fw-normal"><?= esc($s['bet_type']) ?> · <?= esc($s['why']) ?></div>
                                </td>
                                <td data-label="Game" class="small"><span class="badge bg-light text-dark border me-1"><?= esc(TodaysSgpService::LEAGUES[$s['sport']]['label'] ?? $s['sport']) ?></span><?= esc($s['event']) ?><div class="text-muted"><?= esc(SportsPropsService::kickoff($s['commence_time'])) ?></div></td>
                                <td data-label="Odds" class="text-end font-monospace text-nowrap"><?= esc(LineShoppingService::fmtOdds($s['odds'])) ?> <span class="small text-muted"><?= esc($s['book']) ?></span></td>
                                <td data-label="Model chance" class="text-end"><?= $pct($s['model_prob']) ?> <span class="small text-muted">vs <?= $pct($s['market_prob']) ?></span></td>
                                <td data-label="EV per $1" class="text-end text-success fw-semibold"><?= $ev($s['ev_per_dollar']) ?></td>
                                <td class="sports-stack-action text-end"><?= $trackForm([
                                    'sport' => $s['sport'], 'sportsbook' => $s['book'], 'bet_type' => $s['bet_type'] === 'Prop' ? 'Prop' : ($s['bet_type'] === 'Total' ? 'Total' : ($s['bet_type'] === 'Spread' ? 'Spread' : 'Moneyline')),
                                    'event_description' => $s['event'], 'selection' => $s['selection'], 'line' => $s['line'] ?? '', 'odds' => $s['odds'], 'stake_amount' => '10.00',
                                    'notes' => "Today's SGPs single: " . $pct($s['model_prob']) . ' model chance vs ' . $pct($s['market_prob']) . ' priced in.',
                                ]) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <details class="card border-0 bg-light p-3 mb-3 small">
        <summary class="fw-semibold">How these are picked</summary>
        <ul class="mt-2 mb-0">
            <li><strong>Player props (NFL):</strong> the Goldilocks model from each player's game logs against the opponent's defense, compared with DraftKings and FanDuel prices. Lines are pulled every Saturday.</li>
            <li><strong>Moneyline, spread and total (NFL, NBA, NHL, college basketball):</strong> a simple model from each team's points scored and allowed per game this season, plus home edge, blended half and half with the books' fair price so it can't claim big edges on its own. Lines are pulled every morning at 9 AM Central.</li>
            <li>A bet is listed only when the model's chance beats the price by at least 3 points and its expected value is positive.</li>
            <li><strong>Parlays</strong> pair two picks from the same game and treat them as independent. We skip pairs that clearly move together, like a moneyline with a spread. Parlay odds assume the book pays the two prices multiplied; books usually pay less on same-game parlays, so check the book's own SGP price before tracking it.</li>
            <li><strong>Credits:</strong> lines come from The Odds API's free plan, 500 credits a month. Pulls only run for leagues with games in the next 36 hours, keep a reserve back, and are paced across the month so lines don't run out early. Viewing this page never uses credits.</li>
            <li>MLB, soccer and college football have no sportsbook lines on the free odds plan, so they're not ranked here yet.</li>
        </ul>
    </details>

    <p class="small text-muted">Lines: The Odds API. Team stats: ESPN, NHL, CollegeBasketballData. <?= esc(SportsPropsService::DISCLAIMER) ?> MyMI does not take bets.</p>
</section>
