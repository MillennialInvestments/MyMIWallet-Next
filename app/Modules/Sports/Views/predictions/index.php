<?php
/**
 * Prediction markets: real prices from Polymarket and Kalshi, paper trading
 * with virtual credits only. No real-money orders, wallets or fees.
 *
 * @var list<array> $markets
 * @var list<array> $userOrders
 * @var bool        $hasAnyPaperOrders
 * @var int         $totalPaperOrders
 * @var list<string> $categories
 * @var string $activeCategory
 * @var string $activeProvider
 * @var string $activeTradeStatus
 * @var string $searchQuery
 * @var float $paperBalance
 * @var string|null $lastSynced
 * @var string $attribution
 */
$markets ??= [];
$userOrders ??= [];
$hasAnyPaperOrders ??= ($userOrders !== []);
$totalPaperOrders ??= count($userOrders);
$categories ??= [];
$activeCategory ??= 'all';
$activeProvider ??= 'all';
$activeTradeStatus ??= 'all';
$searchQuery ??= '';
$paperBalance ??= 1000.00;
$lastSynced ??= null;
$attribution ??= '';
$buildPmUrl = static function (array $overrides = []) use ($activeCategory, $activeProvider, $activeTradeStatus, $searchQuery): string {
    $params = array_merge([
        'category'     => $activeCategory,
        'provider'     => $activeProvider,
        'trade_status' => $activeTradeStatus,
        'q'            => $searchQuery,
    ], $overrides);
    $clean = array_filter($params, static fn ($v) => $v !== '' && $v !== 'all');

    return site_url('My-Predictions') . ($clean !== [] ? '?' . http_build_query($clean) : '');
};
$fmtPct = static fn (float $p): string => number_format($p * 100, $p * 100 < 1 || $p * 100 > 99 ? 1 : 0);
$fmtUsd = static function (float $v): string {
    if ($v >= 1_000_000) {
        return '$' . number_format($v / 1_000_000, 1) . 'M';
    }
    if ($v >= 1_000) {
        return '$' . number_format($v / 1_000, 0) . 'k';
    }

    return '$' . number_format($v, 0);
};
$statusLabel = [
    'confirmed' => ['Open', 'secondary'], 'won' => ['Won', 'success'], 'lost' => ['Lost', 'danger'],
    'void' => ['Refunded', 'warning'], 'pending' => ['Not sent', 'light'],
];
?>
<?= view('App\\Modules\\Sports\\Views\\nfl\\_responsive') ?>
<section class="container-fluid py-4" id="sports-predictions-hub">
    <?= view('App\\Modules\\Sports\\Views\\_header', [
        'activeTab'    => 'predictions',
        'pageTitle'    => 'Prediction Markets',
        'pageSubtitle' => 'Live odds from Polymarket and Kalshi. Practice with paper trades using virtual credits; trades settle automatically when the real market resolves.',
    ]) ?>

    <div class="card mb-3 border-0 shadow-sm">
        <div class="card-body py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
                    Virtual credits: <strong class="font-monospace" id="display-paper-balance"><?= number_format((float) $paperBalance, 2) ?></strong>
                </span>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="btn-reset-credits">Reset to 1,000</button>
            </div>
            <form method="post" action="<?= site_url('My-Predictions/Refresh') ?>" class="d-flex align-items-center gap-2 mb-0">
                <?= csrf_field() ?>
                <span class="small text-muted">Prices as of <?= $lastSynced !== null ? esc($lastSynced) . ' UTC' : 'never' ?></span>
                <button type="submit" class="btn btn-sm btn-outline-primary">Refresh prices</button>
            </form>
        </div>
    </div>

    <form method="get" action="<?= site_url('My-Predictions') ?>" class="d-flex flex-wrap align-items-center gap-2 mb-3" id="predictions-filter">
        <input type="hidden" name="trade_status" value="<?= esc($activeTradeStatus, 'attr') ?>">
        <label class="small fw-semibold text-muted mb-0" for="pm-category">Category</label>
        <select name="category" id="pm-category" class="form-select form-select-sm w-auto js-autosubmit">
            <option value="all">All</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= esc($c) ?>" <?= $activeCategory === $c ? 'selected' : '' ?>><?= esc($c) ?></option>
            <?php endforeach; ?>
        </select>
        <label class="small fw-semibold text-muted mb-0" for="pm-provider">Source</label>
        <select name="provider" id="pm-provider" class="form-select form-select-sm w-auto js-autosubmit">
            <option value="all">Both</option>
            <option value="polymarket" <?= $activeProvider === 'polymarket' ? 'selected' : '' ?>>Polymarket</option>
            <option value="kalshi" <?= $activeProvider === 'kalshi' ? 'selected' : '' ?>>Kalshi</option>
        </select>
        <div class="input-group input-group-sm" style="width: 240px;">
            <input type="search" name="q" value="<?= esc($searchQuery, 'attr') ?>" class="form-control" placeholder="Search contracts..." aria-label="Search prediction markets">
            <button type="submit" class="btn btn-outline-secondary">Search</button>
        </div>
        <?php if ($activeCategory !== 'all' || $activeProvider !== 'all' || $searchQuery !== ''): ?>
            <a href="<?= site_url('My-Predictions') ?>" class="small text-decoration-none">Clear</a>
        <?php endif; ?>
        <span class="small text-muted ms-auto"><?= count($markets) ?> active contract<?= count($markets) === 1 ? '' : 's' ?></span>
    </form>

    <?php if ($hasAnyPaperOrders || $userOrders !== []): ?>
        <?php
        $totalStakedOpenOrShown = 0.0;
        $totalMarkShown = 0.0;
        foreach ($userOrders as $o) {
            $side = (string) $o['outcome'];
            $nowPrice = $side === 'YES' ? (float) ($o['market_yes'] ?? 0) : (float) ($o['market_no'] ?? 0);
            $isOpen = $o['status'] === 'confirmed';
            $totalStakedOpenOrShown += (float) $o['total_amount_usd'];
            $totalMarkShown += $isOpen ? (float) $o['shares_count'] * $nowPrice : (float) $o['settled_payout'];
        }
        $unrealizedNet = round($totalMarkShown - $totalStakedOpenOrShown, 2);
        ?>
        <div class="card shadow-sm border-0 mb-4" id="paper-trades-card">
            <div class="card-header bg-white py-3 border-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <h2 class="h5 mb-0 fw-bold">My paper trades</h2>
                    <?php if ($userOrders !== []): ?>
                        <span class="badge bg-<?= $unrealizedNet >= 0 ? 'success' : 'danger' ?>-subtle text-<?= $unrealizedNet >= 0 ? 'success' : 'danger' ?> border font-monospace">
                            Mark vs staked: <?= $unrealizedNet >= 0 ? '+' : '' ?><?= number_format($unrealizedNet, 2) ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="btn-group btn-group-sm" role="group" aria-label="Filter paper trades by status">
                        <a href="<?= esc($buildPmUrl(['trade_status' => 'all']), 'attr') ?>" class="btn btn-<?= $activeTradeStatus === 'all' ? 'secondary' : 'outline-secondary' ?>">All (<?= (int) $totalPaperOrders ?>)</a>
                        <a href="<?= esc($buildPmUrl(['trade_status' => 'open']), 'attr') ?>" class="btn btn-<?= $activeTradeStatus === 'open' ? 'secondary' : 'outline-secondary' ?>">Open</a>
                        <a href="<?= esc($buildPmUrl(['trade_status' => 'settled']), 'attr') ?>" class="btn btn-<?= $activeTradeStatus === 'settled' ? 'secondary' : 'outline-secondary' ?>">Settled</a>
                    </div>
                    <a href="<?= site_url('My-Predictions/Leaderboard') ?>" class="small">Leaderboard</a>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 sports-stack-lg">
                    <thead class="table-light small text-uppercase text-muted">
                        <tr>
                            <th>Market</th>
                            <th>Side</th>
                            <th class="text-end">Bought at</th>
                            <th class="text-end">Now</th>
                            <th class="text-end">Staked</th>
                            <th class="text-end">Value / paid</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($userOrders === []): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No paper trades in this view. <a href="<?= esc($buildPmUrl(['trade_status' => 'all']), 'attr') ?>">Show all paper trades</a>.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($userOrders as $o): ?>
                                <?php
                                $side = (string) $o['outcome'];
                                $nowPrice = $side === 'YES' ? (float) ($o['market_yes'] ?? 0) : (float) ($o['market_no'] ?? 0);
                                $isOpen = $o['status'] === 'confirmed';
                                $value = $isOpen ? (float) $o['shares_count'] * $nowPrice : (float) $o['settled_payout'];
                                [$label, $color] = $statusLabel[$o['status']] ?? [ucfirst((string) $o['status']), 'secondary'];
                                ?>
                                <tr>
                                    <td class="fw-semibold" data-label="Market"><?= esc($o['market_title'] ?? 'Market') ?></td>
                                    <td data-label="Side"><span class="badge bg-<?= $side === 'YES' ? 'success' : 'danger' ?>"><?= esc($side) ?></span></td>
                                    <td class="text-end font-monospace" data-label="Bought at"><?= $fmtPct((float) $o['share_price']) ?>¢</td>
                                    <td class="text-end font-monospace" data-label="Now"><?= $isOpen ? $fmtPct($nowPrice) . '¢' : '—' ?></td>
                                    <td class="text-end font-monospace" data-label="Staked"><?= number_format((float) $o['total_amount_usd'], 2) ?></td>
                                    <td class="text-end font-monospace fw-bold" data-label="Value / paid"><?= number_format($value, 2) ?></td>
                                    <td class="text-center" data-label="Status"><span class="badge bg-<?= $color ?>-subtle text-dark border"><?= esc($label) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white small text-muted">Open trades are valued at today's price. A winning share pays 1 credit when the market resolves.</div>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <?php if ($markets === []): ?>
            <div class="col-12 text-center py-5 text-muted">
                <?= ($lastSynced === null && $activeCategory === 'all' && $activeProvider === 'all' && $searchQuery === '')
                    ? 'Market prices have not been loaded yet. Use "Refresh prices" to pull them now.'
                    : 'No open markets match this filter.' ?>
            </div>
        <?php else: ?>
            <?php foreach ($markets as $m): ?>
                <?php
                $yes = (float) $m['yes_price'];
                $no = (float) $m['no_price'];
                $isKalshi = $m['provider'] === 'kalshi';
                $closes = ! empty($m['resolution_date']) ? date('M j, Y', strtotime($m['resolution_date'] . ' UTC')) : null;
                ?>
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="card h-100 shadow-sm border-0">
                        <div class="card-header bg-white py-2 border-0 d-flex justify-content-between align-items-center gap-2">
                            <span class="badge bg-light text-secondary border"><?= esc($m['category']) ?></span>
                            <span class="badge <?= $isKalshi ? 'bg-dark' : 'bg-primary' ?>"><?= $isKalshi ? 'Kalshi' : 'Polymarket' ?></span>
                        </div>
                        <div class="card-body pt-0 d-flex flex-column justify-content-between">
                            <h3 class="h6 fw-bold mb-2"><?= esc($m['title']) ?></h3>
                            <div>
                                <div class="d-flex justify-content-between small fw-bold mb-1">
                                    <span class="text-success">YES <?= $fmtPct($yes) ?>%</span>
                                    <span class="text-danger">NO <?= $fmtPct($no) ?>%</span>
                                </div>
                                <div class="progress mb-2" style="height: 8px;" role="img" aria-label="Market says <?= $fmtPct($yes) ?> percent chance of YES">
                                    <div class="progress-bar bg-success" style="width: <?= round($yes * 100, 1) ?>%"></div>
                                    <div class="progress-bar bg-danger" style="width: <?= round($no * 100, 1) ?>%"></div>
                                </div>
                                <div class="d-flex flex-wrap justify-content-between text-muted small mb-3 gap-1">
                                    <span>24h volume <?= $fmtUsd((float) $m['volume_usd_24h']) ?><?= $isKalshi ? ' (est.)' : '' ?></span>
                                    <?php if ($closes): ?><span>Closes <?= esc($closes) ?></span><?php endif; ?>
                                </div>
                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-outline-success btn-sm flex-fill fw-bold js-paper-trade"
                                        data-market="<?= (int) $m['id'] ?>" data-title="<?= esc($m['title'], 'attr') ?>" data-outcome="YES" data-price="<?= esc((string) $yes, 'attr') ?>">
                                        Paper YES <?= $fmtPct($yes) ?>¢
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-sm flex-fill fw-bold js-paper-trade"
                                        data-market="<?= (int) $m['id'] ?>" data-title="<?= esc($m['title'], 'attr') ?>" data-outcome="NO" data-price="<?= esc((string) $no, 'attr') ?>">
                                        Paper NO <?= $fmtPct($no) ?>¢
                                    </button>
                                </div>
                                <?php if (! empty($m['source_url'])): ?>
                                    <a class="small d-inline-block mt-2" href="<?= esc($m['source_url'], 'attr') ?>" target="_blank" rel="noopener noreferrer">View rules at <?= $isKalshi ? 'Kalshi' : 'Polymarket' ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <p class="small text-muted"><?= esc($attribution) ?>. Prices are the markets' own odds and can lag by up to an hour. Paper trading is a simulation: MyMI does not place, route or hold real-money orders.</p>

    <div class="modal fade" id="orderModal" tabindex="-1" aria-labelledby="orderModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="form-prediction-order" novalidate>
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="orderModalLabel">Paper trade</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="modal-market-id">
                        <input type="hidden" id="modal-outcome">
                        <input type="hidden" id="modal-price">
                        <div class="fw-bold mb-1" id="modal-market-title"></div>
                        <div class="small text-muted mb-3">Buying <strong id="breakdown-outcome">YES</strong> at <span id="breakdown-price">50¢</span> per share.</div>
                        <label for="modal-amount" class="form-label fw-semibold">Virtual credits to use</label>
                        <input type="number" inputmode="decimal" step="1" min="1" class="form-control font-monospace" id="modal-amount" value="50" required>
                        <div class="form-text">You have <span id="modal-balance"><?= number_format((float) $paperBalance, 2) ?></span> credits.</div>
                        <div class="bg-light p-3 rounded small mt-3">
                            <div class="d-flex justify-content-between"><span class="text-muted">Shares</span><span class="font-monospace fw-bold" id="breakdown-shares">0</span></div>
                            <div class="d-flex justify-content-between border-top pt-2 mt-2"><span class="fw-bold">Pays if right</span><span class="fw-bold text-success font-monospace" id="breakdown-payout">0</span></div>
                        </div>
                        <div class="alert alert-danger small py-2 mt-3 mb-0 d-none" id="order-error" role="alert"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success fw-bold" id="btn-submit-order">Place paper trade</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</section>

