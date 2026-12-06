<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Game lines (moneyline, spread, total) from The Odds API for NFL, NBA, NHL
 * and college basketball, plus each game's model projection. Used by the
 * Today's SGPs page. Additive and reversible; analytics only.
 */
class CreateSportsGameLinesTables extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('bf_sports_games', false)) {
            $this->forge->addField([
                'id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'sport'          => ['type' => 'VARCHAR', 'constraint' => 8],
                'event_id'       => ['type' => 'VARCHAR', 'constraint' => 64],
                'home_team'      => ['type' => 'VARCHAR', 'constraint' => 80],
                'away_team'      => ['type' => 'VARCHAR', 'constraint' => 80],
                'commence_time'  => ['type' => 'DATETIME', 'null' => true],
                'proj_home'      => ['type' => 'DECIMAL', 'constraint' => '6,2', 'null' => true],
                'proj_away'      => ['type' => 'DECIMAL', 'constraint' => '6,2', 'null' => true],
                'updated_at'     => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['sport', 'event_id'], 'uq_sports_games_event');
            $this->forge->addKey('commence_time');
            $this->forge->createTable('bf_sports_games', true);
        }
        if (! $this->db->tableExists('bf_sports_game_lines', false)) {
            $this->forge->addField([
                'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'sport'       => ['type' => 'VARCHAR', 'constraint' => 8],
                'event_id'    => ['type' => 'VARCHAR', 'constraint' => 64],
                'bookmaker'   => ['type' => 'VARCHAR', 'constraint' => 32],
                'market'      => ['type' => 'VARCHAR', 'constraint' => 16],
                'point'       => ['type' => 'DECIMAL', 'constraint' => '6,1', 'null' => true],
                'home_price'  => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'away_price'  => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'fetched_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['sport', 'event_id', 'bookmaker', 'market'], 'uq_sports_game_lines');
            $this->forge->createTable('bf_sports_game_lines', true);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('bf_sports_game_lines', true);
        $this->forge->dropTable('bf_sports_games', true);
    }
}
