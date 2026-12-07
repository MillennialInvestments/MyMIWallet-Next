<?php
// echo '<script <?= $nonce['script'] ?? '' 
//     console.log("userInvestment Array: " + ' . (print_r($userInvestments, true)) . '
// </script>'; 
// log_message('debug', 'Investments\index L2 - $investDashboard Array: ' . (print_r($investDashboard, true)));
// $account_activated = $userAssessment['account_activated'] == 1 ? 'Yes' : 'No';
// $account_informationStatus = $userAssessment['account_information'] == 'Yes' ? 'Completed' : 'Pending';
// $kyc_verifiedStatus = $userAssessment['kyc_verified'] == 'Yes' ? 'Completed' : 'Pending';
// $features_activatedStatus = $userAssessment['features_activated'] == 'Yes' ? 'Completed' : 'Pending';
// $financial_assessmentStatus = $userAssessment['financial_assessment'] == 'Yes' ? 'Completed' : 'Pending';
// $banking_accountsStatus = $userAssessment['banking_accounts'] == 'Yes' ? 'Completed' : 'Pending';
// $banking_walletsStatus = $userAssessment['banking_wallets'] == 'Yes' ? 'Completed' : 'Pending';
// $last_banking_updateStatus = $userAssessment['last_banking_update'] == 'Yes' ? 'Completed' : 'Pending';
// $banking_integrationStatus = $userAssessment['banking_integration'] == 'Yes' ? 'Completed' : 'Pending';
// $credit_summaryStatus = $userAssessment['credit_summary'] == 'Yes' ? 'Completed' : 'Pending';
// $credit_walletsStatus = $userAssessment['credit_wallets'] == 'Yes' ? 'Completed' : 'Pending';
// $last_credit_updateStatus = $userAssessment['last_credit_update'] == 'Yes' ? 'Completed' : 'Pending';
// $credit_integrationStatus = $userAssessment['credit_integration'] == 'Yes' ? 'Completed' : 'Pending';
// $debt_summaryStatus = $userAssessment['debt_summary'] == 'Yes' ? 'Completed' : 'Pending';
// $debt_walletsStatus = $userAssessment['debt_wallets'] == 'Yes' ? 'Completed' : 'Pending';
// $last_debt_updateStatus = $userAssessment['last_debt_update'] == 'Yes' ? 'Completed' : 'Pending';
// $debt_integrationStatus = $userAssessment['debt_integration'] == 'Yes' ? 'Completed' : 'Pending';
// $investment_assessmentStatus = $userAssessment['investment_assessment'] == 'Yes' ? 'Completed' : 'Pending';
// $investment_walletsStatus = $userAssessment['investment_wallets'] == 'Yes' ? 'Completed' : 'Pending';
// $last_investment_updateStatus = $userAssessment['last_investment_update'] == 'Yes' ? 'Completed' : 'Pending';
// $brokerage_integrationStatus = $userAssessment['brokerage_integration'] == 'Yes' ? 'Completed' : 'Pending';
// $risk_assessmentStatus = $userAssessment['risk_assessment'] == 'Yes' ? 'Completed' : 'Pending';
// $financial_goalsStatus = $userAssessment['financial_goals'] == 'Yes' ? 'Completed' : 'Pending';
// $time_horizonStatus = $userAssessment['time_horizon'] == 'Yes' ? 'Completed' : 'Pending';
// $financial_ratingStatus = $userAssessment['financial_rating'] == 'Yes' ? 'Completed' : 'Pending';
// $investment_experienceStatus = $userAssessment['investment_experience'] == 'Yes' ? 'Completed' : 'Pending';
// $investment_knowledgeStatus = $userAssessment['investment_knowledge'] == 'Yes' ? 'Completed' : 'Pending';
// $market_sentimentStatus = $userAssessment['market_sentiment'] == 'Yes' ? 'Completed' : 'Pending';
// $investment_availabilityStatus = $userAssessment['investment_availability'] == 'Yes' ? 'Completed' : 'Pending';
// // log_message('debug', 'Investments\index L31 - $userInvestments Array: ' . (print_r($userInvestments, true)));
$investmentOverview = $userInvestments['investmentOverview'] ?? []; 
$forecastConfig = config('MyMIForecasting');
helper('premium');
$forecastAnalyticsAllowed = false;
try {
    $forecastAnalyticsAllowed = premium_feature_enabled('investments.analytics', (int) ($cuID ?? 0));
} catch (\Throwable $e) {
    log_message('warning', 'Investments dashboard premium eligibility could not be resolved.');
}
$showHeatmap = $forecastAnalyticsAllowed && ($forecastConfig->features['confidenceHeatmaps'] ?? false);
$showAccuracy = $forecastAnalyticsAllowed && ($forecastConfig->features['accuracyTracking'] ?? false);
$heatmapTimeframes = $forecastConfig->heatmap['timeframes'] ?? ['5m', '15m', '1h'];
$heatmapWindow = (string) ($forecastConfig->heatmap['defaultWindow'] ?? '6h');
$heatmapWindowMinutes = 360;
if (preg_match('/^(\d+)([mhd])$/i', $heatmapWindow, $windowParts) === 1) {
    $heatmapWindowMinutes = max(1, min(1440, (int) $windowParts[1] * ['m' => 1, 'h' => 60, 'd' => 1440][strtolower($windowParts[2])]));
}
// log_message('debug', 'Investments\index L33 - $investmentOverview Array: ' . (print_r($investmentOverview, true)));
$subViewData = [
    'beta' => $beta,
    'assetOperations' => $siteSettings->assetOperations ?? 0,
    'investmentOperations' => $siteSettings->investmentOperations ?? 0,
    'cuID' => $cuID,
    'cuEmail' => $cuEmail,
    'cuUsername' => $cuUsername,
    // 'userAssessment' => $userAssessment,
    // 'account_informationStatus' => $account_informationStatus,
    // 'kyc_verifiedStatus' => $kyc_verifiedStatus,
    // 'features_activatedStatus' => $features_activatedStatus,
    // 'financial_assessmentStatus' => $financial_assessmentStatus,
    // 'banking_accountsStatus' => $banking_accountsStatus,
    // 'banking_walletsStatus' => $banking_walletsStatus,
    // 'last_banking_updateStatus' => $last_banking_updateStatus,
    // 'banking_integrationStatus' => $banking_integrationStatus,
    // 'credit_summaryStatus' => $credit_summaryStatus,
    // 'credit_walletsStatus' => $credit_walletsStatus,
    // 'last_credit_updateStatus' => $last_credit_updateStatus,
    // 'credit_integrationStatus' => $credit_integrationStatus,
    // 'debt_summaryStatus' => $debt_summaryStatus,
    // 'debt_walletsStatus' => $debt_walletsStatus,
    // 'last_debt_updateStatus' => $last_debt_updateStatus,
    // 'debt_integrationStatus' => $debt_integrationStatus,
    // 'investment_assessmentStatus' => $investment_assessmentStatus,
    // 'investment_walletsStatus' => $investment_walletsStatus,
    // 'last_investment_updateStatus' => $last_investment_updateStatus,
    // 'brokerage_integrationStatus' => $brokerage_integrationStatus,
    // 'risk_assessmentStatus' => $risk_assessmentStatus,
    // 'financial_goalsStatus' => $financial_goalsStatus,
    // 'time_horizonStatus' => $time_horizonStatus,
    // 'financial_ratingStatus' => $financial_ratingStatus,
    // 'investment_experienceStatus' => $investment_experienceStatus,
    // 'investment_knowledgeStatus' => $investment_knowledgeStatus,
    // 'market_sentimentStatus' => $market_sentimentStatus,
    // 'investment_availabilityStatus' => $investment_availabilityStatus,
    'investDashboard' => $investDashboard,
    'investmentOverview' => $userInvestments['investmentOverview'] ?? [],
    'userInvestmentRecords' => $userInvestments['userInvestmentRecords'] ?? [],
    'activeInvestments' => $userInvestments['activeInvestments'] ?? [],
    'totalUserInvestments' => $userInvestments['totalUserInvestments'] ?? [],
    'totalTradeValue' => $userInvestments['totalTradeValue'] ?? [],
    'totalTradeValueSum' => $userInvestments['totalTradeValueSum'] ?? [],
    'totalAssetValueSum' => $userInvestments['totalAssetValueSum'] ?? [],
    'totalLastTradeValueSum' => $userInvestments['totalLastTradeValueSum'] ?? [],
    'totalAnnualTradeValueSum' => $userInvestments['totalAnnualTradeValueSum'] ?? [],
    'totalAnnualTradePerformance' => $userInvestments['totalAnnualTradePerformance'] ?? [],
    'thisMonthTradePerformance' => $userInvestments['thisMonthTradePerformance'] ?? [],
    'lastMonthTradePerformance' => $userInvestments['lastMonthTradePerformance'] ?? [],
    'totalTradeCount' => $userInvestments['totalTradeCount'] ?? [],
    'totalActiveTradeCount' => $userInvestments['totalActiveTradeCount'] ?? [],
    'totalUserAssetsValue' => $userInvestments['totalUserAssetsValue'] ?? [],
    'totalUserAssetsCount' => $userInvestments['totalUserAssetsCount'] ?? [],
    'totalUserAssetPerformance' => $userInvestments['totalUserAssetPerformance'] ?? [],
    'totalMonthlyTradesCount' => $userInvestments['totalMonthlyTradesCount'] ?? [],
    'totalAssetCount' => $userInvestments['totalAssetCount'] ?? [],
    'totalGrowth' => $userInvestments['totalGrowth'] ?? [],
    'topPerformers' => $userInvestments['investmentOverview']['topInvestmentPerformers'] ?? [],
    'topLosers' => $userInvestments['investmentOverview']['topInvestmentLosers'] ?? [],
    'userCurrentAnnualValue' => $userInvestments['userCurrentAnnualValue'] ?? [],
    'userCurrentAnnualPerformance' => $userInvestments['userCurrentAnnualPerformance'] ?? [],
    'userCurrentAnnualTarget' => $userInvestments['userCurrentAnnualTarget'] ?? [],
    'userTopGainers' => $userInvestments['userTopGainers'] ?? [],
    'userTopGainer' => $userInvestments['userTopGainer'] ?? [],
    'userTopLosers' => $userInvestments['userTopLosers'] ?? [],
    'userTopLoser' => $userInvestments['userTopLoser'] ?? [],
    'userWatchlist' => $userInvestments['userWatchlist'] ?? [],
    'economicData' => $investDashboard['economicData'] ?? [],
    'squeezeRadar' => $squeezeRadar ?? [],
];
$investmentPartialData = is_array($subViewData ?? null) ? $subViewData : [];
$actionCenterData      = $investmentPartialData['actionCenter'] ?? $investmentPartialData;
if (!is_array($actionCenterData)) {
    $actionCenterData = [];
}

