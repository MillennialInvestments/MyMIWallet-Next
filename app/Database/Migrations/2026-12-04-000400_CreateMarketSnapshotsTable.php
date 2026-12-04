<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Latest-price rows written by `research:data:compile` and read by
 * MarketDataFreshnessService (alerts, research reports). The code has always
 * used this table but no migration created it. Additive and reversible.
 */
class CreateMarketSnapshotsTable extends Migration
{
    private const TABLE = 'bf_market_snapshots';

    public function up(): void
    {
        if ($this->db->tableExists(self::TABLE, false)) {
            return;
        }
        $this->forge->addField([
            'id'         => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'symbol'     => ['type' => 'VARCHAR', 'constraint' => 20],
            'price'      => ['type' => 'DECIMAL', 'constraint' => '18,6', 'null' => true],
            'source'     => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['symbol', 'created_at'], false, false, 'idx_market_snapshots_symbol_created');
        $this->forge->createTable(self::TABLE, true);
    }

    public function down(): void
    {
        $this->forge->dropTable(self::TABLE, true);
    }
}
