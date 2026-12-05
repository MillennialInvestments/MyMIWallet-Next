<?php namespace App\Modules\Exchange\Controllers;

use App\Controllers\BaseController;
use Myth\Auth\Authorization\GroupModel;
use Config\{Auth, SiteSettings};
use Config\Services;
use App\Controllers\UserController;
use App\Libraries\{MyMIBudget, MyMICoin, MyMIDashboard, MyMIDexScreener, MyMIExchange, MyMIGold, MyMIMetaMask, MyMIPhantom, MyMIRaydium, MyMISolana, MyMISolflare, MyMITrustWallet, MyMIUser, MyMIWallets, SafeProcess, WebSocketClient};
use App\Models\{AccountsModel, APIModel, ExchangeModel, SolanaModel, TokenModel, UserModel, WalletModel};
use App\Services\{SolanaService};
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\API\RequestTrait;
use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\HTTP\IncomingRequest;

class SolanaController extends UserController {
    protected $auth;
    protected $db;
    protected $email;
    protected $exchange;
    protected $helpers = ['auth', 'form', 'url', 'premium'];
    protected $request;
    protected $session;
    protected $siteSettings;
    protected $uri;
    protected $MyMIBudget;
    protected $MyMICoin;
    protected $MyMIDashboard;
    protected $MyMIDexScreener;
    protected $MyMIGold;
    protected $MyMIExchange;
    protected $MyMIMetaMask;
    protected $MyMIPhantom;
    protected $MyMIRaydium;
    protected $MyMISolana;
    protected $MyMISolflare;
    protected $MyMITrustWallet;
    protected $MyMIUser;
    protected $MyMIWallets;
    protected $dexScreener;
    protected $APIModel;
    protected $accountsModel;
    protected $exchangeModel;
    protected $solanaModel;
    protected $tokenModel;
    protected $usersModel;
    protected $walletModel;
    protected $solanaService;
    protected $userBudget;
    protected $userDashboard;
    protected $userWallets;
    protected $webSocketClient;
    protected $userAccount;
    protected array $requestCache = [];


    public function initController(\CodeIgniter\HTTP\RequestInterface $request, \CodeIgniter\HTTP\ResponseInterface $response, \Psr\Log\LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->db = \Config\Database::connect();
        $this->auth = service('authentication');
        $this->db = \Config\Database::connect();
        $this->email = \Config\Services::email();
        $this->exchange = 'Solana';
        $this->request = service('request');
        $this->session = Services::session();
        $this->siteSettings = config('SiteSettings');
        $this->debug = $this->siteSettings->debug; 
        $this->uri = $this->request->getUri(); 
//         $this->MyMIBudget = new MyMIBudget(); // replaced by BaseController getter
//         $this->MyMICoin = new MyMICoin(); // replaced by BaseController getter
        // $this->MyMIDashboard = new MyMIDashboard();
        // $this->dexScreener = new MyMIDexScreener($this->db);
        // $this->MyMIExchange = new MyMIExchange();
        // $this->MyMIGold = new MyMIGold();
        // $this->MyMIMetaMask = new MyMIMetaMask();
        // $this->MyMIPhantom = new MyMIPhantom();
        // $this->MyMIRaydium = new MyMIRaydium();
        $this->MyMISolana = new MyMISolana(); // replaced by BaseController getter
        // $this->MyMISolflare = new MyMISolflare();
        // $this->MyMITrustWallet = new MyMITrustWallet();
        // $this->MyMIUser = new MyMIUser();
        // $this->MyMIWallets = new MyMIWallets();
        $this->accountsModel = new AccountsModel();
        $this->exchangeModel = new ExchangeModel();
        $this->solanaModel = new SolanaModel();
        $this->tokenModel = new TokenModel();
        $this->usersModel = new UserModel();
        $this->walletModel = new WalletModel();
        $this->solanaService = $this->solanaService ?? new \App\Services\SolanaService();
        
        // $this->webSocketClient = new WebSocketClient('api.mainnet-beta.solana.com', 443); // Change host and port as necessary
        // $this->webSocketClient = new WebSocketClient('www.mymiwallet.com', 443, 'API/Solana/updatePrices'); // Change host and port as necessary
        // $this->userBudget = $this->getMyMIBudget()->allUserBudgetInfo($this->cuID);
        // $this->userDashboard = $this->getMyMIDashboard()->dashboardInfo($this->cuID);
        // $this->userWallets = $this->getMyMIWallets()->getUserWallets($this->cuID);
        // $this->userSolana = $this->MyMISolana->getUserSolana($this->cuID);
    }

    public function commonData(): array {
        $this->data = array_merge($this->solanaBasePayload(), $this->data ?? []);
        $this->data = array_merge($this->data, $this->solanaPagePayload());

        return $this->data;
    }

    /**
     * Minimal Exchange/Solana page shell. Avoids the broad dashboard and budget
     * payloads used by the main dashboard while keeping the dashboard theme safe.
     */
    private function solanaBasePayload(): array
    {
        $this->cuID = $this->currentUserId();
        $this->userAccount = $this->cachedUserAccount($this->cuID);

        return [
            'request'                => $this->request,
            'siteSettings'           => $this->siteSettings,
            'debug'                  => $this->debug,
            'beta'                   => (string) ($this->siteSettings->beta ?? ''),
            'uri'                    => $this->request->getUri(),
            'userAgent'              => $this->request->getUserAgent(),
            'cuID'                   => $this->cuID,
            'currentUser'            => $this->userAccount,
            'cuRole'                 => $this->userAccount['cuRole'] ?? '',
            'cuUserType'             => $this->userAccount['cuUserType'] ?? '',
            'cuEmail'                => $this->userAccount['cuEmail'] ?? '',
            'cuUsername'             => $this->userAccount['cuUsername'] ?? '',
            'cuDisplayName'          => $this->userAccount['cuDisplayName'] ?? '',
            'cuNameInitials'         => $this->userAccount['cuNameInitials'] ?? '',
            'cuWalletID'             => $this->userAccount['cuWalletID'] ?? '',
            'cuKYC'                  => $this->userAccount['cuKYC'] ?? 'N/A',
            'csp'                    => $this->csp ?? [],
            'nonce'                  => $this->nonceAttributes ?? ['script' => '', 'style' => ''],
            'totalSegments'          => count($this->request->getUri()->getSegments()),
            'checkingSummary'        => 0.0,
            'totalAccountBalance'    => 0.0,
            'totalAccountBalanceFMT' => '$0.00',
            'completedGoals'         => [],
            'pendingGoals'           => [],
            'promotionalBanners'     => [],
            'MyMICoinSum'            => 0,
            'cuPFBT'                 => 'N/A',
            'balance'                => [
                'amount' => 0.0,
                'currency' => 'USD',
                'components' => [],
                'asOf' => null,
                'mode' => 'solana-only',
            ],
        ];
    }

    /**
     * Lightweight Solana-only payload for Exchange pages. Heavy modal data such
     * as transaction history is intentionally omitted until the modal endpoint is
     * requested by DashboardController::prepareModalPayload().
     */
    private function solanaPagePayload(): array
    {
        $userSolana = $this->cachedUserSolanaSummary($this->cuID);
        $defaultWallet = $userSolana['cuSolanaDW'] ?? [];
        $address = $defaultWallet['address'] ?? $defaultWallet['public_token'] ?? null;

        if (is_string($address) && $address !== '') {
            $this->session->set('solana_public_key', $address);
        }

        return [
            'userSolana'          => $userSolana,
            'cuSolanaDW'          => $defaultWallet ?: [],
            'cryptoPT'            => $defaultWallet['public_token'] ?? $address ?? 'N/A',
            'cuSolanaTotal'       => $userSolana['cuSolanaTotal'] ?? 0,
            'cuSolanaValue'       => $userSolana['cuSolanaValue'] ?? 0,
            'solanaPrice'         => $userSolana['solanaPrice'] ?? 0,
            'solanaTokens'        => $this->cachedTopListedTokens(),
            'solanaNetworkStatus' => $userSolana['solanaNetworkStatus'] ?? $this->cachedSolanaNetworkStatus(),
            'cryptoTransactions'  => [],
        ];
    }

    private function cachedUserAccount(int $userId): array
    {
        $key = 'userAccount:' . $userId;
        if (! array_key_exists($key, $this->requestCache)) {
            $this->requestCache[$key] = $userId > 0 ? ($this->getMyMIUser()->getUserInformation($userId) ?? []) : [];
        }

        return is_array($this->requestCache[$key]) ? $this->requestCache[$key] : [];
    }