$actionCenterData['userInvestments'] = $actionCenterData['userInvestments'] ?? [];
$actionCenterData['riskTools']       = $actionCenterData['riskTools']       ?? [];
$actionCenterData['insights']        = $actionCenterData['insights']        ?? [];
?>

<?php if ($forecastAnalyticsAllowed): ?>
<div class="nk-block">
    <div class="card card-bordered">
        <div class="card-inner">
            <div class="card-title-group align-start mb-3">
                <div class="card-title">
                    <h6 class="subtitle">Forecast Intelligence</h6>
                    <span class="text-soft">Confidence snapshots, accuracy tracking, and manual refresh controls. The confidence API does not return separate timeframe values.</span>
                </div>
            </div>
            <ul class="nav nav-tabs mb-3" id="forecastTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="forecast-heatmap-tab" data-bs-toggle="tab" data-bs-target="#forecast-heatmap-pane" type="button" role="tab">Heatmap</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="forecast-accuracy-tab" data-bs-toggle="tab" data-bs-target="#forecast-accuracy-pane" type="button" role="tab">Accuracy</button>
                </li>
            </ul>
            <div class="tab-content">
                <div class="tab-pane fade show active" id="forecast-heatmap-pane" role="tabpanel">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
                        <div class="small text-soft" id="investmentsHeatmapStatus">Loading heatmap…</div>
                        <div class="d-flex gap-2 align-items-center">
                            <select id="investmentsHeatmapTimeframe" class="form-select form-select-sm">
                                <option value="5m">5m</option>
                                <option value="10m">10m</option>
                            </select>
                            <button class="btn btn-sm btn-outline-primary" type="button" id="investmentsHeatmapRefresh">Refresh</button>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm" id="investmentsHeatmapTable">
                            <thead>
                                <tr>
                                    <th>Ticker</th>
                                    <th>Confidence</th>
                                    <th>Direction</th>
                                    <th>Updated</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="tab-pane fade" id="forecast-accuracy-pane" role="tabpanel">
                    <div class="row g-gs">
                        <div class="col-lg-6">
                            <div class="border rounded-3 p-3 h-100">
                                <h6 class="mb-2">Hit Rate by Timeframe</h6>
                                <canvas id="forecastAccuracyChart" height="180"></canvas>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <div class="border rounded-3 p-3 h-100">
                                <h6 class="mb-2">Rolling Hit Rate</h6>
                                <div class="d-flex justify-content-between mb-2">
                                    <div>
                                        <div class="text-soft small">7d</div>
                                        <div class="fw-bold" id="forecastRolling7d">--%</div>
                                    </div>
                                    <div>
                                        <div class="text-soft small">30d</div>
                                        <div class="fw-bold" id="forecastRolling30d">--%</div>
                                    </div>
                                    <div>
                                        <div class="text-soft small">Last Eval</div>
                                        <div class="fw-bold" id="forecastAccuracyUpdated">--</div>
                                    </div>
                                </div>
                                <div class="small text-soft">Confidence → Accuracy</div>
                                <ul class="list-unstyled mb-0" id="forecastConfidenceBuckets"></ul>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <div class="border rounded-3 p-3 h-100">
                                <h6 class="mb-2">Top Performing Tickers</h6>
                                <table class="table table-sm mb-0" id="forecastTopTickers">
                                    <thead>
                                        <tr>
                                            <th>Ticker</th>
                                            <th class="text-end">Hit Rate</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <div class="border rounded-3 p-3 h-100">
                                <h6 class="mb-2">Worst Performing Tickers</h6>
                                <table class="table table-sm mb-0" id="forecastWorstTickers">
                                    <thead>
                                        <tr>
                                            <th>Ticker</th>
                                            <th class="text-end">Hit Rate</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php else: ?>
