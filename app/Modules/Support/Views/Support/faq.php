<?php
/**
 * Public FAQ (/Support/FAQ). Answers describe only what the app does today;
 * every link below is a live route. Keep it that way when editing.
 *
 * @var array $nonce
 */
$styleNonce = $nonce['style'] ?? '';
$faqGroups = [
    'Getting started' => [
        ['What is MyMI Wallet?', 'MyMI Wallet brings your money in one place: a personal budget with income, expenses and debt repayment schedules, wallets for your accounts, a trade tracker that works out profit and loss for each trade, price alerts, and market news and research.'],
        ['Do I have to use crypto?', 'No. Budgeting, wallets, the trade tracker, alerts and news all work without any crypto. The crypto features are there if and when you want them.'],
        ['Is MyMI Wallet investment advice?', 'No. MyMI Wallet is a tool for tracking and analysing your own money and trades. Nothing in the app is personalised investment, tax or legal advice.'],
    ],
    'Your account' => [
        ['I forgot my password. What do I do?', 'Use <a href="' . esc(site_url('forgot-password'), 'attr') . '">Forgot password</a>. We email you a link to choose a new one. If the email does not arrive, the <a href="' . esc(site_url('Support/Account'), 'attr') . '">Account Help Center</a> can resend it or resend your activation email.'],
        ['How do I turn on two-step sign-in?', 'Once you are signed in, open <a href="' . esc(site_url('Account/Two-Factor'), 'attr') . '">Two-Factor</a> and scan the code with an authenticator app. Save the backup codes it shows you somewhere safe.'],
        ['Can I download or delete my data?', 'Yes. Signed in, open <a href="' . esc(site_url('Account/Privacy/Requests'), 'attr') . '">Privacy requests</a>. You can ask for a copy of your data and download it there, or ask for your account to be erased. Erasure requests are reviewed by our team before they are carried out.'],
    ],
    'Memberships and billing' => [
        ['Where can I see membership plans and prices?', 'All plans, what each includes and its price are on the <a href="' . esc(site_url('Memberships'), 'attr') . '">Memberships</a> page.'],
        ['My membership renews automatically. How do I turn that off?', 'On your membership checkout page, turn off auto-renew. You keep your membership until the end of the time you have already paid for. You can also cancel it in your PayPal account under automatic payments.'],
    ],
    'Getting help' => [
        ['How do I contact support?', 'Visit the <a href="' . esc(site_url('Support'), 'attr') . '">Support center</a>. Signed-in members can follow their requests under <a href="' . esc(site_url('Support/tickets'), 'attr') . '">My tickets</a> and reply there.'],
    ],
];
?>
<style <?= $styleNonce ?>>
    .faq-group + .faq-group { margin-top: 2rem; }
    .faq-item { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: var(--bs-body-bg); }
    .faq-item + .faq-item { margin-top: .5rem; }
    .faq-item summary { cursor: pointer; padding: 1rem 1.25rem; font-weight: 600; list-style-position: inside; }
    .faq-item .faq-answer { padding: 0 1.25rem 1rem; color: var(--bs-secondary-color); }
</style>

<div class="nk-block-head nk-block-head-lg wide-md">
    <div class="nk-block-head-content">
        <div class="nk-block-head-sub"><span>Support</span></div>
        <h2 class="nk-block-title fw-normal">Frequently asked questions</h2>
        <div class="nk-block-des"><p class="lead">Quick answers about your account, memberships and how MyMI Wallet works.</p></div>
    </div>
</div>

<div class="nk-block">
    <?php foreach ($faqGroups as $group => $items): ?>
        <section class="faq-group">
            <h4 class="mb-3"><?= esc($group) ?></h4>
            <?php foreach ($items as [$question, $answer]): ?>
                <details class="faq-item">
                    <summary><?= esc($question) ?></summary>
                    <div class="faq-answer"><?= $answer /* static copy above; only site_url() values are interpolated, escaped */ ?></div>
                </details>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
</div>
