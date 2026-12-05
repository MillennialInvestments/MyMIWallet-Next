<?php 

namespace App\Modules\User\Controllers;

use App\Controllers\BaseUserController;

use Config\Services;
use App\Libraries\{MyMIDashboard};
use App\Models\{BudgetModel, UserModel, WalletModel};
use App\Services\{AccountService, BudgetService, DashboardService, GoalTrackingService, MarketingService, ReferralService, SolanaService, UserService, WalletService};
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

#[\AllowDynamicProperties]
class ReferralController extends BaseUserController {
    use ResponseTrait;
    protected $auth;
    protected $email;
    protected $logger;
    protected $session;
    protected $siteSettings;
    protected $socialMedia;
    protected $accountService;
    protected $budgetService;
    protected $dashboardService;
    protected $goalTrackingService;
    protected $marketingService;
    protected $referralService;
    /** @var SolanaService|null */
    protected $solanaService = null;
    protected $userService;
    protected $userData;
    protected ?WalletService $walletService = null;
    protected $budgetModel;
    protected $userModel;
    protected $walletModel;

    public function initController(\CodeIgniter\HTTP\RequestInterface $request, \CodeIgniter\HTTP\ResponseInterface $response, \Psr\Log\LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        // Initialize services and libraries
        $this->auth = service('authentication');
        $this->email = Services::email();
        $this->request = Services::request();
        $this->session = Services::session();
        $this->siteSettings = config('SiteSettings');
        $this->socialMedia = config('SocialMedia');
        $this->debug = $this->siteSettings->debug; 
        $this->referralService = new ReferralService();

        // Retrieve current user ID
                

        // $this->accountService = new AccountService();
        // $this->budgetService = new BudgetService();
        // $this->dashboardService = new DashboardService();
        $this->goalTrackingService = new GoalTrackingService();
        // $this->marketingService  = new MarketingService();
        $this->solanaService  = service('solanaService');
        if (!($this->solanaService instanceof SolanaService)) {
            $this->solanaService = null;
        }

        $this->budgetModel = new BudgetModel(); 
        // $this->userModel = new UserModel(); 
//         $this->MyMIDashboard = new MyMIDashboard(); // replaced by BaseController getter 
        $this->logger = service('logger');
        $this->walletModel = new \App\Models\WalletModel();
        $this->walletService = new \App\Services\WalletService($this->logger, $this->walletModel);

//         // Initialize UserService and pass required dependencies
        // $this->cuID = getCuID();  // Assuming getCuID() is a helper or service
// $this->userService = new UserService($this->siteSettings, $this->cuID, Services::request());

        // // Fetch user data from the service
        // $this->userData = $this->getuserService()->commonData();
    }