<div class="nk-block">
    <div class="card card-bordered">
        <div class="card-inner">
            <h6 class="subtitle">Forecast Intelligence</h6>
            <p class="text-soft mb-2">Forecast analytics require an eligible membership.</p>
            <a href="<?= esc(site_url('Memberships'), 'attr') ?>">View membership options</a>
        </div>
    </div>
</div>
<?php endif; ?>

<style <?= $nonce['style'] ?? '' ?>>
@media only screen and (max-width: 768px) {
    #userBudgetingDatatable_filter {
        padding-top: 1rem;
        text-align: left;
    }
}
.nk-order-ovwg-data.income {
    border-color: #8ff0d6;
}
.nk-order-ovwg-data.expenses {
    border-color: #e85347;
}
.nk-order-ovwg-data.surplus {
    border-color: #84b8ff;
}
.nk-order-ovwg-data.investments {
    border-color: #f4bd0e;
}
.nk-order-ovwg-data .amount {
    font-size: 1.25rem;
    font-weight: 700;
}
</style>
<!-- <div id="investment-dashboard">
    <div id="action-center">Loading Action Center...</div>
    <div id="month-to-month">Loading Month-to-Month Performance...</div>
    <div id="investment-tools">Loading Investment Tools...</div>
    <div id="investment-insights">Loading Insights...</div>
