<?php
// app/Modules/User/Views/Investments/Add.php
// User Account Information
// log_message('debug', 'Investments\Add L3 - $uri->getSegment(2): ' . $uri->getSegment(4));

// Define the variable based on your application logic
$enableFeatures                         = false; // Set to false if you want to disable features

$addModalTitle                          = $pageTitle;
$configMode                             = $uri->getSegment(2);
$accountType                            = $uri->getSegment(3);
$investType                             = $uri->getSegment(4);
if ($investType === 'addWatchlist') {
    $formType = 'Watchlist';
} else {
    $formType = 'General'; 
}
$controlClass                           = empty($controlClass) ? 'span6' : $controlClass;
$errorClass                             = empty($errorClass) ? ' error' : $errorClass;
// echo '$configMode: ' . $configMode . ' | $accountType: ' . $accountType . ' | $investType: ' . $investType;  
// print_r($_SESSION['allSessionData']['userWallets']);
// $userWallets                    = '';

// $this->mymilogger
//      ->user($cuID) //Set UserID, who created this  Action
//      ->beta($beta) //Set whether in Beta or nto
//      ->type('Investment - ' . $configMode) //Entry type like, Post, Page, Entry
//      ->controller($this->router->fetch_class())
//      ->method($this->router->fetch_method())
//      ->url($this->uri->uri_string())
//      ->full_url(current_url())
//      ->comment('Investment Asset Added') //Token identify Action
//      ->log(); //Add Database Entry
$fieldData = array(
    'enableFeatures'                => $enableFeatures,
    'date'                          => $date,
    'time'                          => $time,
    'hostTime'                      => $hostTime,
    'configMode'                    => $configMode,
    'accountType'                   => $accountType,
    'investType'                    => $investType,
    'controlClass'                  => $controlClass,
    'errorClass'                    => $errorClass,
    'userInvestmentWallets'         => $userInvestmentWallets,
    'subViewFile'                   => $subViewFile,
    'subViewTitle'                  => $subViewTitle,
    'cuID'                          => $cuID,
    'cuEmail'                       => $cuEmail,
    'cuUsername'                    => $cuUsername,
    'investDashboard'               => $investDashboard,
);  
// print_r($fieldData); 
?>
<div class="modal-header">
	<h3 class="modal-title" id="useCoinModalLabel"><?php echo $subViewTitle; ?></h3>
	<button type="button" class="close" data-dismiss="modal" aria-label="Close">
	  <span aria-hidden="true">&times;</span>
	</button>
</div> 
<div class="modal-body">
    <div class="nk-block">    
        <div class="nk-content-body">
            <div class="row">
                <div class="col-12">
                <form class="form-horizontal" id="addInvestmentForm" method="POST">
                    <input type="hidden" name="<?= csrf_token() ?>" value="<?= csrf_hash() ?>">

                    <?php // log_message('debug', 'Investments\Add L65 - $subViewFile: ' . $subViewFile); ?>
                    <fieldset>
                        
                        <input type="hidden" class="form-control" id="user_id" name="user_id" value="<?= $cuID; ?>">
                        <input type="hidden" class="form-control" id="form_type" name="form_type" value="<?= $investType; ?>">
                        <?php if($includeDateTime === 1) : ?>
                        <div class="form-group">
                            <label for="open_date">Open Date</label>
                            <input type="date" id="open_date" name="open_date" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label for="open_time">Open Time</label>
                            <input type="time" id="open_time" name="open_time" class="form-control" required>
                        </div>
                        <?php endif; ?>
                        
                        <?php if($includeWallets === 1) : ?>
                        <div class="form-group">
                            <label for="asset_type">Investment Account</label>
                            <select class="form-control selectpicker" data-live-search="true" id="trading_account" name="trading_account" required>
                                <option value="">Select-A-Wallet</option>
                                <?php 
                                if ($investType === 'addCryptoTrade') { 
                                    log_message('debug', 'Investments\Add L88 - $cuWallets Array: ' . (print_r($cuWallets, true)));
                                    if (!empty($cuCryptoWallets)) { 
                                        foreach ($cuCryptoWallets as $wallet) {
                                            $displayValue = !empty($wallet['nickname']) ? $wallet['broker'] . ' - ' . $wallet['nickname'] : $wallet['broker'];
                                            echo '<option value="' . $wallet['id'] . '">' . htmlspecialchars($displayValue) . '</option>';
                                        }
                                    } else {
                                        foreach ($cuWallets as $wallet) {
                                            if ($wallet['default_wallet'] === 'Yes') {
                                                $displayValue = !empty($wallet['nickname']) ? 'MyMI Wallet - ' . $wallet['nickname'] : $wallet['broker'];
                                                echo '<option value="' . $wallet['id'] . '">' . htmlspecialchars($displayValue) . '</option>';
                                            }
                                        }
                                    }
                                } else {
                                    //log_message('debug', 'Investments\Add\stock_fields L7 - $cuWallets Array: ' . (print_r($cuWallets, true)));
                                    foreach ($cuInvestWallets as $wallet) {
                                        $displayValue = !empty($wallet['nickname']) ? $wallet['broker'] . ' - ' . $wallet['nickname'] : $wallet['broker'];
                                        echo '<option value="' . $wallet['id'] . '">' . htmlspecialchars($displayValue) . '</option>';
                                    }
                                }
                                ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <!-- MUST BE LAST -->
                        <?php if($enableFeatures === true) : ?>
                        <div class="form-group">
                            <label for="symbol_search">Search Symbol</label>
                            <select class="form-control selectpicker" id="symbol_search" name="symbol_search" data-live-search="true" title="Type a company or ticker"></select>
                            <small class="form-text text-soft" id="symbol_search_status"></small>
                        </div>
                        <div class="form-group">
                            <label>-- OR MANUALLY ENTER BELOW --</label>
                        </div>
                        <?php endif; ?>
                        <?php echo view($subViewFile, $fieldData); ?>
                        <div class="form-group pt-3">
                            <div class="col-md-4"></div>
                            <div class="col-12 col-md-8">
                                <div class="row">
                                    <div class="col-6 px-1">
                                        <button type="button" class="btn btn-secondary btn-block" data-dismiss="modal">Cancel</button>
                                    </div>
                                    <div class="col-6 px-1">
                                        <button type="submit" class="btn btn-primary btn-block" id="addNewWalletSubmit">Submit</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </fieldset>                       
                </div>
                <!-- <div class="col-12 col-md-6">
                    <?php // echo view('UserModule\Investments\index\Investment_Tools-sm', $fieldData); ?>
                </div> -->
            </div>        
        </div>
    </div>
