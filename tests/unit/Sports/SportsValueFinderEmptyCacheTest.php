<?php

declare(strict_types=1);

namespace Tests\Unit\Sports;

use App\Modules\Sports\Libraries\SportsValueFinderService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * getCachedEdges() refreshed the scan and called itself again whenever the
 * cache had no rows for the requested sport/type. A scan that finds nothing
 * for that filter made it recurse until PHP ran out of memory.
 *
 * @internal
 */
final class SportsValueFinderEmptyCacheTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $db = db_connect();
        $db->query('DROP TABLE IF EXISTS ' . SportsValueFinderService::T_SCANS);
        $db->query('CREATE TABLE ' . SportsValueFinderService::T_SCANS . ' (
            id INTEGER PRIMARY KEY AUTOINCREMENT, scan_type TEXT, sport TEXT, title TEXT,
            legs_json TEXT, fair_odds INTEGER, offered_odds INTEGER, ev_pct REAL,
            star_rating INTEGER, sportsbook TEXT, metadata_json TEXT, expires_at TEXT,
            created_at TEXT, updated_at TEXT
        )');
    }

    protected function tearDown(): void
    {
        db_connect()->query('DROP TABLE IF EXISTS ' . SportsValueFinderService::T_SCANS);
        parent::tearDown();
    }

    public function testEmptyScanRefreshesOnceAndReturnsNoEdges(): void
    {
        $finder = new class (db_connect()) extends SportsValueFinderService {
            public int $refreshes = 0;

            public function scanCorrelatedSgpEdges(?string $sport = null, float $minEvPct = 3.0): array
            {
                return [];
            }

            public function scanArbitrageEdges(): array
            {
                return [];
            }

            public function refreshAndCacheScan(): array
            {
                $this->refreshes++;
                if ($this->refreshes > 3) {
                    throw new \RuntimeException('getCachedEdges() keeps refreshing');
                }

                return parent::refreshAndCacheScan();
            }
        };

        $this->assertTrue($finder->tablesReady());
        $this->assertSame([], $finder->getCachedEdges('NFL', 'sgp'));
        $this->assertSame(1, $finder->refreshes);
    }
}
