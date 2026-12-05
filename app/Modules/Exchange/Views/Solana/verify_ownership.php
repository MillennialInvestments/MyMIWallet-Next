<?php
// Exchange/Solana/Wallet/Verify-Ownership (SolanaController::verifyWalletOwnership).
$challengeMessage = (string) ($challengeMessage ?? '');
$verifyResult     = is_array($verifyResult ?? null) ? $verifyResult : null;
?>
<div class="nk-block">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card card-bordered">
                <div class="card-inner">
                    <h4 class="card-title">Verify Solana Wallet Ownership</h4>
                    <p class="text-soft">Sign the message below with your wallet to prove you control its address. Signing a message is free, sends no transaction and moves no funds. MyMI never asks for your seed phrase or private key.</p>

                    <?php if ($verifyResult !== null): ?>
                        <div class="alert alert-<?= $verifyResult['ok'] ? 'success' : 'danger' ?>"><?= esc($verifyResult['message']) ?></div>
                    <?php endif; ?>

                    <div class="form-group">
                        <label class="form-label" for="verify_message">Message to sign</label>
                        <textarea class="form-control" id="verify_message" rows="5" readonly><?= esc($challengeMessage) ?></textarea>
                        <small class="form-text text-soft">This message works once and expires in 10 minutes.</small>
                    </div>

                    <button type="button" class="btn btn-primary mb-3" id="signWithWallet">Sign with Phantom or Solflare</button>
                    <div class="text-soft small mb-3" id="signStatus"></div>

                    <form action="<?= site_url('Exchange/Solana/Wallet/Verify-Ownership') ?>" method="post" id="verifyOwnershipForm">
                        <?= csrf_field() ?>
                        <div class="form-group">
                            <label class="form-label" for="address">Wallet address</label>
                            <input class="form-control" type="text" id="address" name="address" maxlength="64" autocomplete="off" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="signature">Signature (base58 or base64)</label>
                            <textarea class="form-control" id="signature" name="signature" rows="3" required></textarea>
                        </div>
                        <button type="submit" class="btn btn-success">Verify</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<script<?= function_exists('script_nonce_attr') ? script_nonce_attr() : '' ?>>
(function () {
    var btn = document.getElementById('signWithWallet');
    var status = document.getElementById('signStatus');
    if (!btn) return;
    btn.addEventListener('click', async function () {
        var provider = (window.phantom && window.phantom.solana) || window.solflare || window.solana;
        if (!provider || !provider.signMessage) {
            status.textContent = 'No Solana wallet extension found. Sign the message in your wallet and paste the address and signature below.';
            return;
        }
        try {
            await provider.connect();
            var message = document.getElementById('verify_message').value;
            var signed = await provider.signMessage(new TextEncoder().encode(message), 'utf8');
            var sig = signed.signature || signed;
            var bin = '';
            new Uint8Array(sig).forEach(function (b) { bin += String.fromCharCode(b); });
            document.getElementById('address').value = provider.publicKey.toString();
            document.getElementById('signature').value = btoa(bin);
            document.getElementById('verifyOwnershipForm').submit();
        } catch (e) {
            status.textContent = 'Signing was cancelled or failed. You can try again.';
        }
    });
})();
</script>
