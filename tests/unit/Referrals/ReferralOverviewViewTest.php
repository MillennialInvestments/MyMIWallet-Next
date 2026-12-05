<?php

declare(strict_types=1);

namespace Tests\Unit\Referrals;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * /Referrals/My_Referrals 500'd on staging: the page used CI3 $this->load->view()
 * and the table read columns bf_users_referrals does not have.
 *
 * @internal
 */
final class ReferralOverviewViewTest extends CIUnitTestCase
{
    private const VIEW = 'UserModule\Views\Referral_Program\My_Referrals\referral_overview';

    public function testRendersReferralRowsEscaped(): void
    {
        $html = view(self::VIEW, ['getTotalReferrals' => [[
            'id' => 7, 'first_name' => 'Ana', 'last_name' => '<b>Lee</b>',
            'referral_email' => 'ana@example.test', 'signup_date' => '2026-12-01', 'active' => 1,
        ]]], ['saveData' => false]);

        $this->assertStringContainsString('ana@example.test', $html);
        $this->assertStringContainsString('Active', $html);
        $this->assertStringContainsString('&lt;b&gt;Lee&lt;/b&gt;', $html);
    }

    public function testEmptyStateWithoutReferrals(): void
    {
        $html = view(self::VIEW, [], ['saveData' => false]);
        $this->assertStringContainsString('No referrals yet', $html);
    }

    public function testPageDoesNotUseCi3Loader(): void
    {
        $src = (string) file_get_contents(APPPATH . 'Modules/User/Views/Referral_Program/My_Referrals.php');
        $this->assertStringNotContainsString('$this->load', $src);
    }
}
