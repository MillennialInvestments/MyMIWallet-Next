<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Link Account | MyMI Wallet</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
               font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f5f6fa; color: #1c2b46; }
        .card { background: #fff; border-radius: 8px; box-shadow: 0 2px 12px rgba(0,0,0,.08); padding: 32px; max-width: 420px; width: calc(100% - 32px); text-align: center; }
        h1 { font-size: 1.25rem; margin: 0 0 8px; }
        p { margin: 0 0 20px; color: #526484; font-size: 0.95rem; }
        button { background: #6576ff; color: #fff; border: 0; border-radius: 4px; padding: 10px 24px; font-size: 1rem; cursor: pointer; font-weight: 500; }
        button:hover { background: #4f5fe0; }
        a { display: inline-block; margin-top: 16px; color: #6576ff; text-decoration: none; font-size: 0.9rem; }
    </style>
</head>
<body>
<div class="card">
    <h1>Link this account to a wallet?</h1>
    <p>
        <strong><?= esc((string) ($account['name'] ?? 'Account')) ?></strong>
        <?php if (! empty($account['source_type'])): ?>(<?= esc((string) $account['source_type']) ?>)<?php endif; ?>
        will be paid from
        <strong><?= esc((string) ($wallet['nickname'] ?? 'your wallet')) ?></strong>.
    </p>
    <form action="<?= site_url('Wallets/Attach-Account/' . rawurlencode((string) ($accountType ?: 'Account')) . '/' . (int) $account['id'] . '/' . (int) $wallet['id']) ?>" method="post">
        <?= csrf_field() ?>
        <button type="submit" autofocus>Yes, link it</button>
    </form>
    <div>
        <a href="<?= site_url('/Wallets') ?>">Cancel and return to Wallets</a>
    </div>
</div>
</body>
</html>
