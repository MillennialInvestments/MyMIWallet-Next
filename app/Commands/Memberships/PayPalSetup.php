<?php

declare(strict_types=1);

namespace App\Commands\Memberships;

use App\Commands\SafeBaseCommand;
use App\Services\Payments\PayPalCatalogClient;
use App\Services\Payments\PayPalOrderVerifier;
use App\Services\Payments\PayPalSubscriptionClient;
use CodeIgniter\CLI\CLI;

/**
 * Creates what monthly memberships need at PayPal: one product, one monthly
 * billing plan per membership plan (price from Config\MembershipPlans) and the
 * webhook for subscription payments.
 *
 * Preview by default; nothing is created without --apply. In live mode it
 * also needs --live. Plans whose PAYPAL_PLAN_ID_<PLAN> is already set and
 * correct are kept; an existing webhook for the same URL is reused. It never
 * edits .env: it prints the KEY=value lines to add (only those lines with
 * --env-only, so the output can be saved to a file).
 */
class PayPalSetup extends SafeBaseCommand
{
    protected $group       = 'Memberships';
    protected $name        = 'memberships:paypal-setup';
    protected $description = 'Create the PayPal product, monthly plans and webhook for memberships (preview unless --apply).';
    protected $usage       = 'memberships:paypal-setup [--apply] [--live] [--env-only] [--webhook-url https://...]';
    protected $options     = [
        '--apply'       => 'Create what is missing at PayPal (without it nothing is created)',
        '--live'        => 'Required with --apply when PAYPAL_REST_MODE is live',
        '--env-only'    => 'Print only the KEY=value lines for .env',
        '--webhook-url' => 'Webhook URL (default: this site + /API/PayPal/Webhook)',
    ];

    public function run(array $params)
    {
        $apply = CLI::getOption('apply') !== null;
        $envOnly = CLI::getOption('env-only') !== null;
        $sandbox = PayPalOrderVerifier::sandbox();
        $webhookUrl = (string) (CLI::getOption('webhook-url') ?: site_url('API/PayPal/Webhook'));
        $say = static function (string $text, ?string $color = null) use ($envOnly): void {
            if (! $envOnly) {
                CLI::write($text, $color);
            }
        };

        $say('PayPal membership setup, mode ' . ($sandbox ? 'sandbox' : 'LIVE') . ($apply ? ', APPLY' : ', preview (nothing is created)'));
        if ($apply && ! $sandbox && CLI::getOption('live') === null) {
            CLI::error('STOP: PAYPAL_REST_MODE is live. Add --live to create real PayPal plans; nothing was created.');

            return EXIT_ERROR;
        }

        $catalog = new PayPalCatalogClient();
        $auth = $catalog->auth();
        if (! $auth['ok']) {
            CLI::error('STOP: PayPal refused or is missing the REST keys (' . $auth['reason'] . '); nothing was created.');

            return EXIT_ERROR;
        }

        $env = [];
        $failed = false;
        $productId = '';
        foreach (array_keys(config('MembershipPlans')->plans) as $slug) {
            $plan = config('MembershipPlans')->find($slug);
            if ($plan === null) {
                $say('SKIP  ' . $slug . ': no price in SiteSettings', 'yellow');

                continue;
            }
            $key = 'PAYPAL_PLAN_ID_' . strtoupper($slug);
            $existing = PayPalSubscriptionClient::planId($slug);
            if ($existing !== '' && $catalog->planProblems($existing, $plan) === []) {
                $say('KEEP  ' . $key . '=' . $existing . ' ($' . number_format($plan['price'], 2) . '/month)', 'green');
                $env[$key] = $existing;

                continue;
            }
            if ($existing !== '') {
                $say('FIX   ' . $key . ' is set but wrong: ' . implode('; ', $catalog->planProblems($existing, $plan)), 'yellow');
            }
            if (! $apply) {
                $say('NEW   ' . $plan['label'] . ' monthly plan at $' . number_format($plan['price'], 2) . ' USD would be created');

                continue;
            }
            if ($productId === '') {
                $product = $catalog->createProduct();
                if (! $product['ok']) {
                    CLI::error('STOP: product not created: ' . $product['reason']);

                    return EXIT_ERROR;
                }
                $productId = (string) $product['id'];
                $say('MADE  product ' . $productId, 'green');
            }
            $made = $catalog->createPlan($productId, $plan);
            if (! $made['ok']) {
                CLI::error('FAIL  ' . $plan['label'] . ' plan: ' . $made['reason']);
                $failed = true;

                continue;
            }
            $env[$key] = (string) $made['id'];
            $say('MADE  ' . $key . '=' . $made['id'] . ' ($' . number_format($plan['price'], 2) . '/month)', 'green');
        }

        $hook = $catalog->findWebhook($webhookUrl);
        if (! $hook['ok']) {
            CLI::error('FAIL  could not list webhooks: ' . $hook['reason']);
            $failed = true;
        } elseif (($hook['id'] ?? '') !== '') {
            $env['PAYPAL_WEBHOOK_ID'] = (string) $hook['id'];
            $missing = array_diff(PayPalCatalogClient::WEBHOOK_EVENTS, $hook['events'] ?? []);
            $say('KEEP  webhook ' . $hook['id'] . ' -> ' . $webhookUrl . ($missing === [] ? '' : ' (missing events: ' . implode(', ', $missing) . '; add them in the PayPal dashboard)'), $missing === [] ? 'green' : 'yellow');
        } elseif (! $apply) {
            $say('NEW   webhook -> ' . $webhookUrl . ' would be created');
        } else {
            $made = $catalog->createWebhook($webhookUrl);
            if ($made['ok']) {
                $env['PAYPAL_WEBHOOK_ID'] = (string) $made['id'];
                $say('MADE  webhook ' . $made['id'] . ' -> ' . $webhookUrl, 'green');
            } else {
                CLI::error('FAIL  webhook: ' . $made['reason']);
                $failed = true;
            }
        }

        if ($env !== []) {
            $say('');
            $say('Add these lines to the site .env (replace any old ones):');
            foreach ($env as $k => $v) {
                CLI::write($k . '=' . $v);
            }
        }
        $say($failed ? 'RESULT=STOP' : ($apply ? 'RESULT=PASS' : 'RESULT=PREVIEW'));

        return $failed ? EXIT_ERROR : EXIT_SUCCESS;
    }
}
