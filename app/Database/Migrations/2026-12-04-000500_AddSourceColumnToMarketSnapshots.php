<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Ensures pre-existing bf_market_snapshots tables receive the `source` column
 * required by `research:data:compile` (2026-12-04-000400 skipped existing tables).
 * Additive, idempotent, and reversible.
 */
class AddSourceColumnToMarketSnapshots extends Migration
{
    private const TABLE = 'bf_market_snapshots';

    public function up(): void
    {
        if (! $this->db->tableExists(self::TABLE, false)) {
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

            return;
        }

        $columns = array_map(
            static fn ($f): string => strtolower((string) (is_object($f) ? ($f->name ?? '') : ($f['name'] ?? ''))),
            $this->db->getFieldData(self::TABLE)
        );

        if (! in_array('source', $columns, true)) {
            $this->forge->addColumn(self::TABLE, [
                'source' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 32,
                    'null'       => true,
                    'after'      => 'price',
                ],
            ]);
        }
    }

    public function down(): void
    {
        if (! $this->db->tableExists(self::TABLE, false)) {
            return;
        }

        $columns = array_map(
            static fn ($f): string => strtolower((string) (is_object($f) ? ($f->name ?? '') : ($f['name'] ?? ''))),
            $this->db->getFieldData(self::TABLE)
        );

        if (in_array('source', $columns, true)) {
            $this->forge->dropColumn(self::TABLE, 'source');
        }
    }
}
