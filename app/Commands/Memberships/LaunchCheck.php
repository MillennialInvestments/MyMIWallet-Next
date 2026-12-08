<?php

declare(strict_types=1);

namespace App\Commands\Memberships;

use App\Commands\SafeBaseCommand;
use App\Services\Payments\PayPalCatalogClient;
use App\Services\Payments\PayPalOrderVerifier;
use App\Services\Payments\PayPalSubscriptionClient;
use CodeIgniter\CLI\CLI;

/**
 * Read-only go/no-go check for selling memberships on this site.
 *
 * Looks at the PayPal keys and mode, the merchant id every payment must reach,
 * the plan prices, the tables, the switches, the PayPal billing plans and
 * webhook (when monthly billing is on) and the last 30 days of payment claims.
 * Changes nothing here or at PayPal. Prints one PASS/WARN/STOP line per check
 * and ends with RESULT=PASS or RESULT=STOP (exit 1).
 */
class LaunchCheck extends SafeBaseCommand
{
    protected $group       = 'Memberships';
    protected $name        = 'memberships:launch-check';
    protected $description = 'Read-only go/no-go check for paid memberships (PayPal keys, plans, webhook, tables, switches, claims).';
    protected $usage       = 'memberships:launch-check [--expect-open] [--expect-monthly] [--webhook-url https://...]';
    protected $options     = [
        '--expect-open'    => 'STOP if FEATURE_MEMBERSHIP_PURCHASES is off (use after switching it on)',
        '--expect-monthly' => 'STOP if monthly billing is not fully set up',
        '--webhook-url'    => 'Webhook URL PayPal should call (default: this site + /API/PayPal/Webhook)',
    ];

    protected $stops = 0;
    protected $warns = 0;