</div> -->

<div class="nk-block">
    <div class="g-gs row">
        <div class="col-md-12 col-xl-3">
            <?php echo view('UserModule\Views\Investments\index\Action_Center', $actionCenterData); ?>
        </div>
        <div class="col-md-12 col-xl-9">
            <?php echo view('UserModule\Views\Investments\index\Month_to_Month', $investmentPartialData); ?>
        </div>
        <?php if ($showHeatmap): ?>
        <div class="col-12">
            <div class="card card-bordered">
                <div class="card-inner">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                        <div>
                            <h6 class="subtitle mb-1">Confidence Heatmap</h6>
                            <div class="text-soft small">Toggle to reveal available confidence snapshots. Individual timeframe values are not supplied by the current endpoint.</div>
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="investmentsHeatmapToggle">
                                <label class="form-check-label" for="investmentsHeatmapToggle">Show Confidence Heatmap</label>
                            </div>
                            <span class="badge bg-danger">0-40</span>
                            <span class="badge bg-warning text-dark">41-65</span>
                            <span class="badge bg-success">66-100</span>
                        </div>
                    </div>
                    <div class="mt-3" id="investmentsHeatmapContainer" hidden>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle text-center" id="investmentsToggleHeatmapTable">
                                <thead>
                                    <tr>
                                        <th class="text-start">Ticker</th>
                                        <th>Confidence</th>
                                        <th>Direction</th>
                                        <th>Updated</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td colspan="4" class="text-soft">Toggle heatmap to load cached data.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="small text-soft" id="investmentsToggleHeatmapStatus">Heatmap idle.</div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <?php if ($showAccuracy): ?>
        <div class="col-12">
            <div class="card card-bordered">
                <div class="card-inner">
                    <div class="card-title-group align-start mb-2">
                        <div class="card-title">
                            <h6 class="subtitle">Forecast Accuracy Tracking</h6>
                            <span class="text-soft">Rolling accuracy, direction bias, and confidence correlation.</span>
                        </div>
                        <div class="card-tools">
                            <span class="badge bg-outline-primary">Admin-only (soon)</span>
                        </div>
                    </div>
                    <ul class="nav nav-tabs nav-tabs-sm" id="forecastAccuracyTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="accuracy-summary-tab" data-bs-toggle="tab" data-bs-target="#accuracy-summary" type="button" role="tab">Rolling Stats</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="accuracy-timeframe-tab" data-bs-toggle="tab" data-bs-target="#accuracy-timeframe" type="button" role="tab">By Timeframe</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="accuracy-direction-tab" data-bs-toggle="tab" data-bs-target="#accuracy-direction" type="button" role="tab">By Direction</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="accuracy-confidence-tab" data-bs-toggle="tab" data-bs-target="#accuracy-confidence" type="button" role="tab">Confidence vs Accuracy</button>
                        </li>
                    </ul>
                    <div class="tab-content pt-3" id="forecastAccuracyContent">
                        <div class="tab-pane fade show active" id="accuracy-summary" role="tabpanel">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="border rounded p-3 h-100">
                                        <div class="text-soft small">Rolling 7-Day</div>
                                        <div class="fw-semibold" id="accuracyRolling7">--</div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="border rounded p-3 h-100">
                                        <div class="text-soft small">Rolling 30-Day</div>
                                        <div class="fw-semibold" id="accuracyRolling30">--</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="tab-pane fade" id="accuracy-timeframe" role="tabpanel">
                            <ul class="list-group list-group-sm" id="accuracyByTimeframe">
                                <li class="list-group-item text-soft">Loading timeframe accuracy...</li>
                            </ul>
                        </div>
                        <div class="tab-pane fade" id="accuracy-direction" role="tabpanel">
                            <ul class="list-group list-group-sm" id="accuracyByDirection">
                                <li class="list-group-item text-soft">Loading direction accuracy...</li>
                            </ul>
                        </div>
                        <div class="tab-pane fade" id="accuracy-confidence" role="tabpanel">
                            <ul class="list-group list-group-sm" id="accuracyConfidenceCorrelation">
                                <li class="list-group-item text-soft">Loading confidence correlation...</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <div class="col-md-12 col-xl-3">
            <div class="nk-block nk-block-lg">
                <div class="row g-gs">
                    <!-- Active Trades Section -->
                    <div class="col-lg-12">
                        <div class="economic-data">
                            <?php echo view('UserModule\Views\Investments\index\Investment_Calendar', $investmentPartialData); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-12 col-xl-9">
            <div class="investment-insights">
                <?php echo view('UserModule\Views\Investments\index\Insights', $investmentPartialData); ?>
            </div>
        </div>
        <?php if ($cuRole <= 2) { ?>
        <div class="col-md-12">
            <div class="investment-insights">
                <?php // echo view('UserModule\Views\Investments\index\Insights', $investmentPartialData); ?>
            </div>
        </div>
        <?php }; ?>
        <?php if ($siteSettings->stage > 5) : ?>
        <div class="col-md-12 col-xl-3">
            <div class="nk-block nk-block-lg">
                <div class="row g-gs">
                    <!-- Active Trades Section -->
                    <div class="col-lg-12">
                        <div class="investment-insights">
                            <?php echo view('UserModule\Views\Investments\index\MyMI_News', $investmentPartialData); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-12 col-xl-9">
            <div class="nk-block nk-block-lg">
                <div class="row g-gs">
                    <!-- Active Trades Section -->
                    <div class="col-lg-6">
                        <div class="investment-insights">
                            <?php echo view('UserModule\Views\Investments\index\My_Performance', $investmentPartialData); ?>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="investment-insights">
                            <?php echo view('UserModule\Views\Investments\index\My_Alerts', $investmentPartialData); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-12 col-xl-3">
            <div class="nk-block nk-block-lg">
                <div class="row g-gs">
                    <!-- Active Trades Section -->
                    <div class="col-lg-12">
                        <div class="investment-insights">
                            <?php echo view('UserModule\Views\Investments\index\Economic_Data', $investmentPartialData); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-12 col-xl-9">
            <div class="nk-block nk-block-lg">
                <div class="row g-gs">
                    <!-- Active Trades Section -->
                    <div class="col-lg-6">
                        <div class="investment-insights">
                            <?php echo view('UserModule\Views\Investments\index\Stock_Overview', $investmentPartialData); ?>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="investment-insights">
                            <?php echo view('UserModule\Views\Investments\index\Crypto_Overview', $investmentPartialData); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($forecastAnalyticsAllowed): ?>
