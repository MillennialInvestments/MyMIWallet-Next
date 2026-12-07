<?php

declare(strict_types=1);

namespace Tests\Unit\Entitlements;

use App\Commands\Staging\PremiumTrialFixture;
use App\Services\PremiumEntitlementService;
use CodeIgniter\Test\CIUnitTestCase;

final class StagingPremiumTrialFixtureTest extends CIUnitTestCase
{
    public function testExactSyntheticShapeAndFiniteExpiry(): void
    {
        $now = time();
        $row = PremiumTrialFixture::fixtureRow(42, $now);
        $this->assertSame('staging-tester@staging.invalid', $row['email']);
        $this->assertSame('tier1', $row['membership_tier']);
        $this->assertSame('trial', $row['membership_status']);
        $this->assertSame($row['expires_at'], $row['trial_ends_at']);
        $this->assertSame(7200, strtotime($row['trial_ends_at']) - strtotime($row['subscribed_on']));
        $row['id'] = 9;
        $this->assertTrue(PremiumTrialFixture::matchesFixture($row, 42));
        $this->assertFalse(PremiumTrialFixture::matchesFixture($row, 43));
        foreach (['email','membership_status','membership_tier','campaign_code','source_channel','trial_ends_at','updated_on'] as $field) {
            $changed = $row;
            $changed[$field] = 'different';
            $this->assertFalse(PremiumTrialFixture::matchesFixture($changed, 42), $field);
        }
    }

    public function testFixtureDoesNotAllowInvalidUser(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PremiumTrialFixture::fixtureRow(0, time());
    }

    public function testExistingEntitlementServiceHonorsExpiry(): void
    {
        $db = \Config\Database::connect([
            'DBDriver' => 'SQLite3',
            'database' => ':memory:',
            'DBPrefix' => '',
            'DBDebug' => true,
        ], false);
        try {
            $db->query('CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT)');
            $db->query('CREATE TABLE bf_users_subscriptions (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, email TEXT, active INTEGER, tier TEXT, membership_tier TEXT, membership_status TEXT, subscription_name TEXT, source_channel TEXT, campaign_code TEXT, subscribed_on TEXT, updated_on TEXT, trial_ends_at TEXT, expires_at TEXT)');
            $db->table('users')->insert(['id' => 42, 'email' => 'staging-tester@staging.invalid']);
            $db->table('users')->insert(['id' => 43, 'email' => 'staging-admin@staging.invalid']);
            $db->table('bf_users_subscriptions')->insert(PremiumTrialFixture::fixtureRow(42, time()));
            $service = new PremiumEntitlementService($db);
            $features = ['budget.forecasting','investments.analytics','investments.watchlist'];
            foreach ($features as $key) {
                $this->assertTrue($service->featureEnabled($key, 42), $key);
                $this->assertFalse($service->featureEnabled($key, 43), $key);
            }
            $db->table('bf_users_subscriptions')->where('user_id', 42)->update([
                'trial_ends_at' => date('Y-m-d H:i:s', time() - 60),
            ]);
            $service->clearRequestCache();
            foreach ($features as $key) {
                $this->assertFalse($service->featureEnabled($key, 42), $key);
            }
        } finally {
            $db->close();
        }
    }

    public function testRuntimeGuardPrecedesDatabaseAndAutomationIsDisabled(): void
    {
        $source = (string) file_get_contents(APPPATH . 'Commands/Staging/PremiumTrialFixture.php');
        $this->assertStringContainsString("ENVIRONMENT !== 'staging'", $source);
        $this->assertStringContainsString("\$root !== \$current", $source);
        $this->assertStringContainsString("'mymiwallet_staging'", $source);
        $this->assertStringContainsString("'mymi_staging@'", $source);
        $this->assertStringContainsString('$defaultDryRun = true', $source);
        $this->assertStringContainsString('$aiOpsRunnable = false', $source);
        $this->assertLessThan(strpos($source, 'Database::connect()'), strpos($source, "ENVIRONMENT !== 'staging'"));
        $this->assertStringContainsString('Existing subscription record found; no overwrite permitted.', $source);
    }
}
