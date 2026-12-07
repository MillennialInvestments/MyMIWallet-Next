<?php
// ---------------------------------------------
// Time Configurations (fixed & safe)
// ---------------------------------------------
$current_year = (int) date('Y');
$today = new DateTime('today');

$thisMonthStart = new DateTime($today->format('Y-m-01'));
$sixMonthsAgoDT = (clone $thisMonthStart)->modify('-6 months');
$sixMonthsAheadDT = (clone $thisMonthStart)->modify('+6 months');
$nextMonthKey   = $nextMonthKey ?? date('Y-m', strtotime('first day of next month'));

$last_year = $current_year - 1;
$next_year = $current_year + 1;

$current_date = $today->format('m/d/Y');
$last_year_date = $today->format("m/d/{$last_year}");
$next_year_date = $today->format("m/d/{$next_year}");

$end_of_year_dt = new DateTime("{$current_year}-12-31");
$interval = $today->diff($end_of_year_dt);
$daysLeft = (int) $interval->format('%a');
$weeksLeft = (int) floor($daysLeft / 7);
$monthsLeft = ((int)$interval->y * 12) + (int)$interval->m;

// ---------------------------------------------
// Budget Variables
// ---------------------------------------------
if (isset($debug) && (int)$debug === 1) {
    log_message('debug', 'Budget\index L23 - $userBudget Array: ' . (print_r($userBudget ?? [], true)));
}

$userBudget = \App\Services\BudgetService::ensureUserBudgetShape($userBudget ?? null);

$userBudgetRecords = !empty($userBudgetRecords) && is_array($userBudgetRecords)
    ? $userBudgetRecords
    : ($userBudget['userBudgetRecords'] ?? []);

$userActiveBudgetRecords = !empty($userActiveBudgetRecords) && is_array($userActiveBudgetRecords)
    ? $userActiveBudgetRecords
    : ($userBudget['userActiveBudgetRecords'] ?? []);
$thisMonthsIncome               = $userBudget['thisMonthsIncome'];
$thisMonthsIncomeFMT            = $userBudget['thisMonthsIncomeFMT'];
$thisMonthsExpense              = $userBudget['thisMonthsExpense'];
$thisMonthsExpenseFMT           = $userBudget['thisMonthsExpenseFMT'];
$thisMonthsSurplus              = $userBudget['thisMonthsSurplus'];
$thisMonthsSurplusFMT           = $userBudget['thisMonthsSurplusFMT'];
$thisMonthsInvestments          = $userBudget['thisMonthsInvestments'];
$thisMonthsInvestmentsFMT       = $userBudget['thisMonthsInvestmentsFMT'];
$thisMonthsInvestmentsSplitFMT  = $userBudget['thisMonthsInvestmentsSplitFMT'];

$lastMonthsIncomeFMT            = $userBudget['lastMonthsIncomeFMT'];
$lastMonthsExpense              = $userBudget['lastMonthsExpense'];
$lastMonthsExpenseFMT           = $userBudget['lastMonthsExpenseFMT'];
$lastMonthsSurplusFMT           = $userBudget['lastMonthsSurplusFMT'];
$lastMonthsInvestmentsFMT       = $userBudget['lastMonthsInvestmentsFMT'];

$nextMonthsIncomeFMT            = $userBudget['nextMonthsIncomeFMT'];
$nextMonthsExpense              = $userBudget['nextMonthsExpense'];
$nextMonthsExpenseFMT           = $userBudget['nextMonthsExpenseFMT'];
$nextMonthsSurplusFMT           = $userBudget['nextMonthsSurplusFMT'];
$nextMonthsInvestmentsFMT       = $userBudget['nextMonthsInvestmentsFMT'];

$totalIncomeFMT                 = $userBudget['totalIncomeFMT'];
$totalExpense                   = $userBudget['totalExpense'];
$totalExpenseFMT                = $userBudget['totalExpenseFMT'];
$totalSurplusFMT                = $userBudget['totalSurplusFMT'];
$totalInvestmentsFMT            = $userBudget['totalInvestmentsFMT'];

$checkingSummary                = $userBudget['checkingSummary'];
$checkingSummaryFMT             = $userBudget['checkingSummaryFMT'];
$incomeYTDSummaryFMT            = $userBudget['incomeYTDSummaryFMT'];
$expenseYTDSummaryFMT           = $userBudget['expenseYTDSummaryFMT'];

