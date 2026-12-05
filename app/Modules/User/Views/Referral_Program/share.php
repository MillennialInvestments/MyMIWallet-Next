<?php
/**
 * Referrals/share (2026-12-05): the controller rendered this view but it did
 * not exist (404). Data comes from ReferralController::share().
 */
$referralLink = $referralLink ?? null;
$nonce        = $nonce ?? ['script' => '', 'style' => ''];
?>
<div class="nk-block">
    <div class="card card-bordered">
        <div class="card-inner">
            <h4 class="nk-block-title mb-2">Share your referral link</h4>
            <?php if ($referralLink === null): ?>
                <p>You don't have a referral code yet. Apply to the referral program and your personal link will show up here once you're approved.</p>
                <a class="btn btn-primary" href="<?= esc(site_url('Referral-Program/Apply'), 'attr') ?>">Apply to the referral program</a>
            <?php else: ?>
                <p class="text-soft">People who sign up through this link are credited to you.</p>
                <div class="input-group mb-3">
                    <input type="text" class="form-control" id="referral-link" value="<?= esc($referralLink, 'attr') ?>" readonly>
                    <button class="btn btn-outline-primary" type="button" id="copy-referral-link">Copy</button>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-dim btn-outline-secondary" target="_blank" rel="noopener" href="<?= esc($facebookShareLink ?? '#', 'attr') ?>">Facebook</a>
                    <a class="btn btn-dim btn-outline-secondary" target="_blank" rel="noopener" href="<?= esc($twitterShareLink ?? '#', 'attr') ?>">X / Twitter</a>
                    <a class="btn btn-dim btn-outline-secondary" target="_blank" rel="noopener" href="<?= esc($linkedinShareLink ?? '#', 'attr') ?>">LinkedIn</a>
                    <a class="btn btn-dim btn-outline-secondary" href="mailto:?subject=<?= rawurlencode((string) ($emailSubject ?? '')) ?>&amp;body=<?= rawurlencode((string) ($emailBody ?? '')) ?>">Email</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php if ($referralLink !== null): ?>
<script <?= $nonce['script'] ?? '' ?>>
document.getElementById('copy-referral-link').addEventListener('click', function () {
    var input = document.getElementById('referral-link');
    input.select();
    (navigator.clipboard ? navigator.clipboard.writeText(input.value) : Promise.reject()).catch(function () { document.execCommand('copy'); });
    this.textContent = 'Copied';
});
</script>
<?php endif; ?>