    public function run(array $params)
    {
        $this->stops = $this->warns = 0;
        $expectOpen = CLI::getOption('expect-open') !== null;
        $expectMonthly = CLI::getOption('expect-monthly') !== null;
        $webhookUrl = (string) (CLI::getOption('webhook-url') ?: site_url('API/PayPal/Webhook'));
        $sandbox = PayPalOrderVerifier::sandbox();

        CLI::write('MyMI memberships launch check (read-only) ' . gmdate('Y-m-d H:i') . ' UTC, ENVIRONMENT=' . ENVIRONMENT);
        CLI::write('MODE=' . ($sandbox ? 'sandbox' : 'live'));

        // Keys and payee.
        $hasKeys = (string) env('PAYPAL_REST_CLIENT_ID', '') !== '' && (string) env('PAYPAL_REST_SECRET', '') !== '';
        $this->line($hasKeys ? 'PASS' : 'STOP', 'PayPal REST client id and secret ' . ($hasKeys ? 'are set' : 'are missing (PAYPAL_REST_CLIENT_ID, PAYPAL_REST_SECRET)'));
        $merchant = PayPalOrderVerifier::merchantId();
        if ($merchant !== '') {
            $this->line('PASS', 'PAYPAL_MERCHANT_ID is set (' . substr($merchant, 0, 3) . '...' . substr($merchant, -2) . '); payments to any other account are refused');
        } else {
            $this->line($sandbox ? 'WARN' : 'STOP', 'PAYPAL_MERCHANT_ID is not set' . ($sandbox ? ' (set the sandbox business account id so the payee check is tested too)' : '; live checkout stays closed until it is'));
        }

        $catalog = new PayPalCatalogClient();
        $auth = $hasKeys ? $catalog->auth() : ['ok' => false, 'reason' => 'not_configured'];
        $this->line($auth['ok'] ? 'PASS' : 'STOP', 'PayPal accepts the keys (' . ($sandbox ? 'sandbox' : 'live') . '): ' . $auth['reason']);

        // Prices come from the site, never the browser.
        $plans = [];
        foreach (array_keys(config('MembershipPlans')->plans) as $slug) {
            $plan = config('MembershipPlans')->find($slug);
            if ($plan === null) {
                $this->line('STOP', 'Plan ' . $slug . ' has no price above $0 in SiteSettings');

                continue;
            }
            $plans[$slug] = $plan;
        }
        if ($plans !== []) {
            $this->line('PASS', 'Prices: ' . implode(', ', array_map(static fn (array $p) => $p['label'] . ' $' . number_format($p['price'], 2) . '/' . $p['days'] . 'd', $plans)));
        }

        // Tables.
        $db = db_connect();
        try {
            $db->initialize();
        } catch (\Throwable $e) {
            $this->line('STOP', 'Database unreachable from this checkout (' . get_class($e) . '); run this from the site folder as the web user');
            CLI::write(sprintf('SUMMARY stops=%d warns=%d', $this->stops, $this->warns));
            CLI::write('RESULT=STOP');

            return EXIT_ERROR;
        }
        foreach (['bf_payment_claims', 'bf_users_subscriptions', 'bf_membership_subscriptions'] as $table) {
            $ok = $db->tableExists($table);
            $this->line($ok ? 'PASS' : 'STOP', 'Table ' . $table . ($ok ? ' exists' : ' is missing (run the named migrations from the launch packet)'));
        }
        if ($db->tableExists('bf_users_subscriptions')) {
            $missing = array_diff(['user_id', 'membership_tier', 'membership_status', 'expires_at'], $db->getFieldNames('bf_users_subscriptions'));
            $this->line($missing === [] ? 'PASS' : 'STOP', 'bf_users_subscriptions access columns ' . ($missing === [] ? 'present' : 'missing: ' . implode(', ', $missing)));
        }

        // Switches.
        helper('feature');
        $open = function_exists('feature_enabled') && feature_enabled('FEATURE_MEMBERSHIP_PURCHASES');
        $monthly = function_exists('feature_enabled') && feature_enabled('FEATURE_MEMBERSHIP_SUBSCRIPTIONS');
        $this->line($open ? 'PASS' : ($expectOpen ? 'STOP' : 'WARN'), 'FEATURE_MEMBERSHIP_PURCHASES is ' . ($open ? 'on' : 'off (checkout shows "Online purchases are not open yet")'));
        $this->line('INFO', 'FEATURE_MEMBERSHIP_SUBSCRIPTIONS is ' . ($monthly ? 'on' : 'off (members buy 30-day passes; no auto-renew)'));

        // Monthly billing pieces, checked whenever any of them is set up.
        $planIds = [];
        foreach ($plans as $slug => $plan) {
            $planIds[$slug] = PayPalSubscriptionClient::planId($slug);
        }
        $anyMonthly = $monthly || $expectMonthly || array_filter($planIds) !== [] || (string) env('PAYPAL_WEBHOOK_ID', '') !== '';
        if ($anyMonthly) {
            $level = ($monthly || $expectMonthly) ? 'STOP' : 'WARN';
            foreach ($plans as $slug => $plan) {
                if ($planIds[$slug] === '') {
                    $this->line($level, 'PAYPAL_PLAN_ID_' . strtoupper($slug) . ' is not set (run memberships:paypal-setup)');

                    continue;
                }
                if (! $auth['ok']) {
                    continue;
                }
                $problems = $catalog->planProblems($planIds[$slug], $plan);
                $this->line($problems === [] ? 'PASS' : $level, $problems === [] ? $plan['label'] . ' monthly plan ' . $planIds[$slug] . ' is ACTIVE at $' . number_format($plan['price'], 2) . ' USD' : implode('; ', $problems));
            }
            $hookId = (string) env('PAYPAL_WEBHOOK_ID', '');
            if ($hookId === '') {
                $this->line($level, 'PAYPAL_WEBHOOK_ID is not set; monthly billing stays hidden and renewals are never recorded');
            } elseif ($auth['ok']) {
                $hook = $catalog->findWebhook($webhookUrl);
                if (! $hook['ok']) {
                    $this->line($level, 'Could not list PayPal webhooks: ' . $hook['reason']);
                } elseif (($hook['id'] ?? '') === '') {
                    $this->line($level, 'No PayPal webhook points at ' . $webhookUrl);
                } elseif ($hook['id'] !== $hookId) {
                    $this->line($level, 'PAYPAL_WEBHOOK_ID does not match the webhook PayPal has for ' . $webhookUrl . ' (' . $hook['id'] . ')');
                } else {
                    $missingEvents = array_diff(PayPalCatalogClient::WEBHOOK_EVENTS, $hook['events'] ?? []);
                    $this->line($missingEvents === [] ? 'PASS' : $level, 'Webhook ' . $hookId . ' -> ' . $webhookUrl . ($missingEvents === [] ? ' sends every event we handle' : ' is missing events: ' . implode(', ', $missingEvents)));
                }
            }
        }

        // What actually happened with money in the last 30 days.
        if ($db->tableExists('bf_payment_claims')) {
            $since = date('Y-m-d H:i:s', time() - 30 * 86400);
            $rows = $db->table('bf_payment_claims')->select('provider, status, COUNT(*) AS n, SUM(verified_amount) AS usd')
                ->where('kind', 'membership')->where('created_at >=', $since)->groupBy(['provider', 'status'])->get()->getResultArray();
            if ($rows === []) {
                $this->line('INFO', 'No membership payments in the last 30 days');
            }
            foreach ($rows as $row) {
                $status = (string) $row['status'];
                $level = (str_starts_with($status, 'review_') || str_starts_with($status, 'unverified_') || $status === 'verified') ? 'WARN' : 'INFO';
                if ($row['provider'] === 'paypal_sandbox_sim' && ! $sandbox) {
                    $level = 'WARN';
                }
                $this->line($level, sprintf('Claims (30 d) %s/%s: %d, $%.2f%s', $row['provider'], $status, (int) $row['n'], (float) $row['usd'], $level === 'WARN' ? ' (needs a person to look)' : ''));
            }
        }

        CLI::write(sprintf('SUMMARY stops=%d warns=%d', $this->stops, $this->warns));
        CLI::write('RESULT=' . ($this->stops === 0 ? 'PASS' : 'STOP'));

        return $this->stops === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }

    protected function line(string $level, string $text): void
    {
        if ($level === 'STOP') {
            $this->stops++;
        } elseif ($level === 'WARN') {
            $this->warns++;
        }
        $color = ['PASS' => 'green', 'WARN' => 'yellow', 'STOP' => 'red'][$level] ?? null;
        CLI::write(str_pad($level, 5) . ' ' . $text, $color);
    }
}
