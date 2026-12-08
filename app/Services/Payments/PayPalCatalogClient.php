<?php

declare(strict_types=1);

namespace App\Services\Payments;

/**
 * Sets up and checks the PayPal side of memberships: one catalog product, one
 * monthly billing plan per membership plan, and the webhook that tells us
 * about subscription payments.
 *
 * Uses the same keys and mode as PayPalOrderVerifier. Prices always come from
 * Config\MembershipPlans, so a PayPal plan can never charge less than the site
 * shows. Used by `memberships:paypal-setup` and `memberships:launch-check`.
 */
class PayPalCatalogClient
{
    /** The webhook events MembershipSubscriptionService handles. */
    public const WEBHOOK_EVENTS = [
        'PAYMENT.SALE.COMPLETED',
        'BILLING.SUBSCRIPTION.ACTIVATED',
        'BILLING.SUBSCRIPTION.RE-ACTIVATED',
        'BILLING.SUBSCRIPTION.CANCELLED',
        'BILLING.SUBSCRIPTION.SUSPENDED',
        'BILLING.SUBSCRIPTION.EXPIRED',
    ];

    /** @var callable|null fn(string $method, string $url, array $options): array{status:int, body:string} */
    private $http;

    private ?string $access = null;

    public function __construct(?callable $http = null)
    {
        $this->http = $http;
    }

    /** @return array{ok:bool, reason:string} */
    public function auth(): array
    {
        if ((string) env('PAYPAL_REST_CLIENT_ID', '') === '' || (string) env('PAYPAL_REST_SECRET', '') === '') {
            return ['ok' => false, 'reason' => 'not_configured'];
        }

        return $this->token() !== null ? ['ok' => true, 'reason' => 'ok'] : ['ok' => false, 'reason' => 'auth_failed'];
    }

    /**
     * What PayPal says about one billing plan.
     *
     * @return array{ok:bool, reason:string, status?:string, price?:float, currency?:string, interval?:string, product_id?:string}
     */
    public function getPlan(string $planId): array
    {
        if (! preg_match('/^P-[A-Z0-9]{6,40}$/', $planId)) {
            return ['ok' => false, 'reason' => 'invalid_plan_id'];
        }
        $r = $this->call('GET', '/v1/billing/plans/' . $planId);
        if ($r === null) {
            return ['ok' => false, 'reason' => 'auth_failed'];
        }
        if ($r['status'] === 404) {
            return ['ok' => false, 'reason' => 'not_found'];
        }
        $data = json_decode($r['body'], true);
        if ($r['status'] !== 200 || ! is_array($data)) {
            return ['ok' => false, 'reason' => 'lookup_failed'];
        }
        $cycle = null;
        foreach ((array) ($data['billing_cycles'] ?? []) as $c) {
            if (($c['tenure_type'] ?? '') === 'REGULAR') {
                $cycle = $c;
                break;
            }
        }
        $fixed = $cycle['pricing_scheme']['fixed_price'] ?? [];

        return [
            'ok'         => true,
            'reason'     => 'found',
            'status'     => (string) ($data['status'] ?? ''),
            'price'      => round((float) ($fixed['value'] ?? 0), 2),
            'currency'   => strtoupper((string) ($fixed['currency_code'] ?? '')),
            'interval'   => strtoupper((string) ($cycle['frequency']['interval_unit'] ?? '')) . 'x' . (int) ($cycle['frequency']['interval_count'] ?? 0),
            'product_id' => (string) ($data['product_id'] ?? ''),
        ];
    }

    /**
     * Problems with a configured plan id for one of our plans; [] means it is fine.
     *
     * @param array{slug:string,label:string,tier:string,price:float,days:int} $plan
     *
     * @return list<string>
     */
    public function planProblems(string $planId, array $plan): array
    {
        $remote = $this->getPlan($planId);
        if (! $remote['ok']) {
            return ['PayPal plan ' . $planId . ': ' . $remote['reason']];
        }
        $problems = [];
        if ($remote['status'] !== 'ACTIVE') {
            $problems[] = 'PayPal plan ' . $planId . ' is ' . $remote['status'] . ', not ACTIVE';
        }
        if ($remote['currency'] !== 'USD') {
            $problems[] = 'PayPal plan ' . $planId . ' bills in ' . $remote['currency'] . ', not USD';
        }
        if (abs($remote['price'] - $plan['price']) > 0.001) {
            $problems[] = sprintf('PayPal plan %s charges $%.2f but the site price for %s is $%.2f', $planId, $remote['price'], $plan['label'], $plan['price']);
        }
        if ($remote['interval'] !== 'MONTHx1') {
            $problems[] = 'PayPal plan ' . $planId . ' bills every ' . $remote['interval'] . ', not monthly';
        }

        return $problems;
    }

    /** @return array{ok:bool, reason:string, id?:string} */
    public function createProduct(): array
    {
        $r = $this->call('POST', '/v1/catalogs/products', [
            'name'        => 'MyMI Wallet Membership',
            'description' => 'Monthly MyMI Wallet membership',
            'type'        => 'SERVICE',
            'category'    => 'SOFTWARE',
        ], 'mymi-membership-product');

        return $this->created($r);
    }

