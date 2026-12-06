<?php

declare(strict_types=1);

namespace Tests\Unit\Budget;

use App\Models\BudgetModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class BudgetBulkOwnershipTest extends CIUnitTestCase
{
    private BaseConnection $bulkFixtureDb;
    private BudgetModel $bulkModelUnderTest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bulkFixtureDb = Database::connect([
            'DSN' => '', 'hostname' => '', 'username' => '', 'password' => '', 'database' => ':memory:',
            'DBDriver' => 'SQLite3', 'DBPrefix' => '', 'pConnect' => false, 'DBDebug' => true,
            'charset' => 'utf8', 'DBCollat' => '', 'swapPre' => '', 'encrypt' => false,
            'compress' => false, 'strictOn' => false, 'failover' => [], 'port' => 0,
        ], false);
        $this->bulkFixtureDb->query('CREATE TABLE bf_users_budgeting (id INTEGER PRIMARY KEY, created_by INTEGER NOT NULL, deleted INTEGER NOT NULL, status INTEGER NOT NULL, paid INTEGER NOT NULL)');
        $this->bulkFixtureDb->table('bf_users_budgeting')->insertBatch([
            ['id' => 1, 'created_by' => 10, 'deleted' => 0, 'status' => 1, 'paid' => 0],
            ['id' => 2, 'created_by' => 10, 'deleted' => 0, 'status' => 1, 'paid' => 0],
            ['id' => 3, 'created_by' => 20, 'deleted' => 0, 'status' => 1, 'paid' => 0],
        ]);
        $this->bulkModelUnderTest = new BudgetModel($this->bulkFixtureDb);
    }

    protected function tearDown(): void
    {
        if (isset($this->bulkFixtureDb)) {
            $this->bulkFixtureDb->close();
        }
        parent::tearDown();
    }

    private function rows(): array
    {
        return $this->bulkFixtureDb->table('bf_users_budgeting')->orderBy('id')->get()->getResultArray();
    }

    public function testMissingActorForeignMixedAndMissingIdsCannotMutateAnyRows(): void
    {
        $before = $this->rows();
        $this->assertFalse($this->bulkModelUnderTest->bulkDelete([1]));
        $this->assertFalse($this->bulkModelUnderTest->bulkUpdateStatus([1], 0));
        $this->assertFalse($this->bulkModelUnderTest->bulkDelete([1, 3], 10));
        $this->assertFalse($this->bulkModelUnderTest->bulkUpdateStatus([1, 3], 0, 10));
        $this->assertFalse($this->bulkModelUnderTest->bulkDelete([1, 999], 10));
        $this->assertSame($before, $this->rows());
    }

    public function testInvalidIdsAndStatusAreRejected(): void
    {
        $before = $this->rows();
        foreach ([[], '1', [0], [-1], ['1e0'], [1.5], [true], array_fill(0, 101, 1)] as $ids) {
            $this->assertFalse($this->bulkModelUnderTest->bulkDelete($ids, 10));
        }
        $this->assertFalse($this->bulkModelUnderTest->bulkUpdateStatus([1], 'paid', 10));
        $this->assertFalse($this->bulkModelUnderTest->bulkUpdateStatus([1], 2, 10));
        $this->assertSame($before, $this->rows());
    }

    public function testOwnedBulkChangesNeverTouchOtherOwnersOrPaidState(): void
    {
        $this->assertTrue($this->bulkModelUnderTest->bulkUpdateStatus(['1', 2, 1], '0', 10));
        $rows = $this->rows();
        $this->assertSame([0, 0, 1], array_map('intval', array_column($rows, 'status')));
        $this->assertSame([0, 0, 0], array_map('intval', array_column($rows, 'paid')));
        $this->assertTrue($this->bulkModelUnderTest->bulkDelete([1, 2], 10));
        $this->assertSame([1, 1, 0], array_map('intval', array_column($this->rows(), 'deleted')));
        $this->assertFalse($this->bulkModelUnderTest->bulkUpdateStatus([1, 3], 1, 10));
    }

    public function testBudgetControllerUsesExistingSessionActorAndUnwiredActionsStayUnavailable(): void
    {
        $controller = (string) file_get_contents(APPPATH . 'Modules/User/Controllers/BudgetController.php');
        $this->assertStringContainsString('bulkDelete($ids, $this->resolveAuthenticatedUserId())', $controller);
        $this->assertStringContainsString('bulkUpdateStatus($ids, $status, $this->resolveAuthenticatedUserId())', $controller);
        $view = (string) file_get_contents(APPPATH . 'Modules/User/Views/Budget/index.php');
        $this->assertStringNotContainsString('handleBulkAction(', $view);
        $this->assertStringContainsString('Bulk actions are unavailable.', $view);
        $this->assertSame(2, substr_count($view, 'disabled aria-describedby="budgetBulkAvailability"'));
    }
}
