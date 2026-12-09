<?php

declare(strict_types=1);

namespace App\Commands\Memberships;

use App\Commands\SafeBaseCommand;
use App\Services\Payments\MembershipSalesSwitch;
use App\Services\Payments\PayPalOrderVerifier;
use CodeIgniter\CLI\CLI;

/**
 * Open or close paid membership sales without editing .env.
 *
 *   sudo -u www-data php spark memberships:sales            # status (read-only)
 *   sudo -u www-data php spark memberships:sales off        # close sales now (no approval needed)
 *   sudo -u www-data php spark memberships:sales on         # 30-day passes; runs the launch check, then asks for APPROVE_MEMBERSHIP_SALES
 *   sudo -u www-data php spark memberships:sales on --monthly   # also monthly auto-renew
 *   sudo -u www-data php spark memberships:sales reset      # remove the switch; .env decides again
 *
 * The switch is writable/ops/membership-sales.json (see MembershipSalesSwitch) and takes effect
 * on the next page load. Closing sales keeps members' paid time; PayPal keeps billing live
 * subscriptions and their webhook payments are still recorded.
 */
class Sales extends SafeBaseCommand
{
    protected $group       = 'Memberships';
    protected $name        = 'memberships:sales';
    protected $description = 'Show, open (on) or close (off) paid membership sales; on runs the launch check and asks for APPROVE_MEMBERSHIP_SALES.';
    protected $usage       = 'memberships:sales [status|on|off|reset] [--monthly]';
    protected $arguments   = ['action' => 'status (default), on, off or reset'];
    protected $options     = ['--monthly' => 'with on: also open monthly auto-renew'];

    public const APPROVAL = 'APPROVE_MEMBERSHIP_SALES';

    public function run(array $params)
    {
        $action = strtolower(trim((string) ($params[0] ?? 'status')));
        $switch = new MembershipSalesSwitch();

        switch ($action) {
            case 'status':
                $this->status($switch);

                return EXIT_SUCCESS;

            case 'off':
                if (! $switch->write(false, false, $this->who())) {
                    return $this->fail('could not write ' . $switch->path() . ' (run as www-data: sudo -u www-data php spark memberships:sales off)');
                }
                CLI::write('PASS: membership sales closed. Members keep the time they paid for; live PayPal subscriptions keep billing and are still recorded.', 'green');
                $this->status($switch);
                CLI::write('SEMANTIC_RESULT=PASS');

                return EXIT_SUCCESS;

            case 'on':
                return $this->open($switch, CLI::getOption('monthly') !== null);

            case 'reset':
                if (! $switch->clear()) {
                    return $this->fail('could not remove ' . $switch->path());
                }
                CLI::write('PASS: switch removed; FEATURE_MEMBERSHIP_* in .env decide again.', 'green');
                $this->status($switch);
                CLI::write('SEMANTIC_RESULT=PASS');

                return EXIT_SUCCESS;
        }

        return $this->fail('unknown action "' . $action . '"; use status, on, off or reset');
    }

    private function open(MembershipSalesSwitch $switch, bool $monthly): int
    {
        $live = ! PayPalOrderVerifier::sandbox();
        if (ENVIRONMENT === 'production' && ! $live) {
            return $this->fail('PAYPAL_REST_MODE is not live on a production site; sales stay closed');
        }
        if (! PayPalOrderVerifier::configured()) {
            return $this->fail('PayPal keys are not fully set (client id, secret' . ($live ? ', merchant id' : '') . '); sales stay closed');
        }

        CLI::write('Pre-check (read-only):');
        $rc = $this->call('memberships:launch-check');
        if ((int) $rc !== EXIT_SUCCESS) {
            return $this->fail('launch check has STOP lines; sales stay closed');
        }

        CLI::newLine();
        CLI::write('This opens paid membership sales' . ($monthly ? ' with monthly auto-renew' : ' (30-day passes)') . ' on ' . site_url() . ($live ? ' with real money.' : ' (PayPal sandbox).'), 'yellow');
        $typed = trim((string) CLI::prompt('Type ' . self::APPROVAL . ' to continue (anything else stops)'));
        if ($typed !== self::APPROVAL) {
            CLI::write('STOP: not approved; nothing changed.', 'yellow');
            CLI::write('SEMANTIC_RESULT=EXPECTED_GATE');

            return EXIT_ERROR;
        }

        if (! $switch->write(true, $monthly, $this->who())) {
            return $this->fail('could not write ' . $switch->path() . ' (run as www-data: sudo -u www-data php spark memberships:sales on)');
        }
        CLI::write('PASS: membership sales open' . ($monthly ? ' (passes and monthly auto-renew).' : ' (30-day passes; monthly auto-renew off).'), 'green');
        $this->status($switch);
        CLI::write('SEMANTIC_RESULT=PASS');

        return EXIT_SUCCESS;
    }

    private function status(MembershipSalesSwitch $switch): void
    {
        $features = config('Features');
        $saved = $switch->read();
        $purchases = $saved['purchases'] ?? $features->envValue('FEATURE_MEMBERSHIP_PURCHASES');
        $subscriptions = $saved['subscriptions'] ?? ($purchases && $features->envValue('FEATURE_MEMBERSHIP_SUBSCRIPTIONS'));

        CLI::write('SALES=' . ($purchases ? 'open' : 'closed') . ' MONTHLY=' . ($subscriptions ? 'on' : 'off')
            . ' MODE=' . (PayPalOrderVerifier::sandbox() ? 'sandbox' : 'live') . ' ENVIRONMENT=' . ENVIRONMENT);
        CLI::write($saved === null
            ? 'SOURCE=.env (no switch file)'
            : 'SOURCE=switch file ' . $switch->path() . ' (set ' . $saved['at'] . ($saved['by'] !== '' ? ' by ' . $saved['by'] : '') . ')');
        if ($purchases && ! PayPalOrderVerifier::configured()) {
            CLI::write('WARN: sales are on but PayPal keys are incomplete, so checkout still shows "not open yet"', 'yellow');
        }
    }

    private function who(): string
    {
        $user = getenv('SUDO_USER') ?: (function_exists('posix_getpwuid') && function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '') : '');

        return (string) $user;
    }

    private function fail(string $why): int
    {
        CLI::write('STOP: ' . $why, 'red');
        CLI::write('SEMANTIC_RESULT=BLOCKED_SAFETY');

        return EXIT_ERROR;
    }
}