    private function cachedUserSolanaSummary(int $userId): array
    {
        $key = 'solanaSummary:' . $userId;
        if (! array_key_exists($key, $this->requestCache)) {
            $default = $userId > 0 ? ($this->getMyMISolana()->getUserDefaultSolana($userId) ?? []) : [];
            $wallet = $default['cuSolanaDW'] ?? [];
            $price = $this->cachedSolanaPrice();

            $this->requestCache[$key] = [
                'cuSolanaDW'             => $wallet,
                'cuSolanaDefaultWallet'  => $wallet,
                'cuSolanaWallet'         => $wallet,
                'cuSolanaWallets'        => $wallet ? [$wallet] : [],
                'cuSolanaTransactions'   => [],
                'cuSolanaAssets'         => [],
                'cuSolanaTopPerformers'  => $this->cachedTopListedTokens(),
                'cuSolanaTotal'          => (float) ($default['cuSolanaTotal'] ?? 0),
                'cuSolanaValue'          => ((float) ($default['cuSolanaTotal'] ?? 0)) * $price,
                'cuSolanaPercentage'     => 0,
                'solanaPrice'            => $price,
                'solanaMTDPL'            => 'N/A',
                'solanaDailyPL'          => 'N/A',
                'solanaHourlyPL'         => 'N/A',
                'solanaMarketCap'        => 0,
                'solanaDailyVolume'      => 0,
                'solanaHourlyVolume'     => 0,
                'solanaNetworkStatus'    => $this->cachedSolanaNetworkStatus(),
            ];
        }

        return is_array($this->requestCache[$key]) ? $this->requestCache[$key] : [];
    }

    private function cachedTopListedTokens(): array
    {
        if (! array_key_exists('solanaTopListedTokens', $this->requestCache)) {
            $this->requestCache['solanaTopListedTokens'] = $this->solanaModel->getTopListedTokens();
        }

        return is_array($this->requestCache['solanaTopListedTokens']) ? $this->requestCache['solanaTopListedTokens'] : [];
    }

    private function cachedSolanaPrice(): float
    {
        if (! array_key_exists('solanaPrice', $this->requestCache)) {
            try {
                $price = $this->solanaService->getSolanaPrice();
                $this->requestCache['solanaPrice'] = is_numeric($price) ? (float) $price : 0.0;
            } catch (\Throwable $e) {
                log_message('warning', 'SolanaController price lookup unavailable: {msg}', ['msg' => $e->getMessage()]);
                $this->requestCache['solanaPrice'] = 0.0;
            }
        }

        return (float) $this->requestCache['solanaPrice'];
    }

    private function cachedSolanaNetworkStatus(): array
    {
        if (! array_key_exists('solanaNetworkStatus', $this->requestCache)) {
            try {
                $this->requestCache['solanaNetworkStatus'] = $this->solanaService->getSafeNetworkStatus();
            } catch (\Throwable $e) {
                log_message('warning', 'SolanaController network status unavailable: {msg}', ['msg' => $e->getMessage()]);
                $this->requestCache['solanaNetworkStatus'] = ['healthy' => false, 'status' => 'offline', 'degraded' => true];
            }
        }

        return is_array($this->requestCache['solanaNetworkStatus']) ? $this->requestCache['solanaNetworkStatus'] : [];
    }

    private function currentUserId(): int
    {
        return (int) ($this->cuID ?? $this->auth->id() ?? $this->session->get('cuID') ?? $this->session->get('user_id') ?? 0);
    }

    public function index() {
        $this->commonData();
        $this->data['pageTitle'] = 'Solana Exchange | MyMI Wallet | The Future of Finance';

        // // Check URI segment to determine if real-time data is needed
        // $segment1 = $this->uri->getSegment(1);
        // $segment2 = $this->uri->getSegment(2);

        // if ($segment1 === 'Exchange' || $segment2 === 'Exchange') {
        //     $this->fetchRealTimeData();
        // }
        // $this->fetchRealTimeData();
        return $this->renderTheme('App\Modules\Exchange\Views\Solana\index', $this->data);
    }