<script <?= $nonce['script'] ?? '' ?>>
document.addEventListener('DOMContentLoaded', () => {
    const heatmapToggle = document.getElementById('investmentsHeatmapToggle');
    const heatmapContainer = document.getElementById('investmentsHeatmapContainer');
    const heatmapTable = document.getElementById('investmentsToggleHeatmapTable');
    const heatmapStatus = document.getElementById('investmentsToggleHeatmapStatus');

    const renderHeatmap = (payload) => {
        if (!heatmapTable) return;
        const tbody = heatmapTable.querySelector('tbody');
        tbody.replaceChildren();
        const entries = Object.entries(payload);
        if (!entries.length) {
            const cell = tbody.insertRow().insertCell();
            cell.colSpan = 4;
            cell.textContent = 'No confidence snapshots available.';
        }
        entries.slice(0, 15).forEach(([ticker, snapshot]) => {
            const row = tbody.insertRow();
            const confidence = snapshot?.confidence;
            const valid = typeof confidence === 'number' && Number.isFinite(confidence);
            [ticker, valid ? confidence + '%' : '—', snapshot?.direction ?? '—', snapshot?.updated_at ?? '—'].forEach(value => {
                row.insertCell().textContent = String(value);
            });
        });
        if (heatmapStatus) heatmapStatus.textContent = entries.length ? 'Confidence snapshots loaded.' : 'No confidence snapshots available.';
    };

    const loadHeatmap = async () => {
        if (!heatmapTable) {
            return;
        }
        if (heatmapStatus) {
            heatmapStatus.textContent = 'Loading heatmap...';
        }
        try {
            const response = await fetch(`/API/Investments/getConfidenceHeatmap?timeframe=all&window=<?= $heatmapWindowMinutes ?>`);
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const json = await response.json();
            if (json?.status !== 'success' || !json.data || typeof json.data !== 'object') throw new Error('Unexpected heatmap response');
            renderHeatmap(json.data);
        } catch (error) {
            console.error('Heatmap load failed', error);
            if (heatmapStatus) {
                heatmapStatus.textContent = 'Heatmap unavailable.';
            }
        }
    };

    if (heatmapToggle && heatmapContainer) {
        heatmapToggle.addEventListener('change', () => {
            heatmapContainer.hidden = !heatmapToggle.checked;
            if (heatmapToggle.checked) {
                loadHeatmap();
            }
        });
    }

    <?php if ($showAccuracy): ?>
    const accuracyRolling7 = document.getElementById('accuracyRolling7');
    const accuracyRolling30 = document.getElementById('accuracyRolling30');
    const accuracyByTimeframe = document.getElementById('accuracyByTimeframe');
    const accuracyByDirection = document.getElementById('accuracyByDirection');
    const accuracyConfidence = document.getElementById('accuracyConfidenceCorrelation');

    const renderAccuracyList = (container, items, formatter) => {
        if (!container) return;
        container.innerHTML = '';
        if (!items || items.length === 0) {
            container.innerHTML = '<li class="list-group-item text-soft">No accuracy data yet.</li>';
            return;
        }
        items.forEach((item) => {
            const li = document.createElement('li');
            li.className = 'list-group-item d-flex justify-content-between align-items-center';
            const [label, value] = formatter(item);
            const text = document.createElement('span');
            text.textContent = label;
            const badge = document.createElement('span');
            badge.className = 'badge bg-outline-primary';
            badge.textContent = value;
            li.append(text, badge);
            container.appendChild(li);
        });
    };

    const loadAccuracy = async () => {
        try {
            const response = await fetch('/API/Investments/getForecastAccuracySummary?days=30');
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const json = await response.json();
            if (json?.status !== 'success' || !json.data || typeof json.data !== 'object') throw new Error('Unexpected accuracy response');
            const data = json.data;
            if (accuracyRolling7) accuracyRolling7.textContent = data.rollingHitRate?.['7d'] == null ? '—' : data.rollingHitRate['7d'] + '%';
            if (accuracyRolling30) accuracyRolling30.textContent = data.rollingHitRate?.['30d'] == null ? '—' : data.rollingHitRate['30d'] + '%';
            const format = item => [String(item.label ?? '—'), String(item.hit_rate ?? '—') + '% (' + String(item.hits ?? '—') + '/' + String(item.total ?? '—') + ')'];
            renderAccuracyList(accuracyByTimeframe, data.accuracyByTimeframe, format);
            renderAccuracyList(accuracyByDirection, data.accuracyByDirection, format);
            renderAccuracyList(accuracyConfidence, data.confidenceBuckets, format);
        } catch (error) {
            console.error('Accuracy load failed', error);
        }
    };

    loadAccuracy();
    <?php endif; ?>
});
</script>

