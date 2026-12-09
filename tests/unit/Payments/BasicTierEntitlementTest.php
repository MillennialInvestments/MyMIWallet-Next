<?php
declare(strict_types=1);

use App\Services\PremiumEntitlementService;
use CodeIgniter\Test\CIUnitTestCase;

if (! defined("TESTPATH")) {
    require_once __DIR__ . "/../../_support/bootstrap.php";
}

/**
 * Basic sits between Starter (tier1) and Pro (tier2): it adds real-time
 * data and connected accounts, matching the pricing page.
 */
final class BasicTierEntitlementTest extends CIUnitTestCase
{
    private function allowed(string $tier, string $feature): bool
    {
        $service = (new ReflectionClass(PremiumEntitlementService::class))
            ->newInstanceWithoutConstructor();
        $method = new ReflectionMethod($service, "isFeatureAllowed");
        $entitlement = [
            "membershipTier" => $tier,
            "membershipStatus" => "active",
            "membershipActive" => true,
        ];
        return (bool) $method->invoke($service, $feature, $entitlement, [], []);
    }

    public function testBasicPlanMapsToBasicTier(): void
    {
        $plans = config("MembershipPlans");
        $plan = $plans->plans["basic"] ?? null;
        self::assertIsArray($plan);
        self::assertSame("basic", $plan["tier"]);
    }

    public function testTierWeightsOrderStarterBasicPro(): void
    {
        $w = config("PremiumFeatures")->tierWeights;
        self::assertLessThan($w["basic"], $w["tier1"]);
        self::assertLessThan($w["tier2"], $w["basic"]);
    }

    public function testBasicGetsRealtimeAndConnectedAccounts(): void
    {
        foreach (["investments.realtime_data", "budget.connected_accounts"] as $f) {
            self::assertTrue($this->allowed("basic", $f), "basic " . $f);
            self::assertFalse($this->allowed("tier1", $f), "starter " . $f);
            self::assertTrue($this->allowed("tier2", $f), "pro " . $f);
            self::assertTrue($this->allowed("tier3", $f), "premium " . $f);
        }
    }
}
