<?php
/**
 * Shared Top-Level Header & Navigation Bar for MyMI Sports & Betting Analytics Hub.
 *
 * @var string $activeTab 'nfl'|'nba'|'predictions'|'leaderboard'|'onramp'|'tracker'|'odds'|'calculators'|'settings'
 * @var string|null $pageTitle
 * @var string|null $pageSubtitle
 * @var string|null $notice
 */
$activeTab ??= 'nfl';
$notice ??= session()->getFlashdata('sports_notice');
$disclaimer = \App\Modules\Sports\Libraries\SportsPropsService::DISCLAIMER;
?>
<div class="mb-4" id="sports-hub-header">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 mb-1 fw-bold"><?= esc($pageTitle ?? 'MyMI Sports & Prediction Intelligence Hub') ?></h1>
            <p class="text-muted mb-0"><?= esc($pageSubtitle ?? 'Player prop splits, prediction market odds, bet tracking and calculators.') ?></p>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-2 mt-md-0">
            <a href="<?= site_url('My-Predictions') ?>" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-graph-up me-1"></i> My Predictions
            </a>
            <a href="<?= site_url('My-Bets') ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-journal-check me-1"></i> My Bets
            </a>
            <a href="<?= site_url('My-Predictions/Leaderboard') ?>" class="btn btn-sm btn-outline-warning text-dark">
                <i class="bi bi-trophy me-1"></i> Leaderboard
            </a>
            <a href="<?= site_url('My-Bets/Calculators') ?>" class="btn btn-sm btn-outline-info">
                <i class="bi bi-calculator me-1"></i> Calculators
            </a>
        </div>
    </div>

    <!-- Educational & Regulatory Disclaimer Alert -->
    <div class="alert alert-warning py-2 px-3 small d-flex align-items-center mb-3" role="note">
        <i class="bi bi-shield-exclamation me-2 fs-5 text-warning"></i>
        <div><?= esc($disclaimer) ?> MyMI does not take bets or real-money orders. Prediction markets here are paper trading with virtual credits.</div>
    </div>

    <?php
    // Which league pages run on real feeds and which still show demo data.
    // $feed (optional) narrows it: SOCCER_EPL / SOCCER_UCL, NCAAF / NCAAB.
    $league = ['nba' => 'NBA', 'mlb' => 'MLB', 'nhl' => 'NHL', 'soccer' => 'SOCCER_EPL', 'college' => 'NCAAF'][$activeTab] ?? null;
    if ($league !== null):
        $league = isset($feed) && is_string($feed) && $feed !== '' ? strtoupper($feed) : $league;
        $src = (new \App\Modules\Sports\Libraries\SportsPropsService(db_connect()))->leagueSource($league);
    ?>
        <?php if ($src['is_demo']): ?>
            <div class="alert alert-light border sports-demo-banner py-2 px-3 small mb-3" role="note" id="sports-demo-banner">
                <strong>Demo data.</strong> The players and numbers on this page are examples, not real stats<?= $league === 'NCAAB' ? ' (no college basketball feed is connected yet)' : ', until the first daily pull from the live feed finishes' ?>. Don't use them for real decisions.
            </div>
        <?php else: ?>
            <p class="small text-muted mb-2" id="sports-source-line"><?= esc($src['attribution']) ?>. Updated every morning.</p>
        <?php endif; ?>
    <?php endif; ?>

    <?php if (is_string($notice) && $notice !== ''): ?>
        <div class="alert alert-info py-2 px-3 alert-dismissible fade show" role="status" id="sports-notice">
            <i class="bi bi-info-circle me-1"></i> <?= esc($notice) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Main Navigation Tabs -->
    <ul class="nav nav-tabs border-bottom mb-3 sports-tabs-scroll" id="sports-main-tabs">
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'todays_sgps' ? 'active fw-bold' : 'text-secondary' ?>" href="<?= site_url('My-Bets/Todays-SGPs') ?>">
                <i class="bi bi-stars me-1 text-success"></i> Today's SGPs
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'nfl' ? 'active fw-bold' : 'text-secondary' ?>" href="<?= site_url('MyMISports/NFL') ?>">
                <i class="bi bi-trophy me-1"></i> NFL
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'nba' ? 'active fw-bold' : 'text-secondary' ?>" href="<?= site_url('MyMISports/NBA') ?>">
                <i class="bi bi-dribbble me-1"></i> NBA
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'mlb' ? 'active fw-bold' : 'text-secondary' ?>" href="<?= site_url('MyMISports/MLB') ?>">
                <i class="bi bi-baseball me-1"></i> MLB
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'nhl' ? 'active fw-bold' : 'text-secondary' ?>" href="<?= site_url('MyMISports/NHL') ?>">
                <i class="bi bi-snow me-1"></i> NHL
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'soccer' ? 'active fw-bold' : 'text-secondary' ?>" href="<?= site_url('MyMISports/Soccer') ?>">
                <i class="bi bi-globe me-1"></i> Soccer
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'college' ? 'active fw-bold' : 'text-secondary' ?>" href="<?= site_url('MyMISports/College') ?>">
                <i class="bi bi-mortarboard me-1"></i> College
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'sgp' ? 'active fw-bold' : 'text-secondary' ?>" href="<?= site_url('My-Bets/SGP') ?>">
                <i class="bi bi-diagram-3-fill me-1 text-danger"></i> SGP Engine
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'value_finder' ? 'active fw-bold' : 'text-secondary' ?>" href="<?= site_url('My-Bets/Value-Finder') ?>">
                <i class="bi bi-radar me-1 text-warning"></i> +EV Radar
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'predictions' ? 'active fw-bold' : 'text-secondary' ?>" href="<?= site_url('My-Predictions') ?>">
                <i class="bi bi-lightning-charge-fill me-1 text-primary"></i> My Predictions
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'leaderboard' ? 'active fw-bold' : 'text-secondary' ?>" href="<?= site_url('My-Predictions/Leaderboard') ?>">
                <i class="bi bi-star-fill me-1 text-warning"></i> Leaderboard
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'tracker' ? 'active fw-bold' : 'text-secondary' ?>" href="<?= site_url('My-Bets') ?>">
                <i class="bi bi-wallet2 me-1"></i> My Bets
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'odds' ? 'active fw-bold' : 'text-secondary' ?>" href="<?= site_url('My-Bets/Odds') ?>">
                <i class="bi bi-graph-up-arrow me-1"></i> Line Shopping
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'calculators' ? 'active fw-bold' : 'text-secondary' ?>" href="<?= site_url('My-Bets/Calculators') ?>">
                <i class="bi bi-calculator me-1"></i> +EV Calculators
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'settings' ? 'active fw-bold' : 'text-secondary' ?>" href="<?= site_url('My-Bets/Settings') ?>">
                <i class="bi bi-sliders me-1"></i> Settings &amp; BYOK
            </a>
        </li>
    </ul>
</div>