    /**
     * Common data setup for all pages.
     */
    public function commonData(): array|ResponseInterface
    {
        $base = parent::commonData();
        if ($base instanceof ResponseInterface) {
            return $base;
        }

        $this->data = is_array($base) ? $base : [];

        $cuID = $this->resolveCurrentUserId();
        $this->cuID = $cuID;

        $userData = [];
        if ($cuID !== null) {
            try {
                $userData = $this->getMyMIUser()->getUserInformation($cuID) ?? [];
            } catch (\Throwable $e) {
                log_message('error', 'ReferralController::commonData getUserInformation failed: {message}', [
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $baseData = is_array($this->data) ? $this->data : [];
        $userData = is_array($userData) ? $userData : [];
        $this->data = array_merge($baseData, $userData);

        $this->data['siteSettings'] = $this->siteSettings;
        $this->data['debug']        = (int) ($this->siteSettings->debug ?? 0);
        $this->data['uri']          = $this->request?->getUri();
        $this->data['userAgent']    = $this->request?->getUserAgent();
        $this->data['date']         = $this->siteSettings->date ?? date('Y-m-d');
        $this->data['time']         = $this->siteSettings->time ?? date('H:i:s');
        $this->data['cuID']         = $cuID;

        try {
            $this->data['getFeatures'] = $this->getMyMIDashboard()->getFeatures();
        } catch (\Throwable $e) {
            log_message('error', 'ReferralController::commonData getFeatures failed: {message}', [
                'message' => $e->getMessage(),
            ]);
            $this->data['getFeatures'] = [];
        }

        $dashboardInfo = [];
        if ($cuID !== null) {
            try {
                $dashboardInfo = $this->getMyMIDashboard()->dashboardInfo($cuID) ?? [];
            } catch (\Throwable $e) {
                log_message('error', 'ReferralController::commonData dashboardInfo failed: {message}', [
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $this->data['progressGoalData']   = is_array($dashboardInfo['progressGoalData'] ?? null) ? $dashboardInfo['progressGoalData'] : [];
        $this->data['promotionalBanners'] = is_array($dashboardInfo['promotionalBanners'] ?? null) ? $dashboardInfo['promotionalBanners'] : [];

        if ($cuID !== null) {
            try {
                $this->data['totalAccountBalance'] = (float) ($this->getMyMIBudget()->getTotalAccountBalance($cuID) ?? 0);
            } catch (\Throwable $e) {
                log_message('error', 'ReferralController::commonData getTotalAccountBalance failed: {message}', [
                    'message' => $e->getMessage(),
                ]);
                $this->data['totalAccountBalance'] = (float) ($this->data['totalAccountBalance'] ?? 0);
            }

            try {
                $this->data['completedGoals'] = $this->getGoalTrackingService()->getCompletedGoals($cuID) ?? [];
                $this->data['pendingGoals']   = $this->getGoalTrackingService()->getPendingGoals($cuID) ?? [];
            } catch (\Throwable $e) {
                log_message('error', 'ReferralController::commonData goal tracking failed: {message}', [
                    'message' => $e->getMessage(),
                ]);
                $this->data['completedGoals'] = $this->data['completedGoals'] ?? [];
                $this->data['pendingGoals']   = $this->data['pendingGoals'] ?? [];
            }

            try {
                $this->data['userBudget']  = $this->getMyMIBudget()->getUserBudget($cuID) ?? [];
            } catch (\Throwable $e) {
                log_message('error', 'ReferralController::commonData getUserBudget failed: {message}', [
                    'message' => $e->getMessage(),
                ]);
                $this->data['userBudget'] = $this->data['userBudget'] ?? [];
            }

            try {
                $this->data['userWallets'] = $this->getMyMIWallets()->getUserWallets($cuID) ?? [];
            } catch (\Throwable $e) {
                log_message('error', 'ReferralController::commonData getUserWallets failed: {message}', [
                    'message' => $e->getMessage(),
                ]);
                $this->data['userWallets'] = $this->data['userWallets'] ?? [];
            }
        } else {
            $this->data['totalAccountBalance'] = (float) ($this->data['totalAccountBalance'] ?? 0);
            $this->data['completedGoals']      = $this->data['completedGoals'] ?? [];
            $this->data['pendingGoals']        = $this->data['pendingGoals'] ?? [];
            $this->data['userBudget']          = $this->data['userBudget'] ?? [];
            $this->data['userWallets']         = $this->data['userWallets'] ?? [];
        }

        $userSolanaData = [];
        if ($cuID !== null) {
            try {
                $userSolanaData = $this->getSolanaService()->getSolanaData($cuID) ?? [];
            } catch (\Throwable $e) {
                log_message('error', 'ReferralController::commonData getSolanaData failed: {message}', [
                    'message' => $e->getMessage(),
                ]);
            }
        }
        $solanaWallets = is_array($userSolanaData['userSolanaWallets'] ?? null) ? $userSolanaData['userSolanaWallets'] : [];
        $this->data['cuSolanaDW']    = $solanaWallets['cuSolanaDW']   ?? null;
        $this->data['cuSolanaTotal'] = (float) ($solanaWallets['cuSolanaTotal'] ?? 0);
        $this->data['cuSolanaValue'] = (float) ($solanaWallets['cuSolanaValue'] ?? 0);

        $this->data['solanaNetworkStatus'] = [
            'healthy'  => false,
            'slot'     => null,
            'version'  => null,
            'status'   => 'offline',
            'degraded' => true,
        ];
        try {
            $svc = $this->solanaService instanceof SolanaService ? $this->solanaService : (service('solanaService') ?: null);
            if ($svc instanceof SolanaService) {
                $this->data['solanaNetworkStatus'] = $svc->getSafeNetworkStatus();
                $this->solanaService = $svc;
            } else {
                log_message('info', 'ReferralController::commonData getNetworkStatus skipped: SolanaService not configured');
            }
        } catch (\Throwable $e) {
            log_message('error', 'ReferralController::commonData getNetworkStatus failed: {message}', [
                'message' => $e->getMessage(),
            ]);
            $this->data['solanaNetworkStatus']['error'] = $e->getMessage();
        }

        $userReferrals = [];
        $userLinks = [];
        $commissionEarnings = [];
        $commissionHistory  = [];
        $referralSuccess    = [];
        if ($cuID !== null) {
            try {
                $userReferrals = $this->referralService->getUserReferralData($cuID) ?? [];
            } catch (\Throwable $e) {
                log_message('error', 'ReferralController::commonData getUserReferralData failed: {message}', [
                    'message' => $e->getMessage(),
                ]);
            }

            try {
                $userLinks = $this->referralService->generateReferralLinks($cuID) ?? [];
            } catch (\Throwable $e) {
                log_message('error', 'ReferralController::commonData generateReferralLinks failed: {message}', [
                    'message' => $e->getMessage(),
                ]);
            }

            try {
                $commissionEarnings = $this->referralService->calculateCommissions($cuID) ?? [];
            } catch (\Throwable $e) {
                log_message('error', 'ReferralController::commonData calculateCommissions failed: {message}', [
                    'message' => $e->getMessage(),
                ]);
            }

            try {
                $commissionHistory = $this->referralService->getCommissionHistory($cuID) ?? [];
            } catch (\Throwable $e) {
                log_message('error', 'ReferralController::commonData getCommissionHistory failed: {message}', [
                    'message' => $e->getMessage(),
                ]);
            }

            try {
                $referralSuccess = $this->referralService->getReferralSuccess($cuID) ?? [];
            } catch (\Throwable $e) {
                log_message('error', 'ReferralController::commonData getReferralSuccess failed: {message}', [
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $this->data['userReferrals']       = $userReferrals;
        $this->data['userLinks']           = $userLinks;
        $this->data['commissionEarnings']  = $commissionEarnings;
        $this->data['commissionHistory']   = $commissionHistory;
        $this->data['referralSuccess']     = $referralSuccess;

        return $this->data;
    }
    

    /**
     * Display the main referral program page.
     */
    public function index()
    {
        $common = $this->commonData();
        if ($common instanceof ResponseInterface) {
            return $common;
        }
        $this->data['pageTitle'] = 'Referral Program | MyMI Wallet';
        return $this->renderTheme('UserModule\Views\Referral_Program\index', $this->data);
    }

    public function create()
    {
        $common = $this->commonData();
        if ($common instanceof ResponseInterface) {
            return $common;
        }
        $this->data['pageTitle'] = 'Referral Program | MyMI Wallet';
        return $this->renderTheme('UserModule\Views\Referral_Program\Create', $this->data);
    }

    public function share()
    {
        $common = $this->commonData();
        if ($common instanceof ResponseInterface) {
            return $common;
        }
        $this->data['pageTitle'] = 'Share Your Referral Link | MyMI Wallet';

        // Sign-ups are credited through register/<referrer code>
        // (RegistrationAttributionService). The old link, /referral/<user id>,
        // had no route and exposed the internal user id; the view was missing.
        $code = (string) ($this->referralService->getUserReferralData($this->cuID)['cuReferrerCode'] ?? '');
        $referralLink = $code !== '' ? site_url('register/' . rawurlencode($code)) : null;
        $message = $referralLink === null ? '' : 'I use MyMI Wallet to budget, track my investments and follow the markets. Join me: ' . $referralLink;

        $this->data['referralLink'] = $referralLink;
        $this->data['shareMessage'] = $message;
        $this->data['emailSubject'] = 'Join me on MyMI Wallet';
        $this->data['emailBody'] = "Hi,\n\n" . $message . "\n";
        $this->data['facebookShareLink'] = $referralLink === null ? null : 'https://www.facebook.com/sharer/sharer.php?u=' . urlencode($referralLink);
        $this->data['twitterShareLink'] = $referralLink === null ? null : 'https://twitter.com/intent/tweet?text=' . urlencode($message);
        $this->data['linkedinShareLink'] = $referralLink === null ? null : 'https://www.linkedin.com/sharing/share-offsite/?url=' . urlencode($referralLink);

        return $this->renderTheme('UserModule\Views\Referral_Program\share', $this->data);
    }
    
    public function sendReferralEmail()
    {
        log_message('info', 'sendReferralEmail method triggered.');
    
        // Check if the request is AJAX or JSON
        $isAjaxOrJson = $this->request->isAJAX()
            || str_contains(strtolower((string) $this->request->getHeaderLine('Content-Type')), 'application/json')
            || str_contains(strtolower((string) $this->request->getHeaderLine('Accept')), 'application/json');

        if (! $isAjaxOrJson) {
            log_message('error', 'Non-AJAX request received.');
            return $this->response->setStatusCode(400)->setJSON([
                'success' => false, 
                'message' => 'Invalid request method. Please use AJAX.'
            ]);
        }

        // Strict IDOR prevention: resolve user identity strictly from the active session
        $userID = (int) ($this->cuID ?? $this->resolveCurrentUserId() ?? 0);
        if ($userID <= 0) {
            return $this->response->setStatusCode(401)->setJSON([
                'success' => false,
                'message' => 'You must be signed in to send referral invitations.',
            ]);
        }
    
        // Log that referral request is being processed
        log_message('info', 'Processing referral invitation request for user ID: ' . $userID);
    
        // Get the data from the request (JSON or Post)
        $data = $this->request->getJSON(true) ?: (array) $this->request->getPost();
    
        $referralEmail = strtolower(trim((string) ($data['referral_email'] ?? '')));
        $ipAddress = $this->request->getIPAddress();

        // Resolve or generate unique referral code
        $referrerCode = $this->referralModel?->getReferrerCode($userID);
        if (empty($referrerCode)) {
            $referrerCode = 'MyMI-' . $userID;
        }
    
        log_message('info', 'Referral process initiated by UserID: ' . $userID . ', Target Email: ' . $referralEmail);
    
        // Validate email
        if (!filter_var($referralEmail, FILTER_VALIDATE_EMAIL)) {
            log_message('error', 'Invalid email address submitted: ' . $referralEmail);
            return $this->response->setStatusCode(422)->setJSON(['success' => false, 'message' => 'Invalid email address.']);
        }
    
        // Check if the email is associated with an existing account
        if ($this->userModel) {
            $existingUser = $this->userModel->where('email', $referralEmail)->first();
            if ($existingUser) {
                log_message('warning', 'Referral email already in use by an existing account: ' . $referralEmail);
                return $this->response->setStatusCode(409)->setJSON(['success' => false, 'message' => 'The email is already associated with an existing account.']);
            }
        }
    
        // Store referral data in the database
        $referralData = [
            'referrer_code' => $referrerCode,
            'user_id' => $userID,
            'user_ip_address' => $ipAddress,
            'signup_date' => date('Y-m-d H:i:s'),
            'type' => 'Email',
            'city' => $this->userData['cuCity'] ?? null,
            'state' => $this->userData['cuState'] ?? null,
            'country' => $this->userData['cuCountry'] ?? null,
            'zipcode' => $this->userData['cuZipCode'] ?? null,
            'active' => 1,
            'referral_email' => $referralEmail
        ];
    
        if (!empty($this->debug)) {
            log_message('info', 'Storing referral data: ' . print_r($referralData, true));
        }
    
        // Store referral data in the database
        $subscriberData = [
            'email' => $referralEmail,
            'referral' => $referrerCode,
            'category' => 'Referral Program',
            'subject' => 'Member Referral', 
            'topic' => 'Referrer ' . $referrerCode . ' referred the following user: ' . $referralEmail,
            'beta' => $this->siteSettings->beta,
            'date' => date('Y-m-d'),
            'hostTime' => date('Y-m-d H:i:s'),
            'time' => date('H:i:s'), 
            'user_id' => $userID, 
            'user_ip' => $ipAddress
        ];
    
        if (!empty($this->debug)) {
            log_message('info', 'Storing referral data: ' . print_r($subscriberData, true));
        }

        $stored = $this->referralService->storeReferral($referralData , $subscriberData);
    
        if (!$stored) {
            log_message('error', 'Failed to store referral data for email: ' . $referralEmail);
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Could not store referral.']);
        }
    
        // Log after successfully storing referral data
        log_message('info', 'Referral data stored successfully for email: ' . $referralEmail);
    
        // Send email
        $referrerName = $this->referralService->getUserNameByID($userID);
        $referralLink = site_url('/Referral/Register/' . $referrerCode);
        try {
            $emailContent = view('emails/referral_invite', [
                'youtube_video_id' => $this->socialMedia->promotional_yt_video ?? '',
                'referral_link' => $referralLink,
                'referrer_name' => $referrerName
            ]);
        } catch (\Throwable) {
            $emailContent = "Hi,\n\n{$referrerName} has invited you to join MyMI Wallet!\nSign up here: {$referralLink}\n";
        }
    
        $this->email->setTo($referralEmail);
        $this->email->setSubject('Join MyMI Wallet Today!');
        $this->email->setMessage($emailContent);
    
        if ($this->email->send()) {
            log_message('info', 'Referral email sent successfully to: ' . $referralEmail);
    
            return $this->response->setJSON([
                'success' => true, 
                'message' => 'Referral invitation sent successfully.',
                'redirect' => previous_url()
            ]);
        } else {
            $error = $this->email->printDebugger(['headers']);
            log_message('warning', 'Email send skipped/failed for: ' . $referralEmail . ' Debug: ' . $error);
            return $this->response->setJSON([
                'success' => true,
                'message' => 'Referral recorded. Email invitation queued.',
                'redirect' => previous_url(),
            ]);
        }
    }
    
    
    /**
     * Display the user's referrals and related information.
     */
    public function My_Referrals() {
        $this->commonData();
        $this->data['pageTitle'] = 'My Referrals | MyMI Wallet';
        // The view read $_SESSION['allSessionData'], which nothing sets any more.
        $this->data['userReferralData'] = $this->referralService->getUserReferralData($this->cuID);
        return $this->renderTheme('UserModule\Views\Referral_Program/My_Referrals', $this->data);
    }

    /**
     * Display a list of users in the referral program.
     */
    public function Users() {
        $this->commonData();
        $this->data['pageTitle'] = 'Referral Program Users | MyMI Wallet';
        return $this->renderTheme('UserModule\Views\Referral_Program/Users', $this->data);
    }

    /**
     * Show the Marketing Affiliate Program Agreement page.
     */
    public function Marketing_Affiliate_Program_Agreement() {
        $this->commonData();
        $this->data['pageTitle'] = 'Marketing Affiliate Program Agreement | MyMI Wallet';
        return $this->renderTheme('UserModule\Views\Referral_Program/Marketing_Affiliate_Program_Agreement', $this->data);
    }

    /**
     * Display the referral program application page.
     */
    public function Apply() {
        $this->commonData();
        $this->data['pageTitle'] = 'Apply for Referral Program | MyMI Wallet';
        $this->data['referrerCode'] = $this->cuID ? \App\Services\Forms\ReferralApplicationService::referrerCode((int) $this->cuID) : '';
        return $this->renderTheme('UserModule\Views\Referral_Program/Apply', $this->data);
    }

    /**
     * GT-FORM-ROUTES-001: POST Referral-Program/Apply. Replaces the CodeIgniter 3
     * User/Referral_Program/Application_Manager endpoint. The user id comes from
     * the session; the application waits for admin review (active = 0).
     */
    public function submitApplication() {
        $this->commonData();
        $userId = (int) ($this->cuID ?? 0);
        $json = $this->request->getJSON(true);
        $input = is_array($json) ? $json : (array) $this->request->getPost();

        $result = (new \App\Services\Forms\ReferralApplicationService())->apply(
            $userId,
            (string) ($this->data['cuUserType'] ?? ''),
            $input,
            $this->request->getIPAddress()
        );

        $messages = [
            'stored'          => 'Application submitted. Our team will review it within 24 to 48 hours.',
            'already_applied' => 'You have already applied to the referral program.',
            'invalid_input'   => 'Please check the form and try again.',
            'not_signed_in'   => 'Please sign in to apply.',
            'table_missing'   => 'Referral applications are not available yet.',
            'db_error'        => 'Your application could not be saved. Please try again.',
        ];
        $message = $messages[$result['reason']] ?? $messages['db_error'];

        if ($this->request->isAJAX() || is_array($json)) {
            $code = $result['ok'] ? 200 : match ($result['reason']) {
                'invalid_input' => 422,
                'already_applied' => 409,
                'not_signed_in' => 401,
                default => 500,
            };

            return $this->response->setStatusCode($code)->setJSON([
                'status'   => $result['ok'] ? 'success' : 'error',
                'message'  => $message,
                'errors'   => $result['errors'] ?? [],
                'redirect' => $result['ok'] ? site_url('Referral-Program/Success') : null,
            ]);
        }

        if ($result['ok']) {
            return redirect()->to(site_url('Referral-Program/Success'));
        }

        return redirect()->back()->withInput()->with('error', $message);
    }

    /**
     * Referral program application success page.
     */
    public function Success() {
        $this->commonData();
        $this->data['pageTitle'] = 'Referral Program Success | MyMI Wallet';
        return $this->renderTheme('UserModule\Views\Referral_Program/Success', $this->data);
    }

    /**
     * GT-FORM-ROUTES-001: admin list of referral applications (was the CodeIgniter 3
     * New_Affiliate_Information form, whose save method never existed).
     */
    public function New_Affiliate_Information() {
        $this->commonData();
        $this->data['pageTitle'] = 'Referral Applications | MyMI Wallet';
        $this->data['applications'] = (new \App\Services\Forms\ReferralApplicationService())->listApplications();
        return $this->renderTheme('UserModule\Views\Referral_Program/New_Affiliate_Information', $this->data);
    }

    /**
     * Activate an affiliate application (admin only, POST; see Routes.php).
     */
    public function Activate_Affiliate($id) {
        $ok = (new \App\Services\Forms\ReferralApplicationService())->activate((int) $id);
        return redirect()->to(site_url('Referral-Program/Applications'))
            ->with($ok ? 'message' : 'error', $ok ? 'Affiliate activated.' : 'Could not activate that affiliate.');
    }

    /**
     * Handle new affiliate procedure page.
     */
    public function New_Affiliate_Procedure() {
        $this->commonData();
        $this->data['pageTitle'] = 'New Affiliate Procedure | MyMI Wallet';
        return $this->renderTheme('UserModule\Views\Referral_Program/New_Affiliate_Procedure', $this->data);
    }

    /**
     * Process referral payouts using different payment methods.
     */
    public function processPayments() {
        $this->commonData();
        $this->referralService->processReferralPayments($this->cuID);
        return redirect()->back()->with('message', 'Referral payments processed successfully.');
    }


    public function sendFollowUpEmails()
    {
        $this->referralService->sendFollowUpEmails();
    }

    /**
     * Save new referral or update existing data.
     */
    private function saveData($type = 'insert', $id = 0) {
        helper(['form', 'url']);
        $validation = \Config\Services::validation();
        $validation->setRules($this->referralService->getValidationRules($type));

        if (!$validation->withRequest($this->request)->run()) {
            return false;
        }

        $data = $this->referralService->prepareData($this->request->getPost());
        return $type === 'insert' ? $this->referralService->saveReferral($data) : $this->referralService->updateReferral($id, $data);
    }
}
