<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Credit log for The Odds API: one row per call with the credits it cost and
 * what the account had left afterwards. OddsApiBudget reads it to pace the
 * free 500-credit monthly allowance. Additive and reversible.
 */
class CreateSportsOddsCreditsTable extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('bf_sports_odds_credits', false)) {
            return;
        }
        $this->forge->addField([
            'id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'called_at' => ['type' => 'DATETIME'],
            'source'    => ['type' => 'VARCHAR', 'constraint' => 16],
            'sport'     => ['type' => 'VARCHAR', 'constraint' => 8, 'null' => true],
            'cost'      => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'remaining' => ['type' => 'INT', 'constraint' => 11],
            'used'      => ['type' => 'INT', 'constraint' => 11, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('called_at');
        $this->forge->createTable('bf_sports_odds_credits', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('bf_sports_odds_credits', true);
    }
}
