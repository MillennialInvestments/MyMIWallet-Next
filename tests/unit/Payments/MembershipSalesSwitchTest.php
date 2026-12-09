<?php

declare(strict_types=1);

namespace Tests\Unit\Payments;

use App\Services\Payments\MembershipSalesSwitch;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Features;

/**
 * @internal
 */
final class MembershipSalesSwitchTest extends CIUnitTestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = WRITEPATH . 'ops/membership-sales.json';
        @unlink($this->file);
        putenv('FEATURE_MEMBERSHIP_PURCHASES=false');
        putenv('FEATURE_MEMBERSHIP_SUBSCRIPTIONS=false');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        putenv('FEATURE_MEMBERSHIP_PURCHASES');
        putenv('FEATURE_MEMBERSHIP_SUBSCRIPTIONS');
        parent::tearDown();
    }

    public function testNoFileMeansEnvDecides(): void
    {
        $this->assertNull((new MembershipSalesSwitch())->read());
        putenv('FEATURE_MEMBERSHIP_PURCHASES=true');
        $this->assertTrue((new Features())->enabled('FEATURE_MEMBERSHIP_PURCHASES'));
    }

    public function testOffSwitchWinsOverEnvOn(): void
    {
        putenv('FEATURE_MEMBERSHIP_PURCHASES=true');
        putenv('FEATURE_MEMBERSHIP_SUBSCRIPTIONS=true');
        $this->assertTrue((new MembershipSalesSwitch())->write(false, false, 'tester'));

        $features = new Features();
        $this->assertFalse($features->enabled('FEATURE_MEMBERSHIP_PURCHASES'));
        $this->assertFalse($features->enabled('FEATURE_MEMBERSHIP_SUBSCRIPTIONS'));
        $this->assertTrue($features->envValue('FEATURE_MEMBERSHIP_PURCHASES'));
    }

    public function testOnSwitchOpensPassesOnly(): void
    {
        $this->assertTrue((new MembershipSalesSwitch())->write(true, false, 'tester'));

        $features = new Features();
        $this->assertTrue($features->enabled('FEATURE_MEMBERSHIP_PURCHASES'));
        $this->assertFalse($features->enabled('FEATURE_MEMBERSHIP_SUBSCRIPTIONS'));
        // other features are untouched
        $this->assertFalse($features->enabled('FEATURE_EXCHANGE_TRADING'));
    }

    public function testMonthlyNeverWithoutPurchases(): void
    {
        file_put_contents($this->file, json_encode(['purchases' => false, 'subscriptions' => true]));
        $saved = (new MembershipSalesSwitch())->read();
        $this->assertNotNull($saved);
        $this->assertFalse($saved['subscriptions']);
        $this->assertFalse((new Features())->enabled('FEATURE_MEMBERSHIP_SUBSCRIPTIONS'));
    }

    public function testBrokenFileIsIgnored(): void
    {
        @mkdir(dirname($this->file), 0775, true);
        file_put_contents($this->file, '{"purchases":"yes"}');
        $this->assertNull((new MembershipSalesSwitch())->read());
        file_put_contents($this->file, 'not json');
        $this->assertNull((new MembershipSalesSwitch())->read());
    }

    public function testClearRemovesSwitch(): void
    {
        $switch = new MembershipSalesSwitch();
        $switch->write(true, true, 'a b<c>');
        $this->assertSame('abc', $switch->read()['by']);
        $this->assertTrue($switch->clear());
        $this->assertNull($switch->read());
        $this->assertTrue($switch->clear());
    }
}
