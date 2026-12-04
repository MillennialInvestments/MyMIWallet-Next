<?php

declare(strict_types=1);

namespace Tests\Unit\Ops;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * App job timers (2026-12-04 audit): alert checks and membership reminders
 * existed as commands but nothing on the server ran them.
 *
 * @internal
 */
final class AppJobTimersTest extends CIUnitTestCase
{
    private const DIR = ROOTPATH . 'scripts/ops/systemd/';

    /** @return array<string, array{0: string, 1: string}> */
    public static function units(): array
    {
        return [
            'alerts'    => ['mymi-alerts-evaluate', 'alerts:evaluate'],
            'reminders' => ['mymi-membership-reminders', 'memberships:expiry-reminders'],
        ];
    }

    /**
     * @dataProvider units
     */
    public function testUnitRunsARegisteredCommandAsWwwData(string $unit, string $command): void
    {
        $service = (string) file_get_contents(self::DIR . $unit . '.service');
        $timer   = (string) file_get_contents(self::DIR . $unit . '.timer');

        $this->assertMatchesRegularExpression('/^User=www-data$/m', $service);
        $this->assertMatchesRegularExpression('#^WorkingDirectory=/apps/TBI/www/mymiwallet/current$#m', $service);
        $this->assertMatchesRegularExpression('#^ExecStart=/usr/bin/php spark ' . preg_quote($command, '#') . '( |$)#m', $service);
        $this->assertMatchesRegularExpression('/^OnCalendar=\S/m', $timer);
        $this->assertStringContainsString('WantedBy=timers.target', $timer);

        $commands = service('commands')->getCommands();
        $this->assertArrayHasKey($command, $commands, $command . ' is not a registered spark command');
    }

    public function testInstallerCoversEveryUnitAndPreviewsByDefault(): void
    {
        $installer = (string) file_get_contents(self::DIR . 'install-mymi-app-timers.sh');

        $this->assertStringContainsString('TIMERS="${TIMERS:-mymi-alerts-evaluate mymi-membership-reminders}"', $installer);
        $this->assertStringContainsString('Preview only; nothing changed.', $installer);
        $this->assertStringContainsString('APPLY=0', $installer);
    }

    public function testAlertTimerDoesNotDeliverMessages(): void
    {
        $service = (string) file_get_contents(self::DIR . 'mymi-alerts-evaluate.service');
        $this->assertStringNotContainsString('--deliver', $service);
        $this->assertStringNotContainsString('--send', $service);
    }
}
