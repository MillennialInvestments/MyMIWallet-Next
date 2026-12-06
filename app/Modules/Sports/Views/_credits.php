<?php
/**
 * One line on how many free Odds API credits are left this month.
 *
 * @var array|null $credits OddsApiBudget::status()
 */
use App\Modules\Sports\Libraries\OddsApiBudget;

$line = is_array($credits ?? null) ? OddsApiBudget::summary($credits) : null;
if ($line === null) {
    return;
}
$cls = in_array($credits['level'], ['out', 'low', 'ahead'], true) ? 'text-warning-emphasis' : 'text-muted';
?>
<p class="small <?= $cls ?> mb-2" id="sports-odds-credits"><?= esc($line) ?></p>