$creditLimit                    = $userBudget['creditLimit'];
$creditLimitFMT                 = $userBudget['creditLimitFMT'];
$creditAvailable                = $userBudget['creditAvailable'];
$creditAvailableFMT             = $userBudget['creditAvailableFMT'];

$debtSummary                    = $userBudget['debtSummary'];
$debtSummaryFMT                 = $userBudget['debtSummaryFMT'];
$investSummary                  = $userBudget['investSummary'];
$investSummaryFMT               = $userBudget['investSummaryFMT'];

$totalAccountBalance            = $userBudget['totalAccountBalance'];
$totalAccountBalanceFMT         = $userBudget['totalAccountBalanceFMT'];

$initialBankBalance             = $initialBankBalance ?? ($userBudget['initialBankBalance'] ?: $totalAccountBalance);
$initialBankBalanceFMT          = $initialBankBalanceFMT ?? $userBudget['initialBankBalanceFMT'];
$initialBankBalanceAsOf         = $initialBankBalanceAsOf ?? ($asOf ?? date('Y-m-d'));

$monthlySavingsPercentage       = 0.3;
$monthlySavingsPercentageFMT    = number_format($monthlySavingsPercentage * 100, 0) . '%';

$allViewData = array(
    'beta' => $siteSettings->beta ?? 0,
    'debug' => $siteSettings->debug ?? 0,
    'investmentOperations' => $siteSettings->investmentOperations ?? 0,
    'stage' => $siteSettings->stage ?? '',
    'cuID' => $cuID ?? null,
    'userBudgetRecords' => $userBudgetRecords,
    'userActiveBudgetRecords' => $userActiveBudgetRecords,
    'monthlySavingsPercentageFMT' => $monthlySavingsPercentageFMT,
    'checkingSummaryFMT' => $checkingSummaryFMT,
    'incomeYTDSummaryFMT' => $incomeYTDSummaryFMT,
    'expenseYTDSummaryFMT' => $expenseYTDSummaryFMT,
    'thisMonthsIncomeFMT' => $thisMonthsIncomeFMT,
    'thisMonthsExpense' => $thisMonthsExpense,
    'thisMonthsExpenseFMT' => $thisMonthsExpenseFMT,
    'thisMonthsSurplusFMT' => $thisMonthsSurplusFMT,
    'thisMonthsInvestmentsFMT' => $thisMonthsInvestmentsFMT,
    'thisMonthsInvestmentsSplitFMT' => $thisMonthsInvestmentsSplitFMT,
    'lastMonthsIncomeFMT' => $lastMonthsIncomeFMT,
    'lastMonthsExpense' => $lastMonthsExpense,
    'lastMonthsExpenseFMT' => $lastMonthsExpenseFMT,
    'lastMonthsSurplusFMT' => $lastMonthsSurplusFMT,
    'lastMonthsInvestmentsFMT' => $lastMonthsInvestmentsFMT,
    'nextMonthsIncomeFMT' => $nextMonthsIncomeFMT,
    'nextMonthsExpense' => $nextMonthsExpense,
    'nextMonthsExpenseFMT' => $nextMonthsExpenseFMT,
    'nextMonthsSurplusFMT' => $nextMonthsSurplusFMT,
    'nextMonthsInvestmentsFMT' => $nextMonthsInvestmentsFMT,
    'totalIncomeFMT' => $totalIncomeFMT,
    'totalExpense' => $totalExpense,
    'totalExpenseFMT' => $totalExpenseFMT,
    'totalSurplusFMT' => $totalSurplusFMT,
    'totalInvestmentsFMT' => $totalInvestmentsFMT,
    'checkingSummary' => $checkingSummary,
    'checkingSummaryFMT' => $checkingSummaryFMT,
    'creditLimit' => $creditLimit,
    'creditLimitFMT' => $creditLimitFMT,
    'creditAvailable' => $creditAvailable,
    'creditAvailableFMT' => $creditAvailableFMT,
    'debtSummary' => $debtSummary,
    'debtSummaryFMT' => $debtSummaryFMT,
    'investSummary' => $investSummary,
    'investSummaryFMT' => $investSummaryFMT,
    'currentBalances' => $currentBalances ?? [],
    'availableBalances' => $availableBalances ?? [],
    'repaymentSchedules' => $repaymentSchedules ?? [],
    'repaymentSummary' => $repaymentSummary ?? [],
    'initialBankBalance' => $initialBankBalance,
    'initialBankBalanceFMT' => $initialBankBalanceFMT,
    'initialBankBalanceAsOf' => $initialBankBalanceAsOf,
    'asOf' => $asOf ?? null,
    'totalAccountBalance' => $totalAccountBalance,
    'totalAccountBalanceFMT' => $totalAccountBalanceFMT,
    'userAgent' => $userAgent ?? null,
);
$setupStatus = $setupStatus ?? [];
$setupPrefs = $setupPrefs ?? [];
$showSetupBanner = ! empty($setupStatus)
    && ! ($setupStatus['overall_complete'] ?? false)
    && ! ($setupPrefs['dismiss_all'] ?? false)
    && ! ($setupPrefs['dismiss_budget'] ?? false)
    && ($setupStatus['missing']['budget'] ?? false);
