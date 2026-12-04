<?php
/** @var array<string, mixed> $statement */
$s     = $statement ?? [];
$money = static fn ($v): string => ((float) $v < 0 ? '-$' : '$') . number_format(abs((float) $v), 2);
$prev  = date('Y-m', strtotime(($s['month'] ?? date('Y-m')) . '-01 -1 month'));
$next  = date('Y-m', strtotime(($s['month'] ?? date('Y-m')) . '-01 +1 month'));
$base  = site_url('Wallets/Statement/' . (int) ($s['wallet_id'] ?? 0));
?>
<div class="nk-content-body">
    <div class="nk-block-head nk-block-head-sm">
        <div class="nk-block-between">
            <div class="nk-block-head-content">
                <h3 class="nk-block-title page-title">Wallet statement</h3>
                <div class="nk-block-des text-soft">
                    <p><?= esc(date('F Y', strtotime(($s['month'] ?? date('Y-m')) . '-01'))) ?> &middot; <?= esc($s['period_start'] ?? '') ?> to <?= esc($s['period_end'] ?? '') ?></p>
                </div>
            </div>
            <div class="nk-block-head-content">
                <a class="btn btn-sm btn-outline-light" href="<?= esc($base . '?month=' . $prev, 'attr') ?>">Previous month</a>
                <?php if ($next <= date('Y-m')): ?>
                    <a class="btn btn-sm btn-outline-light" href="<?= esc($base . '?month=' . $next, 'attr') ?>">Next month</a>
                <?php endif; ?>
                <button type="button" class="btn btn-sm btn-primary" onclick="window.print()">Print</button>
            </div>
        </div>
    </div>

    <div class="nk-block">
        <div class="row g-3">
            <?php foreach (['Opening balance' => 'opening_balance', 'Money in' => 'money_in', 'Money out' => 'money_out', 'Closing balance' => 'closing_balance'] as $label => $key): ?>
                <div class="col-6 col-md-3">
                    <div class="card card-bordered"><div class="card-inner">
                        <div class="text-soft small"><?= esc($label) ?></div>
                        <div class="h5 mb-0"><?= esc($money($s[$key] ?? 0)) ?></div>
                    </div></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="nk-block">
        <div class="card card-bordered"><div class="card-inner">
            <?php if (empty($s['lines'])): ?>
                <p class="text-soft mb-0">No wallet activity this month.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead><tr><th>Date</th><th>Type</th><th>Status</th><th>Reference</th><th class="text-end">Amount</th><th class="text-end">Balance</th></tr></thead>
                        <tbody>
                        <?php foreach ($s['lines'] as $line): ?>
                            <tr>
                                <td><?= esc($line['date']) ?></td>
                                <td><?= esc($line['type']) ?></td>
                                <td><?= esc($line['status']) ?></td>
                                <td><code><?= esc($line['reference']) ?></code></td>
                                <td class="text-end"><?= esc($money($line['amount'])) ?></td>
                                <td class="text-end"><?= esc($money($line['balance'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (! empty($s['truncated'])): ?>
                    <p class="text-soft small mb-0">This month has more activity than one page shows. Contact support for a full export.</p>
                <?php endif; ?>
            <?php endif; ?>
        </div></div>
    </div>
</div>
