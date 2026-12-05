<?php
/**
 * Support/tickets (2026-12-05): the controller passed the member's tickets to
 * the help-article index view, which ignored them and printed a near-empty page.
 */
$tickets  = is_array($tickets ?? null) ? $tickets : [];
$signedIn = (bool) ($signedIn ?? false);
$badge    = static fn (string $s): string => match (strtolower($s)) {
    'open', 'new'          => 'bg-warning',
    'pending', 'waiting'   => 'bg-info',
    'resolved', 'closed'   => 'bg-success',
    default                => 'bg-secondary',
};
?>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h4 mb-0">My support tickets</h1>
        <a class="btn btn-primary btn-sm" href="<?= esc(site_url('Support'), 'attr') ?>">Get help</a>
    </div>
    <?php if (! $signedIn): ?>
        <p>Sign in to see the support requests you've sent us.</p>
        <a class="btn btn-outline-primary" href="<?= esc(site_url('login'), 'attr') ?>">Sign in</a>
    <?php elseif ($tickets === []): ?>
        <p class="text-muted">You haven't opened any support requests yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr><th>#</th><th>Subject</th><th>Status</th><th>Opened</th></tr></thead>
                <tbody>
                <?php foreach ($tickets as $t): ?>
                    <tr>
                        <td><?= (int) ($t['id'] ?? 0) ?></td>
                        <td><a href="<?= esc(site_url('Support/ticket/' . (int) ($t['id'] ?? 0)), 'attr') ?>"><?= esc((string) ($t['subject'] ?? '(no subject)')) ?></a></td>
                        <td><span class="badge <?= $badge((string) ($t['status'] ?? '')) ?>"><?= esc(ucfirst((string) ($t['status'] ?? 'open'))) ?></span></td>
                        <td><?= esc((string) ($t['created_at'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