<?php // Dashboard content is rendered by its server-side partials above. ?>
<script <?= $nonce['script'] ?? '' ?>>
document.addEventListener('DOMContentLoaded', function () {
    const heatmapTable = document.getElementById('investmentsHeatmapTable');
    const heatmapStatus = document.getElementById('investmentsHeatmapStatus');
    const heatmapSelect = document.getElementById('investmentsHeatmapTimeframe');
    const heatmapRefresh = document.getElementById('investmentsHeatmapRefresh');
    const accuracyChartEl = document.getElementById('forecastAccuracyChart');
    const rolling7d = document.getElementById('forecastRolling7d');
    const rolling30d = document.getElementById('forecastRolling30d');
    const accuracyUpdated = document.getElementById('forecastAccuracyUpdated');
    const confidenceBuckets = document.getElementById('forecastConfidenceBuckets');
    const topTickersTable = document.querySelector('#forecastTopTickers tbody');
    const worstTickersTable = document.querySelector('#forecastWorstTickers tbody');
    const csrfToken = '<?= csrf_hash(); ?>';

    function badgeClass(confidence) {
        if (confidence >= 75) return 'bg-success';
        if (confidence >= 60) return 'bg-warning';
        if (confidence >= 40) return 'bg-info';
        return 'bg-secondary';
    }

    function openForecastModal(ticker) {
        if (typeof window.dynamicModalLoader === 'function') {
            window.dynamicModalLoader('/Investments/forecastModal/' + ticker);
        } else {
            window.location.href = '/Investments/forecastModal/' + ticker;
        }
    }

    function renderHeatmap(data) {
        if (!heatmapTable) return;
        const tbody = heatmapTable.querySelector('tbody');
        tbody.replaceChildren();
        const entries = Object.entries(data);
        if (!entries.length) {
            const cell = tbody.insertRow().insertCell();
            cell.colSpan = 5;
            cell.textContent = 'No forecast data available.';
        }

        entries.forEach(([ticker, snapshot]) => {
            const row = tbody.insertRow();
            const confidence = snapshot?.confidence;
            row.insertCell().textContent = ticker;
            const confidenceCell = row.insertCell();
            const badge = document.createElement('span');
            const valid = typeof confidence === 'number' && Number.isFinite(confidence);
            badge.className = 'badge ' + (valid ? badgeClass(confidence) : 'bg-secondary');
            badge.textContent = valid ? confidence + '%' : '—';
            confidenceCell.appendChild(badge);
            row.insertCell().textContent = snapshot?.direction ?? '—';
            row.insertCell().textContent = snapshot?.updated_at ?? '—';
            const actionCell = row.insertCell();
            actionCell.className = 'text-end';

            const viewButton = document.createElement('button');
            viewButton.type = 'button';
            viewButton.className = 'btn btn-sm btn-outline-primary me-1';
            viewButton.textContent = 'View Details';
            viewButton.addEventListener('click', () => openForecastModal(ticker));

            const reforecastButton = document.createElement('button');
            reforecastButton.type = 'button';
            reforecastButton.className = 'btn btn-sm btn-outline-warning';
            reforecastButton.textContent = 'Re-Forecast';
            reforecastButton.addEventListener('click', () => reforecastTicker(ticker));
            actionCell.append(viewButton, reforecastButton);
        });
        if (heatmapStatus) heatmapStatus.textContent = entries.length ? 'Confidence snapshots loaded.' : 'No forecast data available.';
    }

    function loadHeatmap() {
        if (!<?= $showHeatmap ? 'true' : 'false' ?> || !heatmapTable) return;
        const timeframe = heatmapSelect?.value || '5m';
        fetch(`/API/Investments/getConfidenceHeatmap?timeframe=${encodeURIComponent(timeframe)}&window=60`)
            .then(resp => {
                if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
                return resp.json();
            })
            .then(json => {
                if (json?.status !== 'success' || !json.data || typeof json.data !== 'object') throw new Error('Unexpected heatmap response');
                renderHeatmap(json.data);
            })
            .catch(() => {
                if (heatmapStatus) {
                    heatmapStatus.textContent = 'Unable to load heatmap.';
                }
            });
    }

    function reforecastTicker(ticker) {
        const timeframe = heatmapSelect?.value || '5m';
        const payload = new URLSearchParams();
        payload.append('ticker', ticker);
        payload.append('timeframes', timeframe);

        fetch('/API/Investments/reforecastTicker', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: payload.toString(),
        })
            .then(resp => {
                if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
                return resp.json();
            })
            .then(() => loadHeatmap())
            .catch(() => {
                if (heatmapStatus) {
                    heatmapStatus.textContent = 'Re-forecast failed.';
                }
            });
    }

    function renderTickerTable(tableBody, rows) {
        if (!tableBody) return;
        tableBody.innerHTML = '';
        (rows || []).forEach(row => {
            const tr = document.createElement('tr');
            const label = tr.insertCell();
            label.textContent = row.label ?? '—';
            const rate = tr.insertCell();
            rate.className = 'text-end';
            rate.textContent = row.hit_rate == null ? '—' : row.hit_rate + '%';
            tableBody.appendChild(tr);
        });
    }

    function renderAccuracySummary(data) {
        if (rolling7d) rolling7d.textContent = data.rollingHitRate?.['7d'] == null ? '—' : data.rollingHitRate['7d'] + '%';
        if (rolling30d) rolling30d.textContent = data.rollingHitRate?.['30d'] == null ? '—' : data.rollingHitRate['30d'] + '%';
        if (accuracyUpdated) accuracyUpdated.textContent = data.lastEvaluatedAt || '--';

        if (confidenceBuckets) {
            confidenceBuckets.innerHTML = '';
            (data.confidenceBuckets || []).forEach(bucket => {
                const li = document.createElement('li');
                li.className = 'd-flex justify-content-between small mb-1';
                const label = document.createElement('span');
                label.textContent = bucket.label ?? '—';
                const rate = document.createElement('span');
                rate.textContent = bucket.hit_rate == null ? '—' : bucket.hit_rate + '%';
                li.append(label, rate);
                confidenceBuckets.appendChild(li);
            });
        }

        renderTickerTable(topTickersTable, data.topTickers);
        renderTickerTable(worstTickersTable, data.worstTickers);

        if (accuracyChartEl && window.Chart) {
            const labels = (data.accuracyByTimeframe || []).map(row => row.label);
            const values = (data.accuracyByTimeframe || []).map(row => row.hit_rate);
            new Chart(accuracyChartEl.getContext('2d'), {
                type: 'bar',
                data: {
                    labels,
                    datasets: [{
                        label: 'Hit Rate',
                        data: values,
                        backgroundColor: '#6576ff',
                    }],
                },
                options: {
                    plugins: { legend: { display: false } },
                    scales: { y: { beginAtZero: true, max: 100 } },
                },
            });
        }
    }

    function loadAccuracySummary() {
        fetch('/API/Investments/getForecastAccuracySummary?days=7')
            .then(resp => {
                if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
                return resp.json();
            })
            .then(json => {
                if (json?.status !== 'success' || !json.data || typeof json.data !== 'object') throw new Error('Unexpected accuracy response');
                renderAccuracySummary(json.data);
            })
            .catch(error => console.error('Accuracy summary load failed', error));
    }

    if (heatmapSelect) {
        heatmapSelect.addEventListener('change', loadHeatmap);
    }
    if (heatmapRefresh) {
        heatmapRefresh.addEventListener('click', loadHeatmap);
    }

    if (<?= $showHeatmap ? 'true' : 'false' ?> && heatmapTable) {
        loadHeatmap();
    }
    if (<?= $showAccuracy ? 'true' : 'false' ?> && accuracyChartEl) {
        loadAccuracySummary();
    }
});
</script>
<?php endif; // forecastAnalyticsAllowed ?>
<?php // Month_to_Month owns its canvas initialization. ?>
       
