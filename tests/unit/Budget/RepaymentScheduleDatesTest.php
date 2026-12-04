<?php

declare(strict_types=1);

namespace Tests\Unit\Budget;

use App\Services\BudgetService;
use CodeIgniter\Test\CIUnitTestCase;
use DateTime;

/**
 * Credit repayment schedules (dashboard, budget and alerts pages).
 *
 * Found in the 2026-12-04 audit: due dates drifted past short months
 * (Jan 31 + 1 month = Mar 3), "25/01/2026" parsed as 2028-01-01, and the
 * final row showed a full payment even when less was owed.
 *
 * @internal
 */
final class RepaymentScheduleDatesTest extends CIUnitTestCase
{
    private function schedule(array $account): array
    {
        return (new BudgetService(101))->calculateRepaymentSchedules([$account + [
            'id' => 1, 'bank_name' => 'Card', 'interest_rate' => 0.0,
        ]]);
    }

    public function testMonthEndDueDateDoesNotSkipFebruary(): void
    {
        $rows = $this->schedule(['current_balance' => 400.0, 'payment_due' => 100.0, 'due_date' => '2027-12-31']);

        $this->assertSame(['2028-01-31', '2028-02-29', '2028-03-31', '2028-04-30'], array_column($rows, 'due_date'));
    }

    public function testStrictDateParsing(): void
    {
        $this->assertSame('2026-01-25', BudgetService::parseDueDate('25/01/2026')?->format('Y-m-d'), 'd/m/Y used only when m/d/Y is impossible');
        $this->assertSame('2026-05-01', BudgetService::parseDueDate('05/01/2026')?->format('Y-m-d'), 'm/d/Y first, as before');
        $this->assertSame('2026-01-05', BudgetService::parseDueDate('1/5/2026')?->format('Y-m-d'));
        $this->assertSame('2026-12-01', BudgetService::parseDueDate('2026-12-01')?->format('Y-m-d'));
        $this->assertNull(BudgetService::parseDueDate('2026-02-30'));
        $this->assertNull(BudgetService::parseDueDate('31/31/2026'));
        $this->assertNull(BudgetService::parseDueDate('next tuesday'));
        $this->assertNull(BudgetService::parseDueDate(''));
    }

    public function testFinalPaymentIsOnlyWhatIsOwedAndTotalsAddUp(): void
    {
        $rows = (new BudgetService(101))->calculateRepaymentSchedules([[
            'id' => 2, 'bank_name' => 'Card', 'current_balance' => 1000.0,
            'interest_rate' => 12.0, 'payment_due' => 300.0, 'due_date' => '2026-12-15',
        ]]);

        $this->assertCount(4, $rows);
        $last = end($rows);
        $this->assertSame(0.0, (float) $last['remaining_balance']);
        $this->assertLessThan(300.0, $last['payment_due']);

        $paid     = array_sum(array_column($rows, 'payment_due'));
        $interest = array_sum(array_column($rows, 'interest'));
        $this->assertEqualsWithDelta(1000.0 + $interest, $paid, 0.05, 'payments = principal + interest');
        $this->assertSame('2027-01-15', $rows[0]['due_date']);
    }

    public function testAddMonthsKeepingDay(): void
    {
        $start = new DateTime('2026-01-31');
        $this->assertSame('2026-02-28', BudgetService::addMonthsKeepingDay($start, 1, 31)->format('Y-m-d'));
        $this->assertSame('2026-03-31', BudgetService::addMonthsKeepingDay($start, 2, 31)->format('Y-m-d'));
        $this->assertSame('2026-01-31', $start->format('Y-m-d'), 'start date is not changed');
    }
}