<script<?= script_nonce_attr() ?>>
(function () {
    var csrfName = '<?= csrf_token() ?>';
    var csrfHash = '<?= csrf_hash() ?>';
    var balance = <?= json_encode((float) $paperBalance) ?>;

    document.querySelectorAll('.js-autosubmit').forEach(function (el) {
        el.addEventListener('change', function () { el.form.submit(); });
    });

    function post(url, data) {
        var body = new URLSearchParams(data || {});
        body.append(csrfName, csrfHash);
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfHash },
            body: body
        }).then(function (r) {
            return r.json().catch(function () { return { success: false, message: 'Unexpected response (' + r.status + ').' }; });
        });
    }

    function money(v) { return (Math.round(v * 100) / 100).toFixed(2); }

    function update() {
        var amount = parseFloat(document.getElementById('modal-amount').value) || 0;
        var price = parseFloat(document.getElementById('modal-price').value) || 0.5;
        var shares = amount / price;
        document.getElementById('breakdown-shares').textContent = shares.toFixed(2);
        document.getElementById('breakdown-payout').textContent = money(shares) + ' credits';
    }

    var modalEl = document.getElementById('orderModal');
    document.querySelectorAll('.js-paper-trade').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var price = parseFloat(btn.dataset.price);
            document.getElementById('modal-market-id').value = btn.dataset.market;
            document.getElementById('modal-outcome').value = btn.dataset.outcome;
            document.getElementById('modal-price').value = price;
            document.getElementById('modal-market-title').textContent = btn.dataset.title;
            document.getElementById('breakdown-outcome').textContent = btn.dataset.outcome;
            document.getElementById('breakdown-price').textContent = (price * 100).toFixed(price < 0.01 || price > 0.99 ? 1 : 0) + '¢';
            document.getElementById('order-error').classList.add('d-none');
            update();
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });
    });
    document.getElementById('modal-amount').addEventListener('input', update);

    document.getElementById('form-prediction-order').addEventListener('submit', function (e) {
        e.preventDefault();
        var amount = parseFloat(document.getElementById('modal-amount').value);
        var err = document.getElementById('order-error');
        if (!(amount >= 1)) { err.textContent = 'Enter at least 1 credit.'; err.classList.remove('d-none'); return; }
        if (amount > balance) { err.textContent = 'You only have ' + money(balance) + ' credits.'; err.classList.remove('d-none'); return; }
        var btn = document.getElementById('btn-submit-order');
        btn.disabled = true;
        post('<?= site_url('My-Predictions/Paper-Trade') ?>', {
            market_id: document.getElementById('modal-market-id').value,
            outcome: document.getElementById('modal-outcome').value,
            amount_credits: amount
        }).then(function (data) {
            if (data.success) { window.location.reload(); return; }
            btn.disabled = false;
            err.textContent = data.message || 'The trade did not go through.';
            err.classList.remove('d-none');
        }).catch(function () {
            btn.disabled = false;
            err.textContent = 'Network error. Try again.';
            err.classList.remove('d-none');
        });
    });

    document.getElementById('btn-reset-credits').addEventListener('click', function () {
        if (!window.confirm('Reset your virtual credits to 1,000? Open paper trades stay open.')) { return; }
        post('<?= site_url('My-Predictions/Reset-Balance') ?>').then(function (data) {
            if (data.success) { window.location.reload(); }
        });
    });
})();
</script>
