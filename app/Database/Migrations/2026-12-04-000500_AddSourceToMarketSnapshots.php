<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Production's bf_market_snapshots existed before 2026-12-04-000400 (which
 * skips an existing table), so it has no `source` column and may lack
 * `created_at`. Adds whichever is missing. Additive; down() drops only
 * `source`, because `created_at` may be an original column.
 */
class AddSourceToMarketSnapshots extends Migration
{
    private const TABLE = 'bf_market_snapshots';

    public function up(): void
    {
        if (! $this->db->tableExists(self::TABLE, false)) {
            return;
        }
        $have = $this->fields();
        $add  = [];
        if (! in_array('source', $have, true)) {
            $add['source'] = ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true];
        }
        if (! in_array('created_at', $have, true)) {
            $add['created_at'] = ['type' => 'DATETIME', 'null' => true];
        }
        if ($add !== []) {
            $this->forge->addColumn(self::TABLE, $add);
        }
    }

    public function down(): void
    {
        if (! $this->db->tableExists(self::TABLE, false)) {
            return;
        }
        if (in_array('source', $this->fields(), true)) {
            $this->forge->dropColumn(self::TABLE, 'source');
        }
    }

    /**
     * getFieldData(), not fieldExists(): fieldExists() caches per connection.
     *
     * @return list<string>
     */
    private function fields(): array
    {
        return array_map(
            static fn ($f) => is_object($f) ? $f->name : $f['name'],
            $this->db->getFieldData(self::TABLE)
        );
    }
}
