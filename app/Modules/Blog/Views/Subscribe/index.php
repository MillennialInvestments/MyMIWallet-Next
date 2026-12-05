<?php
/**
 * /Subscribe: newsletter sign-up (2026-12-05). The route rendered the public
 * layout with the literal string "Subscribe/index" as its content.
 * Posts to Subscribe/Submit, which stores the address via SubscribeModel.
 */
$nonce = $nonce ?? ['script' => '', 'style' => ''];
?>
<div class="container py-5" style="max-width: 640px;">
    <h1 class="h3 mb-3">Get MyMI Wallet updates by email</h1>
    <p class="text-muted mb-4">Product news, new features and our daily financial news round-up. Unsubscribe any time from the link in each email.</p>
    <form id="subscribe-form" action="<?= esc(site_url('Subscribe/Submit'), 'attr') ?>" method="post" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3">
            <label class="form-label" for="subscribe-email">Email address</label>
            <input type="email" class="form-control" id="subscribe-email" name="email" required autocomplete="email" maxlength="255">
        </div>
        <input type="hidden" name="referral" value="<?= esc((string) (service('request')->getGet('ref') ?? ''), 'attr') ?>">
        <button type="submit" class="btn btn-primary">Subscribe</button>
        <div id="subscribe-result" class="mt-3" role="status" aria-live="polite"></div>
    </form>
</div>
<script <?= $nonce['script'] ?? '' ?>>
document.getElementById('subscribe-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var form = e.target, out = document.getElementById('subscribe-result');
    if (!form.email.value || !form.email.checkValidity()) { out.textContent = 'Enter a valid email address.'; return; }
    fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json().catch(function () { return { status: r.ok ? 'success' : 'error' }; }); })
        .then(function (d) {
            var ok = d && (d.status === 'success' || d.success === true);
            out.textContent = ok ? 'Thanks, you are subscribed.' : (d && d.message ? d.message : 'Something went wrong. Please try again.');
        })
        .catch(function () { out.textContent = 'Something went wrong. Please try again.'; });
});
</script>
