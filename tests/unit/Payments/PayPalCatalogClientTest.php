<?php

declare(strict_types=1);

namespace Tests\Unit\Payments;

use App\Services\Payments\PayPalCatalogClient;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * PayPal plan checks and setup calls used by memberships:paypal-setup and
 * memberships:launch-check, against a fake PayPal.
 *
 * @internal
 */
final class PayPalCatalogClientTest extends CIUnitTestCase
{
    private const ENV = [
        'PAYPAL_REST_CLIENT_ID' => 'test-client',
        'PAYPAL_REST_SECRET'    => 'test-secret',
        'PAYPAL_REST_MODE'      => 'sandbox',
    ];

    /** @var list<array{method:string,url:string,options:array}> */
    private array $calls = [];

    /** @var array<string,array{status:int, body:string}> url suffix => response */
    private array $responses = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::ENV as $key => $value) {
            $_SERVER[$key] = $_ENV[$key] = $value;
            putenv("{$key}={$value}");
        }
        $this->calls = [];
        $this->responses = [];
    }

    protected function tearDown(): void
    {
        foreach (array_keys(self::ENV) as $key) {
            unset($_SERVER[$key], $_ENV[$key]);
            putenv($key);
        }
        parent::tearDown();
    }

    private function client(): PayPalCatalogClient
    {
        return new PayPalCatalogClient(function (string $method, string $url, array $options): array {
            $this->calls[] = ['method' => $method, 'url' => $url, 'options' => $options];
            if (str_ends_with($url, '/v1/oauth2/token')) {
                return ['status' => 200, 'body' => (string) json_encode(['access_token' => 'tok'])];
            }
            foreach ($this->responses as $suffix => $response) {
                if (str_ends_with($url, $suffix)) {
                    return $response;
                }
            }

            return ['status' => 404, 'body' => '{}'];
        });
    }

    /** @return array<string,mixed> */
    private function plan(string $price, string $status = 'ACTIVE', string $unit = 'MONTH', string $currency = 'USD'): array
    {
        return [
            'id' => 'P-ABC123DEF456', 'status' => $status, 'product_id' => 'PROD-1',
            'billing_cycles' => [[
                'tenure_type' => 'REGULAR',
                'frequency' => ['interval_unit' => $unit, 'interval_count' => 1],
                'pricing_scheme' => ['fixed_price' => ['value' => $price, 'currency_code' => $currency]],
            ]],
        ];
    }

    private function sitePlan(): array
    {
        return ['slug' => 'pro', 'label' => 'Pro', 'tier' => 'tier2', 'price' => 49.99, 'days' => 30];
    }

    public function testMatchingPlanHasNoProblems(): void
    {
        $this->responses['/v1/billing/plans/P-ABC123DEF456'] = ['status' => 200, 'body' => (string) json_encode($this->plan('49.99'))];

        $this->assertSame([], $this->client()->planProblems('P-ABC123DEF456', $this->sitePlan()));
        $this->assertStringStartsWith('https://api-m.sandbox.paypal.com/', $this->calls[0]['url']);
    }

    public function testCheaperInactiveOrWrongCurrencyPlanIsReported(): void
    {
        $this->responses['/v1/billing/plans/P-ABC123DEF456'] = ['status' => 200, 'body' => (string) json_encode($this->plan('9.99', 'INACTIVE', 'YEAR', 'EUR'))];

        $problems = implode(' | ', $this->client()->planProblems('P-ABC123DEF456', $this->sitePlan()));
        $this->assertStringContainsString('INACTIVE', $problems);
        $this->assertStringContainsString('$9.99', $problems);
        $this->assertStringContainsString('EUR', $problems);
        $this->assertStringContainsString('not monthly', $problems);
    }

    public function testUnknownOrMalformedPlanIdIsReported(): void
    {
        $this->assertSame(['PayPal plan P-NOPE404XX: not_found'], $this->client()->planProblems('P-NOPE404XX', $this->sitePlan()));
        $this->assertSame('invalid_plan_id', $this->client()->getPlan('../x')['reason']);
    }

    public function testCreatePlanUsesSitePriceAndIdempotencyKey(): void
    {
        $this->responses['/v1/billing/plans'] = ['status' => 201, 'body' => (string) json_encode(['id' => 'P-NEWPLAN123'])];

        $made = $this->client()->createPlan('PROD-1', $this->sitePlan());

        $this->assertTrue($made['ok']);
        $this->assertSame('P-NEWPLAN123', $made['id']);
        $post = $this->calls[1];
        $body = json_decode((string) $post['options']['body'], true);
        $this->assertSame('49.99', $body['billing_cycles'][0]['pricing_scheme']['fixed_price']['value']);
        $this->assertSame('USD', $body['billing_cycles'][0]['pricing_scheme']['fixed_price']['currency_code']);
        $this->assertSame('MONTH', $body['billing_cycles'][0]['frequency']['interval_unit']);
        $this->assertSame('mymi-plan-pro-4999', $post['options']['headers']['PayPal-Request-Id']);
    }

    public function testWebhookIsFoundByUrlAndMustBeHttps(): void
    {
        $this->responses['/v1/notifications/webhooks'] = ['status' => 200, 'body' => (string) json_encode(['webhooks' => [
            ['id' => 'WH-1', 'url' => 'https://staging.example/API/PayPal/Webhook', 'event_types' => [['name' => 'PAYMENT.SALE.COMPLETED']]],
        ]])];

        $found = $this->client()->findWebhook('https://staging.example/API/PayPal/Webhook/');
        $this->assertSame('WH-1', $found['id']);
        $this->assertSame(['PAYMENT.SALE.COMPLETED'], $found['events']);
        $this->assertSame('', $this->client()->findWebhook('https://other.example/hook')['id']);
        $this->assertSame('webhook_url_must_be_https', $this->client()->createWebhook('http://staging.example/hook')['reason']);
    }

    public function testMissingKeysAreNotConfigured(): void
    {
        putenv('PAYPAL_REST_SECRET');
        unset($_SERVER['PAYPAL_REST_SECRET'], $_ENV['PAYPAL_REST_SECRET']);

        $this->assertSame('not_configured', $this->client()->auth()['reason']);
    }
}
