<?php

declare(strict_types=1);

namespace Tests\Unit\Sports;

use App\Database\Migrations\CreateSportsGameLinesTables;
use App\Database\Migrations\CreateSportsOddsCreditsTable;
use App\Modules\Sports\Libraries\GameLinesService;
use App\Modules\Sports\Libraries\OddsApiBudget;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

require_once APPPATH . 'Database/Migrations/2026-12-06-000100_CreateSportsGameLinesTables.php';
require_once APPPATH . 'Database/Migrations/2026-12-06-000200_CreateSportsOddsCreditsTable.php';

/** Odds API credit log, reserve and monthly pacing (no network). */
final class OddsApiBudgetTest extends CIUnitTestCase
{
    private string $prefix = '';

    /** 2026-12-06 12:00 UTC: 5.5 of December's 31 days gone. */
    private int $now = 1796558400;

    protected function setUp(): void
    {
        parent::setUp();
        $db = Database::connect();
        $this->prefix = $db->getPrefix();
        $db->setPrefix('');
        $db->resetDataCache();
        (new CreateSportsOddsCreditsTable(Database::forge()))->up();
        (new CreateSportsGameLinesTables(Database::forge()))->up();
        $db->resetDataCache();
    }

    protected function tearDown(): void
    {
        try {
            (new CreateSportsOddsCreditsTable(Database::forge()))->down();
            (new CreateSportsGameLinesTables(Database::forge()))->down();
        } finally {
            Database::connect()->setPrefix($this->prefix);
            Database::connect()->resetDataCache();
            parent::tearDown();
        }
    }

    private function budget(?int $now = null): OddsApiBudget
    {
        return new OddsApiBudget(Database::connect(), 500, $now ?? $this->now);
    }

    public function testNowIsTheSixthOfDecember(): void
    {
        $this->assertSame('2026-12-06 12:00:00', gmdate('Y-m-d H:i:s', $this->now));
    }

    public function testNothingLoggedAllowsAndStatusIsUnknown(): void
    {
        $b = $this->budget();
        $this->assertTrue($b->allows(3, 60)['ok']);
        $st = $b->status();
        $this->assertFalse($st['known']);
        $this->assertSame('2027-01-01', $st['resets_on']);
        $this->assertNull(OddsApiBudget::summary($st));
    }

    public function testPaceLimitFollowsTheMonth(): void
    {
        // ceil(500 * 5.5/31) = 89, plus the 120 burst.
        $this->assertSame(209, $this->budget()->paceLimit());
        // Late in the month the limit is the whole allowance.
        $this->assertSame(500, $this->budget(1798588800)->paceLimit()); // 2026-12-30
    }

    public function testRecordsCallsAndReportsSpendBySource(): void
    {
        $b = $this->budget();
        $b->record('gamelines', 'NBA', ['x-requests-remaining' => '440', 'x-requests-used' => '60', 'x-requests-last' => '0']);
        $b->record('gamelines', 'NBA', ['x-requests-remaining' => '437', 'x-requests-used' => '63', 'x-requests-last' => '3']);
        $b->record('refresh', 'NFL', ['x-requests-remaining' => '434', 'x-requests-used' => '66', 'x-requests-last' => '3']);
        $b->record('props', 'NFL', ['x-requests-remaining' => '']); // no header: not logged

        $st = $b->status();
        $this->assertSame(434, $st['remaining']);
        $this->assertSame(66, $st['used']);
        $this->assertSame('ok', $st['level']);
        $this->assertSame(['spent' => 3, 'calls' => 2], $st['by_source']['gamelines']);
        $this->assertSame(['spent' => 3, 'calls' => 1], $st['by_source']['refresh']);
        $this->assertSame('Odds API credits: 434 of 500 left this month, resets Jan 1.', OddsApiBudget::summary($st));
    }

    public function testReserveAndPaceBlockPaidCalls(): void
    {
        $b = $this->budget();
        $b->record('props', 'NFL', ['x-requests-remaining' => '300', 'x-requests-used' => '200', 'x-requests-last' => '3']);
        $this->assertTrue($b->allows(3, 60)['ok']);       // 203 <= 209
        $this->assertSame('monthly_pace', $b->allows(16, 60)['reason']); // 216 > 209
        $this->assertSame('credit_reserve', $b->allows(3, 299)['reason']);
        $b->record('props', 'NFL', ['x-requests-remaining' => '280', 'x-requests-used' => '220', 'x-requests-last' => '20']);
        $this->assertSame('ahead', $b->status()['level']);
    }

    public function testLastMonthsRowsDoNotCount(): void
    {
        $this->budget(1795996800)->record('props', 'NFL', ['x-requests-remaining' => '5', 'x-requests-used' => '495']); // 2026-11-30
        $b = $this->budget();
        $this->assertFalse($b->status()['known']);
        $this->assertTrue($b->allows(3, 60)['ok']);
    }

    public function testLowCreditsShowAWarning(): void
    {
        $b = $this->budget(1798588800);
        $b->record('gamelines', 'NHL', ['x-requests-remaining' => '40', 'x-requests-used' => '460', 'x-requests-last' => '2']);
        $st = $b->status();
        $this->assertSame('low', $st['level']);
        $this->assertStringContainsString('Running low', (string) OddsApiBudget::summary($st));
    }

    public function testGameLinesSkipALeagueWhenOffPaceAndLogTheFreeCall(): void
    {
        $budget = new OddsApiBudget(Database::connect(), 500, time());
        // Pretend the whole allowance is already used up to the pace line.
        Database::connect()->table(OddsApiBudget::TABLE)->insert(['called_at' => gmdate('Y-m-d H:i:s'), 'source' => 'props', 'sport' => 'NFL', 'cost' => 0, 'remaining' => 500 - $budget->paceLimit(), 'used' => $budget->paceLimit()]);
        $paid = 0;
        $svc = new GameLinesService(Database::connect(), 'odds-key', function (string $url) use (&$paid, $budget): array {
            if (str_contains($url, '/odds?')) {
                $paid++;
            }
            $used = $budget->paceLimit();

            return ['status' => 200, 'body' => (string) json_encode(str_contains($url, 'basketball_nba/events?') ? [['id' => 'g1', 'commence_time' => gmdate('Y-m-d\TH:i:s\Z', time() + 7200)]] : []),
                'headers' => ['x-requests-remaining' => (string) (500 - $used), 'x-requests-used' => (string) $used, 'x-requests-last' => '0']];
        }, $budget);
        $r = $svc->fetch(['NBA'], 36, 0);
        $this->assertSame(0, $paid);
        $this->assertSame('skipped: monthly credit pace', $r['nba']);
        $this->assertSame(['spent' => 0, 'calls' => 1], $budget->status()['by_source']['gamelines']);
    }
}
