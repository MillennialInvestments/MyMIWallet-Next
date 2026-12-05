<?php

declare(strict_types=1);

namespace Tests\Unit\Wallets;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Wallets/Attach-Account had no handler (404). GET now shows this confirm page
 * and the change is a POST with CSRF.
 *
 * @internal
 */
final class AttachConfirmViewTest extends CIUnitTestCase
{
    public function testConfirmPagePostsWithCsrfAndEscapes(): void
    {
        helper(['form', 'url']);
        $html = view('App\Modules\User\Views\Wallets\AttachConfirm', [
            'account'     => ['id' => 12, 'name' => '<script>x</script>', 'source_type' => 'Loan'],
            'wallet'      => ['id' => 5, 'nickname' => 'Checking'],
            'accountType' => 'Debt',
        ], ['saveData' => false]);

        $this->assertStringContainsString('method="post"', $html);
        $this->assertStringContainsString('Wallets/Attach-Account/Debt/12/5', $html);
        $this->assertStringContainsString(csrf_token(), $html);
        $this->assertStringNotContainsString('<script>x</script>', $html);
    }

    public function testHandlerScopesBothIdsToTheUser(): void
    {
        $src = (string) file_get_contents(APPPATH . 'Modules/User/Controllers/WalletsController.php');
        $start = strpos($src, 'public function attachAccount(');
        $this->assertNotFalse($start);
        $body = substr($src, (int) $start, 2500);
        $this->assertStringContainsString("->where('created_by', \$cuID)", $body);
        $this->assertStringContainsString("->where('user_id', \$cuID)", $body);
    }
}