?>
<div>
<!-- <div class="alert alert-info mt-3" data-budget-session-note>Budget data requires a logged-in session. If you're in Incognito or blocked third-party cookies, sign in again in a normal window.</div> -->
<style <?= $nonce['style'] ?? '' ?>>
    @media only screen and (max-width: 768px) {
        #userBudgetingDatatable_filter { padding-top: 1rem; text-align: left; }
    }
    .nk-order-ovwg-data.income { border-color: #8ff0d6; }
    .nk-order-ovwg-data.expenses { border-color: #e85347; }
    .nk-order-ovwg-data.surplus { border-color: #84b8ff; }
    .nk-order-ovwg-data.investments { border-color: #f4bd0e; }
    .nk-order-ovwg-data .amount { font-size: 1.25rem; font-weight: 700; }
    .statusRed { color: #e85347; font-weight: 600; }
    #budgetTopRowWrap,
    #budgetControlCenterCol,
    #budgetOverviewCol {
        transition: all 0.25s ease-in-out;
    }
    .budget-layout-toolbar .btn {
        margin-bottom: 0;
    }

    .budget-layout-toolbar .col-lg-8 {
        padding-top: 0.15rem;
    }

    @media (max-width: 991.98px) {
        .budget-layout-toolbar .col-lg-8 {
            padding-top: 0;
        }
    }
</style>
<?php if ($showSetupBanner): ?>
<div class="alert alert-info d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4" data-setup-banner="budget">
    <div>
        <strong>Continue setup</strong>
        <div class="small text-muted">Add income and expenses to unlock your budget overview.</div>
    </div>
    <button class="btn btn-primary dynamicModalLoader" data-formtype="Setup" data-endpoint="continueSetup" data-accountid="budget">Continue setup</button>
</div>
<?php endif; ?>
<?php
$debug = (int) ($siteSettings->debug ?? 0);

$segment3 = (isset($uri) && count($uri->getSegments()) >= 3) ? $uri->getSegment(3) : null;
$searchQuery = $segment3;

if ($debug === 1) {
    log_message('debug', 'Budget\\index View - Search Segment: ' . var_export($segment3, true));
    log_message('debug', 'Budget\\index View - Initial userActiveBudgetRecords Count: ' . count($userActiveBudgetRecords));
}

// Optional search filter by text/month name
if (!empty($searchQuery)) {
    $searchQueryLower = strtolower($searchQuery);
    $monthMap = [
        'january' => 1, 'february' => 2, 'march' => 3,
        'april' => 4, 'may' => 5, 'june' => 6,
        'july' => 7, 'august' => 8, 'september' => 9,
        'october' => 10, 'november' => 11, 'december' => 12
    ];
    $searchMonthNumber = $monthMap[$searchQueryLower] ?? null;

    $filteredUserActiveBudgetRecords = array_values(array_filter($userActiveBudgetRecords, function($record) use ($searchQueryLower, $searchMonthNumber) {        return (
            stripos($record['name'] ?? '', $searchQueryLower) !== false ||
            stripos($record['source_type'] ?? '', $searchQueryLower) !== false ||
            stripos($record['designated_date'] ?? '', $searchQueryLower) !== false ||
            (isset($record['month']) && (int)$record['month'] === $searchMonthNumber)
        );
    }));

    if ($debug === 1) {
        log_message('debug', 'Budget\\index View - Enhanced Filtered Count: ' . count($filteredUserActiveBudgetRecords));
        log_message('debug', 'Budget\\index View - Enhanced Filtered Records: ' . print_r(array_slice($filteredUserActiveBudgetRecords, 0, 5), true));
    }
}

// Helper for signed math (income vs expense)
if (!function_exists('miw_is_outflow')) {
    function miw_is_outflow(array $record): bool {
        $type = strtolower(trim($record['account_type'] ?? ($record['type'] ?? '')));
        if ($type !== '') {
            $outflowTypes = ['expense','debt','loan','liability','bill','payment'];
            if (in_array($type, $outflowTypes, true)) { return true; }
            $inflowTypes = ['income','salary','wages','paycheck','bonus','deposit','refund','rebate','self-employment'];
            if (in_array($type, $inflowTypes, true)) { return false; }
        }
        $src = strtolower($record['source_type'] ?? '');
        if (preg_match('/salary|income|wage|paycheck|bonus|deposit|refund|rebate|self-?employment/', $src)) {
            return false;
        }
        return true;
    }
}
$renderUserActiveBudgetRecords = $filteredUserActiveBudgetRecords ?? $userActiveBudgetRecords;

$allViewData['userBudgetRecords'] = $userBudgetRecords;
$allViewData['userActiveBudgetRecords'] = $renderUserActiveBudgetRecords;
?>
<?php if (!empty($searchQuery)): ?>
    <!-- SEARCH MODE ONLY VIEW -->
    <div class="card card-bordered">
        <div class="card-inner">
            <!-- <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="title">Search Budget Records</h6>
                <div class="input-group" style="max-width: 300px;">
                    <input type="text" class="form-control" id="searchInputField" value="<?= esc($searchQuery) ?>" placeholder="Search budget..." />
                    <button class="btn btn-primary" id="redirectSearchBtn">Search</button>
                </div>
            </div> -->

            <div class="table-responsive">
                <table class="table table-striped" id="userBudgetingDatatable">
                    <thead>
                        <tr>
                            <th>Due Date</th>
                            <th>Account</th>
                            <th>Source</th>
                            <th>Amount</th>
                            <th>Subtotal</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $sum = 0.0;
                        foreach ($renderUserActiveBudgetRecords as $account):
                            $accountDate = DateTime::createFromFormat('m/d/Y', $account['designated_date'] ?? '');
                            $formattedDate = $accountDate ? $accountDate->format('F jS, Y') : 'Invalid Date';

                            $amount = (float) ($account['net_amount'] ?? 0);
                            $delta = miw_is_outflow($account) ? -$amount : $amount;
                            $sum += $delta;

                            $displaySum = $sum >= 0
                                ? '$' . number_format($sum, 2)
                                : '<span class="statusRed">-$' . number_format(abs($sum), 2) . '</span>';

                            $accountPaidStatus = !empty($account['paid'])
                                ? ''
                                : '<a href="' . site_url('Budget/Status/Paid/' . $account['id']) . '"><i class="icon ni ni-check-thick"></i></a>';
                        ?>
                            <tr>
                                <td data-order="<?= $accountDate ? $accountDate->format('Y-m-d') : '' ?>">
                                    <?= $formattedDate ?>
                                </td>
                                <td><a href="<?= site_url('Budget/Details/' . $account['id']) ?>"><?= esc($account['name'] ?? '') ?></a></td>
                                <td><?= esc($account['source_type'] ?? '') ?></td>
                                <td>$<?= number_format($amount, 2) ?></td>
                                <td><?= $displaySum ?></td>
                                <td>
                                    <?= $accountPaidStatus ?>
                                    <a href="<?= site_url('Budget/Edit/' . $account['id']) ?>"><i class="icon ni ni-edit"></i></a>
                                    <a href="<?= site_url('Budget/Copy/' . $account['id']) ?>"><i class="icon ni ni-copy"></i></a>
                                    <a href="<?= site_url('Budget/Delete-Account/' . $account['id']) ?>" class="text-red"><i class="icon ni ni-trash"></i></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script <?= $nonce['script'] ?? '' ?>>

    // Safe DataTables init for search table
    document.addEventListener('DOMContentLoaded', function () {
      var el = document.getElementById('userBudgetingDatatable');
      if (!el) return;

      var options = {
        paging: true,
        searching: true,
        ordering: true,
        order: [[0,'asc']],
        lengthMenu: [[25, 50, 100, 500, -1], [25, 50, 100, 500, "All"]],
        info: true
      };

      if (window.jQuery && jQuery.fn && jQuery.fn.DataTable) {
        if (!jQuery.fn.dataTable.isDataTable(el)) {
          initDataTableSafe(jQuery(el),options);
        }
      } else if (typeof window.DataTable === 'function') {
        if (!el.classList.contains('dt-initialized')) {
          new DataTable(el, options);
          el.classList.add('dt-initialized');
        }
      } else {
        console.warn('DataTables (jQuery or 2.x) is not loaded on this page.');
      }
    });
    </script>

<?php else: ?>
    <!-- DEFAULT FULL PAGE VIEW -->
    <!-- <div class="d-flex flex-wrap gap-2 mb-5">
        <div class="btn-group" role="group" aria-label="This month quick links">
            <a class="btn btn-primary" href="<?= site_url('Budget/This-Month'); ?>">This Month (All)</a>
            <a class="btn btn-outline-success" href="<?= site_url('Budget/This-Month/Income'); ?>">Income</a>
            <a class="btn btn-outline-danger" href="<?= site_url('Budget/This-Month/Expense'); ?>">Expenses</a>
        </div>
        <div class="btn-group" role="group" aria-label="Forecast quick links">
            <a class="btn btn-outline-primary" href="<?= site_url('Budget/Forecast'); ?>">Forecast</a>
        </div>
        <div class="btn-group" role="group" aria-label="Last month quick links">
            <a class="btn btn-outline-primary" href="<?= site_url('Budget/Last-Month'); ?>">Last Month (All)</a>
            <a class="btn btn-outline-success" href="<?= site_url('Budget/Last-Month/Income'); ?>">Income</a>
            <a class="btn btn-outline-danger" href="<?= site_url('Budget/Last-Month/Expense'); ?>">Expenses</a>
        </div>
        <div class="btn-group" role="group" aria-label="Next month quick links">
            <?php
                $nextMonthKey = $nextMonthKey ?? date('Y-m', strtotime('first day of next month'));
                $nextMonthUrl = $nextMonthUrl ?? site_url('Budget/Next-Month/' . $nextMonthKey);
            ?>
            <a class="btn btn-outline-primary" href="<?= $nextMonthUrl; ?>">Next Month (All)</a>
            <a class="btn btn-outline-success" href="<?= $nextMonthUrl . '/Income'; ?>">Income</a>
            <a class="btn btn-outline-danger" href="<?= $nextMonthUrl . '/Expense'; ?>">Expenses</a>
        </div>
    </div> -->
    <?php if (!empty($userAgent) && method_exists($userAgent, 'isBrowser') && $userAgent->isBrowser()): ?>
    <div class="nk-block d-none d-sm-block mb-2 budget-layout-toolbar">
        <div class="card card-bordered">
            <div class="card-inner py-2">
                <div class="row gy-2 align-items-start">
                    <div class="col-lg-4">
                        <div class="pe-lg-3">
                            <h6 class="mb-0">Layout Options</h6>
                            <small class="text-muted d-block mt-1">Control what is visible above the budget table.</small>
                        </div>
                    </div>

                    <div class="col-lg-8 d-flex justify-content-lg-end">
                        <div class="d-flex flex-wrap gap-2 justify-content-lg-end">
                            <button type="button" class="btn btn-outline-primary btn-xs" id="toggleBudgetTopRowBtn">
                                Hide Top Row
                            </button>
                            <button type="button" class="btn btn-outline-primary btn-xs" id="toggleBudgetControlCenterBtn">
                                Hide Command Center
                            </button>
                            <button type="button" class="btn btn-outline-primary btn-xs" id="toggleBudgetOverviewBtn">
                                Hide Overview Chart
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-xs" id="resetBudgetLayoutBtn">
                                Reset Layout
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="nk-block d-none d-sm-block" id="budgetTopRowWrap">
        <div class="row" id="budgetTopRow">
            <div class="my-sm-3" id="budgetControlCenterCol">
                <?= view('UserModule\Views\Budget\index\control_center', $allViewData); ?>
            </div>
            <div class="my-sm-3" id="budgetOverviewCol">
                <?= view('UserModule\Views\Budget\index\overview_chart', $allViewData); ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div id="budgeting-monthly-financial-overview"></div>

    <!-- <div class="nk-block">
        <div class="row">
            <div class="col-sm-12 col-md-12 my-sm-3">
                <div class="card card-bordered">
                    <div class="card-inner">
                        <div class="d-flex justify-content-between align-items-center">
                            <h6 class="title mb-0">Search Budget Records</h6>
                            <div class="input-group" style="max-width: 300px;">
                                <input
                                    type="text"
                                    class="form-control"
                                    id="searchInputField"
                                    value="<?= esc($searchQuery ?? '') ?>"
                                    placeholder="Search budget..."
                                />
                                <button class="btn btn-primary" id="redirectSearchBtn" type="button">Search</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div> -->
    <div class="nk-block pt-0">
        <div class="row">
            <div class="col-sm-12 col-md-12 my-sm-3">
                <?php
                if (!empty($userAgent) && method_exists($userAgent, 'isMobile') && $userAgent->isMobile()) {
                    echo view('UserModule\Views\Budget\index\mobile_table', $allViewData);
                } elseif (!empty($userAgent) && method_exists($userAgent, 'isBrowser') && $userAgent->isBrowser()) {
                    echo view('UserModule\Views\Budget\index\browser_table', $allViewData);
                } else {
                    echo view('UserModule\Views\Budget\index\browser_table', $allViewData);
                }
                ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="modal" id="bulkActionModal">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Bulk Actions</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <p class="text-muted" id="budgetBulkAvailability">Bulk actions are unavailable. Manage individual budget records using their existing account controls.</p>
                <button type="button" class="btn btn-primary" disabled aria-describedby="budgetBulkAvailability">Mark as Paid</button>
                <button type="button" class="btn btn-danger" disabled aria-describedby="budgetBulkAvailability">Delete</button>
            </div>
        </div>
    </div>
</div>
<div class="modal" id="addAccountModal">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Budget Account</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <a href="#" class="btn btn-success mb-2 dynamicModalLoader" data-formtype="Budget" data-endpoint="Add" data-category="Income" data-accountid="<?= esc($cuID); ?>">Add Income</a>
                <a href="#" class="btn btn-danger mb-2 dynamicModalLoader" data-formtype="Budget" data-endpoint="Add" data-category="Expense" data-accountid="<?= esc($cuID); ?>">Add Expense</a>
                <a href="<?= site_url('Budget/Add/Debt'); ?>" class="btn btn-warning mb-2">Add Debt</a>
                <a href="<?= site_url('Budget/Add/Investment'); ?>" class="btn btn-info mb-2">Add Investment</a>
            </div>
        </div>
    </div>
</div>
<script <?= $nonce['script'] ?? '' ?>>
document.addEventListener('DOMContentLoaded', function () {
    var searchBtn = document.getElementById('redirectSearchBtn');
    var searchInput = document.getElementById('searchInputField');
    var searchBaseUrl = "<?= rtrim(site_url('Budget/Search'), '/') ?>/";
    var budgetUrl = "<?= site_url('Budget') ?>";

    function runBudgetSearch() {
        var val = (searchInput && searchInput.value ? searchInput.value : '').trim();

        if (val !== '') {
            window.location.href = searchBaseUrl + encodeURIComponent(val);
        } else {
            window.location.href = budgetUrl;
        }
    }

    if (searchBtn) {
        searchBtn.addEventListener('click', function (e) {
            e.preventDefault();
            runBudgetSearch();
        });
    }

    if (searchInput) {
        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                runBudgetSearch();
            }
        });
    }
});
</script>
<?php if (!empty($userAgent) && method_exists($userAgent, 'isBrowser') && $userAgent->isBrowser()): ?>
<script <?= $nonce['script'] ?? '' ?>>
document.addEventListener('DOMContentLoaded', function () {
    const STORAGE_KEY = 'budget_layout_preferences_v1';

    const topRowWrap = document.getElementById('budgetTopRowWrap');
    const controlCol = document.getElementById('budgetControlCenterCol');
    const overviewCol = document.getElementById('budgetOverviewCol');

    const toggleTopRowBtn = document.getElementById('toggleBudgetTopRowBtn');
    const toggleControlBtn = document.getElementById('toggleBudgetControlCenterBtn');
    const toggleOverviewBtn = document.getElementById('toggleBudgetOverviewBtn');
    const resetLayoutBtn = document.getElementById('resetBudgetLayoutBtn');

    if (!topRowWrap || !controlCol || !overviewCol) {
        return;
    }

    function getDefaultState() {
        return {
            topRowHidden: false,
            controlHidden: false,
            overviewHidden: false
        };
    }

    function loadState() {
        try {
            const raw = localStorage.getItem(STORAGE_KEY);
            if (!raw) return getDefaultState();
            return Object.assign(getDefaultState(), JSON.parse(raw));
        } catch (e) {
            return getDefaultState();
        }
    }

    function saveState(state) {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
    }

    function applyColClasses(state) {
        controlCol.className = 'my-sm-3';
        overviewCol.className = 'my-sm-3';

        const controlVisible = !state.controlHidden;
        const overviewVisible = !state.overviewHidden;

        controlCol.style.display = controlVisible ? '' : 'none';
        overviewCol.style.display = overviewVisible ? '' : 'none';
        topRowWrap.style.display = state.topRowHidden ? 'none' : '';

        if (state.topRowHidden) {
            return;
        }

        if (controlVisible && overviewVisible) {
            controlCol.classList.add('d-none', 'd-md-block', 'col-md-12', 'col-xl-3');
            overviewCol.classList.add('d-none', 'd-sm-block', 'col-md-12', 'col-xl-9');
        } else if (controlVisible && !overviewVisible) {
            controlCol.classList.add('d-none', 'd-md-block', 'col-md-12', 'col-xl-12');
        } else if (!controlVisible && overviewVisible) {
            overviewCol.classList.add('d-none', 'd-sm-block', 'col-md-12', 'col-xl-12');
        }
    }

    function updateButtonLabels(state) {
        if (toggleTopRowBtn) {
            toggleTopRowBtn.textContent = state.topRowHidden ? 'Show Top Row' : 'Hide Top Row';
        }
        if (toggleControlBtn) {
            toggleControlBtn.textContent = state.controlHidden ? 'Show Command Center' : 'Hide Command Center';
        }
        if (toggleOverviewBtn) {
            toggleOverviewBtn.textContent = state.overviewHidden ? 'Show Overview Chart' : 'Hide Overview Chart';
        }
    }

    function applyState(state) {
        applyColClasses(state);
        updateButtonLabels(state);
        saveState(state);
    }

    let state = loadState();
    applyState(state);

    if (toggleTopRowBtn) {
        toggleTopRowBtn.addEventListener('click', function () {
            state.topRowHidden = !state.topRowHidden;

            if (!state.topRowHidden && state.controlHidden && state.overviewHidden) {
                state.overviewHidden = false;
            }

            applyState(state);
        });
    }

    if (toggleControlBtn) {
        toggleControlBtn.addEventListener('click', function () {
            state.controlHidden = !state.controlHidden;

            if (state.controlHidden && state.overviewHidden) {
                state.topRowHidden = true;
            } else if (state.topRowHidden && (!state.controlHidden || !state.overviewHidden)) {
                state.topRowHidden = false;
            }

            applyState(state);
        });
    }

    if (toggleOverviewBtn) {
        toggleOverviewBtn.addEventListener('click', function () {
            state.overviewHidden = !state.overviewHidden;

            if (state.controlHidden && state.overviewHidden) {
                state.topRowHidden = true;
            } else if (state.topRowHidden && (!state.controlHidden || !state.overviewHidden)) {
                state.topRowHidden = false;
            }

            applyState(state);
        });
    }

    if (resetLayoutBtn) {
        resetLayoutBtn.addEventListener('click', function () {
            state = getDefaultState();
            applyState(state);
        });
    }
});
</script>
<?php endif; ?>