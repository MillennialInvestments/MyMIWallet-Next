<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * One row per league feed (NBA, SOCCER_EPL, SOCCER_UCL, NCAAF): which source
 * last loaded it, how many rows, and when. The league pages use it to show
 * the source line instead of the demo banner. Additive and reversible.
 */
class CreateSportsFeedRunsTable extends Migration
{
    private const TABLE = 'bf_sports_feed_runs';

    public function up(): void
    {
        if ($this->db->tableExists(self::TABLE, false)) {
            return;
        }
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'feed'        => ['type' => 'VARCHAR', 'constraint' => 32],
            'provider'    => ['type' => 'VARCHAR', 'constraint' => 32],
            'attribution' => ['type' => 'VARCHAR', 'constraint' => 160],
            'row_count'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'ran_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('feed', 'uq_sports_feed_runs_feed');
        $this->forge->createTable(self::TABLE, true);
    }

    public function down(): void
    {
        $this->forge->dropTable(self::TABLE, true);
    }
}
