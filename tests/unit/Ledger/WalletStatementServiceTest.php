<?php

declare(strict_types=1);

namespace Tests\Unit\Ledger;

use App\Services\WalletBalanceService;
use App\Services\WalletStatementService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Monthly wallet statement (Wallets/Statement/{id}): owner-only, and its
 * opening and closing balances agree with the wallet balance and ledger.
 *
 * @internal
 */
final class WalletStatementServiceTest extends CIUnitTestCase
{
    private const OWNER  = 601;
    private const OTHER  = 602;
    private const WALLET = 9601;
    private const FOREIGN = 9602;

    protected function setUp(): void
    {
        parent::setUp();
        $db = db_connect();
        $db->query('CREATE TABLE IF NOT EXISTS bf_users_wallet (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, amount NUMERIC DEFAULT 0, created_on DATETIME NULL, modified_on DATETIME NULL)');
        $db->query('CREATE TABLE IF NOT EXISTS bf_ws_ledger (id INTEGER PRIMARY KEY AUTOINCREMENT, transaction_id TEXT UNIQUE, user_id INTEGER, wallet_id INTEGER, trans_type TEXT, type TEXT, amount NUMERIC, currency TEXT, status TEXT, active TEXT, unix_timestamp INTEGER, submitted_date TEXT)');
        $db->table('bf_users_wallet')->whereIn('id', [self::WALLET, self::FOREIGN])->delete();
        $db->table('bf_users_wallet')->insert(['id' => self::WALLET, 'user_id' => self::OWNER, 'amount' => 0]);
        $db->table('bf_users_wallet')->insert(['id' => self::FOREIGN, 'user_id' => self::OTHER, 'amount' => 500]);
    }

    protected function tearDown(): void
    {
        db_connect()->table('bf_users_wallet')->whereIn('id', [self::WALLET, self::FOREIGN])->delete();
        db_connect()->query('DROP TABLE IF EXISTS bf_ws_ledger');
        parent::tearDown();
    }

    private function row(string $type, float $amount, string $when, string $status = 'Completed', int $wallet = self::WALLET, int $user = self::OWNER): void
    {
        static $n = 0;
        $ts = strtotime($when);
        db_connect()->table('bf_ws_ledger')->insert([
            'transaction_id' => 'T' . (++$n) . '-' . $ts, 'user_id' => $user, 'wallet_id' => $wallet,
            'trans_type' => $type, 'type' => $type, 'amount' => $amount, 'status' => $status,
            'unix_timestamp' => $ts, 'submitted_date' => date('Y-m-d H:i:s', $ts),
        ]);
    }

    private function service(): WalletStatementService
    {
        return new WalletStatementService(db_connect(), 'bf_users_wallet', 'bf_ws_ledger');
    }

    public function testBalancesReconcileAcrossMonths(): void
    {
        // Oct: +200, Nov: +100 -30 (+ a failed -999), Dec: -20. Current balance 250.
        $this->row('Deposit', 200, '2026-10-10 12:00');
        $this->row('Deposit', 100, '2026-11-02 09:00');
        $this->row('Withdrawal', 30, '2026-11-20 15:00');
        $this->row('Withdrawal', 999, '2026-11-21 15:00', 'Failed');
        $this->row('Withdrawal', 20, '2026-12-01 08:00');
        db_connect()->table('bf_users_wallet')->where('id', self::WALLET)->update(['amount' => 250]);

        $nov = $this->service()->monthly(self::OWNER, self::WALLET, '2026-11');

        $this->assertSame(200.0, $nov['opening_balance']);
        $this->assertSame(100.0, $nov['money_in']);
        $this->assertSame(30.0, $nov['money_out']);
        $this->assertSame(270.0, $nov['closing_balance']);
        $this->assertSame([300.0, 270.0, 270.0], array_column($nov['lines'], 'balance'), 'failed row changes nothing');
        $this->assertSame('2026-11-01', $nov['period_start']);
        $this->assertSame('2026-11-30', $nov['period_end']);

        $dec = $this->service()->monthly(self::OWNER, self::WALLET, '2026-12');
        $this->assertSame($nov['closing_balance'], $dec['opening_balance'], 'months chain');
        $this->assertSame(250.0, $dec['closing_balance']);
    }

    public function testWorksWithLedgerRowsWrittenByWalletBalanceService(): void
    {
        $svc = new WalletBalanceService(db_connect(), 'bf_users_wallet', 'bf_ws_ledger');
        $this->assertTrue($svc->deposit(self::OWNER, self::WALLET, 80)['ok']);
        $this->assertTrue($svc->withdraw(self::OWNER, self::WALLET, 15)['ok']);

        $now = $this->service()->monthly(self::OWNER, self::WALLET, date('Y-m'));
        $this->assertSame(0.0, $now['opening_balance']);
        $this->assertSame(65.0, $now['closing_balance']);
        $this->assertSame([80.0, -15.0], array_column($now['lines'], 'amount'));
    }

    public function testNonOwnerAndBadInputGetNothing(): void
    {
        $this->row('Deposit', 500, '2026-11-02 09:00', 'Completed', self::FOREIGN, self::OTHER);

        $this->assertNull($this->service()->monthly(self::OWNER, self::FOREIGN, '2026-11'), 'another member\'s wallet');
        $this->assertNull($this->service()->monthly(0, self::WALLET, '2026-11'), 'guest');
        $this->assertNull($this->service()->monthly(self::OWNER, 999999, '2026-11'), 'missing wallet');
        $this->assertNull($this->service()->monthly(self::OWNER, self::WALLET, '2026-13'));
        $this->assertNull($this->service()->monthly(self::OWNER, self::WALLET, "2026-11' OR 1=1"));
    }

    public function testStatementRouteIsOwnerScopedAndTransferRedirects(): void
    {
        $routes = service('routes');
        $routes->loadRoutes();
        $this->assertStringEndsWith('WalletsController::generateStatement/$1', (string) ($routes->getRoutes('GET')['Wallets/Statement/([0-9]+)'] ?? ''));

        $src = (string) file_get_contents(APPPATH . 'Modules/User/Controllers/WalletsController.php');
        $this->assertStringContainsString('->monthly($this->currentWalletUserId(), (int) $walletId, $month)', $src);
        $this->assertStringNotContainsString('function viewTransactionHistory', $src, 'unrouted method took any wallet id');
        $this->assertStringNotContainsString('function auditWallet', $src);
        $this->assertFileExists(APPPATH . 'Modules/User/Views/Wallets/Wallet_Statement.php');
    }
}