    /**
     * @param array{slug:string,label:string,tier:string,price:float,days:int} $plan
     *
     * @return array{ok:bool, reason:string, id?:string}
     */
    public function createPlan(string $productId, array $plan): array
    {
        $r = $this->call('POST', '/v1/billing/plans', [
            'product_id'     => $productId,
            'name'           => 'MyMI Wallet ' . $plan['label'] . ' (monthly)',
            'description'    => $plan['label'] . ' membership, billed monthly until cancelled',
            'status'         => 'ACTIVE',
            'billing_cycles' => [[
                'frequency'      => ['interval_unit' => 'MONTH', 'interval_count' => 1],
                'tenure_type'    => 'REGULAR',
                'sequence'       => 1,
                'total_cycles'   => 0,
                'pricing_scheme' => ['fixed_price' => ['value' => number_format($plan['price'], 2, '.', ''), 'currency_code' => 'USD']],
            ]],
            'payment_preferences' => [
                'auto_bill_outstanding'     => true,
                'setup_fee_failure_action'  => 'CANCEL',
                'payment_failure_threshold' => 2,
            ],
        ], 'mymi-plan-' . $plan['slug'] . '-' . str_replace('.', '', number_format($plan['price'], 2, '.', '')));

        return $this->created($r);
    }

    /**
     * The id of an existing webhook for $url, or '' when none.
     *
     * @return array{ok:bool, reason:string, id?:string, events?:list<string>}
     */
    public function findWebhook(string $url): array
    {
        $r = $this->call('GET', '/v1/notifications/webhooks');
        if ($r === null) {
            return ['ok' => false, 'reason' => 'auth_failed'];
        }
        $data = json_decode($r['body'], true);
        if ($r['status'] !== 200 || ! is_array($data)) {
            return ['ok' => false, 'reason' => 'lookup_failed'];
        }
        foreach ((array) ($data['webhooks'] ?? []) as $hook) {
            if (rtrim((string) ($hook['url'] ?? ''), '/') === rtrim($url, '/')) {
                $events = array_values(array_map(static fn ($e) => (string) ($e['name'] ?? ''), (array) ($hook['event_types'] ?? [])));

                return ['ok' => true, 'reason' => 'found', 'id' => (string) ($hook['id'] ?? ''), 'events' => $events];
            }
        }

        return ['ok' => true, 'reason' => 'none', 'id' => ''];
    }

    /** @return array{ok:bool, reason:string, id?:string} */
    public function createWebhook(string $url): array
    {
        if (! str_starts_with($url, 'https://')) {
            return ['ok' => false, 'reason' => 'webhook_url_must_be_https'];
        }
        $r = $this->call('POST', '/v1/notifications/webhooks', [
            'url'         => $url,
            'event_types' => array_map(static fn (string $name) => ['name' => $name], self::WEBHOOK_EVENTS),
        ]);

        return $this->created($r);
    }

    /**
     * @param array{status:int, body:string}|null $r
     *
     * @return array{ok:bool, reason:string, id?:string}
     */
    private function created(?array $r): array
    {
        if ($r === null) {
            return ['ok' => false, 'reason' => 'auth_failed'];
        }
        $data = json_decode($r['body'], true);
        $id = is_array($data) ? (string) ($data['id'] ?? '') : '';
        if (! in_array($r['status'], [200, 201], true) || $id === '') {
            $why = is_array($data) ? (string) ($data['message'] ?? $data['name'] ?? '') : '';

            return ['ok' => false, 'reason' => 'paypal_http_' . $r['status'] . ($why !== '' ? ': ' . mb_substr($why, 0, 160) : '')];
        }

        return ['ok' => true, 'reason' => 'created', 'id' => $id];
    }

    /** @return array{status:int, body:string}|null null when PayPal refused the keys */
    private function call(string $method, string $path, ?array $json = null, string $requestId = ''): ?array
    {
        $access = $this->token();
        if ($access === null) {
            return null;
        }
        $headers = ['Authorization' => 'Bearer ' . $access, 'Accept' => 'application/json'];
        $options = ['headers' => $headers];
        if ($json !== null) {
            $options['headers']['Content-Type'] = 'application/json';
            if ($requestId !== '') {
                // PayPal returns the first result again for a repeated request id, so a rerun creates nothing twice.
                $options['headers']['PayPal-Request-Id'] = $requestId;
            }
            $options['body'] = (string) json_encode($json, JSON_UNESCAPED_SLASHES);
        }

        try {
            return $this->send($method, $this->base() . $path, $options);
        } catch (\Throwable $e) {
            log_message('error', 'PayPal catalog call failed: {m}', ['m' => $e->getMessage()]);

            return ['status' => 0, 'body' => ''];
        }
    }

    private function token(): ?string
    {
        if ($this->access !== null) {
            return $this->access;
        }
        try {
            $token = $this->send('POST', $this->base() . '/v1/oauth2/token', [
                'auth'        => [(string) env('PAYPAL_REST_CLIENT_ID'), (string) env('PAYPAL_REST_SECRET')],
                'form_params' => ['grant_type' => 'client_credentials'],
                'headers'     => ['Accept' => 'application/json'],
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'PayPal token request failed: {m}', ['m' => $e->getMessage()]);

            return null;
        }
        $access = json_decode($token['body'], true)['access_token'] ?? null;
        $this->access = $token['status'] === 200 && is_string($access) ? $access : null;

        return $this->access;
    }

    private function base(): string
    {
        return PayPalOrderVerifier::sandbox() ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
    }

    /** @return array{status:int, body:string} */
    private function send(string $method, string $url, array $options): array
    {
        if ($this->http !== null) {
            return ($this->http)($method, $url, $options);
        }
        $response = service('curlrequest', ['timeout' => 20, 'http_errors' => false])->request($method, $url, $options + ['http_errors' => false]);

        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getBody()];
    }
}