    public function addExternalWallet()
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON(['ok'=>false,'msg'=>'AJAX only']);
        }
        $cuID = (int)($this->cuID ?? session('cuID') ?? 0);
        if ($cuID <= 0) return $this->response->setStatusCode(401)->setJSON(['ok'=>false,'msg'=>'Auth required']);

        $addr  = trim((string)$this->request->getPost('address'));
        $label = trim((string)$this->request->getPost('label'));

        $svc = service('solanaService');
        $addr = $svc->normalizeAddress($addr);
        if (!$addr || !$svc->isValidPublicKey($addr)) {
            return $this->response->setStatusCode(422)->setJSON(['ok'=>false,'msg'=>'Invalid Solana address']);
        }

        try {
            $id = model(\App\Models\SolanaModel::class)->addNonCustodialAddress($cuID, $addr, $label ?: 'External Solana Wallet');
            return $this->response->setJSON(['ok'=>true,'id'=>$id,'address'=>$addr,'label'=>$label]);
        } catch (\Throwable $e) {
            log_message('error','addExternalWallet: '.$e->getMessage());
            return $this->response->setStatusCode(500)->setJSON(['ok'=>false,'msg'=>'Failed to add address']);
        }
    }

    public function setDefaultWallet()
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON(['ok'=>false,'msg'=>'AJAX only']);
        }
        $cuID = (int)($this->cuID ?? session('cuID') ?? 0);
        if ($cuID <= 0) return $this->response->setStatusCode(401)->setJSON(['ok'=>false,'msg'=>'Auth required']);

        $id = (int)$this->request->getPost('id');
        if ($id <= 0) return $this->response->setStatusCode(422)->setJSON(['ok'=>false,'msg'=>'Missing id']);

        try {
            $ok = model(\App\Models\SolanaModel::class)->setDefaultAddress($cuID, $id);
            if ($ok) {
                $row = model(\App\Models\SolanaModel::class)->getDefaultAddressFromExchangeTable($cuID);
                if ($row && isset($row['address'])) {
                    session()->set('solana_public_key', $row['address']);
                }
            }
            return $this->response->setJSON(['ok'=>$ok]);
        } catch (\Throwable $e) {
            log_message('error','setDefaultWallet: '.$e->getMessage());
            return $this->response->setStatusCode(500)->setJSON(['ok'=>false,'msg'=>'Failed to set default']);
        }
    }

    public function apiGetTokens() {
        $tokens = $this->db->table('bf_exchanges_assets')->where('blockchain', 'SOL')->get()->getResultArray();
        return $this->response->setJSON($tokens);
    }

    public function assets() {
        $this->commonData();
        $this->data['pageTitle'] = 'My Solana Assets | MyMI Wallet | The Future of Finance';
        return $this->renderTheme('App\Modules\Exchange\Views\Solana\assets', $this->data);
    }
    
    private function calculateSwapFees($amount) {
        $applicationFee = 0.01 * $amount; // 1% application fee
        $gasFee = 0.0005;                 // Fixed gas fee
        return $applicationFee + $gasFee;
    }
    
    private function calculateTransactionFees($amount, $fromPrice) {
        $networkFeeRate = floatval($this->siteSettings->gasFee);
        $platformTradingFeeRate = floatval($this->siteSettings->transFee);
        $serviceFeeRate = floatval($this->siteSettings->transPercent);
    
        return ($amount * $fromPrice * $platformTradingFeeRate) +
               ($amount * $serviceFeeRate) +
               ($amount * $networkFeeRate);
    }

    public function coinSwap() {
        $this->commonData();
        $this->data['pageTitle'] = 'Solana Coin Swap | MyMI Wallet | The Future of Finance';
        return $this->renderTheme('App\Modules\Exchange\Views\Solana\swap', $this->data);
    }

    public function connectWallet() {
        $walletType = $this->request->getPost('wallet_type');
        switch ($walletType) {
            case 'solflare':
                $response = $this->MyMISolflare->connectWallet();
                break;
            case 'phantom':
                $response = $this->MyMIPhantom->connectWallet();
                break;
            case 'metamask':
                $response = $this->MyMIMetaMask->connectWallet();
                break;
            case 'trustwallet':
                $response = $this->MyMITrustWallet->connectWallet();
                break;
            default:
                $response = ['status' => 'error', 'message' => 'Invalid wallet type'];
                break;
        }
        return $this->response->setJSON($response);
    }

    public function create() {
        $this->commonData();
        $this->data['pageTitle'] = 'Create With Solana | MyMI Wallet | The Future of Finance';
        return $this->renderTheme('App\Modules\Exchange\Views\Solana\create', $this->data);
    }

    public function createSolanaWallet() {
        $guard = $this->solanaTransactionGuard('createSolanaWallet');
        if ($guard !== null) {
            return $guard;
        }

        $getUserDefaultSolana = $this->solanaModel->getUserDefaultSolana($this->cuID);
        $defaultWallet = empty($getUserDefaultSolana) ? 'Yes' : 'No';

        if ($this->request->getMethod() == 'POST') {
            try {
                $wallet = $this->MyMISolana->generateWallet();
                $publicKey = $wallet['publicKey'];
                $privateKey = $wallet['privateKey'];

                $data = [
                    'status' => 1,
                    'active' => 'Yes',
                    'beta' => $this->siteSettings->beta,
                    'created_on' => date('Y-m-d H:i:s'),
                    'default_wallet' => $defaultWallet,
                    'exchange_wallet' => 'Yes',
                    'market' => 'SOL',
                    'broker' => 'MyMI Wallet',
                    'broker_account_owner' => 1,
                    'user_id' => $this->cuID,
                    'user_email' => $this->userAccount['cuEmail'],
                    'username' => $this->userAccount['cuUsername'],
                    'public_token' => $publicKey,
                    'access_token' => $this->encryptSolanaSecretForStorage($privateKey),
                    'wallet_type' => 'Crypto',
                    'nickname' => 'MyMI Solana',
                    'initial_value' => 0,
                    'amount' => 0,
                ];

                $this->db->table('bf_users_wallet')->insert($data);

                return $this->response->setJSON($this->jsonEnvelope(true, 'Wallet created safely.', ['publicKey' => $publicKey, 'walletAddress' => $publicKey]));
            } catch (\Exception $e) {
                return $this->response->setJSON(['status' => 'error', 'message' => $e->getMessage()]);
            }
        }
    }

    public function createToken() {
        $guard = $this->solanaTransactionGuard('createToken');
        if ($guard !== null) {
            return $guard;
        }

        $name = $this->request->getPost('token_name');
        $symbol = $this->request->getPost('token_symbol');
        $supply = $this->request->getPost('token_supply');
        $blockchain = $this->request->getPost('blockchain');
        $adminWallet = $this->request->getPost('admin_wallet');
        $description = $this->request->getPost('description');
        $logoFile = $this->request->getFile('logo_file');
        $logoUrl = $this->request->getPost('logo_url');
        $attributes = $this->request->getPost('attributes');

        $logo = $logoFile && $logoFile->isValid() ? $logoFile->store() : $logoUrl;

        $guard = service('solanaService')->guardMainnetAction('mint', (string) ($this->request->getPost('network') ?? 'devnet'));
        if (! $guard['allowed']) {
            return $this->response->setJSON($this->jsonEnvelope(false, $guard['message'], $guard));
        }

        $metadata = [
            'name' => $name,
            'symbol' => $symbol,
            'description' => $description,
            'image' => $logo,
            'attributes' => json_decode($attributes, true),
        ];

        $metadataUri = $this->generateMetadataUri($metadata);

        $result = $this->tokenModel->createToken([
            'name' => $name,
            'symbol' => $symbol,
            'total_supply' => $supply,
            'blockchain' => $blockchain,
            'admin_wallet' => $adminWallet,
            'metadata_uri' => $metadataUri,
            'status' => 'draft',
            'network' => 'devnet',
        ]);

        if ($result) {
            return $this->response->setJSON(['status' => 'success', 'message' => 'Token created successfully.']);
        } else {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Failed to create token.']);
        }
    }
    
    public function confirmation($transactionId) {
        $transactionDetails = $this->exchangeModel->getTransactionDetails($transactionId);
    
        if (!$transactionDetails) {
            return redirect()->to('/Exchange/Solana')->with('error', 'Transaction not found.');
        }
    
        $this->data['transactionDetails'] = $transactionDetails;
        $this->data['pageTitle'] = 'Transaction Confirmation';
        
        return $this->renderTheme('App\Modules\Exchange\Views\Solana\confirmation', $this->data);
    }
    
    /**
     * Exchange/Solana/Wallet/Verify-Ownership: GET shows a one-time message to
     * sign; POST checks the signature. Proof only: no keys or funds are touched.
     */
    public function verifyWalletOwnership()
    {
        $cuID = $this->currentUserId();
        if ($cuID <= 0) {
            return redirect()->to(site_url('login'));
        }

        $verifier = \App\Services\Solana\WalletOwnershipVerifier::class;
        $result   = null;

        if (strtolower($this->request->getMethod()) === 'post') {
            $challenge = $this->session->get('solana_verify_challenge');
            $address   = trim((string) $this->request->getPost('address'));
            $signature = trim((string) $this->request->getPost('signature'));
            // Single use: a fresh message is issued after every attempt.
            $this->session->remove('solana_verify_challenge');

            if (! is_array($challenge) || ($challenge['user'] ?? 0) !== $cuID || ($challenge['expires'] ?? 0) < time()) {
                $result = ['ok' => false, 'message' => 'That message expired. Sign the new one below.'];
            } elseif ($verifier::verify($address, $signature, (string) $challenge['message'])) {
                $verified = (array) $this->session->get('solana_verified_addresses');
                $verified[$address] = gmdate('c');
                $this->session->set('solana_verified_addresses', $verified);
                log_message('info', 'Solana ownership verified for user {id}', ['id' => $cuID]);
                $result = ['ok' => true, 'message' => 'Verified: this account controls ' . $address . '.'];
            } else {
                $result = ['ok' => false, 'message' => 'The signature did not match that address and message.'];
            }
        }

        $challenge = $verifier::challenge($cuID) + ['user' => $cuID];
        $this->session->set('solana_verify_challenge', $challenge);

        $this->data['pageTitle'] = 'Solana - Verify Wallet Ownership | MyMI Wallet';
        $this->commonData();
        $this->data['challengeMessage'] = $challenge['message'];
        $this->data['verifyResult']     = $result;

        return $this->renderTheme('ExchangeModule\Views\Solana\verify_ownership', $this->data);
    }

    public function disconnectWallet($walletID = null) {
        $cuID = $this->currentUserId();
        if ($cuID <= 0 || ! is_numeric($walletID ?? $this->request->getPost('wallet_id'))) {
            return redirect()->to('/Exchange/Solana')->with('error', 'Failed to disconnect the wallet.');
        }
        $walletID = (int) ($walletID ?? $this->request->getPost('wallet_id'));
        $getWalletInfo  = $this->solanaModel->disconnectWallet($walletID, $cuID);
        if ($getWalletInfo) {
            // Redirect the user back to /Exchange/Solana after disconnecting the wallet
            return redirect()->to('/Exchange/Solana')->with('message', 'Wallet disconnected successfully.');
        } else {
            // Handle the error case, for example, by redirecting back with an error message
            return redirect()->to('/Exchange/Solana')->with('error', 'Failed to disconnect the wallet.');
        }
    }    

    /**
     * GT-FORM-ROUTES-001: POST Exchange/Solana/Edit-Wallet, the wallet settings
     * form (name, enabled, notifications, auto staking). Only the owner's row
     * is updated; no funds move.
     */
    public function editWallet()
    {
        $cuID = $this->currentUserId();
        $walletId = (int) $this->request->getPost('wallet_id');
        $wantsJson = $this->request->isAJAX();
        $reply = function (bool $ok, string $message, int $code = 200) use ($wantsJson) {
            if ($wantsJson) {
                return $this->response->setStatusCode($code)->setJSON(['status' => $ok ? 'success' : 'error', 'success' => $ok, 'message' => $message]);
            }

            return redirect()->back()->with($ok ? 'message' : 'error', $message);
        };
        if ($cuID <= 0) {
            return $reply(false, 'Please sign in.', 401);
        }
        if ($walletId <= 0) {
            return $reply(false, 'Missing wallet.', 422);
        }

        $db = db_connect();
        $owned = $db->table('bf_users_wallet')->select('id')->where('id', $walletId)->where('user_id', $cuID)->limit(1)->get()->getRowArray();
        if (! is_array($owned)) {
            return $reply(false, 'Wallet not found.', 404);
        }

        $columns = array_flip($db->getFieldNames('bf_users_wallet'));
        $update = [];
        $name = mb_substr(trim(strip_tags((string) $this->request->getPost('wallet_name'))), 0, 100);
        if ($name !== '') {
            foreach (['nickname', 'wallet_nickname', 'wallet_name', 'name'] as $col) {
                if (isset($columns[$col])) {
                    $update[$col] = $name;
                    break;
                }
            }
        }
        $flags = [
            'active'               => $this->request->getPost('wallet_status'),
            'notifications'        => $this->request->getPost('wallet_notifications'),
            'wallet_notifications' => $this->request->getPost('wallet_notifications'),
            'auto_staking'         => $this->request->getPost('auto_staking'),
        ];
        foreach ($flags as $col => $value) {
            if ($value !== null && isset($columns[$col])) {
                $update[$col] = in_array((string) $value, ['1', 'on', 'true', 'yes'], true) ? 1 : 0;
            }
        }
        if (isset($columns['modified_on'])) {
            $update['modified_on'] = date('Y-m-d H:i:s');
        }
        if ($update === []) {
            return $reply(false, 'Nothing to update.', 422);
        }

        $db->table('bf_users_wallet')->where('id', $walletId)->where('user_id', $cuID)->update($update);

        return $reply(true, 'Wallet updated.');
    }

    public function executeSwap() {
        $guard = $this->solanaTransactionGuard('executeSwap');
        if ($guard !== null) {
            return $guard;
        }

        if ($premiumGuard = premium_guard('exchange.swap')) {
            return $premiumGuard;
        }

        if (strtolower($this->request->getMethod()) == 'post') {
            try {
                // Extract inputs
                $amount = floatval($this->request->getPost('amount'));
                $fromToken = esc($this->request->getPost('from_token'));
                $toToken = esc($this->request->getPost('to_token'));
                $userId = (int) ($this->cuID ?? $this->currentUserId() ?? 0);
                $publicKey = esc($this->request->getPost('public_key'));
                return $this->privateKeySubmissionDisabledResponse();
                $fromAddress = esc($this->request->getPost('from_address'));
                $toAddress = esc($this->request->getPost('to_address'));
    
                if (empty($amount) || empty($fromToken) || empty($toToken) || empty($userId)) {
                    throw new \Exception('Invalid input.');
                }
    
                // Fetch real-time prices
                $fromPrice = $this->MyMISolana->getTokenPrice($fromToken);
                $toPrice = $this->MyMISolana->getTokenPrice($toToken);
                if (!$fromPrice || !$toPrice) {
                    throw new \Exception('Failed to fetch token prices.');
                }
    
                // Check user balance
                $balance = $this->MyMISolana->getBalance($publicKey);
                if ($balance < $amount) {
                    throw new \Exception('Insufficient balance.');
                }
    
                // Calculate fees
                $transactionFees = $this->calculateTransactionFees($amount, $fromPrice);
                $totalCost = $amount + $transactionFees;
    
                if ($balance < $totalCost) {
                    throw new \Exception('Insufficient balance to cover transaction and fees.');
                }
    
                // Perform the swap
                $swapResult = $this->MyMIRaydium->executeSwap($fromToken, $toToken, $amount);
                if (!$swapResult['success']) {
                    throw new \Exception('Swap failed: ' . $swapResult['message']);
                }
    
                // Transfer assets
                $transferResult = $this->MyMISolana->sendAsset($privateKey, $fromAddress, $toAddress, $fromToken, $amount);
                if (!$transferResult['success']) {
                    throw new \Exception('Asset transfer failed: ' . $transferResult['message']);
                }
    
                // Update user balance and record transaction
                $this->updateUserBalance($userId, $publicKey, $balance - $totalCost);
                $isSuspicious = $amount > 9999.99 ? 1 : 0;
                $this->recordTransactionHistory($userId, $fromToken, $toToken, $amount, $transactionFees, $transferResult, $isSuspicious);
    
                // Send transaction confirmation
                $userEmail = (string) ($this->session?->get('user_email') ?? $this->request->getPost('user_email') ?? '');
                $this->sendTransactionConfirmation($userEmail, $transferResult);
    
                return $this->respond(['status' => 'success', 'transactionResult' => $transferResult]);
            } catch (\Exception $e) {
                log_message('error', 'Swap execution failed: ' . $e->getMessage());
                return $this->respond(['status' => 'error', 'message' => $e->getMessage()]);
            }
        }
    
        return $this->respond(['status' => 'error', 'message' => 'Invalid request method.']);
    }
        
    public function fetchFrontendData()
    {
        if ($this->debug === 1) {
            log_message('debug', 'SolanaController L400 - fetchFrontendData() Fetch Started!');
        }
        if (!$this->request->isAJAX()) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Invalid Request']);
        }

        $cuID = $this->currentUserId();
        if ($cuID <= 0) {
            log_message('error', 'fetchFrontendData: missing user context; aborting.');
            return $this->response->setStatusCode(401)->setJSON([
                'status'  => 'error',
                'message' => 'Authentication required.'
            ]);
        }

        // Ensure service is present
        $this->solanaService = $this->solanaService ?? new \App\Services\SolanaService();

        // Resolve address (Base58 only)
        $model   = model(\App\Models\SolanaModel::class);
        $address = $this->request->getVar('address')
            ?? session('solana_public_key')
            ?? ($model->getDefaultAddressFromExchangeTable($cuID)['address'] ?? null);

        if ($address) {
            $address = $this->solanaService->normalizeAddress($address);
            if ($address && $this->solanaService->isValidPublicKey($address)) {
                session()->set('solana_public_key', $address);
            } else {
                $address = null; // reject hex or invalid
            }
        }

        // Data
        $lib          = $this->MyMISolana;
        $mySolanaData = $lib->getUserSolana($cuID) ?? [];
        $marketData   = $lib->getSolanaMarketData() ?? [];
        $allSolanaTok = $lib->getSolanaTokens();

        // Log
        log_message(
            'debug',
            'fetchFrontendData - $mySolanaData: {a} | $marketData: {b} | $tokens: {c}',
            ['a' => print_r($mySolanaData, true), 'b' => print_r($marketData, true), 'c' => print_r($allSolanaTok, true)]
        );

        // Build response structure required
        $data = [
            'mySolanaData' => [
                'totalSolana'    => $mySolanaData['cuSolanaTotal'] ?? 0,
                'totalValue'     => $mySolanaData['cuSolanaValue'] ?? 0,
                'profitLoss24hr' => $mySolanaData['solanaDailyPL'] ?? 0,
            ],
            'marketData' => [
                'currentPrice'     => $marketData['currentPrice'] ?? 0.0,
                'market_cap'       => $marketData['market_cap'] ?? 0.0,
                'dailyVolume'      => $marketData['dailyVolume'] ?? 0,
                // map PL fields from user data so the UI can read them
                'mtdPL'            => $mySolanaData['solanaMTDPL'] ?? 0,
                'dailyPL'          => $mySolanaData['solanaDailyPL'] ?? 0,
                'hourlyPL'         => $mySolanaData['solanaHourlyPL'] ?? 0,
                // optional fields if you have them:
                'notifications'    => $marketData['notifications'] ?? [],
                'networkStatus'    => $mySolanaData['solanaNetworkStatus']['healthy'] ?? null,
                'transactionSpeed' => $marketData['transactionSpeed'] ?? null,
                'networkThroughput'=> $marketData['networkThroughput'] ?? null,
            ],
            'allSolanaToken' => $allSolanaTok,  // can be { all: [...] } or a plain array
            'address'        => $address ?: null,
        ];

        // Include a fresh CSRF hash so the page can rotate its token client-side
        return $this->response->setJSON([
            'status' => 'success',
            'data'   => $data,
            'csrf'   => csrf_hash(),
        ]);
    }

    private function updateUserBalance($userId, $publicKey, $newBalance) {
        $this->solanaModel->updateBalance($userId, $publicKey, $newBalance);
    }

    protected function fetchRealTimeData() {
        try {
            $message = json_encode(['method' => 'updateMarketPrices', 'params' => []]);
            $response = $this->webSocketClient->sendMessage($message);
            $marketData = json_decode($response, true);
    
            if ($marketData) {
                $this->solanaModel->updateMarketData($marketData);
                $this->data['solanaMarketData'] = $marketData;
            } else {
                throw new \Exception("No data received from WebSocket");
            }
        } catch (\Exception $e) {
            log_message('error', 'Failed to fetch real-time data: ' . $e->getMessage());
        }
    }    

    public function provisionDefaultWallet()
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON(['ok' => false, 'msg' => 'AJAX only']);
        }

        $cuID = (int) ($this->cuID ?? session('cuID') ?? 0);
        if ($cuID <= 0) {
            return $this->response->setStatusCode(401)->setJSON(['ok' => false, 'msg' => 'Auth required']);
        }

        try {
            $row = (new \App\Libraries\MyMISolana())->provisionDefaultPublicAddress($cuID);
            if (!$row) {
                return $this->response->setStatusCode(500)->setJSON(['ok' => false, 'msg' => 'Provision failed']);
            }
            return $this->response->setJSON(['ok' => true, 'address' => $row['address']]);
        } catch (\Throwable $e) {
            log_message('error', 'provisionDefaultWallet: '.$e->getMessage());
            return $this->response->setStatusCode(500)->setJSON(['ok' => false, 'msg' => 'Error']);
        }
    }

    public function fundWallet()
    {
        $publicKey = trim((string) $this->request->getPost('public_key'));
        if ($publicKey === '' || !preg_match('/^[1-9A-HJ-NP-Za-km-z]{32,44}$/', $publicKey)) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => 'Invalid Solana public key provided.',
            ]);
        }

        try {
            $result = SafeProcess::run(['solana', 'airdrop', '2', $publicKey], ['solana']);
        } catch (\Throwable $e) {
            log_message('error', 'Solana airdrop failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => 'error',
                'message' => 'Airdrop execution failed.',
            ]);
        }

        if ($result['exitCode'] !== 0) {
            log_message('error', 'Solana airdrop non-zero exit: ' . $result['stderr']);
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => 'error',
                'message' => trim($result['stderr']) ?: 'Airdrop command failed.',
            ]);
        }

        return $this->response->setJSON([
            'status' => 'success',
            'result' => trim($result['stdout']),
        ]);
    }

    private function generateMetadataUri($metadata) {
        $filename = uniqid() . '.json';
        $path = WRITEPATH . "metadata/$filename";
        file_put_contents($path, json_encode($metadata));
        return base_url("metadata/$filename");
    }
    
    public function generateWallet() {
        $wallet = $this->MyMISolana->generateWallet();
        if ($wallet) {
            return $this->response->setJSON(['status' => 'success', 'wallet' => $wallet]);
        } else {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Failed to generate wallet']);
        }
    }
    
    public function getMarketPrice() {
        try {
            $solanaMarketPrice = $this->MyMISolana->getMarketPrice(); 
            return $this->response->setJSON(['price' => $solanaMarketPrice]);
        } catch (\Exception $e) {
            return $this->response->setJSON(['error' => $e->getMessage()], 500);
        }
    }

    public function getTokenMetadata($metadataUri) {
        $client = Services::curlrequest();
        try {
            $response = $client->get($metadataUri);
            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            log_message('error', 'Failed to fetch metadata: ' . $e->getMessage());
            return null;
        }
    }

    public function getTokenPrice($tokenAddress) {
        try {
            // Assuming SolanaModel has a method to fetch price from Solana API
            $tokenPrice = $this->solanaModel->fetchTokenPriceFromAPI($tokenAddress);

            return $this->response->setJSON(['price' => $tokenPrice]);
        } catch (\Exception $e) {
            return $this->response->setJSON(['error' => $e->getMessage()], 500);
        }
    }

    public function import() {
        $this->data['pageTitle'] = 'Solana - Import | MyMI Wallet | The Future of Finance';
        $this->commonData();
        return $this->renderTheme('App\Modules\Exchange\Views\Solana\index', $this->data);
    }

    public function importWallet()
    {
        $guard = $this->solanaTransactionGuard('importWallet');
        if ($guard !== null) {
            return $guard;
        }

        log_message('debug', 'SolanaController L186 - Import Started!');
        if ($this->request->getMethod() == 'POST') {
            log_message('debug', 'SolanaController L188 - Received POST request to import wallet.');
            try {
                $json = $this->request->getJSON();
                $key = $json->key ?? null;
                log_message('debug', 'SolanaController L191 - Key received: ' . $key);

                if (empty($key)) {
                    log_message('error', 'No key provided.');
                    throw new \Exception("No key provided.");
                }

                $result = $this->MyMISolana->importWallet($key);

                if ($result['status'] !== 'success') {
                    throw new \Exception($result['message']);
                }

                $wallet = $result['wallet'];
                log_message('debug', 'SolanaController L194 - Wallet imported successfully: ' . json_encode($wallet));

                $data = [
                    'status' => 1,
                    'active' => 'Yes',
                    'beta' => $this->siteSettings->beta,
                    'created_on' => date('Y-m-d H:i:s'),
                    'default_wallet' => 'Yes',
                    'exchange_wallet' => 'Yes',
                    'market' => 'SOL',
                    'broker' => 'MyMI Wallet',
                    'broker_account_owner' => 1,
                    'user_id' => $this->cuID,
                    'user_email' => $this->userAccount['cuEmail'],
                    'username' => $this->userAccount['cuUsername'],
                    'public_token' => $wallet['publicKey'],
                    'access_token' => $this->encryptSolanaSecretForStorage($wallet['privateKey'] ?? null),
                    'wallet_type' => 'Crypto',
                    'nickname' => 'Imported Solana Wallet',
                    'initial_value' => 0,
                    'amount' => 0,
                ];

                $result = $this->solanaModel->insertWalletIfNotExists($data);
                $response = \Config\Services::response();

                if ($result['status'] === 'exists_inactive') {
                    if ($this->debug === 1) {
                        log_message('debug', $result['message']);
                    }
                    return $response->setJSON([
                        'status' => 'exists_inactive',
                        'message' => $result['message'],
                        'publicKey' => $wallet['publicKey'],
                        'walletAddress' => $wallet['publicKey']
                    ]);
                } elseif ($result['status'] === 'exists_active') {
                    if ($this->debug === 1) {
                        log_message('debug', $result['message']);
                    }
                    return $response->setJSON([
                        'status' => 'exists_active',
                        'message' => $result['message'],
                        'publicKey' => $wallet['publicKey'],
                        'walletAddress' => $wallet['publicKey']
                    ]);
                } else {
                    if ($this->debug === 1) {
                        log_message('debug', $result['message']);
                    }
                    return $response->setJSON([
                        'status' => 'success',
                        'message' => $result['message'],
                        'publicKey' => $wallet['publicKey'],
                        'walletAddress' => $wallet['publicKey']
                    ]);
                }
            } catch (\Exception $e) {
                log_message('error', 'Error importing wallet: ' . $e->getMessage());
                return $this->response->setJSON(['status' => 'error', 'message' => $e->getMessage()]);
            }
        }
    }

    public function initiateBuyback($tokenId) {
        $holders = $this->tokenModel->getTokenHolders($tokenId);
        $currentPrice = $this->tokenModel->getTokenPrice($tokenId);

        foreach ($holders as $holder) {
            $payout = $holder['balance'] * $currentPrice;
            $this->walletModel->deductFunds($holder['wallet_id'], $payout);
            $this->walletModel->transferTokens($holder['wallet_id'], $holder['balance']);
        }

        $this->tokenModel->markTokenAsClosed($tokenId);

        return $this->response->setJSON(['status' => 'success', 'message' => 'Buyback completed successfully.']);
    }

    public function lockTokens() {
        $user = (string) ($this->currentUserId() ?: $this->request->getPost('user'));
        $amount = $this->request->getPost('amount');
        $txId = $this->request->getPost('tx_id');
    
        $result = $this->MyMISolana->lockTokens($user, $amount, $txId);
        return $this->response->setJSON($result);
    }
    
    public function mintTokens() {
        $guard = $this->solanaTransactionGuard('mintTokens');
        if ($guard !== null) {
            return $guard;
        }

        return $this->privateKeySubmissionDisabledResponse();
        $mintAddress = $this->request->getPost('mint_address');
        $amount = $this->request->getPost('amount');
    
        $guard = service('solanaService')->guardMainnetAction('mint', (string) ($this->request->getPost('network') ?? 'devnet'));
        if (! $guard['allowed']) {
            return $this->response->setJSON($this->jsonEnvelope(false, $guard['message'], $guard));
        }

        $result = $this->MyMISolana->mintTokens($privateKey, $mintAddress, $amount);
        if (($result['status'] ?? null) === 'success' || ($result['status'] ?? null) === 'draft') {
            return $this->response->setJSON($this->jsonEnvelope(true, $result['message'] ?? 'Mint draft prepared.', $result));
        } else {
            return $this->response->setJSON($this->jsonEnvelope(false, $result['message'] ?? 'Mint request failed.', [], $result));
        }
    }

    private function processCryptoSwap($userId, $amount, $price) {
        // Logic to handle crypto swaps
        $transactionId = $this->MyMISolana->executeSwap($amount, $price, $userId);
    
        return [
            'success' => true,
            'message' => 'Crypto swap successful',
            'redirect' => '/Exchange/Solana/Confirmation/' . $transactionId
        ];
    }
    
    private function processCryptoSell($userId, $amount, $price) {
        // Logic to handle crypto conversion
        $cryptoAmount = $amount * $price; // Assuming SOL to another crypto ratio
        $this->MyMISolana->swapCrypto($userId, $amount, $cryptoAmount);
    
        return [
            'success' => true,
            'message' => "Successfully sold $amount SOL for $cryptoAmount crypto.",
            'redirect' => '/Exchange/Solana/Confirmation'
        ];
    }        
    
    private function processFiatPurchase($userId, $amount, $price) {
        // Logic to handle fiat purchase via PayPal
        $payment = $this->MyMIExchange->processFiatPayment($userId, $amount, $price);
        
        return [
            'success' => true,
            'message' => 'Fiat purchase completed via PayPal',
            'redirect' => '/Exchange/Solana/Confirmation/' . $payment['transactionId']
        ];
    }

    private function processFiatSell($userId, $amount, $price) {
        // Example logic to handle fiat conversion
        $fiatAmount = $amount * $price;
        $this->MyMISolana->convertToFiat($userId, $amount, $fiatAmount);
    
        return [
            'success' => true,
            'message' => "Successfully sold $amount SOL for \$$fiatAmount.",
            'redirect' => '/Exchange/Solana/Confirmation'
        ];
    }
    
    private function processMyMIGoldPurchase($userId, $amount, $price) {
        // Logic to handle MyMI Gold purchase
        $transaction = $this->MyMIGold->purchaseWithGold($userId, $amount, $price);
    
        return [
            'success' => true,
            'message' => 'Purchase completed using MyMI Gold',
            'redirect' => '/Exchange/Solana/Confirmation/' . $transaction['transactionId']
        ];
    }

    private function processMyMIGoldSell($userId, $amount, $price) {
        // Logic to handle conversion to MyMI Gold
        $goldAmount = $amount * $price; // Assuming 1 SOL = x MyMI Gold
        $this->MyMIGold->transferGoldToUser($userId, $goldAmount);
    
        return [
            'success' => true,
            'message' => "Successfully sold $amount SOL for $goldAmount MyMI Gold.",
            'redirect' => '/Exchange/Solana/Confirmation'
        ];
    }
    
    public function purchaseSolana() {
        $guard = $this->solanaTransactionGuard('purchaseSolana');
        if ($guard !== null) {
            return $guard;
        }

        $method = $this->request->getPost('method'); // Determines purchase method (crypto, fiat, gold)
        $amount = $this->request->getPost('amount');
        $price = $this->request->getPost('price');
        $userId = $this->cuID;
        
        // Validate inputs
        if (!$method || !$amount || !$price) {
            return $this->response->setJSON(['success' => false, 'message' => 'Invalid request parameters']);
        }
    
        try {
            // Process purchase based on method
            switch ($method) {
                case 'crypto_swap':
                    $result = $this->processCryptoSwap($userId, $amount, $price);
                    break;
                case 'fiat':
                    $result = $this->processFiatPurchase($userId, $amount, $price);
                    break;
                case 'mymi_gold':
                    $result = $this->processMyMIGoldPurchase($userId, $amount, $price);
                    break;
                default:
                    throw new \Exception('Invalid purchase method');
            }
    
            if ($result['success']) {
                return $this->response->setJSON(['success' => true, 'message' => $result['message'], 'redirect' => $result['redirect']]);
            } else {
                throw new \Exception($result['message']);
            }
        } catch (\Exception $e) {
            return $this->response->setJSON(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    private function recordTransactionHistory($userId, $fromToken, $toToken, $amount, $fees, $transactionResult, $isSuspicious) {
        $this->solanaModel->recordTransaction($userId, $fromToken, $toToken, $amount, $fees, $transactionResult, $isSuspicious);
    }

    public function redistributeTokens() {
        $tokenId = $this->request->getPost('token_id');
        $newAmount = $this->request->getPost('new_amount');

        $holders = $this->tokenModel->getTokenHolders($tokenId);
        $totalSupply = $this->tokenModel->getTotalSupply($tokenId);

        foreach ($holders as $holder) {
            $proportion = $holder['balance'] / $totalSupply;
            $redistribution = $proportion * $newAmount;

            $this->walletModel->addTokensToWallet($holder['wallet_id'], $redistribution);
        }

        $this->tokenModel->incrementTotalSupply($tokenId, $newAmount);

        return $this->response->setJSON(['status' => 'success', 'message' => 'Tokens redistributed successfully.']);
    }

    public function refreshWallet() {
        $walletType = $this->request->getPost('wallet_type');
        switch ($walletType) {
            case 'solflare':
                $response = $this->MyMISolflare->refreshWallet();
                break;
            case 'phantom':
                $response = $this->MyMIPhantom->refreshWallet();
                break;
            case 'metamask':
                $response = $this->MyMIMetaMask->refreshWallet();
                break;
            case 'trustwallet':
                $response = $this->MyMITrustWallet->refreshWallet();
                break;
            default:
                $response = ['status' => 'error', 'message' => 'Invalid wallet type'];
                break;
        }
        return $this->response->setJSON($response);
    }

    public function sellSolana() {
        $guard = $this->solanaTransactionGuard('sellSolana');
        if ($guard !== null) {
            return $guard;
        }

        $method = $this->request->getPost('method'); // Determines sell method (fiat, mymi_gold, crypto)
        $amount = $this->request->getPost('amount');
        $price = $this->request->getPost('price');
        $userId = $this->cuID;
    
        // Validate inputs
        if (!$method || !$amount || !$price) {
            return $this->response->setJSON(['success' => false, 'message' => 'Invalid request parameters']);
        }
    
        try {
            // Process sell based on method
            switch ($method) {
                case 'fiat':
                    $result = $this->processFiatSell($userId, $amount, $price);
                    break;
                case 'mymi_gold':
                    $result = $this->processMyMIGoldSell($userId, $amount, $price);
                    break;
                case 'crypto':
                    $result = $this->processCryptoSell($userId, $amount, $price);
                    break;
                default:
                    throw new \Exception('Invalid sell method');
            }
    
            if ($result['success']) {
                return $this->response->setJSON(['success' => true, 'message' => $result['message'], 'redirect' => $result['redirect']]);
            } else {
                throw new \Exception($result['message']);
            }
        } catch (\Exception $e) {
            return $this->response->setJSON(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    private function sendTransactionConfirmation($email, $transactionResult) {
        $this->email->setTo($email);
        $this->email->setSubject('Transaction Confirmation');
        $this->email->setMessage('Your transaction was successful. Transaction ID: ' . $transactionResult);
        $this->email->send();
    }
    
    public function setupEnvironment()
    {
        return $this->response->setStatusCode(403)->setJSON([
            'status'  => 'error',
            'message' => 'Automated environment provisioning is disabled for security reasons.',
        ]);
    }

    public function swapSolana() {
        $guard = $this->solanaTransactionGuard('swapSolana');
        if ($guard !== null) {
            return $guard;
        }

        $fromToken = $this->request->getPost('from_token'); // Token to swap from (e.g., SOL)
        $toToken = $this->request->getPost('to_token');     // Token to swap to
        $amount = $this->request->getPost('amount');        // Amount to swap
        $userId = $this->cuID;
    
        // Validate inputs
        if (!$fromToken || !$toToken || !$amount || $fromToken === $toToken) {
            return $this->response->setJSON(['success' => false, 'message' => 'Invalid request parameters']);
        }
    
        try {
            // Ensure the user has enough balance
            $userBalance = $this->MyMISolana->getBalance($this->data['cuSolanaDW']['address']);
            if ($userBalance < $amount) {
                throw new \Exception('Insufficient balance for this swap.');
            }
    
            // Calculate fees and total swap amount
            $swapRate = $this->MyMISolana->getTokenPrice($toToken) / $this->MyMISolana->getTokenPrice($fromToken);
            $swappedAmount = $amount * $swapRate;
            $fees = $this->calculateSwapFees($amount);
    
            // Perform the swap
            $result = $this->MyMISolana->swapCrypto($userId, $fromToken, $toToken, $amount, $swappedAmount - $fees);
    
            if ($result['success']) {
                return $this->response->setJSON(['success' => true, 'message' => $result['message'], 'redirect' => $result['redirect']]);
            } else {
                throw new \Exception($result['message']);
            }
        } catch (\Exception $e) {
            return $this->response->setJSON(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    public function testPage() {
        $this->data['pageTitle'] = 'Solana Coin Swap | MyMI Wallet | The Future of Finance';
        $this->commonData();
        return $this->renderTheme('App\Modules\Exchange\Views\Solana\testPage', $this->data);
    }

    public function triggerWebSocket() {
        try {
            $this->webSocketClient = new WebSocketClient('127.0.0.1', 8080);
            $this->webSocketClient->connect();
            $message = json_encode(['method' => 'updateMarketPrices', 'params' => []]);
            $response = $this->webSocketClient->sendMessage($message);
            $marketData = json_decode($response, true);
            log_message('debug', 'ExchangeController - $marketData array: ' . print_r($marketData, true));
            $this->solanaModel->updateMarketData($marketData);
            $this->webSocketClient->close();
            return $this->response->setJSON(['status' => 'success']);
        } catch (\Exception $e) {
            log_message('error', 'Failed to fetch real-time data: ' . $e->getMessage());
            return $this->response->setJSON(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    // Method to initiate the first data pull
    public function updateSolanaTokens() {
        try {
            $tokens = $this->dexScreener->getAvailableTokens();
            return $this->response->setJSON(['status' => 'success', 'tokens' => $tokens]);
        } catch (\Exception $e) {
            return $this->response->setJSON(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    // Method to update market prices
    public function updateSolanaPrices() {
        try {
            $this->dexScreener->updateMarketPrices();
            return $this->response->setJSON(['status' => 'success']);
        } catch (\Exception $e) {
            return $this->response->setJSON(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    public function viewAssets() {
        $publicKey = $this->request->getPost('public_key');
        $assets = $this->MyMISolana->getAssets($publicKey);
        return $this->response->setJSON(['status' => 'success', 'assets' => $assets]);
    }
    
    public function viewSolanaWallet()  // <-- use your actual action name/route
    {
        $cuID = $this->currentUserId();
        if ($cuID <= 0) {
            // Not logged in -> modal should not load sensitive data
            return $this->response->setStatusCode(401)->setBody('Authentication required.');
        }

        // Get the user's default wallet row safely
        $ud          = $this->MyMISolana->getUserDefaultSolana($cuID) ?? [];
        $cuSolanaDW  = is_array($ud) ? ($ud['cuSolanaDW'] ?? null) : null;

        // Resolve a Base58 address string
        $address = $this->extractBase58Address($cuSolanaDW, $cuID);
        if ($address) {
            session()->set('solana_public_key', $address); // remember for subsequent calls
        }

        // Fetch transactions safely (int, ?string)
        $txs = $this->MyMISolana->getTransactions($cuID, $address);

        // Render your modal view with the resolved address and txs
        return $this->renderTheme('User/Transactions/Solana/viewWallet', [
            'cuID'        => $cuID,
            'cuSolanaDW'  => is_array($cuSolanaDW) ? array_merge(['address' => $address], $cuSolanaDW) : ['address' => $address],
            'transactions'=> $txs,
            'address'     => $address,
        ]);
    }

    public function getQuote()
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON([
                'ok' => false,
                'msg' => 'AJAX only',
                'csrf' => csrf_hash(),
            ]);
        }
        $p = $this->request->getPost();
        $data = service('solanaService')->getQuote([
            'inputMint'   => $p['inputMint'] ?? '',
            'outputMint'  => $p['outputMint'] ?? '',
            'amount'      => (string) ($p['amount'] ?? '0'),
            'slippageBps' => (int) ($p['slippageBps'] ?? 50),
        ]);
        return $this->response->setJSON([
            'ok' => true,
            'data' => $data,
            'csrf' => csrf_hash(),
        ]);
    }

    public function doSwap()
    {
        $guard = $this->solanaTransactionGuard('doSwap');
        if ($guard !== null) {
            return $guard;
        }

        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON([
                'ok' => false,
                'msg' => 'AJAX only',
                'csrf' => csrf_hash(),
            ]);
        }
        $payload = $this->request->getJSON(true) ?? $this->request->getPost();
        $res = service('solanaService')->swap($payload);
        return $this->response->setJSON([
            'ok' => true,
            'data' => $res,
            'csrf' => csrf_hash(),
        ]);
    }

    // protected function fetchRealTimeData()
    // {
    //     try {
    //         $message = json_encode([
    //             'method' => 'getMarketData',
    //             'params' => [],
    //             'id' => 1
    //         ]);
    //         $response = $this->webSocketClient->sendMessage($message);
    //         $marketData = json_decode($response, true);
    //         log_message('debug', 'SolanaController L517 - $marketData array: ' . (print_r($marketData, true))); 
            
    //         // Save or update market data in the database
    //         $this->solanaModel->updateMarketData($marketData);

    //         $this->data['solanaMarketData'] = $marketData;
    //     } catch (Exception $e) {
    //         log_message('error', 'Failed to fetch real-time data: ' . $e->getMessage());
    //     }
    // }

    // protected function fetchRealTimeData() {
    //     try {
    //         $message = json_encode(['method' => 'updateMarketPrices', 'params' => []]);
    //         $response = $this->webSocketClient->sendMessage($message);
    //         $marketData = json_decode($response, true);
    //         log_message('debug', 'ExchangeController - $marketData array: ' . print_r($marketData, true));
    //         $this->solanaModel->updateMarketData($marketData);
    //         $this->data['solanaMarketData'] = $marketData;
    //     } catch (\Exception $e) {
    //         log_message('error', 'Failed to fetch real-time data: ' . $e->getMessage());
    //     }
    // }   

    // public function __destruct()
    // {
    //     $this->webSocketClient->close();
    // }
    
    // public function fetchFrontendData()
    // {
    //     // NOTE: don't assign in the if — compare!
    //     if ($this->debug == 1) {
    //         log_message('debug', 'SolanaController L400 - fetchFrontendData() Fetch Started!');
    //     }

    //     if (!$this->request->isAJAX()) {
    //         return $this->response->setJSON(['status' => 'error', 'message' => 'Invalid Request']);
    //     }

    //     // Require an authenticated user
    //     $cuID = (int) ($this->currentUserId() ?? 0);
    //     if ($cuID <= 0) {
    //         log_message('error', 'fetchFrontendData: missing user context; aborting.');
    //         return $this->response->setStatusCode(401)->setJSON([
    //             'status'  => 'error',
    //             'message' => 'Authentication required.',
    //             // optional CSRF on error responses too
    //             'csrf'    => csrf_hash(),
    //         ]);
    //     }

    //     // Resolve (or provision) default address once, store in session
    //     $row   = $this->solanaModel->getDefaultAddressFromExchangeTable($cuID);

    //     if (!$row && class_exists(\App\Libraries\MyMISolana::class)) {
    //         try {
    //             $row = (new \App\Libraries\MyMISolana())->provisionDefaultPublicAddress($cuID);
    //         } catch (\Throwable $e) {
    //             log_message('error', 'provisionDefaultPublicAddress failed: '.$e->getMessage());
    //         }
    //     }

    //     $address = $row['address'] ?? null;
    //     if ($address) {
    //         session()->set('solana_public_key', $address);
    //     }

    //     // Ensure service is available
    //     if (!isset($this->solanaService)) {
    //         $this->solanaService = new \App\Services\SolanaService();
    //     }

    //     // --- Aggregate data ---
    //     $lib          = $this->MyMISolana;
    //     $mySolanaData = $lib->getUserSolana($cuID) ?: [];
    //     $marketRaw    = $lib->getSolanaMarketData() ?: [];

    //     // Normalize and (optionally) re-validate address coming from request/session
    //     $addrReq = $this->request->getVar('address')
    //         ?? session('solana_public_key')
    //         ?? ($model->getDefaultAddressFromExchangeTable($cuID)['address'] ?? null);

    //     if ($addrReq) {
    //         $addrReq = $this->solanaService->normalizeAddress($addrReq);
    //         if ($addrReq && $this->solanaService->isValidPublicKey($addrReq)) {
    //             session()->set('solana_public_key', $addrReq);
    //         } else {
    //             $addrReq = null;
    //         }
    //     }

    //     // Build marketData contract exactly as requested
    //     $marketData = [
    //         'currentPrice'      => (float) ($marketRaw['currentPrice']   ?? 0.0),
    //         'market_cap'        => (float) ($marketRaw['market_cap']     ?? 0.0),
    //         'dailyVolume'       => (float) ($marketRaw['dailyVolume']    ?? 0.0),

    //         // pulled from MyMISolana::getUserSolana()
    //         'mtdPL'             => (float) ($mySolanaData['solanaMTDPL']   ?? 0.0),
    //         'dailyPL'           => (float) ($mySolanaData['solanaDailyPL'] ?? 0.0),
    //         'hourlyPL'          => (float) ($mySolanaData['solanaHourlyPL']?? 0.0),

    //         // optional extras (leave null/[] if not available)
    //         'notifications'     => (array) ($marketRaw['notifications'] ?? []),
    //         'networkStatus'     => (function () use ($mySolanaData) {
    //             $net = $mySolanaData['solanaNetworkStatus'] ?? [];
    //             if (!is_array($net)) return null;
    //             // simple string: "healthy" | "unhealthy (vX.Y.Z)"
    //             $healthy = !empty($net['healthy']);
    //             $ver     = $net['version'] ?? null;
    //             return $healthy ? 'healthy' : ($ver ? "unhealthy ($ver)" : 'unhealthy');
    //         })(),
    //         'transactionSpeed'  => null, // optional; populate if you track TPS
    //         'networkThroughput' => null, // optional
    //     ];

    //     // mySolanaData contract
    //     $myData = [
    //         'profitLoss24hr' => (float) ($mySolanaData['solanaDailyPL'] ?? 0.0),
    //         'totalSolana'    => (float) ($mySolanaData['cuSolanaTotal'] ?? 0.0),
    //         'totalValue'     => (float) ($mySolanaData['cuSolanaValue'] ?? 0.0),
    //     ];

    //     // Tokens: keep original structure; front-end accepts {all: [...]} or a plain array
    //     $allSolanaToken = $lib->getSolanaTokens();
    //     // If your library sometimes returns a flat array, normalize to `{ all: [...] }`
    //     if (isset($allSolanaToken[0]) && is_array($allSolanaToken[0])) {
    //         $allSolanaToken = ['all' => $allSolanaToken];
    //     }

    //     $payload = [
    //         'status' => 'success',
    //         'data'   => [
    //             'mySolanaData'   => $myData,
    //             'marketData'     => $marketData,
    //             'allSolanaToken' => $allSolanaToken,
    //         ],
    //         // include refreshed CSRF hash so the page can update its global token
    //         'csrf'  => csrf_hash(),
    //     ];

    //     return $this->response->setJSON($payload);
    // }


    private function solanaTransactionGuard(string $action)
    {
        $config = config(\Config\Solana::class);

        $requestMethod = strtoupper((string) $this->request->getMethod());
        $actionKey = strtolower($action);

        $transactionActions = [
            'createsolanawallet',
            'createtoken',
            'executeswap',
            'importwallet',
            'mint',
            'minttokens',
            'purchasesolana',
            'sellsolana',
            'swap',
            'swapsolana',
            'doswap',
            'transfer',
        ];

        if (!in_array($actionKey, $transactionActions, true)) {
            return null;
        }

        if ($requestMethod === 'GET' && !in_array($actionKey, ['executeswap', 'transfer', 'swap', 'mint', 'minttokens', 'doswap'], true)) {
            return null;
        }

        $network = strtolower((string) (
            $this->request->getPost('network')
            ?? $this->request->getGet('network')
            ?? env('SOLANA_NETWORK', 'mainnet')
        ));

        $dryRunRaw = $this->request->getPost('dry_run')
            ?? $this->request->getPost('dryRun')
            ?? $this->request->getGet('dry_run')
            ?? $this->request->getGet('dryRun')
            ?? ($config->defaultDryRun ?? true);

        $dryRun = filter_var($dryRunRaw, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        $dryRun = $dryRun === null ? true : $dryRun;

        $signature = trim((string) (
            $this->request->getPost('wallet_signature')
            ?? $this->request->getPost('signature')
            ?? $this->request->getHeaderLine('X-Wallet-Signature')
        ));

        $isMainnet = str_contains($network, 'mainnet');
        $isMint = in_array($actionKey, ['mint', 'minttokens', 'createtoken'], true);
        $requiresPrivateKeyProtection = in_array($actionKey, ['createsolanawallet', 'importwallet'], true);

        if ($requestMethod === 'GET' && in_array($actionKey, ['executeswap', 'transfer', 'swap', 'mint', 'minttokens', 'doswap'], true)) {
            return $this->response
                ->setStatusCode(405)
                ->setJSON($this->jsonEnvelope(false, 'Solana transaction actions must not execute over GET.', [
                    'action' => $action,
                    'dry_run' => true,
                    'broadcast' => false,
                ]));
        }

        if ($requiresPrivateKeyProtection && !($config->allowPrivateKeySubmission ?? false)) {
            return $this->response
                ->setStatusCode(403)
                ->setJSON($this->jsonEnvelope(false, 'Private-key based Solana wallet submission is disabled.', [
                    'action' => $action,
                    'dry_run' => true,
                    'broadcast' => false,
                    'requires_config' => 'SOLANA_ALLOW_PRIVATE_KEY_SUBMISSION=true',
                ]));
        }

        if (!($config->allowTransactionExecution ?? false)) {
            return $this->response
                ->setStatusCode(403)
                ->setJSON($this->jsonEnvelope(false, 'Solana transaction execution is disabled by configuration.', [
                    'action' => $action,
                    'network' => $network,
                    'dry_run' => true,
                    'broadcast' => false,
                    'requires_config' => 'SOLANA_ALLOW_TRANSACTION_EXECUTION=true',
                ]));
        }

        if ($isMainnet && !($config->allowMainnetBroadcast ?? false)) {
            return $this->response
                ->setStatusCode(403)
                ->setJSON($this->jsonEnvelope(false, 'Mainnet Solana broadcast is disabled by configuration.', [
                    'action' => $action,
                    'network' => $network,
                    'dry_run' => true,
                    'broadcast' => false,
                    'requires_config' => 'SOLANA_ALLOW_MAINNET_BROADCAST=true',
                ]));
        }

        if ($isMainnet && $isMint && !($config->allowMainnetMint ?? false)) {
            return $this->response
                ->setStatusCode(403)
                ->setJSON($this->jsonEnvelope(false, 'Mainnet Solana minting is disabled by configuration.', [
                    'action' => $action,
                    'network' => $network,
                    'dry_run' => true,
                    'broadcast' => false,
                    'requires_config' => 'SOLANA_ALLOW_MAINNET_MINT=true',
                ]));
        }

        if (($config->requireWalletSignature ?? true) && $signature === '' && !$dryRun) {
            return $this->response
                ->setStatusCode(403)
                ->setJSON($this->jsonEnvelope(false, 'Wallet signature is required before Solana transaction execution.', [
                    'action' => $action,
                    'network' => $network,
                    'dry_run' => true,
                    'broadcast' => false,
                    'requires_field' => 'wallet_signature',
                ]));
        }

        if ($dryRun) {
            return $this->response
                ->setStatusCode(202)
                ->setJSON($this->jsonEnvelope(true, 'Solana transaction dry-run/preflight accepted. No transaction was broadcast.', [
                    'action' => $action,
                    'network' => $network,
                    'dry_run' => true,
                    'broadcast' => false,
                ]));
        }

        return null;
    }

    private function jsonEnvelope(bool $success, string $message, array $data = [], array $errors = []): array
    {
        $network = 'devnet';
        try {
            $service = service('solanaService');
            if (is_object($service) && method_exists($service, 'currentNetwork')) {
                $network = $service->currentNetwork();
            }
        } catch (\Throwable $e) {
            $network = 'unknown';
        }

        return [
            'success' => $success,
            'message' => $message,
            'data' => $this->sanitizeWalletPayload($data),
            'errors' => $this->sanitizeWalletPayload($errors),
            'meta' => [
                'request_id' => bin2hex(random_bytes(8)),
                'network' => $network,
                'timestamp' => date('c'),
            ],
        ];
    }

    private function sanitizeWalletPayload(array $wallet): array
    {
        $blocked = ['privateKey', 'private_key', 'access_token', 'secret', 'secret_key', 'secret_key_b64', 'seed', 'seed_b64', 'mnemonic'];
        foreach ($blocked as $key) {
            unset($wallet[$key]);
        }
        foreach ($wallet as $key => $value) {
            if (is_array($value)) {
                $wallet[$key] = $this->sanitizeWalletPayload($value);
            }
        }
        return $wallet;
    }

    private function encryptSolanaSecretForStorage(?string $secret): ?string
    {
        $secret = trim((string) $secret);

        if ($secret === '') {
            return null;
        }

        try {
            $encrypted = service('encrypter')->encrypt($secret);

            return base64_encode($encrypted);
        } catch (\Throwable $e) {
            log_message('critical', 'Unable to encrypt Solana wallet secret before storage: {message}', [
                'message' => $e->getMessage(),
            ]);

            throw new \RuntimeException('Unable to securely store Solana wallet secret.');
        }
    }

    private function privateKeySubmissionDisabledResponse()
    {
        log_message('warning', 'Blocked browser-submitted Solana private_key payload for endpoint={uri}', [
            'uri' => (string) current_url(),
        ]);

        return $this->response->setStatusCode(403)->setJSON([
            'success' => false,
            'status'  => 'error',
            'message' => 'Private key submission is disabled. Connect a supported wallet provider and use wallet-signed transactions.',
            'errors'  => [
                'reason' => 'wallet_signature_required',
            ],
        ]);
    }


}
?>
