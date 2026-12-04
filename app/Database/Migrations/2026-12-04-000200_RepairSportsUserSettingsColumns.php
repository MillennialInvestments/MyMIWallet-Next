<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

require_once __DIR__ . '/2026-11-27-000700_CreateSportsSoccerCollegeAndQuantTables.php';
require_once __DIR__ . '/2026-11-28-000400_CreateSportsPaperTradingAndScannerTables.php';

/**
 * On staging, 2026-11-27-000700 and 2026-11-28-000400 were recorded as applied
 * before the tables they extend existed (bf_sports_user_settings and
 * bf_sports_prediction_orders come from 000400 and 000500). Both skip quietly
 * when a table is missing, so the model-weight columns, paper_balance_credits
 * and is_paper_trade were never added. Settings save then failed with
 * "Unknown column 'quant_form_weight'" and sports:markets failed on
 * is_paper_trade.
 *
 * This runs both again, in order. Each only adds what is missing, so on a
 * database that is already complete it changes nothing.
 */
class RepairSportsUserSettingsColumns extends Migration
{
    public function up(): void
    {
        $this->db->resetDataCache();
        (new CreateSportsSoccerCollegeAndQuantTables($this->forge))->up();
        $this->db->resetDataCache();
        (new CreateSportsPaperTradingAndScannerTables($this->forge))->up();
        $this->db->resetDataCache();
    }

    /** Nothing to undo: the columns belong to the two earlier migrations, whose down() removes them. */
    public function down(): void
    {
    }
}
