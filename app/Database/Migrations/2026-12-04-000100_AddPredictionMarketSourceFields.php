<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Prediction markets now come from the public Polymarket and Kalshi feeds
 * (read-only). These columns keep a link back to the source market, the
 * resolved outcome once the market settles, and when the price was synced.
 * Additive and reversible; nothing is dropped.
 */
class AddPredictionMarketSourceFields extends Migration
{
    private const TABLE = 'bf_sports_prediction_markets';

    public function up(): void
    {
        if (! $this->db->tableExists(self::TABLE, false)) {
            return;
        }
        $have = $this->fields();
        $add = [];
        if (! in_array('source_url', $have, true)) {
            $add['source_url'] = ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true];
        }
        if (! in_array('resolved_outcome', $have, true)) {
            $add['resolved_outcome'] = ['type' => 'VARCHAR', 'constraint' => 8, 'null' => true];
        }
        if (! in_array('synced_at', $have, true)) {
            $add['synced_at'] = ['type' => 'DATETIME', 'null' => true];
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
        $have = $this->fields();
        foreach (['source_url', 'resolved_outcome', 'synced_at'] as $col) {
            if (in_array($col, $have, true)) {
                $this->forge->dropColumn(self::TABLE, $col);
            }
        }
    }

    /** @return list<string> */
    private function fields(): array
    {
        return array_map(
            static fn ($f) => is_object($f) ? $f->name : $f['name'],
            $this->db->getFieldData(self::TABLE)
        );
    }
}