</div>
<script <?= $nonce['script'] ?? '' ?>>
$(document).ready(function () {
    $('#trading_account').selectpicker('refresh');
    const enableFeatures = <?php echo json_encode($enableFeatures ?? true); ?>;
    const investmentsUrl = "<?php echo site_url('/Investments'); ?>";
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    if (enableFeatures) {
        // Search as you type: GET /API/Investments/searchTickers (local ticker table,
        // then Alpha Vantage). The old getSymbolsByTradeType route had no handler.
        const searchUrl = "<?= site_url('API/Investments/searchTickers') ?>";
        const quoteUrl  = "<?= site_url('API/Investments/quote') ?>";
        const escapeHtml = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        let searchTimer = null;
        let lastQuery = '';

        function renderSymbolOptions(rows) {
            let options = '';
            (rows || []).forEach((row) => {
                const sym = escapeHtml(row.symbol);
                if (!sym) return;
                const label = row.name ? `${sym} - ${escapeHtml(row.name)}` : sym;
                const ex = row.exchange ? ` (${escapeHtml(row.exchange)})` : '';
                options += `<option value="${sym}">${label}${ex}</option>`;
            });
            $('#symbol_search').html(options).selectpicker('refresh');
            $('#symbol_search_status').text(options ? '' : 'No matches. You can type the symbol below.');
        }

        function populateSymbolSearch(query) {
            query = String(query || '').trim();
            if (query.length < 1 || query === lastQuery) return;
            lastQuery = query;
            $('#symbol_search_status').text('Searching...');
            $.getJSON(searchUrl, { query: query, limit: 15 })
                .done((res) => renderSymbolOptions(res && res.data))
                .fail(() => $('#symbol_search_status').text('Search is unavailable right now. You can type the symbol below.'));
        }

        $(document).on('keyup', '.bootstrap-select .bs-searchbox input', function () {
            if (!$(this).closest('.bootstrap-select').find('#symbol_search').length) return;
            const q = $(this).val();
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => populateSymbolSearch(q), 300);
        });

        function loadQuote(symbol) {
            if (!symbol) return;
            $('#symbol_search_status').text(`Getting ${symbol} price...`);
            $.getJSON(`${quoteUrl}/${encodeURIComponent(symbol)}`)
                .done((res) => {
                    if (res && res.price) {
                        $('#price').val(Number(res.price).toFixed(2)).trigger('input');
                        $('#symbol_search_status').text(`Last price ${Number(res.price).toFixed(2)}. You can edit it.`);
                    } else {
                        $('#symbol_search_status').text('');
                    }
                })
                .fail(() => $('#symbol_search_status').text('No live price found. Enter the price you paid.'));
        }

        $('#symbol_search').on('changed.bs.select', function () {
            const selectedSymbol = $(this).val();
            if (!selectedSymbol) return;
            $('#symbol').val(selectedSymbol);
            loadQuote(selectedSymbol);
        });

        $('#symbol').on('input', function () {
            const manualSymbol = $(this).val().trim();
            if (manualSymbol) {
                $('#symbol_search').selectpicker('val', '');
            }
        });
    }

    window.updateCost = function () {
        let shares = parseFloat($('#shares').val()) || 0;
        let price = parseFloat($('#price').val()) || 0;
        let cost = shares * price;
        $('#cost').val(cost.toFixed(2));
    };

    $('#shares, #price').on('input', window.updateCost);

    $('#saveNewWallet').click(function () {
        $('#addWalletModal').modal('hide');
    });

    // AJAX form submission with redirect
    $('#addInvestmentForm').on('submit', function (e) {
        console.log("Loading Add to Watchlist");
        e.preventDefault();

        const formType = '<?= $formType; ?>'; // Get form type from PHP
        console.log("Form Type:", formType);

        const formData = {
            user_id: $('#user_id').val(),
            trade_type: $('#trade_type').val() || '', // Make sure #trade_type exists in the form
            symbol: $('#symbol').val(),
            shares: $('#shares').val(),
            price: $('#price').val(),
            open_date: $('#open_date').val(),
            open_time: $('#open_time').val(),
            order_status: 'OPENING',
            form_mode: formType
        };
        console.log("formData to be submitted:", formData);

        fetch('<?= site_url('/Investments/Account-Manager'); ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify(formData)
        })
            .then(async response => {
                if (!response.ok) {
                    const errorData = await response.json();
                    console.error('Error response:', errorData);
                    throw new Error('Failed to save the investment. Please try again.');
                }
                return response.json();
            })
            .then(data => {
                if (data.status === 'success') {
                    if (formType === 'Watchlist') {
                        alert(`${formData.symbol} added to Watchlist!`);
                    } else {
                        alert(`Investment for ${formData.symbol} added successfully!`);
                    }
                    window.location.href = investmentsUrl; // Redirect to Investments page
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => console.error('Error:', error));
    });
});
</script>
