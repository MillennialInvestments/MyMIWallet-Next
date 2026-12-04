<?php
declare(strict_types=1);

// app/Config/Routes.php
use App\Modules\Advisor\Controllers\AdvisorController;
use CodeIgniter\Router\RouteCollection;
use Config\Services; // ← add this line

/**
 * @var RouteCollection $routes
 */
$routes = Services::routes();
helper('ai');
$routes->get('index.php', 'Home::index');
$routes->get('index.php/', 'Home::index');
// Preserve legacy index.php auth POST submits without downgrading to GET redirects.
$routes->get('index.php/login', 'AuthController::login');
$routes->post('index.php/login', 'AuthController::attemptLogin');
$routes->get('index.php/register', 'AuthController::register');
$routes->post('index.php/register', 'AuthController::attemptRegister');
// app/Config/Routes.php
// $routes->get('assets/(.*)', 'Assets::file/$1');
// $routes->get('favicon.ico', 'Assets::favicon');
// Optional, but helpful:
$routes->addRedirect('index.php/(:any)', '$1', 301);
$routes->addRedirect('index.php', '/', 301);
$routes->addRedirect('index.php/', '/', 301);
$routes->addRedirect('index.php/images/(:any)', 'images/$1', 301);
$routes->get('assets/(:any)', static function () {
    throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
});


// --- BEGIN: Default + explicit routes ---
$routes->setDefaultNamespace('App\Controllers');
$routes->setDefaultController('Home');   // change if you have a different landing controller
$routes->setDefaultMethod('index');
$routes->setTranslateURIDashes(false);
// The 404 override must return a string: CodeIgniter 4.7 echoes a Closure
// override's return value (CodeIgniter::display404errors), so returning a
// Response object was a fatal "could not be converted to string" (HTTP 500).
// The handler below sets status/headers on the shared response and the
// wrapper hands CodeIgniter only the body.
$mymi404Handler = static function () {
    $request = service('request');
    $method = strtoupper((string) $request->getMethod());
    $path = '/' . ltrim((string) $request->getUri()->getPath(), '/');
    $query = (string) ($request->getUri()->getQuery() ?? '');
    $lowerPath = strtolower($path);
    $lowerQuery = strtolower($query);
    $trimmedPath = trim($lowerPath, '/');

    $isHealthProbe = $method === 'HEAD'
        && in_array($lowerPath, ['/', '/index.php', '/index.php/'], true);

    $isWpProbe = str_contains($lowerPath, 'wp-json')
        || str_contains($lowerPath, '/wp/')
        || str_starts_with($lowerPath, '/wp-')
        || str_starts_with($lowerPath, '/wp-content/')
        || str_contains($lowerQuery, 'rest_route=/wp/v2/');

    $noisePatterns = [
        '.env', '.git', 'composer.json', 'composer.lock', 'phpinfo.php', 'server.js',
        'docker-compose', '.yaml', '.yml', '.ini', '.sql', '/vendor/', '/storage/', '/backup',
    ];

    $suspiciousRootPhpFiles = [
        '/adminfuns.php',
        '/sx_pms.php',
        '/wp-info.php',
        '/wp-test.php',
        '/like.php',
        '/we.php',
        '/wp.php',
        '/wp-indx.php',
        '/zoo.php',
    ];

    $isHostileProbe = $isWpProbe || in_array($lowerPath, $suspiciousRootPhpFiles, true);
    foreach ($noisePatterns as $needle) {
        if (str_contains($lowerPath, $needle)) {
            $isHostileProbe = true;
            break;
        }
    }

    $appRoutePrefixes = [
        'api/',
        'user/',
        'users/',
        'investments/',
        'management/',
        'exchange/',
        'features/',
        'premium-features/',
        'premium_features/',
        'dashboard/',
        'wallets/',
        'knowledgebase/',
    ];

    $isLikelyAppRoute = false;
    foreach ($appRoutePrefixes as $prefix) {
        if (str_starts_with($trimmedPath, $prefix)) {
            $isLikelyAppRoute = true;
            break;
        }
    }

    $classification = match (true) {
        $isHealthProbe => 'health_probe',
        $isHostileProbe => 'security_probe',
        $isLikelyAppRoute => 'app_route_missing',
        default => 'unknown_404',
    };

    $logLevel = match ($classification) {
        'health_probe' => 'debug',
        'security_probe' => 'notice',
        'app_route_missing' => 'error',
        default => 'warning',
    };

    log_message($logLevel, '[404_ROUTE]', [
        'method' => $method,
        'uri' => current_url(),
        'path' => $path,
        'query' => $query,
        'referrer' => $_SERVER['HTTP_REFERER'] ?? null,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
        'classification' => $classification,
    ]);

    if ($isHealthProbe) {
        return service('response')
            ->setStatusCode(204)
            ->setContentType('text/plain')
            ->setBody('');
    }

    if ($isWpProbe) {
        return service('response')
            ->setStatusCode(410)
            ->setContentType('text/plain')
            ->setBody('Gone');
    }

    if (preg_match('/\.(js|mjs)$/i', $path) === 1) {
        return service('response')
            ->setStatusCode(404)
            ->setContentType('application/javascript')
            ->setBody("/* 404 Not Found: {$path} */");
    }

    if (str_starts_with(strtolower(trim($path, '/')), 'api/')) {
        return service('response')
            ->setStatusCode(404)
            ->setJSON([
                'error' => 'not_found',
                'message' => 'Route not found.',
                'path' => $path,
            ]);
    }

    return view('errors/auto_route_fallback', [
        'url' => current_url(),
        'path' => $path,
    ]);
};
$routes->set404Override(static function () use ($mymi404Handler): string {
    $out = $mymi404Handler();

    return $out instanceof \CodeIgniter\HTTP\ResponseInterface ? (string) $out->getBody() : (string) $out;
});

$routes->get('/', 'Home::index');
$routes->head('/', 'Home::index');
// Explicit home route. If you don't have Home::index, temporarily redirect to /login.
// $routes->get('/', function () {
//     return redirect()->to('/login');  // change to 'Home::index' once that exists
// });

// Simple health check that should return 200 without auth
$routes->get('healthz', 'System\HealthController::healthz', ['as' => 'healthz']);
if (ENVIRONMENT !== 'production') {
    $routes->get('test/crash', 'Test::crash');
}
if (ENVIRONMENT !== 'production') {
    $routes->get('debug/manual-exception', static function () {
        throw new \Exception('Manual test exception');
    });
}
$routes->get('ops/health', '\\App\\Controllers\\OpsHealthController::index', ['filter' => 'permission:admin.access']);
$routes->get('Maintenance', 'MaintenanceController::index');

$routes->get('API/Ops/health-score', '\\App\\Controllers\\OpsHealthController::score', ['filter' => 'permission:admin.access']);
$routes->get('API/Ops/filesystem-status', '\\App\\Controllers\\Api\\OpsFilesystemStatusController::index', ['filter' => 'permission:admin.access']);
$routes->get('API/docs', '\\App\\Controllers\\Api\\SwaggerDocsController::index', ['filter' => 'permission:admin.access']);
$routes->group('admin/ops', ['filter' => 'permission:admin.access'], static function ($routes) {
    $routes->get('health', '\\App\\Controllers\\OpsHealthController::index');
    $routes->post('health/run', '\\App\\Controllers\\OpsHealthController::run');
});


// CoinVault project coin vault routes. Keep explicit because auto-routing is disabled.
$routes->group('Admin/CoinVault', ['namespace' => '\App\Modules\CoinVault\Controllers', 'filter' => 'permission:admin.access'], static function ($routes) {
    $routes->get('/', 'CoinVaultController::index');
    $routes->get('Projects', 'CoinVaultController::projects');
    $routes->get('Project/(:num)', 'CoinVaultController::project/$1');
    $routes->get('Contributions', 'CoinVaultController::contributions');
    $routes->get('Payouts', 'CoinVaultController::payouts');
    $routes->get('Wallet/(:num)', 'CoinVaultController::wallet/$1');
});

// Crypto checkout support admin routes (MYMI-XCHAIN-001 W1)
$routes->group('Admin/Crypto', ['namespace' => '\App\Modules\Admin\Controllers', 'filter' => 'permission:admin.access'], static function ($routes) {
    $routes->get('Checkouts', 'CryptoCheckoutsController::index');
    $routes->post('Checkouts/Action', 'CryptoCheckoutsController::action');
});
$routes->group('API/CoinVault', ['namespace' => '\App\Modules\CoinVault\Controllers\Api'], static function ($routes) {
    $routes->post('contributionEvent', 'CoinVaultApiController::contributionEvent');
    $routes->post('approveContribution/(:num)', 'CoinVaultApiController::approveContribution/$1', ['filter' => 'permission:admin.access']);
    $routes->post('rejectContribution/(:num)', 'CoinVaultApiController::rejectContribution/$1', ['filter' => 'permission:admin.access']);
    $routes->post('requestPayout', 'CoinVaultApiController::requestPayout', ['filter' => 'login']);
    $routes->post('approvePayout/(:num)', 'CoinVaultApiController::approvePayout/$1', ['filter' => 'permission:admin.access']);
    $routes->post('rejectPayout/(:num)', 'CoinVaultApiController::rejectPayout/$1', ['filter' => 'permission:admin.access']);
});

// Docs index for AI orchestration
$routes->group('API/Docs', ['namespace' => '\App\Modules\APIs\Controllers'], static function($routes) {
    $routes->get('index', '\\App\\Modules\\APIs\\Controllers\\DocsAPIController::index');
    $routes->get('view', '\\App\\Modules\\APIs\\Controllers\\DocsAPIController::view');
});

// (Optional) temporarily enable auto-routing to confirm controller wiring
$routes->setAutoRoute(false);
// --- END: Default + explicit routes ---


$routes->addRedirect('Home', '/', 301);
$routes->addRedirect('News', 'Blog/News-And-Updates', 301);
$routes->get('Stock/(:segment)/(:segment)', 'StockController::show/$1/$2');
// SEO Blog Routes
$routes->get('blog', 'Blog::index');
$routes->get('blog/category/(:segment)', 'Blog::category/$1');
$routes->get('blog/(:segment)', 'Blog::post/$1');
// $routes->get('Dashboard', '\\App\\Modules\\User\\Controllers\\BudgetController::index', ['filter' => 'login']);

// app/Config/Routes.php
$routes->get('/sw.js', 'ServiceWorker::index');
$routes->get('/Apex/Referral', 'Home::apexReferral');
$routes->get('/Apex/Referral/(:segment)', 'Home::apexReferral/$1');
$routes->get('/Corporate-Earnings', 'Home::corporateEarnings');
$routes->get('/Corporate-Earnings/(:segment)', 'Home::corporateEarnings/$1');
$routes->get('/Economic-Calendar', 'Home::economicCalendar');
$routes->get('/Economic-Calendar/(:segment)', 'Home::economicCalendarContent/$1');
// $routes->get('Exchange/(:segment)', 'Home::exchange/$1');
$routes->get('/Getting-Started/(:segment)/(:segment)', 'Home::gettingStarted');
$routes->get('/Getting-Started/(:segment)', 'Home::gettingStarted');
$routes->get('/Getting-Started', 'Home::gettingStarted');
$routes->post('Notes/save', '\\App\\Controllers\\NotesController::save', ['filter' => 'login']); // GT-FORM-ROUTES-001: Advisor "Save to Notes"
// MyMI Secure Transfer (MST1): end-to-end encrypted wallet-to-wallet files. 404 unless SECURE_TRANSFER_ENABLED.
// Solana Pay checkout (USDC on Solana, buyer's own wallet signs). Off until SOLANA_PAY_ENABLED and migrated.
$routes->group('Pay/Solana', ['namespace' => '\App\Modules\User\Controllers', 'filter' => ['login', 'noStore']], static function ($routes) {
    $routes->get('/', 'SolanaPayController::index');
    $routes->post('Checkout', 'SolanaPayController::checkout');
    $routes->get('Status/(:segment)', 'SolanaPayController::status/$1');
});
// Crypto checkout on Ethereum, Base, XRP Ledger and Bitcoin (buyer's own wallet pays). Off until CRYPTO_PAY_ENABLED, a network and migrated.
$routes->group('Pay/Crypto', ['namespace' => '\App\Modules\User\Controllers', 'filter' => ['login', 'noStore']], static function ($routes) {
    $routes->get('/', 'SolanaPayController::index');
    $routes->post('Checkout', 'SolanaPayController::cryptoCheckout');
    $routes->get('Status/(:segment)', 'SolanaPayController::cryptoStatus/$1');
});
// MYMI-XCHAIN-001 W5: Non-custodial DEX swaps (Jupiter on Solana, 0x on EVM)
$routes->group('Swaps', ['namespace' => '\App\Modules\User\Controllers', 'filter' => ['login', 'noStore', 'feature:swaps']], static function ($routes) {
    $routes->get('/', 'SwapsController::index');
    $routes->post('Quote', 'SwapsController::quote');
});
// Called by the buyer's wallet app (Solana Pay transaction request); no session.
$routes->get('API/SolanaPay/Tx/(:segment)', '\App\Modules\APIs\Controllers\SolanaPayTxController::describe/$1');
$routes->post('API/SolanaPay/Tx/(:segment)', '\App\Modules\APIs\Controllers\SolanaPayTxController::transaction/$1');
$routes->options('API/SolanaPay/Tx/(:segment)', '\App\Modules\APIs\Controllers\SolanaPayTxController::options/$1');

$routes->group('SecureTransfer', ['namespace' => '\App\Modules\User\Controllers', 'filter' => ['login', 'noStore']], function ($routes) {
    $routes->get('/', 'SecureTransferController::index');
    $routes->post('challenge', 'SecureTransferController::challenge');
    $routes->post('keys', 'SecureTransferController::bindKey');
    $routes->get('keys', 'SecureTransferController::myKeys');
    $routes->post('keys/revoke', 'SecureTransferController::revokeKey');
    $routes->get('recipient/(:segment)', 'SecureTransferController::recipientKeys/$1');
    $routes->post('send', 'SecureTransferController::send');
    $routes->get('inbox', 'SecureTransferController::inbox');
    $routes->get('outbox', 'SecureTransferController::outbox');
    $routes->get('transfer/(:segment)', 'SecureTransferController::manifest/$1');
    $routes->get('blob/(:segment)', 'SecureTransferController::blob/$1');
    $routes->post('revoke', 'SecureTransferController::revokeTransfer');
});
$routes->post('Memberships/PurchaseCallback', '\\App\\Modules\\User\\Controllers\\WalletsController::membershipPurchaseCallback', ['filter' => ['login', 'feature:membership_purchases']]);
$routes->post('Memberships/SubscribeCallback', '\\App\\Modules\\User\\Controllers\\WalletsController::membershipSubscribeCallback', ['filter' => ['login', 'feature:membership_purchases,membership_subscriptions']]);
// Cancelling must keep working after the switches are turned off.
$routes->post('Memberships/CancelSubscription', '\\App\\Modules\\User\\Controllers\\WalletsController::membershipCancelSubscription', ['filter' => 'login']);
// Under API/ so the global session, CSRF and maintenance filters do not stop PayPal; the paypalWebhook filter is the guard.
$routes->post('API/PayPal/Webhook', '\\App\\Controllers\\PayPalWebhookController::receive', ['filter' => 'paypalWebhook']);
$routes->get('/Memberships', 'Home::memberships');
$routes->get('/Memberships/(:segment)', 'Home::memberships');

$routes->get('Learn/(:segment)', '\App\Modules\Public\Controllers\PublicPagesController::show/$1');
// Public preview routes
$routes->group('', ['namespace' => '\App\Modules\User\Controllers'], static function ($routes) {
    // Symbol preview (canonical)
    $routes->get('Alerts/Preview/(:segment)', 'AlertsController::preview/$1');
    // Legacy alias
    $routes->get('Preview/Alert/(:segment)', 'AlertsController::preview/$1');
});
// Legal, terms, privacy, and compliance routes (GTM-057)
$routes->get('Privacy-Policy', 'Home::privacyPolicy');
$routes->get('privacy-policy', 'Home::privacyPolicy');
$routes->get('privacy', 'Home::privacyPolicy');
$routes->get('Legal/Privacy-Policy', 'Home::privacyPolicy');
$routes->get('legal/privacy-policy', 'Home::privacyPolicy');

$routes->get('Legal/Terms-And-Conditions', 'Home::terms');
$routes->get('legal/terms-and-conditions', 'Home::terms');
$routes->get('terms-and-conditions', 'Home::terms');
$routes->get('Terms-Of-Service', 'Home::termsOfService');
$routes->get('terms-of-service', 'Home::termsOfService');
$routes->get('terms', 'Home::termsOfService');

$routes->get('disclaimer', 'Home::disclaimer');
$routes->get('disclaimers', 'Home::disclaimer');
$routes->get('legal/disclaimer', 'Home::disclaimer');
$routes->get('disclosures', 'Home::disclaimer');
$routes->get('/Customer-Support', '\App\Modules\Support\Controllers\SupportController::index');
// GT-FORM-ROUTES-001: public newsletter sign-up forms (landing page and blog posts).
$routes->post('newsletter/subscribe', '\App\Controllers\NewsletterController::subscribe');
$routes->post('Blog/Email/Subscription/Account-Manager', '\App\Controllers\NewsletterController::subscribe');
$routes->get('/Investments/News', static fn() => redirect()->to(site_url('News'), 301));
$routes->get('/Profile', '\App\Modules\User\Controllers\DashboardController::profile', ['filter' => 'login']);
$routes->get('/Purchase/MyMIGold', static fn() => redirect()->to(site_url('Wallets/Purchase/MyMI-Gold'), 301), ['filter' => ['login', 'feature:mymigold_purchases']]);
$routes->post('auth/resend-activation', 'AuthController::resendActivationCode', ['as' => 'auth/resend-activation-legacy']);
$routes->get('/How-It-Works/Purchase/MyMIGold', static fn() => redirect()->to(site_url('How-It-Works/Purchase-MyMI-Gold'), 301));
$routes->get('/How-It-Works', '\\App\\Modules\\Blog\\Controllers\\HowItWorksController::index');
$routes->get('/How-It-Works/', static fn() => redirect()->to(site_url('How-It-Works'), 301));
$routes->get('/How-It-Works/(:segment)', '\\App\\Modules\\Blog\\Controllers\\HowItWorksController::show/$1');
$routes->get('/Support/Article', static fn() => redirect()->to(site_url('Support/Article/welcome'), 301));
$routes->get('/Wallets/Purchase/Memberships/Pro', static fn() => redirect()->to(site_url('Memberships/Pro'), 301));
$routes->get('/index.php/How-It-Works', static fn() => redirect()->to(site_url('How-It-Works'), 301));
$routes->get('/index.php/How-It-Works/(:segment)', static fn($slug) => redirect()->to(site_url('How-It-Works/' . $slug), 301));

$routes->get('Sector/(:segment)', 'Home::sector/$1');
$routes->get('/resend-activation', 'AuthController::resendActivation', ['as' => 'resend-activation']);
$routes->post('/resend-activation', 'AuthController::resendActivationCode', ['as' => 'resend-activation-code']);

// Dev tools. GTM-016: never served in production. whoami echoes the session id and
// request headers (cookies), and the probes are diagnostics only.
if (ENVIRONMENT !== 'production') {
    if (class_exists('\App\Controllers\Dev\BitcoinTest')) {
        $routes->get('Dev/BitcoinTest', '\App\Controllers\Dev\BitcoinTest::index');
    }
    $routes->get('Debug/whoami', 'Debug::whoami');
    $routes->get('Debug/auth-audit-cache', 'Debug::authAuditCacheSelfTest');

    if (class_exists('\App\Controllers\Debug\CommonDataController')) {
        $routes->group('debug', ['namespace' => '\App\Controllers\Debug'], static function ($routes) {
            $routes->get('common-data/smoke', 'CommonDataController::smoke');
        });
    }
    $routes->get('debug/register-success-probe', 'AuthController::registerSuccessProbe');
}
$routes->get('API/Management/error-heatmap', 'SystemDebugController::errorHeatmap', ['filter' => 'permission:admin.access']);
$routes->get('Management/System-Debug', 'SystemDebugController::index', ['filter' => 'permission:admin.access']);

// App Health and Ops endpoints
$routes->group('', ['namespace' => 'App\Controllers'], static function($routes) {
    // Health
    $routes->get('health', 'Health::index');     // JSON {"status":"ok",...}
    $routes->get('status', 'Health::status');    // plain "OK"
    $routes->get('api/health', 'Api\\HealthController::index'); // convenient alias
    $routes->get('api/admin/chat-usage', 'Api\\AdminChatUsageController::index', ['filter' => 'permission:admin.access']);
    $routes->post('api/aiops/manual-run', 'Api\\AiOpsManualRunController::run', ['filter' => 'permission:admin.access']);
    $routes->get('ops/health', 'OpsHealthController::index', ['filter' => 'permission:admin.access']);

    // Ops (protected by X-OPCACHE-RESET header)
    $routes->get('_ops/opcache-reset', 'Ops::opcacheReset');
});

// Explicit Solana API smoke-test route for production case-sensitive URLs.
$routes->get('API/Solana/health', '\App\Modules\APIs\Controllers\SolanaAPIController::health');

// CSP violation reports (GTM-030)
$routes->post('csp-report', '\\App\\Controllers\\CspReportController::report');

// --- Auth Routes ---
// $routes->group('', ['namespace' => 'Myth\Auth\Controllers'], static function ($routes) {
$routes->group('', ['namespace' => 'App\Controllers', 'filter' => 'no-cache'], static function ($routes) {
    $routes->get('login', 'AuthController::login', ['as' => 'login']);
    $routes->post('login', 'AuthController::attemptLogin', ['as' => 'login-submit']);
    $routes->post('auth/resend-activation', 'AuthController::resendActivationCode', ['as' => 'auth/resend-activation']);
    // GTM-019: GET only shows a confirm page; the logout itself is POST + CSRF.
    $routes->get('logout', 'AuthController::logoutConfirm', ['as' => 'logout-confirm']);
    $routes->post('logout', 'AuthController::logout', ['as' => 'auth/logout']);


// GT-002-02A registration legacy aliases.
// Preserve public CTA compatibility without reviving segmented legacy registration flows.
$routes->get('Free/register', static function () {
    return redirect()->to(site_url('register'));
});
$routes->get('Beta/register', static function () {
    return redirect()->to(site_url('register'));
});

$routes->get('register', 'AuthController::register', ['as' => 'register']);
    $routes->post('register', 'AuthController::attemptRegister', ['as' => 'register-submit']);
    $routes->get('register/success', 'AuthController::registerSuccess', ['as' => 'register-success']);
    $routes->post('register/resend-activation', 'AuthController::resendRegistrationActivation', ['as' => 'register-resend-activation']);
// });

    // Shield migration test routes (parallel to the live AuthController flow).
    // GTM-013/017: not the canonical runtime, so never served in production. The
    // register-shield form creates accounts with no validation, throttle, or activation.
    if (ENVIRONMENT !== 'production') {
        $routes->get('login-shield', '\\App\\Controllers\\ShieldAuth\\Login::index', ['as' => 'login-shield']);
        $routes->post('login-shield', '\\App\\Controllers\\ShieldAuth\\Login::attempt', ['as' => 'login-shield-submit']);
        $routes->get('register-shield', '\\App\\Controllers\\ShieldAuth\\Register::index', ['as' => 'register-shield']);
        $routes->post('register-shield', '\\App\\Controllers\\ShieldAuth\\Register::attempt', ['as' => 'register-shield-submit']);
    }

// $routes->group('', ['namespace' => 'App\Controllers'], static function ($routes) {

    // TEMP: handle accidental /Login and redirect to lowercase
    $routes->get('Login', static function () {
        return redirect()->to(site_url('login'));
    });

    // GTM-016: removed `test-create-user`. It pointed at AuthController::createTempUser,
    // which no longer exists.

    // Existing integrations you already wired
    $routes->post('Auth/link-robinhood', 'AuthController::linkRobinhood');
    $routes->post('Auth/link-snaptrade', 'AuthController::linkSnapTrade');

    // Registration (including dynamic/referral patterns)
    // Placement comment: explicit Discord route declared before dynamic catch-all for intentional campaign resolution.
    $routes->get('register/(:segment)', 'AuthController::register/$1', ['as' => 'register-segment']);
    $routes->get('Discord/register', 'AuthController::register', ['as' => 'discord-register']);
    $routes->get('Discord/register/(:segment)', 'AuthController::register/$1', ['as' => 'discord-register-referral']);
    $routes->post('Discord/register', 'AuthController::attemptRegister', ['as' => 'discord-register-attempt']);
    $routes->post('Discord/register/(:segment)', 'AuthController::attemptRegister');

    // Generic dynamic register routes are disabled to keep canonical /register unambiguous.
    // Keep Discord and explicit register-segment routes for campaign/referral use-cases.
    // $routes->get('(:segment)/register', 'AuthController::register', ['as' => 'dynamic-register']);
    // $routes->get('(:segment)/register/(:segment)', 'AuthController::register/$2', ['as' => 'dynamic-register-referral']);
    // $routes->post('(:segment)/register', 'AuthController::attemptRegister');
    // $routes->post('(:segment)/register/(:segment)', 'AuthController::attemptRegister');

    // Activation
    $routes->get('activate', 'AuthController::activateAccount', ['as' => 'activate']);
    $routes->get('activate-account', 'AuthController::activateAccount', ['as' => 'activate-account-get']);
    $routes->post('activate-account', 'AuthController::activateAccount', ['as' => 'activate-account']);
    $routes->post('activate-account/(:segment)', 'AuthController::activateAccount', ['as' => 'activate-account-by-uri']);
    $routes->get('resend-activate-account', 'AuthController::resendActivateAccount', ['as' => 'resend-activate-account']);

    // Password Reset
    $routes->get('forgot-password', 'AuthController::forgotPassword', ['as' => 'forgot-password']);
    // GTM-018: the login and resend-activation pages link to url_to('forgot'),
    // i.e. GET /forgot. Without an app route here that GET fell through to
    // Myth's auto-discovered AuthController (Shield config), which crashed.
    // App routes load first, so this route owns GET /forgot.
    $routes->get('forgot', 'AuthController::forgotPassword');
    $routes->get('reset-password', 'AuthController::resetPassword', ['as' => 'reset-password']);
    $routes->post('forgot', 'AuthController::attemptForgot');
    $routes->post('reset-password', 'AuthController::attemptReset', ['as' => 'reset-password-attempt']);

    // 2FA (GTM-020): login challenge, plus account enrollment
    $routes->get('Auth/Two-Factor', 'Auth\\TwoFactorChallengeController::show', ['as' => 'two-factor-challenge']);
    $routes->post('Auth/Two-Factor/verify', 'Auth\\TwoFactorChallengeController::verify', ['as' => 'two-factor-verify']);
    $routes->get('Account/Two-Factor', '\\App\\Modules\\User\\Controllers\\AccountController::twoFactor', ['filter' => 'login', 'as' => 'account-two-factor']);
    $routes->post('Account/2fa/enable', '\\App\\Modules\\User\\Controllers\\AccountController::enable2fa', ['filter' => 'login']);
    $routes->post('Account/2fa/disable', '\\App\\Modules\\User\\Controllers\\AccountController::disable2fa', ['filter' => 'login']);
    $routes->post('Account/2fa/backup/regenerate', '\\App\\Modules\\User\\Controllers\\AccountController::regenerateBackupCodes', ['filter' => 'login']);

    // Privacy export and erasure (GTM-045)
    $routes->get('Account/Privacy/Requests', '\\App\\Modules\\User\\Controllers\\PrivacyController::status', ['filter' => 'login']);
    $routes->post('Account/Privacy/Export', '\\App\\Modules\\User\\Controllers\\PrivacyController::requestExport', ['filter' => 'login']);
    $routes->get('Account/Privacy/Download/(:num)', '\\App\\Modules\\User\\Controllers\\PrivacyController::download/$1', ['filter' => 'login']);
    $routes->post('Account/Privacy/Erase', '\\App\\Modules\\User\\Controllers\\PrivacyController::requestErasure', ['filter' => 'login']);
    $routes->post('Management/Privacy/Erase/(:num)/Approve', '\\App\\Modules\\User\\Controllers\\PrivacyController::adminApproveErasure/$1', ['filter' => 'role:admin']);
    $routes->post('Management/Privacy/Erase/(:num)/Reject', '\\App\\Modules\\User\\Controllers\\PrivacyController::adminRejectErasure/$1', ['filter' => 'role:admin']);

    // --- HybridAuth secondary gateway ---
    $routes->get('auth/provider/(:segment)', 'AuthController::redirectToProvider/$1', ['as' => 'auth-provider']);
    $routes->get('auth/provider/(:segment)/callback', 'AuthController::handleProviderCallback/$1', ['as' => 'auth-provider-callback']);
    $routes->get('auth/link/(:segment)', 'AuthController::linkProvider/$1', ['as' => 'auth-link-provider']);
    $routes->get('auth/unlink/(:segment)', 'AuthController::unlinkProvider/$1', ['as' => 'auth-unlink-provider']);
});

// All Remaining Custom Routes
$routes->group('', ['namespace' => '\App\Modules\User\Controllers', 'filter' => ['login', 'noStore']], function($routes) {
    $routes->get('/Account', 'DashboardController::account', ['as' => 'account']);
    $routes->post('/Account', 'DashboardController::updateProfile', ['as' => 'account.update']);
    $routes->post('api/account/update-profile', 'DashboardController::updateProfile', ['as' => 'api.account.update-profile']);
    $routes->get('/Account/Activity', 'DashboardController::activity', ['as' => 'activity']);
    $routes->get('/Account/Billing', 'DashboardController::billing', ['as' => 'billing']);
    $routes->get('/Account/Connected-Accounts', 'DashboardController::connectedAccounts', ['as' => 'connected-accounts']);
    $routes->get('/Account/Notifications', 'DashboardController::notifications', ['as' => 'notifications']);
    $routes->get('/Account/Security', 'DashboardController::Security', ['as' => 'security']);
    $routes->get('/Account/Social-Media', 'DashboardController::SocialMedia', ['as' => 'social-media']);
    $routes->get('/Accounts/createLinkToken', 'AccountController::createLinkToken', ['as' => 'create-link-token']);
    $routes->get('/Search', 'SearchController::index');
    $routes->get('/Search/(:segment)', 'SearchController::index/$1');
    // $routes->get('/Budget', 'BudgetController::index', ['as' => 'budget']);
    // $routes->get('/Investments', 'InvestmentsController::index', ['as' => 'investments']);
    // $routes->get('/Getting-Started', 'Subscribe::index', ['as' => 'getting-started']);
    $routes->get('/MyMI-Wallet', 'WalletsController::MyMIWallet', ['as' => 'mymi-wallet']);
    // $routes->get('/Profile', 'DashboardController::profile', ['as' => 'profile']);
    $routes->get('/Profile/(:segment)', 'DashboardController::profile/$1', ['as' => 'profile']);
    $routes->get('/Performance', 'DashboardController::performance', ['as' => 'performance']);
    $routes->get('/Schedule', 'DashboardController::schedule', ['as' => 'schedule']);
    // $routes->get('/Support', 'DashboardController::support', ['as' => 'support']);
    // $routes->match(['GET', 'POST'], '/', 'InvestmentsController::tradeTracker');
    $routes->get('/Trade-Tracker', 'InvestmentsController::tradeTracker', ['as' => 'mymi-trade-tracker']);
    $routes->get('/Investments/Trade-Tracker', 'InvestmentsController::tradeTracker', ['as' => 'mymi-investments-trade-tracker', 'filter' => 'login']);
    $routes->get('/Investments/Options', '\App\Modules\User\Controllers\OptionsController::index', ['as' => 'mymi-options-momentum']);
    $routes->get('/Trade-Tracker/getTradeData', 'InvestmentsController::getTradeData', ['as' => 'get-trade-tracker-data']);
    $routes->post('/Trade-Tracker/saveTradeData', 'InvestmentsController::saveTradeData', ['as' => 'save-trade-tracker-data']);
    $routes->post('/Trade-Tracker/importCsv', 'InvestmentsController::importTradesCsv', ['as' => 'import-trade-tracker-csv']);
    $routes->get('/MyMI-Gold/Goals/(:segment)', 'DashboardController::goals', ['as' => 'mymi-gold-daily-goals']);
    // $routes->get('/MyMI-Gold/Goals/Daily', 'DashboardController::goals', ['as' => 'mymi-gold-daily-goals']);
    // $routes->get('/MyMI-Gold/Goals/Weekly', 'DashboardController::goals', ['as' => 'mymi-gold-weekly-goals']);
    // $routes->get('/MyMI-Gold/Goals/Monthly', 'DashboardController::goals', ['as' => 'mymi-gold-monthly-goals']);

    // Additional secured routes here
});


$routes->group('Advisor', static function($routes) {
    $routes->get('/', '\\App\\Modules\\Advisor\\Controllers\\AdvisorController::index');
    $routes->post('generateInsight', '\\App\\Modules\\Advisor\\Controllers\\AdvisorController::generateAdvisorInsight');
    $routes->post('generateStoryboard', '\\App\\Modules\\Advisor\\Controllers\\AdvisorController::generateNewsStoryboard');
    $routes->post('tradeAnalysis/(:num)', '\\App\\Modules\\Advisor\\Controllers\\AdvisorController::generateTradeAnalysis');
});

$routes->group('API/v1', ['namespace' => '\App\Modules\APIs\Controllers', 'filter' => ['apiToken', 'ratelimit']],  function($routes) {
    $routes->match(['GET', 'POST'], 'Status', 'APIController::status');
    $routes->get('Health', 'HealthAPIController::index');
    $routes->get('Health/spark', 'HealthAPIController::spark');
    $routes->get('Ops/status', 'OpsAPIController::status');
    $routes->get('SecureTransfer/status', 'SecureTransferAPIController::status'); // counts only, for the TBI AIOps MCP
});

// Legacy /API/Status and /API/Health are served by the 'API' group below.
// They used to be addRedirect() aliases to /API/v1/*, but the same paths are
// also GET routes in that group, and CodeIgniter 4.7 then redirects to the GET
// route's handler string ("/\App\Modules\...::index"), which every client
// got back as HTTP 400 "disallowed characters". Note: the group's Status
// route points at APIController, which does not exist, so /API/Status is a 404.

$routes->group('API', ['namespace' => '\App\Modules\APIs\Controllers'],  function($routes) {
    $routes->get('/', 'APIController::index');
    $routes->match(['GET', 'POST'], '/', 'APIController::index');
    $routes->group('mobile', static function($routes) {
        $routes->post('auth/login', 'MobileAuthController::login', ['filter' => 'ratelimit']);
        $routes->post('auth/register', 'MobileAuthController::register', ['filter' => 'ratelimit']);
        $routes->post('auth/logout', 'MobileAuthController::logout', ['filter' => 'apiToken']);
        $routes->get('me', 'MobileAuthController::me', ['filter' => 'apiToken']);

        $routes->group('', ['filter' => 'apiToken'], static function($routes) {
            $routes->get('dashboard', 'MobileController::dashboard');
            $routes->get('budget', 'MobileController::budget');
            $routes->get('investments', 'MobileController::investments');
            $routes->get('alerts', 'MobileController::alerts');
        });
    });
    $routes->post('Discord/interactions', 'DiscordAPIController::interactions');
    $routes->match(['GET', 'POST'], 'Status', 'APIController::status');
    $routes->get('Health', 'HealthAPIController::index');              // /API/Health
    $routes->get('Health/spark', 'HealthAPIController::spark');        // /API/Health/spark
    $routes->get('Ops/status', 'OpsAPIController::status');
    $routes->post('Ops/dispatch', 'OpsAPIController::dispatch');
    $routes->post('Ops/ingestReport', 'OpsAPIController::ingestReport', ['filter' => 'internalToken']);
    $routes->get('Ops/reports/latest', 'OpsAPIController::latestReport');
    $routes->get('Ops/ingest-metrics', 'OpsAPIController::ingestMetrics', ['filter' => 'internalToken']);
    $routes->get('Ops/OPcacheReset', 'OpsAPIController::opcacheReset', ['filter' => 'internalToken']); // /API/Ops/OPcacheReset
    $routes->group('AiOps', static function($routes) {
        $routes->get('status', 'AiOpsAPIController::status');
        $routes->post('toggle', 'AiOpsAPIController::toggle');
        $routes->post('run', 'AiOpsAPIController::run');
        $routes->post('receiveResult', 'AiOpsAPIController::receiveResult');
    });
    $routes->group('AIOps', static function($routes) {
        $routes->get('health', 'AiOpsAPIController::health');
        $routes->post('policy/check', 'AiOpsAPIController::policyCheck');
        $routes->post('usage/log', 'AiOpsAPIController::logUsage');
        $routes->post('cache/store', 'AiOpsAPIController::cacheStore');
        $routes->get('cache/get', 'AiOpsAPIController::cacheGet');
        $routes->post('test/policy', 'AiOpsAPIController::testPolicy');
        $routes->post('toggle', 'AiOpsAPIController::toggle', ['filter' => 'permission:admin.access']);
    });
    $routes->post('Alerts/backfillEmailAlerts', 'AlertsAPIController::backfillEmailAlerts', ['filter' => 'internalToken']);
    $routes->get('cronFetchAndGenerateNews', 'ManagementAPIController::cronFetchAndGenerateNews', ['filter' => 'cronKey']);
    $routes->post('Management/backfillMarketingEmails', 'ManagementAPIController::backfillMarketingEmails', ['filter' => 'internalToken']);
    $routes->get('Management/debugLogs', 'ManagementAPIController::debugLogs', ['filter' => 'permission:admin.access']);
    $routes->group('Scanner', static function($routes) {
        $routes->get('status', 'ScannerController::status', ['filter' => 'internalToken']);
        $routes->post('run', 'ScannerController::run', ['filter' => 'internalToken']);
        $routes->get('results', 'ScannerController::results', ['filter' => 'internalToken']);
        $routes->get('results/(:segment)', 'ScannerController::symbol/$1', ['filter' => 'internalToken']);
        $routes->post('universe/sync', 'ScannerController::syncUniverse', ['filter' => 'internalToken']);
    });
    $routes->get('Management/getAutoloadHealth', 'ManagementAPIController::getAutoloadHealth', ['filter' => 'permission:admin.access']);
    $routes->get('Management/subsystems/status', 'ManagementAPIController::subsystemsStatus', ['filter' => 'permission:admin.access']);
    $routes->post('Management/subsystems/action', 'ManagementAPIController::subsystemsAction', ['filter' => 'permission:admin.access']);

    // Public Discord help/onboarding endpoints
    $routes->match(['GET', 'POST'], 'Status/(:segment)', 'APIController::status');
    $routes->match(['GET', 'POST'], 'Investments/getSymbolsByTradeType/(:segment)', 'APIController::getSymbolsByTradeType/$1');
    $routes->get('Investments/getForecastDetails/(:segment)', 'InvestmentsAPIController::getForecastDetails/$1');
    $routes->get('Investments/getConfidenceHeatmap', 'InvestmentsAPIController::getConfidenceHeatmap');
    $routes->get('Investments/getTopConfidenceBySector', 'InvestmentsAPIController::getTopConfidenceBySector');
    $routes->get('Investments/getConfidenceDistribution', 'InvestmentsAPIController::getConfidenceDistribution');
    $routes->get('Investments/getForecastAccuracySummary', 'InvestmentsAPIController::getForecastAccuracySummary');

    $routes->group('AI', function($routes) {
        $routes->post('Chat', 'AIAPIController::postChat');
        $routes->get('Notes', 'AIAPIController::listNotes');
        $routes->post('LinkSettings', 'AIAPIController::updateLinkSettings');
    });
    // Canonical Discord interactions + command registration endpoints.
    $routes->group('Discord', static function($routes) {
        $routes->get('commandsCatalog', 'DiscordAPIController::commandsCatalog');
        $routes->get('onboardingSteps', 'DiscordAPIController::onboardingSteps');
        $routes->get('sharingGuide', 'DiscordAPIController::sharingGuide');
        $routes->post('enqueue', 'DiscordAPIController::enqueue');
        $routes->post('broadcast', 'DiscordAPIController::broadcast');
        $routes->post('completeOnboardingStep', 'DiscordAPIController::completeOnboardingStep');
        $routes->get('health', 'DiscordAPIController::health');
        // $routes->post('interactions', 'DiscordAPIController::interactions');
        $routes->post('register-guild-commands', 'DiscordAPIController::registerGuildCommands');
        $routes->post('messageHook', 'DiscordAPIController::messageHook');
        $routes->get('lookup/ticker', 'DiscordAPIController::tickerLookup');
        $routes->get('lookup/crypto', 'DiscordAPIController::cryptoLookup');
        $routes->get('lookup/quote', 'DiscordAPIController::quoteLookup');
        $routes->post('webhook', 'DiscordAPIController::webhookProxy');
        $routes->post('createLinkToken', 'DiscordAPIController::createLinkToken');
        $routes->get('process-queue', 'DiscordAPIController::processQueue', ['filter' => 'internalToken']);
        $routes->get('coalesce-now', 'DiscordAPIController::coalesceNow', ['filter' => 'internalToken']);
        $routes->delete('purge-dead', 'DiscordAPIController::purgeDead');
        $routes->post('test', 'DiscordAPIController::test');
    });
    $routes->group('Mdit', ['filter' => 'authcheck'], static function($routes) {
        $routes->post('kyc/start', 'MditInvestorAPIController::startKyc');
        $routes->get('kyc/status', 'MditInvestorAPIController::kycStatus');
        $routes->post('accreditation/attest', 'MditInvestorAPIController::attestAccreditation');
        $routes->get('portfolio/summary', 'MditInvestorAPIController::portfolioSummary');

        $routes->post('deposits/initiate', 'MditDepositAPIController::initiate');
        $routes->post('deposits/confirm', 'MditDepositAPIController::confirm');
        $routes->post('issuance/mint', 'MditIssuanceAPIController::mint', ['filter' => 'permission:mdit.admin']);
        $routes->post('redemptions/request', 'MditRedemptionAPIController::requestRedemption');

        $routes->group('admin', ['filter' => 'permission:mdit.admin'], static function($routes) {
            $routes->get('redemptions/pending', 'MditAdminAPIController::pendingRedemptions');
            $routes->post('redemptions/approve', 'MditAdminAPIController::approveRedemption');
            $routes->get('deposits/pending', 'MditAdminAPIController::pendingDeposits');
            $routes->post('nav/compute_today', 'MditAdminAPIController::computeNavToday');
        });
    });
    $routes->post('Mdit/webhooks/onramp', '\\App\\Modules\\APIs\\Controllers\\MditWebhookAPIController::onramp');
    $routes->get('Chat/me', '\\App\\Modules\\APIs\\Controllers\\ChatAPIController::me');
    $routes->post('Chat/tool', '\\App\\Modules\\APIs\\Controllers\\ChatAPIController::tool');
    $routes->get('Management/sharePost/(:num)/(:segment)', 'ManagementAPIController::sharePost/$1/$2', ['filter' => 'role:admin,team']);

    $routes->group('Management', ['namespace' => '\App\Modules\APIs\Controllers', 'filter' => 'cronKey'], function($routes) {
        $routes->match(['GET', 'POST'], 'Run-CRON-Tasks', 'ManagementAPIController::Run_CRON_Tasks');
        $routes->cli('Run-CRON-Tasks', 'ManagementAPIController::runCRONTasks');
        $routes->match(['GET', 'POST'], 'ajaxGetActiveUsers', 'ManagementAPIController::ajaxGetActiveUsers');
        $routes->match(['GET', 'POST'], 'ajaxGetInactiveUsers', 'ManagementAPIController::ajaxGetInactiveUsers');
        $routes->get('banUnverifiedUsers', 'ManagementAPIController::banUnverifiedUsers');
        $routes->match(['GET', 'POST'], 'checkForSpamUsers', 'ManagementAPIController::checkForSpamUsers');
        $routes->get('distributeTodaysNewsContent', 'ManagementAPIController::distributeTodaysNewsContent');
        $routes->get('exportWeeklyWatchlistCSV', 'ManagementAPIController::exportWeeklyWatchlistCSV');
        $routes->get('exportPostJson/(:num)', 'ManagementAPIController::exportPostJson/$1');
        $routes->get('fetchAlphaVantageNewsForTradeAlerts', 'ManagementAPIController::fetchAlphaVantageNewsForTradeAlerts');
        $routes->get('fetchEmailsToTempScraper', 'ManagementAPIController::fetchEmailsToTempScraper');
        $routes->get('fetchLatestSummaries', 'ManagementAPIController::fetchLatestSummaries');
        $routes->get('fetchNewsEmails', 'ManagementAPIController::fetchNewsEmails');
        $routes->get('generatePostsFromSummary/(:num)', 'ManagementAPIController::generatePostsFromSummary/$1');
        $routes->get('generatePostsFromSummary', 'ManagementAPIController::generatePostsFromSummary');
        $routes->get('generateCoffeeAndStocksNewsletter', 'ManagementAPIController::generateCoffeeAndStocksNewsletter');
        $routes->get('fetchCoffeeAndStocksNewsletter', 'ManagementAPIController::fetchCoffeeAndStocksNewsletter');
        $routes->get('generateWeeklyStreamData', 'ManagementAPIController::generateWeeklyStreamData');
        $routes->post('saveCoffeeAndStocksNewsletter', 'ManagementAPIController::saveCoffeeAndStocksNewsletter');
        $routes->get('generateVoiceScriptManually', 'ManagementAPIController::generateVoiceScriptManually');
        $routes->get('runBackfillAlertsEmails', 'ManagementAPIController::runBackfillAlertsEmails');
        $routes->get('runBackfillMarketingEmails', 'ManagementAPIController::runBackfillMarketingEmails');
        $routes->get('getUsers', 'ManagementAPIController::getUsers');
        $routes->get('getAlerts', 'ManagementAPIController::getAlerts');
        $routes->get('getReferrals', 'ManagementAPIController::getReferrals');
        $routes->get('getAssets', 'ManagementAPIController::getAssets');
        $routes->get('getNews', 'ManagementAPIController::getNews');
        $routes->get('getSupport', 'ManagementAPIController::getSupport');
        $routes->get('processAllTradeAlerts', 'ManagementAPIController::processAllTradeAlerts');
        $routes->get('runCronManually', 'ManagementAPIController::runCronManually');
        $routes->get('runDailyAlphaVantageDataPipeline', 'ManagementAPIController::runDailyAlphaVantageDataPipeline');
        $routes->get('scrapeAndGenerateTodaysStoryFromInbox', 'ManagementAPIController::scrapeAndGenerateTodaysStoryFromInbox');
        $routes->get('sendAllDiscordAlerts', 'ManagementAPIController::sendAllDiscordAlerts');
        $routes->get('sendToZapierManually', 'ManagementAPIController::sendToZapierManually');
        $routes->match(['GET', 'POST'], 'generateTodaysStory', 'ManagementAPIController::generateTodaysStory');
        $routes->get('sharePost/(:num)/(:segment)', 'ManagementAPIController::sharePost/$1/$2');
        $routes->get('triggerPostAutogenOnEmpty', 'ManagementAPIController::triggerPostAutogenOnEmpty');
        $routes->get('updateMarketDataForAlerts', 'ManagementAPIController::updateMarketDataForAlerts');
        $routes->match(['GET', 'POST'], 'processQueuedEmails', 'ManagementAPIController::processQueuedEmails');
        $routes->match(['GET', 'POST'], 'processTempEmailsToScraper', 'ManagementAPIController::processTempEmailsToScraper');
        $routes->match(['GET', 'POST'], 'resendActivationEmailsBatch', 'ManagementAPIController::resendActivationEmailsBatch');
        $routes->match(['GET', 'POST'], 'resendActivationEmailsBatchQueued', 'ManagementAPIController::resendActivationEmailsBatchQueued');
        $routes->match(['GET', 'POST'], 'sendTestActivationEmail', 'ManagementAPIController::sendTestActivationEmail');
        $routes->match(['GET', 'POST'], 'saveSuggestion', 'ManagementAPIController::saveSuggestion');

        // Marketing-prefixed aliases kept for audit parity + backwards compatibility.
        $routes->match(['GET', 'POST'], 'Marketing/cronAnalyzeContent', 'ManagementAPIController::cronAnalyzeContent');
        $routes->match(['GET', 'POST'], 'Marketing/cronFetchAndGenerateNews', 'ManagementAPIController::cronFetchAndGenerateNews');
        $routes->match(['GET', 'POST'], 'Marketing/generateContent', 'ManagementAPIController::cronFetchAndGenerateNews');
        $routes->match(['GET', 'POST'], 'Marketing/cronFetchInbox', 'ManagementAPIController::cronFetchInbox');
        $routes->match(['GET', 'POST'], 'Marketing/cronFetchMarketingEmails', 'ManagementAPIController::cronFetchMarketingEmails');
        $routes->match(['GET', 'POST'], 'Marketing/generateContentDigestFromStored', 'ManagementAPIController::generateContentDigestFromStored');
        $routes->match(['GET', 'POST'], 'Marketing/generateContentFromScraper', 'ManagementAPIController::generateContentFromScraper');
        $routes->match(['GET', 'POST'], 'Marketing/generateDailyContentDigest', 'ManagementAPIController::generateDailyContentDigest');
        $routes->match(['GET', 'POST'], 'Marketing/massResendActivationEmails', 'ManagementAPIController::massResendActivationEmails');
        $routes->get('getSocialPlatforms', 'MarketingAPIController::getSocialPlatforms');
        $routes->get('getSocialCommunities', 'MarketingAPIController::getSocialCommunities');
        $routes->match(['GET', 'POST'], 'saveSocialCommunity', 'MarketingAPIController::saveSocialCommunity');
        $routes->get('getPostTemplates', 'MarketingAPIController::getPostTemplates');
        $routes->match(['GET', 'POST'], 'savePostTemplate', 'MarketingAPIController::savePostTemplate');
        $routes->get('generatePlatformPosts/(:num)', 'MarketingAPIController::generatePlatformPosts/$1');
        $routes->get('generatePlatformPosts', 'MarketingAPIController::generatePlatformPosts');
        $routes->get('generateDailyCommunityPosts', 'MarketingAPIController::generateDailyCommunityPosts');
        $routes->get('exportGeneratedPostJson/(:num)', 'MarketingAPIController::exportGeneratedPostJson/$1');
        $routes->get('generateRevenueDocs', 'MarketingAPIController::generateRevenueDocs');
        $routes->get('cronGenerateDailyCommunityPosts', 'MarketingAPIController::cronGenerateDailyCommunityPosts');
        $routes->get('cronQueueDistribution', 'MarketingAPIController::cronQueueDistribution');

        $routes->group('Advisor', static function($routes) {
            $routes->post('generateNow', [AdvisorController::class, 'generateNow']);
        });

        $routes->group('Projects', static function($routes) {
            $routes->post('fetchInbox', '\\App\\Modules\\APIs\\Controllers\\ProjectsAPIController::fetchProjectEmails');
            $routes->post('parseInbox', '\\App\\Modules\\APIs\\Controllers\\ProjectsAPIController::parseProjectEmails');
            $routes->post('promoteLead/(:num)', '\\App\\Modules\\APIs\\Controllers\\ProjectsAPIController::promoteLead/$1');
            $routes->post('updateProject/(:num)', '\\App\\Modules\\APIs\\Controllers\\ProjectsAPIController::updateProject/$1');
            $routes->post('openCommitments/(:num)', '\\App\\Modules\\APIs\\Controllers\\ProjectsAPIController::openCommitments/$1');
            $routes->post('checkThreshold/(:num)', '\\App\\Modules\\APIs\\Controllers\\ProjectsAPIController::checkThreshold/$1');
            $routes->post('launchPrivateAuction/(:num)', '\\App\\Modules\\APIs\\Controllers\\ProjectsAPIController::launchPrivateAuction/$1');
            $routes->post('settlePrivateAuction/(:num)', '\\App\\Modules\\APIs\\Controllers\\ProjectsAPIController::settlePrivateAuction/$1');
            $routes->post('markFunded/(:num)', '\\App\\Modules\\APIs\\Controllers\\ProjectsAPIController::markFunded/$1');
            $routes->post('createQuarterlyDistribution/(:num)', '\\App\\Modules\\APIs\\Controllers\\ProjectsAPIController::createQuarterlyDistribution/$1');
            $routes->post('runPayouts/(:num)', '\\App\\Modules\\APIs\\Controllers\\ProjectsAPIController::runPayouts/$1');
            $routes->post('processMonthlyWithdrawals/(:num)', '\\App\\Modules\\APIs\\Controllers\\ProjectsAPIController::processMonthlyWithdrawals/$1');
            $routes->post('TBI-Coins/Create-Defaults/(:num)', 'TbiProjectCoinsAPIController::createDefaults/$1', ['filter' => 'permission:admin.access']);
            $routes->get('TBI-Coins/(:num)', 'TbiProjectCoinsAPIController::getProjectCoins/$1');
            $routes->post('TBI-Coins/Record-Contribution', 'TbiProjectCoinsAPIController::recordContribution', ['filter' => 'login']);
            $routes->post('TBI-Coins/Approve-Contribution/(:num)', 'TbiProjectCoinsAPIController::approveContribution/$1', ['filter' => 'permission:admin.access']);
            $routes->post('TBI-Coins/Reject-Contribution/(:num)', 'TbiProjectCoinsAPIController::rejectContribution/$1', ['filter' => 'permission:admin.access']);
            $routes->post('TBI-Coins/Prepare-Solana-Mint/(:num)', 'TbiProjectCoinsAPIController::prepareSolanaMint/$1', ['filter' => 'permission:admin.access']);
            $routes->post('TBI-Coins/Prepare-Exchange-Asset/(:num)', 'TbiProjectCoinsAPIController::prepareExchangeAsset/$1', ['filter' => 'permission:admin.access']);
        });

    });

    $routes->group('Referrals', ['filter' => 'login'], static function($routes) {
        $routes->post('bulk-update-status', '\\App\\Modules\\APIs\\Controllers\\ReferralAPIController::bulkUpdateStatus');
        $routes->post('bulk-delete', '\\App\\Modules\\APIs\\Controllers\\ReferralAPIController::bulkDelete');
    });

    $routes->group('Squeeze', ['filter' => 'login'], static function($routes) {
        $routes->get('scorecard', '\\App\\Modules\\APIs\\Controllers\\SqueezeAPIController::scorecard');
        $routes->get('zoomout', '\\App\\Modules\\APIs\\Controllers\\SqueezeAPIController::zoomout');
        $routes->get('fade', '\\App\\Modules\\APIs\\Controllers\\SqueezeAPIController::fade');
        $routes->post('run', '\\App\\Modules\\APIs\\Controllers\\SqueezeAPIController::run');
    });

    $routes->group('Management/Chat', ['namespace' => '\\App\\Modules\\Management\\Controllers', 'filter' => 'permission:admin.access'], static function($routes) {
        $routes->get('Usage', '\\App\\Modules\\Management\\Controllers\\ChatUsageAdminController::index');
        $routes->post('Settings', '\\App\\Modules\\Management\\Controllers\\ChatUsageAdminController::saveSettings');
        $routes->post('ResetUser', '\\App\\Modules\\Management\\Controllers\\ChatUsageAdminController::resetUser');
    });

    $routes->group('Management/Ops', ['namespace' => '\\App\\Modules\\Management\\Controllers', 'filter' => 'permission:admin.access'], static function($routes) {
        $routes->get('/', '\\App\\Modules\\Management\\Controllers\\OpsAdminController::index');
        $routes->get('ajaxStatus', '\\App\\Modules\\Management\\Controllers\\OpsAdminController::ajaxStatus');
        $routes->post('ajaxDispatch', '\\App\\Modules\\Management\\Controllers\\OpsAdminController::ajaxDispatch');
    });

    // ------------------------
    // ✅ AlertsController
    // ------------------------
    $routes->group('Alerts', function($routes) {
        $routes->get('ingestCsvSignals', 'AlertsAPIController::ingestCsvSignals', ['filter' => 'internalToken']);
        $routes->get('signals', 'AlertsAPIController::getSignals', ['filter' => 'apiToken']);
        $routes->get('signalFiles', 'AlertsAPIController::getSignalFiles', ['filter' => 'apiToken']);
        $routes->get('previewSignalFile/(:num)', 'AlertsAPIController::previewSignalFile/$1', ['filter' => 'apiToken']);
        $routes->get('recalcSignalScores', 'AlertsAPIController::recalcSignalScores', ['filter' => 'internalToken']);
        $routes->match(['GET', 'POST'], 'addTradeAlert', 'AlertsAPIController::addTradeAlert');
        $routes->match(['GET', 'POST'], 'backfillCategories', 'AlertsAPIController::backfillCategories', ['filter' => 'internalToken']);
        $routes->match(['GET', 'POST'], 'createTradeAlert/(:segment)', 'AlertsAPIController::addTradeAlert');
        $routes->match(['GET', 'POST'], 'createTradeAlert', 'AlertsAPIController::addTradeAlert');
        $routes->match(['GET', 'POST'], 'getFilteredAlerts', 'AlertsAPIController::getFilteredAlerts', ['filter' => 'apiToken']);
        $routes->get('scanner', 'AlertsAPIController::scanner', ['filter' => 'internalToken']);
        $routes->match(['GET', 'POST'], 'fetchAutoGeneratedAnalysis', 'AlertsAPIController::fetchAutoGeneratedAnalysis');
        $routes->match(['GET', 'POST'], 'fetchEmailAlerts', 'AlertsAPIController::fetchEmailAlerts');
        // $routes->match(['GET', 'POST'], 'fetchMarketAuxNews/(:segment)', 'AlertsAPIController::fetchMarketAuxNews/$1');
        $routes->get('fetchMarketAuxNews/(:segment)', 'AlertsAPIController::fetchMarketAuxNews/$1');
        $routes->match(['GET', 'POST'], 'forceFetchEmails', 'AlertsAPIController::forceFetchEmails', ['filter' => 'internalToken']);
        $routes->match(['GET', 'POST'], 'forceFetchTickers', 'AlertsAPIController::forceFetchTickers', ['filter' => 'internalToken']);
        $routes->match(['GET', 'POST'], 'generateMarketingForAlert/(:num)', 'AlertsAPIController::generateMarketingForAlert/$1');
        $routes->post('Alerts/generateAdvisorMediaFromAlert/(:num)', 'AlertsAPIController::generateAdvisorMediaFromAlert/$1');
        $routes->post('Alerts/generateAdvisorMediaFromAlert', 'AlertsAPIController::generateAdvisorMediaFromAlert');
        $routes->match(['GET', 'POST'], 'generateNow', 'AlertsAPIController::generateNow');
        $routes->match(['GET', 'POST'], 'generateTradeAlertSummary', 'AlertsAPIController::generateTradeAlertSummary');
        $routes->match(['GET', 'POST'], 'getEmaComparison/(:segment)', 'AlertsAPIController::getEmaComparison/$1', ['filter' => 'apiToken']);
        $routes->get('generateAlertSocialCopy/(:num)', 'AlertsAPIController::generateAlertSocialCopy/$1');
        $routes->match(['GET', 'POST'], 'getFullMetrics', 'AlertsAPIController::getFullMetrics', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'getLatestPrices', 'AlertsAPIController::getLatestPrices');
        $routes->match(['GET', 'POST'], 'getTechnicalIndicators', 'AlertsAPIController::getTechnicalIndicators', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'hideTradeAlert', 'AlertsAPIController::hideTradeAlert');
        $routes->match(['GET', 'POST'], 'manageTradeAlert', 'AlertsAPIController::manageTradeAlert');
        $routes->match(['GET', 'POST'], 'markAlertAsSentAndSendEmail/(:segment)', 'AlertsAPIController::markAlertAsSentAndSendEmail/$1');
        $routes->match(['GET', 'POST'], 'processAlerts', 'AlertsAPIController::processAlerts');
        $routes->match(['GET', 'POST'], 'processEmailAlerts', 'AlertsAPIController::processEmailAlerts');
        $routes->match(['GET', 'POST'], 'processTradeAlerts', 'AlertsAPIController::processTradeAlerts');
        $routes->match(['GET', 'POST'], 'processTradeBatch', 'AlertsAPIController::processTradeBatch');
        $routes->match(['GET', 'POST'], 'sendAlert', 'AlertsAPIController::sendAlert');
        $routes->match(['GET', 'POST'], 'sendDiscordAlerts', 'AlertsAPIController::sendDiscordAlerts');
        $routes->match(['GET', 'POST'], 'sendDiscordAlertsBySymbol', 'AlertsAPIController::sendDiscordAlertsBySymbol');
        $routes->match(['GET', 'POST'], 'sendDiscordAlertsBySymbol/(:segment)', 'AlertsAPIController::sendDiscordAlertsBySymbol/$1');
        $routes->match(['GET', 'POST'], 'storeMarketingContent', 'AlertsAPIController::storeMarketingContent');
        $routes->match(['GET', 'POST'], 'updateBatchPrices', 'AlertsAPIController::updateBatchPrices');
        $routes->match(['GET', 'POST'], 'updateChartOverride', 'AlertsAPIController::updateChartOverride');
        $routes->match(['GET', 'POST'], 'updateExchange', 'AlertsAPIController::updateExchange');
        $routes->match(['GET', 'POST'], 'updateStatus/(:num)/(:any)', 'AlertsAPIController::updateStatus/$1/$2');
        $routes->match(['GET', 'POST'], 'updateTradeAlerts', 'AlertsAPIController::updateTradeAlerts');

        // Trade Alert Creation & Management
        $routes->match(['GET', 'POST'], 'submitTradeAlert', 'AlertsAPIController::submitTradeAlert');
        $routes->match(['GET', 'POST'], 'getTradeAlertDetails', 'AlertsAPIController::getTradeAlertDetails', ['filter' => 'apiToken']);

        // Voiceover and Marketing Content
        $routes->match(['GET', 'POST'], 'generateVoiceoverScript', 'AlertsAPIController::generateVoiceoverScript');
        $routes->match(['GET', 'POST'], 'generateVoiceoverAndMarketingContent', 'AlertsAPIController::generateVoiceoverAndMarketingContent');
        $routes->match(['GET', 'POST'], 'generateAndStoreVoiceover', 'AlertsAPIController::generateAndStoreVoiceover');

        // Social Media & Marketing
        $routes->match(['GET', 'POST'], 'generateSocialMediaPosts', 'AlertsAPIController::generateSocialMediaPosts');
        $routes->match(['GET', 'POST'], 'postMarketingContentToSocials', 'AlertsAPIController::postMarketingContentToSocials');

        $routes->match(['GET', 'POST'], 'gen-keys', 'AlertsAPIController::genKeys'); // Robinhood API Library :: generate keys
        // Signs a Robinhood request with a caller-supplied private key: POST only
        // (never a key in a GET URL) and only for signed-in users (GTM-027).
        $routes->post('sign', 'AlertsAPIController::sign', ['filter' => 'login']); // Robinhood API Library :: sign
    });

    // ------------------------
    // ✅ AuctionsController
    // ------------------------
    $routes->group('Auctions', static function($routes) {
        $routes->post('fmv', 'AuctionsAPIController::computeFMV');
        $routes->post('settle/(:num)', 'AuctionsAPIController::settle/$1');
        $routes->post('escrow/release/(:num)', 'AuctionsAPIController::releaseEscrow/$1');
        $routes->post('escrow/refund/(:num)', 'AuctionsAPIController::refundEscrow/$1');
        $routes->post('topup', 'AuctionsAPIController::topUp', ['filter' => 'feature:auctions']);
    });

    // ------------------------
    // ✅ BrokerController
    // ------------------------
    $routes->group('Broker', function($routes) {
        $routes->get('summary', 'BrokerAPIController::summary', ['filter' => 'apiToken']);
        $routes->get('credit', 'BrokerAPIController::credit', ['filter' => 'apiToken']);
        $routes->get('available', 'BrokerAPIController::available', ['filter' => 'apiToken']);
        $routes->get('repayment', 'BrokerAPIController::repayment', ['filter' => 'apiToken']);
        $routes->get('categories', 'BrokerAPIController::categories', ['filter' => 'apiToken']);
        $routes->get('transactions', 'BrokerAPIController::transactions', ['filter' => 'apiToken']);
        $routes->get('goals', 'BrokerAPIController::goals', ['filter' => 'apiToken']);
        $routes->get('insights', 'BrokerAPIController::insights', ['filter' => 'apiToken']);
        $routes->get('trends', 'BudgetController::trends');
        $routes->get('net-worth', 'BudgetController::netWorth');
        $routes->get('cash-flow', 'BudgetController::cashFlow');
        $routes->get('budgets', 'BudgetController::budgets');
        $routes->get('savings-goals', 'BrokerAPIController::savingsGoals', ['filter' => 'apiToken']);
        $routes->get('investment-accounts', 'BrokerAPIController::investmentAccounts', ['filter' => 'apiToken']);
        $routes->get('linked-accounts', 'BrokerAPIController::linkedAccounts');
        $routes->get('add-linked-account', 'BrokerAPIController::addLinkedAccount');
        $routes->get('remove-linked-account/(:segment)', 'BrokerAPIController::removeLinkedAccount/$1');
        $routes->get('refresh-linked-account/(:segment)', 'BrokerAPIController::refreshLinkedAccount/$1');

        $routes->get('fetchPlaidLinkToken/(:segment)', 'BrokerAPIController::fetchPlaidLinkToken/$1');
        $routes->get('fetchPlaidLinkToken', 'BrokerAPIController::fetchPlaidLinkToken');
        $routes->post('linkPlaidAccount', 'BrokerAPIController::linkPlaidAccount');
        $routes->get('unlinkPlaidAccount/(:segment)', 'BrokerAPIController::unlinkPlaidAccount/$1');
        $routes->get('refreshPlaidAccount/(:segment)', 'BrokerAPIController::refreshPlaidAccount/$1');
        $routes->get('fetchPlaidAccounts/(:segment)', 'BrokerAPIController::fetchPlaidAccounts/$1');
        $routes->get('fetchPlaidAccounts', 'BrokerAPIController::fetchPlaidAccounts');
        $routes->get('fetchPlaidTransactions/(:segment)', 'BrokerAPIController::fetchPlaidTransactions/$1');
        $routes->get('fetchPlaidTransactions', 'BrokerAPIController::fetchPlaidTransactions');
        $routes->get('fetchPlaidBalances/(:segment)', 'BrokerAPIController::fetchPlaidBalances/$1');
        $routes->get('fetchPlaidBalances', 'BrokerAPIController::fetchPlaidBalances');
        $routes->get('fetchPlaidIncome/(:segment)', 'BrokerAPIController::fetchPlaidIncome/$1');
        $routes->get('fetchPlaidIncome', 'BrokerAPIController::fetchPlaidIncome');
        $routes->get('fetchPlaidLiabilities/(:segment)', 'BrokerAPIController::fetchPlaidLiabilities/$1');
        $routes->get('fetchPlaidLiabilities', 'BrokerAPIController::fetchPlaidLiabilities');
        $routes->get('fetchPlaidIdentity/(:segment)', 'BrokerAPIController::fetchPlaidIdentity/$1');
        $routes->get('fetchPlaidIdentity', 'BrokerAPIController::fetchPlaidIdentity');
        $routes->get('fetchPlaidInvestments/(:segment)', 'BrokerAPIController::fetchPlaidInvestments/$1');
        $routes->get('fetchPlaidInvestments', 'BrokerAPIController::fetchPlaidInvestments');
        $routes->get('fetchPlaidHoldings/(:segment)', 'BrokerAPIController::fetchPlaidHoldings/$1');
        $routes->get('fetchPlaidHoldings', 'BrokerAPIController::fetchPlaidHoldings');
        $routes->get('fetchRobinhoodAccounts', 'BrokerAPIController::fetchRobinhoodAccounts');
        $routes->get('fetchRobinhoodAccountDetails/(:segment)', 'BrokerAPIController::fetchRobinhoodAccountDetails/$1');
        $routes->get('fetchRobinhoodPositions/(:segment)', 'BrokerAPIController::fetchRobinhoodPositions/$1');
        $routes->get('fetchRobinhoodPositions', 'BrokerAPIController::fetchRobinhoodPositions');
        $routes->get('fetchRobinhoodPortfolio/(:segment)', 'BrokerAPIController::fetchRobinhoodPortfolio/$1');
        $routes->get('fetchRobinhoodPortfolio', 'BrokerAPIController::fetchRobinhoodPortfolio');
        $routes->get('fetchRobinhoodWatchlists/(:segment)', 'BrokerAPIController::fetchRobinhoodWatchlists/$1');
        $routes->get('fetchRobinhoodWatchlists', 'BrokerAPIController::fetchRobinhoodWatchlists');
        $routes->get('fetchRobinhoodOrders/(:segment)', 'BrokerAPIController::fetchRobinhoodOrders/$1');
        $routes->get('fetchRobinhoodOrders', 'BrokerAPIController::fetchRobinhoodOrders');
        $routes->get('fetchRobinhoodOrderDetails/(:segment)', 'BrokerAPIController::fetchRobinhoodOrderDetails/$1');
        $routes->get('fetchRobinhoodOrderDetails', 'BrokerAPIController::fetchRobinhoodOrderDetails');
        $routes->get('fetchRobinhoodInstruments/(:segment)', 'BrokerAPIController::fetchRobinhoodInstruments/$1');
        $routes->get('fetchRobinhoodInstruments', 'BrokerAPIController::fetchRobinhoodInstruments');
        $routes->get('fetchRobinhoodQuotes/(:segment)', 'BrokerAPIController::fetchRobinhoodQuotes/$1');
        $routes->get('fetchRobinhoodQuotes', 'BrokerAPIController::fetchRobinhoodQuotes');
        $routes->get('fetchRobinhoodDividends/(:segment)', 'BrokerAPIController::fetchRobinhoodDividends/$1');
        $routes->get('fetchRobinhoodDividends', 'BrokerAPIController::fetchRobinhoodDividends');
        $routes->get('fetchRobinhoodTransfers/(:segment)', 'BrokerAPIController::fetchRobinhoodTransfers/$1');
        $routes->get('fetchRobinhoodTransfers', 'BrokerAPIController::fetchRobinhoodTransfers');
        $routes->get('fetchRobinhoodWatchlistItems/(:segment)', 'BrokerAPIController::fetchRobinhoodWatchlistItems/$1');
        $routes->get('fetchRobinhoodWatchlistItems', 'BrokerAPIController::fetchRobinhoodWatchlistItems');
        $routes->get('fetchRobinhoodTransactionHistory/(:segment)', 'BrokerAPIController::fetchRobinhoodTransactionHistory/$1');
        $routes->get('fetchRobinhoodTransactionHistory', 'BrokerAPIController::fetchRobinhoodTransactionHistory');
        $routes->get('fetchRobinhoodNotifications/(:segment)', 'BrokerAPIController::fetchRobinhoodNotifications/$1');
        $routes->get('fetchRobinhoodNotifications', 'BrokerAPIController::fetchRobinhoodNotifications');
        $routes->get('fetchRobinhoodACHRelationships/(:segment)', 'BrokerAPIController::fetchRobinhoodACHRelationships/$1');
        $routes->get('fetchRobinhoodACHRelationships', 'BrokerAPIController::fetchRobinhoodACHRelationships');
        $routes->get('fetchRobinhoodCryptoAccounts/(:segment)', 'BrokerAPIController::fetchRobinhoodCryptoAccounts/$1');
        $routes->get('fetchRobinhoodCryptoAccounts', 'BrokerAPIController::fetchRobinhoodCryptoAccounts');
        $routes->get('fetchRobinhoodCryptoPositions/(:segment)', 'BrokerAPIController::fetchRobinhoodCryptoPositions/$1');
        $routes->get('fetchRobinhoodCryptoPositions', 'BrokerAPIController::fetchRobinhoodCryptoPositions');
        $routes->get('fetchRobinhoodCryptoPortfolio/(:segment)', 'BrokerAPIController::fetchRobinhoodCryptoPortfolio/$1');
        $routes->get('fetchRobinhoodCryptoPortfolio', 'BrokerAPIController::fetchRobinhoodCryptoPortfolio');
        $routes->get('fetchRobinhoodCryptoOrders/(:segment)', 'BrokerAPIController::fetchRobinhoodCryptoOrders/$1');
        $routes->get('fetchRobinhoodCryptoOrders', 'BrokerAPIController::fetchRobinhoodCryptoOrders');
        $routes->get('fetchRobinhoodCryptoOrderDetails/(:segment)', 'BrokerAPIController::fetchRobinhoodCryptoOrderDetails/$1');
        $routes->get('fetchRobinhoodCryptoOrderDetails', 'BrokerAPIController::fetchRobinhoodCryptoOrderDetails');
        $routes->get('fetchRobinhoodCryptoTransactions/(:segment)', 'BrokerAPIController::fetchRobinhoodCryptoTransactions/$1');
        $routes->get('fetchRobinhoodCryptoTransactions', 'BrokerAPIController::fetchRobinhoodCryptoTransactions');
        $routes->get('fetchRobinhoodCryptoQuotes/(:segment)', 'BrokerAPIController::fetchRobinhoodCryptoQuotes/$1');
        $routes->get('fetchRobinhoodCryptoQuotes', 'BrokerAPIController::fetchRobinhoodCryptoQuotes');
    });

    // ------------------------
    // ✅ BudgetAPIController
    // ------------------------
    $routes->group('Budget', function($routes) {
        $routes->get('summary', 'BudgetAPIController::summary');
        $routes->get('credit', 'BudgetAPIController::credit');
        $routes->get('available', 'BudgetAPIController::available');
        $routes->get('repayment', 'BudgetAPIController::repayment');
        $routes->get('categories', 'BudgetAPIController::categories');
        $routes->get('transactions', 'BudgetAPIController::transactions');
        $routes->get('goals', 'BudgetAPIController::goals');
        $routes->get('insights', 'BudgetAPIController::insights');
        $routes->get('trends', 'BudgetAPIController::trends');
        $routes->get('net-worth', 'BudgetAPIController::netWorth');
        $routes->get('cash-flow', 'BudgetAPIController::cashFlow');
        $routes->get('budgets', 'BudgetAPIController::budgets');
        $routes->get('savings-goals', 'BudgetAPIController::savingsGoals');
        $routes->get('investment-accounts', 'BudgetAPIController::investmentAccounts');
        $routes->get('linked-accounts', 'BudgetAPIController::linkedAccounts');
        $routes->get('add-linked-account', 'BudgetAPIController::addLinkedAccount');
        $routes->get('remove-linked-account/(:segment)', 'BudgetAPIController::removeLinkedAccount/$1');
        $routes->get('refresh-linked-account/(:segment)', 'BudgetAPIController::refreshLinkedAccount/$1');
        $routes->get('Data', 'BudgetAPIController::apiBudgetData');
        $routes->get('Credit', 'BudgetAPIController::apiCreditData');
        $routes->get('Available', 'BudgetAPIController::apiAvailableData');
        $routes->get('Repayment', 'BudgetAPIController::apiRepaymentSummary');

        $routes->get('getUserBudgetRecords', '\App\Modules\APIs\Controllers\BudgetController::getUserBudgetRecords');
        $routes->get('getUserCreditBalances', '\App\Modules\APIs\Controllers\BudgetController::getUserCreditBalances');
        $routes->get('getUserAvailableBalances', '\App\Modules\APIs\Controllers\BudgetController::getUserAvailableBalances');
        $routes->get('getUserRepaymentSummary', '\App\Modules\APIs\Controllers\BudgetController::getUserRepaymentSummary');
    });

    $routes->group('Email', function($routes) {
        $routes->get('fetchTagAnalytics', 'EmailAPIController::fetchTagAnalytics');
    });

    $routes->group('ContentEngine', function($routes) {
        $routes->post('ingestScanner', 'ContentEngineAPIController::ingestScanner', ['filter' => 'internalToken']);
        $routes->post('processIngest/(:num)', 'ContentEngineAPIController::processIngest/$1', ['filter' => 'internalToken']);
        $routes->get('topIdeas', 'ContentEngineAPIController::topIdeas');
        $routes->get('posts', 'ContentEngineAPIController::posts');
        $routes->get('posts/(:num)', 'ContentEngineAPIController::posts/$1');
        $routes->post('approvePost/(:num)', 'ContentEngineAPIController::approvePost/$1');
        $routes->post('sendPost/(:num)', 'ContentEngineAPIController::sendPost/$1');
        $routes->post('runDaily', 'ContentEngineAPIController::runDaily');
    });

    // ------------------------
    // ✅ DripCampaignController
    // ------------------------
    $routes->group('DripCampaign', function($routes) {
        $routes->get('click/(:segment)', 'DripCampaignAPIController::click/$1');
        $routes->get('Enroll/(:num)', 'DripCampaignAPIController::enrollUser/$1');
        $routes->get('open/(:segment)', 'DripCampaignAPIController::open/$1');
        $routes->get('processBatch', 'DripCampaignAPIController::processBatch', ['filter' => 'apiAdmin']); // GT-FORM-ROUTES-001: sends mail; was unauthenticated
        $routes->get('TestCron', 'DripCampaignAPIController::testDripCron', ['filter' => 'cronKey']);
    });

    // ------------------------
    // ✅ EmailController
    // ------------------------
    $routes->group('Email', function($routes) {
        $routes->get('autoScheduleDraftCampaigns', 'EmailAPIController::autoScheduleDraftCampaigns');
        $routes->get('cloneCampaign/(:num)', 'EmailAPIController::cloneCampaign/$1');
        $routes->post('createDraftCampaign', 'EmailAPIController::createDraftCampaign');
        $routes->post('scheduleCampaignApi/(:num)', 'EmailAPIController::scheduleCampaignApi/$1');
        $routes->get('cancelScheduledCampaign/(:num)', 'EmailAPIController::cancelScheduledCampaign/$1');
        $routes->delete('deleteCampaign/(:num)', 'EmailAPIController::deleteCampaign/$1');
        $routes->get('fetchCampaignAnalytics', 'EmailAPIController::fetchCampaignAnalytics');
        $routes->get('fetchQueuedEmails', 'EmailAPIController::fetchQueuedEmails');
        $routes->get('fetchQueuedEmailById/(:num)', 'EmailAPIController::fetchQueuedEmailById/$1');
        $routes->get('getAllCampaigns', 'EmailAPIController::getAllCampaigns');
        $routes->get('getCampaignMetrics/(:num)', 'EmailAPIController::getCampaignMetrics/$1');
        $routes->get('getCampaignStats/(:num)', 'EmailAPIController::getCampaignStats/$1');
        $routes->get('getEmailQueueStats', 'EmailAPIController::getEmailQueueStats');
        $routes->get('getEmailQueueTrend', 'EmailAPIController::getEmailQueueTrend');
        $routes->get('processScheduledCampaigns', 'EmailAPIController::processScheduledCampaigns', ['filter' => 'apiAdmin']); // GT-FORM-ROUTES-001: sends mail; was unauthenticated
        $routes->get('sendMassTestCampaign', 'EmailAPIController::sendMassTestCampaign');
        $routes->match(['GET', 'POST'], 'trackBounceWebhook', 'EmailAPIController::trackBounceWebhook');
        $routes->get('unsubscribe/(:any)', 'EmailAPIController::unsubscribe/$1');
    });

    $routes->group('eSports', function($routes) {
        $routes->post('createEvent', 'EsportsAPIController::createEvent');
        $routes->post('joinEvent', 'EsportsAPIController::joinEvent');
        $routes->post('lockEscrow', 'EsportsAPIController::lockEscrow');
        $routes->post('cancelEvent', 'EsportsAPIController::cancelEvent');
        $routes->post('receiveResultWebhook', 'EsportsAPIController::receiveResultWebhook');
        $routes->post('settlePayouts', 'EsportsAPIController::settlePayouts');
        $routes->post('cronProcessJobs', 'EsportsAPIController::cronProcessJobs', ['filter' => 'cronKey']);
        $routes->get('event/(:num)', 'EsportsAPIController::getEvent/$1');
        $routes->get('events', 'EsportsAPIController::listEvents');
    });

    $routes->group('Investments', function($routes) {
        $routes->get('/', 'InvestmentsAPIController:index');
        // $routes->match(['GET', 'POST'], 'addNewTradeToWatchlist', 'InvestmentsAPIController:addNewTradeToWatchlist');
        // $routes->get('fetchActiveTrades/(:any)', 'API::fetchActiveTrade/$1'); // Fetch User Active Trades
        // $routes->get('fetchRealTimeData/(:any)/(:any)', 'API::fetchRealTimeData/$1/$2'); // Fetch Real-Time Price Data
        // $routes->get('fetchWatchlistPrices/(:any)', 'InvestmentsAPIController::fetchWatchlistPrices/$1');
        // $routes->get('getInvestmentData/(:segment)', 'InvestmentsAPIController::getInvestmentData/$1');
        // $routes->get('getSymbolsByTradeType/(:any)', 'API::getSymbolsByTradeType/$1'); // Fetch Symbols by Trade Type (Stocks, Cryptos, etc.)
        // $routes->get('GetUserWatchlist/(:any)', 'InvestmentsAPIController::getUserWatchlist/$1');
        // $routes->get('refreshActiveTradesPrices/(:any)', 'InvestmentsAPIController::refreshActiveTradesPrices/$1');
        $routes->get('getSymbolsByTradeType/(:segment)', 'InvestmentsAPIController::getSymbolsByTradeType/$1');
        $routes->get('getInvestmentData/(:segment)', 'InvestmentsAPIController::getInvestmentData/$1');
        $routes->get('searchTickers', 'InvestmentsAPIController::searchTickers');
        $routes->get('news',              'InvestmentsAPIController::listNews');
        $routes->get('news/(:num)',       'InvestmentsAPIController::getNews/$1');
        $routes->post('news',             'InvestmentsAPIController::createNews');
        $routes->post('news/(:num)',      'InvestmentsAPIController::updateNews/$1');
        $routes->delete('news/(:num)',    'InvestmentsAPIController::deleteNews/$1');
        $routes->post('validateSymbol',    'InvestmentsAPIController::validateSymbol');
        $routes->get('getForecastHighlights', 'InvestmentsAPIController::getForecastHighlights');
        $routes->get('getForecastDetails/(:segment)', 'InvestmentsAPIController::getForecastDetails/$1');
        $routes->get('getConfidenceHeatmap', 'InvestmentsAPIController::getConfidenceHeatmap');
        $routes->get('getTopConfidenceBySector', 'InvestmentsAPIController::getTopConfidenceBySector');
        $routes->get('getConfidenceDistribution', 'InvestmentsAPIController::getConfidenceDistribution');
        $routes->get('getForecastAccuracySummary', 'InvestmentsAPIController::getForecastAccuracySummary');
        $routes->post('refreshForecasts', 'InvestmentsAPIController::refreshForecasts');
        $routes->post('reforecastTicker', 'InvestmentsAPIController::reforecastTicker');
        // $routes->get('removeTradeFromWatchlist/(:num)', 'InvestmentsAPIController::removeTradeFromWatchlist/$1'); // NOT COMPLETED Remove Trade from Watchlist
        // $routes->post('updateTradeNotes', 'InvestmentsAPIController::updateTradeNotes'); // NOT COMPLETED Update Trade Notes
        // $routes->post('updateTradeTargetPrice', 'InvestmentsAPIController::updateTradeTargetPrice'); // NOT COMPLETED Update Trade Target Price
        // $routes->post('updateWatchlistOrder', 'InvestmentsAPIController::updateWatchlistOrder'); // NOT COMPLETED Update Watchlist Order
        // $routes->post('updateWatchlistTags', 'InvestmentsAPIController::updateWatchlistTags'); // NOT COMPLETED Update Watchlist Tags
        // $routes->get('userHoldings/(:any)', 'InvestmentsAPIController::userHoldings/$1'); // Fetch User Holdings
        // $routes->get('userWatchlist/(:any)', 'InvestmentsAPIController::userWatchlist/$1'); // Fetch User Watchlist
        // $routes->get('Search/Ticker/(:any)', 'InvestmentsAPIController::searchTicker/$1'); // Search User Holdings
    });

    // ------------------------
    // ✅ ManagementController
    // ------------------------

    $routes->get('SMTP/test', 'SmtpTestController::probe', ['filter' => 'login']);

    // ------------------------
    // ✅ MarketingAPIController
    // ------------------------
    $routes->group('Marketing', function($routes) {
        $routes->post('Ingress', 'MarketingIngressAPIController::receive', ['filter' => 'marketingZapierIngress']);
        $routes->post('/', 'MarketingAPIController::index', ['filter' => 'apiToken']);
        $routes->post('approvePost/(:num)', 'MarketingAPIController::approvePost/$1', ['filter' => 'apiToken']);
        $routes->post('approveBufferItem/(:num)', 'MarketingAPIController::approveBufferItem/$1', ['filter' => 'apiToken']);
        $routes->post('autoScheduleNextApproved', 'MarketingAPIController::autoScheduleNextApproved', ['filter' => 'apiToken']);
        $routes->get('cronAnalyzeContent', 'MarketingAPIController::cronAnalyzeContent', ['filter' => 'cronKey']);
        $routes->get('cronAutoPublishGroupedDigest', 'MarketingAPIController::cronAutoPublishGroupedDigest', ['filter' => 'cronKey']);
        $routes->get('cronFetchAndGenerateNews', 'MarketingAPIController::cronFetchAndGenerateNews', ['filter' => 'cronKey']);
        $routes->get('cronFetchInbox', 'MarketingAPIController::cronFetchInbox', ['filter' => 'cronKey']);
        $routes->get('cronFetchMarketingEmails', 'MarketingAPIController::cronFetchMarketingEmails', ['filter' => 'cronKey']);
        $routes->get('cronProcessSMSMarketingIdeas', 'MarketingAPIController::cronProcessSMSMarketingIdeas', ['filter' => 'cronKey']);
        $routes->delete('deleteScrape/(:num)', 'MarketingAPIController::deleteScrape/$1', ['filter' => 'apiToken']);
        $routes->get('downloadVoiceover/(:any)', 'MarketingAPIController::downloadVoiceover/$1');
        $routes->get('distributeHighScoreContent', 'MarketingAPIController::distributeHighScoreContent', ['filter' => 'apiToken']);
        $routes->get('emailPostForApproval/(:num)', 'MarketingAPIController::emailPostForApproval/$1');
        $routes->get('fetchBufferPaginated', 'MarketingAPIController::fetchBufferPaginated');
        $routes->get('fetchFinalizedSummariesBlock', 'MarketingAPIController::fetchFinalizedSummariesBlock', ['filter' => 'apiAdmin']); // API-AUTH-001: admin page block
        $routes->get('fetchGeneratedSummaries', 'MarketingAPIController::fetchGeneratedSummaries', ['filter' => 'apiToken']);
        $routes->get('fetchGeneratedSummariesBlock', 'MarketingAPIController::fetchGeneratedSummariesBlock', ['filter' => 'apiToken']);
        $routes->get('fetchGeneratedSummariesJson', 'MarketingAPIController::fetchGeneratedSummariesJson', ['filter' => 'apiToken']);
        // Distro Dashboard APIs
        $routes->post('Distro/fetch', '\\App\\Modules\\Management\\Controllers\\Marketing\\DistroDashboardController::fetchEmails');
        $routes->post('Distro/generate', '\\App\\Modules\\Management\\Controllers\\Marketing\\DistroDashboardController::generateContent');
        $routes->post('Distro/voiceover', '\\App\\Modules\\Management\\Controllers\\Marketing\\DistroDashboardController::generateVoiceover');
        $routes->post('Distro/distribute', '\\App\\Modules\\Management\\Controllers\\Marketing\\DistroDashboardController::distribute');
        $routes->post('Distro/injectSample', '\\App\\Modules\\Management\\Controllers\\Marketing\\DistroDashboardController::injectSample');
        $routes->get('Distro/feed', '\\App\\Modules\\Management\\Controllers\\Marketing\\DistroDashboardController::feed');
        $routes->post('generateVideoContent', 'MarketingAPIController::generateVideoContent', ['filter' => 'apiToken']);
        $routes->post('generateTikTokContent', 'MarketingAPIController::generateTikTokContent', ['filter' => 'apiToken']);
        $routes->post('saveVideoDraft', 'MarketingAPIController::saveVideoDraft', ['filter' => 'apiToken']);
        $routes->post('updateVideoContent/(:num)', 'MarketingAPIController::updateVideoContent/$1', ['filter' => 'apiToken']);
        $routes->post('approveVideoContent/(:num)', 'MarketingAPIController::approveVideoContent/$1', ['filter' => 'apiToken']);
        $routes->post('archiveVideoContent/(:num)', 'MarketingAPIController::archiveVideoContent/$1', ['filter' => 'apiToken']);
        $routes->post('duplicateVideoContent/(:num)', 'MarketingAPIController::duplicateVideoContent/$1', ['filter' => 'apiToken']);
        $routes->get('getVideoContent/(:num)', 'MarketingAPIController::getVideoContent/$1');
        $routes->get('getVideoQueue', 'MarketingAPIController::getVideoQueue', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'generateFromTicker', 'MarketingAPIController::generateFromTicker', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'generateFromTopic', 'MarketingAPIController::generateFromTopic', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'generateFromScrapedSource/(:num)', 'MarketingAPIController::generateFromScrapedSource/$1', ['filter' => 'apiToken']);
        $routes->get('exportVideoPackage/(:num)', 'MarketingAPIController::exportVideoPackage/$1');
        $routes->get('getTemplates', 'MarketingAPIController::getTemplates', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'saveTemplate', 'MarketingAPIController::saveTemplate', ['filter' => 'apiToken']);
        $routes->delete('deleteTemplate/(:num)', 'MarketingAPIController::deleteTemplate/$1', ['filter' => 'apiToken']);
        $routes->get('forceGenerateFromTemp', 'MarketingAPIController::forceGenerateFromTemp', ['filter' => 'apiToken']);
        $routes->get('ForceGenerateFromTemp/(:num)', 'MarketingAPIController::ForceGenerateFromTemp/$1', ['filter' => 'apiToken']);
        // $routes->get('generateCampaignContent/(:num)', 'MarketingAPIController::generateCampaignContent/$1');
        $routes->match(['GET', 'POST'], 'generateCampaignContent', 'MarketingAPIController::generateCampaignContent', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'generateDailyMarketCampaign', 'MarketingAPIController::generateDailyMarketCampaign', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'generateCampaignStepContent', 'MarketingAPIController::generateCampaignStepContent', ['filter' => 'apiToken']);
        $routes->get('generateContentFromScraper', 'MarketingAPIController::generateContentFromScraper', ['filter' => 'apiToken']);
        $routes->get('generateContentDigestFromStored', 'MarketingAPIController::generateContentDigestFromStored', ['filter' => 'apiToken']);
        $routes->get('generateDailyContentDigest', 'MarketingAPIController::generateDailyContentDigest', ['filter' => 'apiToken']);
        $routes->get('generateKimiSummaries', 'MarketingAPIController::generateKimiSummaries', ['filter' => 'apiToken']);
        $routes->get('generateKimiPosts', 'MarketingAPIController::generateKimiPosts', ['filter' => 'apiToken']);
        $routes->get('GenerateFromSimilar/(:num)', 'MarketingAPIController::generateFromSimilar/$1', ['filter' => 'apiToken']);
        $routes->get('generateFromSimilar', 'MarketingAPIController::generateFromSimilar', ['filter' => 'apiToken']);
        $routes->get('generateLivePreview', 'MarketingAPIController::generateLivePreview', ['filter' => 'apiToken']);
        $routes->get('generatePostsFromSummary/(:num)', 'MarketingAPIController::generatePostsFromSummary/$1', ['filter' => 'apiToken']);
        $routes->get('generatePostsFromSummary', 'MarketingAPIController::generatePostsFromSummary', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'generatePostMediaContent', 'MarketingAPIController::generatePostMediaContent', ['filter' => 'apiToken']);
        $routes->get('generateScheduledPosts', 'MarketingAPIController::generateScheduledPosts', ['filter' => 'apiToken']);
        $routes->get('getCleanedScrapedContent', 'MarketingAPIController::getCleanedScrapedContent', ['filter' => 'apiToken']);
        $routes->get('getScrapeDetails/(:num)', 'MarketingAPIController::getScrapeDetails/$1', ['filter' => 'apiToken']);
        $routes->get('generateThreadFromSummary/(:num)', 'MarketingAPIController::generateThreadFromSummary/$1', ['filter' => 'apiToken']);
        $routes->get('getContentPerformanceAnalytics', 'MarketingAPIController::getContentPerformanceAnalytics');
        $routes->get('getGeneratedPostsPaginated', 'MarketingAPIController::getGeneratedPostsPaginated', ['filter' => 'apiToken']);
        $routes->get('getStoryboardPackage/(:num)', 'MarketingAPIController::getStoryboardPackage/$1');
        $routes->get('getTopGeneratedPosts', 'MarketingAPIController::getTopGeneratedPosts', ['filter' => 'apiToken']);
        $routes->get('getTopKeywordChart/(:num)', 'MarketingAPIController::getTopKeywordChart/$1');
        $routes->get('groupSimilarSummariesByCosine', 'MarketingAPIController::groupSimilarSummariesByCosine');
        $routes->get('massResendActivationEmails', 'MarketingAPIController::massResendActivationEmails', ['filter' => 'apiAdmin']); // GT-FORM-ROUTES-001: sends mail; was unauthenticated
        $routes->post('massResendActivationEmails', 'MarketingAPIController::massResendActivationEmails', ['filter' => 'apiAdmin']); // GT-FORM-ROUTES-001: control panel button posts here
        $routes->get('monitorKeywords', 'MarketingAPIController::monitorKeywordsAndScrape', ['filter' => 'apiToken']);
        $routes->get('previewBufferItem/(:num)', 'MarketingAPIController::previewBufferItem/$1');
        $routes->get('previewPendingSummaries', 'MarketingAPIController::previewPendingSummaries');
        $routes->get('processMarketingTempEmails/(:num)/(:segment)/(:num)', 'MarketingAPIController::processMarketingTempEmails/$1/$2/$3', ['filter' => 'apiToken']);
        $routes->get('processMarketingTempEmails/(:num)/(:segment)', 'MarketingAPIController::processMarketingTempEmails/$1/$2', ['filter' => 'apiToken']);
        $routes->get('publishGroupedContentDraft', 'MarketingAPIController::publishGroupedContentDraft', ['filter' => 'apiToken']);
        $routes->get('rankBufferPostsDaily', 'MarketingAPIController::rankBufferPostsDaily', ['filter' => 'apiAdmin']); // API-AUTH-001
        $routes->match(['GET', 'POST'], 'runNewsScrape', 'MarketingAPIController::runNewsScrape', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'runNewsGenerate', 'MarketingAPIController::runNewsGenerate', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'runNewsPipeline', 'MarketingAPIController::runNewsPipeline', ['filter' => 'apiToken']);
        $routes->get('reprocessIncompleteEmails', 'MarketingAPIController::reprocessIncompleteEmails', ['filter' => 'apiToken']);
        $routes->post('rejectBufferItem/(:num)', 'MarketingAPIController::rejectBufferItem/$1', ['filter' => 'apiToken']);
        $routes->get('runContentGenerationBatch', 'MarketingAPIController::runContentGenerationBatch', ['filter' => 'apiToken']);
        $routes->get('runKeywordBackfillBatch', 'MarketingAPIController::runKeywordBackfillBatch', ['filter' => 'internalToken']);
        $routes->get('runKeywordEnrichment', 'MarketingAPIController::runKeywordEnrichment', ['filter' => 'apiToken']);
        $routes->get('runScheduledTasks', 'MarketingAPIController::runScheduledTasks', ['filter' => 'apiToken']);
        $routes->get('Search/(:segment)/(:any)', 'ManagementController::index/$1/$2');
        $routes->get('sendWalkthroughEmails', 'MarketingAPIController::sendWalkthroughEmails', ['filter' => 'apiAdmin']); // GT-FORM-ROUTES-001: sends mail; was unauthenticated
        $routes->get('scheduleApprovedPost/(:num)', 'MarketingAPIController::scheduleApprovedPost/$1');
        $routes->get('schedulePost/(:any)/(:any)/(:any)', 'MarketingAPIController::schedulePost/$1/$2/$3');
        $routes->get('sharePost/(:num)/(:segment)', 'MarketingAPIController::sharePost/$1/$2');
        $routes->get('Large-Content/Form', 'MarketingAPIController::submitLargeContentForm', ['filter' => 'apiToken']);
        $routes->post('submitLargeContent', 'MarketingAPIController::submitLargeContent', ['filter' => 'apiToken']);
        $routes->get('Manual-Content/Form', 'MarketingAPIController::shortLongContentForm');
        $routes->post('submitManualContent', 'MarketingAPIController::submitManualContent', ['filter' => 'apiToken']);
        $routes->get('testGenerateDailyDigest', 'MarketingAPIController::testGenerateDailyDigest', ['filter' => 'apiToken']);
        $routes->get('testGenerateFromTempEmail/(:num)', 'MarketingAPIController::testGenerateFromTempEmail/$1', ['filter' => 'apiToken']);
        $routes->get('testTfIdfEdgeCases', 'MarketingAPIController::testTfIdfEdgeCases');
        $routes->get('testGenerateSummarizerHarness', 'MarketingAPIController::testGenerateSummarizerHarness', ['filter' => 'apiToken']);
        $routes->get('Timeline/(:segment)', 'MarketingAPIController::timeline/$1');
        $routes->get('Timeline', 'MarketingAPIController::viewTimelineGrouped');
        $routes->get('triggerBackfill', 'MarketingAPIController::reprocessIncompleteEmails', ['filter' => 'internalToken']);
        $routes->get('triggerPostAutogenOnEmpty', 'MarketingAPIController::triggerPostAutogenOnEmpty', ['filter' => 'apiAdmin']); // API-AUTH-001
        $routes->post('updateCampaignLinks', 'MarketingAPIController::updateCampaignLinks', ['filter' => 'apiToken']);
        $routes->post('updateInsight', 'MarketingAPIController::updateInsight', ['filter' => 'apiToken']);
        $routes->post('updateCampaignMessageField', 'MarketingAPIController::updateCampaignMessageField', ['filter' => 'apiToken']);
        $routes->post('updatePostSchedule/(:num)', 'MarketingAPIController::updatePostSchedule/$1', ['filter' => 'apiToken']);
        $routes->post('updatePlatformToggle/(:num)', 'MarketingAPIController::updatePlatformToggle/$1', ['filter' => 'apiToken']);
        $routes->post('validateSymbol', 'MarketingAPIController::validateSymbol', ['filter' => 'apiToken']);
        $routes->post('uploadNotification', 'MarketingAPIController::uploadNotification', ['filter' => 'apiToken']);
        $routes->post('getStoryUpdates', 'MarketingAPIController::getStoryUpdates', ['filter' => 'apiToken']);
        $routes->post('generateMarketingPackage', 'MarketingAPIController::generateMarketingPackage', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'processPendingNotifications', 'MarketingAPIController::processPendingNotifications', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'processPendingTempScraper', 'MarketingAPIController::processPendingTempScraper', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'processPendingCampaigns', 'MarketingAPIController::processPendingCampaigns', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'processPendingGeneratedContent', 'MarketingAPIController::processPendingGeneratedContent', ['filter' => 'apiToken']);
        $routes->get('distributionSummary', 'MarketingAPIController::distributionSummary');
        $routes->get('distributionHistory/(:num)', 'MarketingAPIController::distributionHistory/$1');
        $routes->get('distributionFailedSummary', 'MarketingAPIController::distributionFailedSummary');
        $routes->get('distributionChannelTotals', 'MarketingAPIController::distributionChannelTotals');
        $routes->match(['GET', 'POST'], 'retryDistributionTargets', 'MarketingAPIController::retryDistributionTargets', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'retryDistributionTargets/(:num)', 'MarketingAPIController::retryDistributionTargets/$1', ['filter' => 'apiToken']);
        $routes->match(['GET', 'POST'], 'runMarketingPipeline', 'MarketingAPIController::runMarketingPipeline', ['filter' => 'apiToken']);

        // UI/ops endpoints (deduped from former parallel group)
        $routes->get('/', 'MarketingAPIController::index');
        $routes->get('Add/(:segment)', 'MarketingAPIController::add/$1');
        $routes->match(['POST'], 'Add-Subscriber', 'MarketingAPIController::addSubscriber', ['filter' => 'apiToken']);
        $routes->get('Approve-Content/(:num)', 'MarketingAPIController::approveContent/$1');
        $routes->get('Blog-Creator', 'MarketingAPIController::blogCreator');
        $routes->get('Blogs', 'MarketingAPIController::blogs');
        $routes->get('Campaigns', 'MarketingAPIController::campaigns', ['filter' => 'apiToken']);
        $routes->get('Content-Review', 'MarketingAPIController::contentReview');
        $routes->get('Content/Generator', 'MarketingAPIController::contentGenerator');
        $routes->get('Content/Listing', 'MarketingAPIController::contentListing');
        $routes->get('Daily-Log', 'MarketingAPIController::viewDailyLogs');
        $routes->get('Edit-Content/(:num)', 'MarketingAPIController::editContent/$1');
        $routes->get('Email/(:any)/(:any)', 'MarketingAPIController::viewEmail/$1/$2');
        $routes->get('fetchEmails', 'MarketingAPIController::fetchEmails');
        $routes->post('fetchMissingLogos', 'MarketingAPIController::fetchMissingLogos', ['filter' => 'apiToken']);
        $routes->get('Financial-News', 'MarketingAPIController::financialNews');
        $routes->post('generateAutomatedContent', 'MarketingAPIController::generateAutomatedContent', ['filter' => 'apiToken']);
        $routes->get('generateContent', 'MarketingAPIController::generateContent', ['filter' => 'apiToken']);
        $routes->post('generateMarketingPackage', 'MarketingAPIController::generateMarketingPackage', ['filter' => 'apiToken']);
        $routes->get('generateNewsletter', 'MarketingAPIController::generateNewsletterContent', ['filter' => 'apiToken']);
        $routes->get('getRecentScrapes', 'MarketingAPIController::getRecentScrapes', ['filter' => 'apiToken']);
        $routes->get('Grouped-Content-Drafts', 'MarketingAPIController::generateGroupedContentDrafts', ['filter' => 'apiToken']);
        $routes->get('Ideas', 'MarketingAPIController::ideas');
        $routes->get('Post-Creator', 'MarketingAPIController::postCreator');
        $routes->get('previewGeneratedPost/(:num)', 'MarketingAPIController::previewGeneratedPost/$1', ['filter' => 'apiToken']);
        $routes->get('Promote', 'MarketingAPIController::promote');
        $routes->get('Promote/(:segment)', 'MarketingAPIController::promote');
        $routes->post('PublishBlog/(:num)', 'Management\MarketingAPIController::publishBlog/$1', ['filter' => 'apiToken']);
        $routes->get('Research', 'AlertsAPIController::research');
        $routes->get('RunContentGeneration', 'Management\MarketingAPIController::runContentGeneration', ['filter' => 'apiToken']);
        $routes->get('Quick-Scraper', 'MarketingAPIController::standaloneScrape', ['filter' => 'apiToken']);
        $routes->get('Reject-Content/(:num)', 'MarketingAPIController::rejectContent/$1', ['filter' => 'apiToken']);
        $routes->post('Save-Content-Edit/(:num)', 'MarketingAPIController::saveContentEdit/$1', ['filter' => 'apiToken']);
        $routes->get('Schedule', 'MarketingAPIController::schedule');
        $routes->get('Schedule/(:segment)', 'MarketingAPIController::schedule/$1');
        $routes->get('scheduleNewsletters', 'MarketingAPIController::scheduleNewsletterCampaign', ['filter' => 'apiToken']);
        $routes->get('submitDailyLog', 'MarketingAPIController::submitDailyLog', ['filter' => 'apiToken']);
        $routes->post('Scrape-Link', 'MarketingAPIController::scrapeLink', ['filter' => 'apiToken']);
        $routes->get('sendNotification', 'MarketingAPIController::sendNotification', ['filter' => 'apiAdmin']); // GT-FORM-ROUTES-001: sends mail; was unauthenticated
        $routes->get('sendNewsletter', 'MarketingAPIController::sendScheduleNewsletter', ['filter' => 'apiAdmin']); // GT-FORM-ROUTES-001: sends mail; was unauthenticated
        $routes->get('Communities', 'MarketingAPIController::communities');
        $routes->get('Test', 'MarketingAPIController::test');
        $routes->get('Twitter', 'MarketingAPIController::twitterDashboard');
        $routes->get('Video-Creator', 'MarketingAPIController::videoCreator');
        $routes->get('View-Email/(:segment)/(:segment)', 'MarketingAPIController::viewEmail/$1/$2');
        $routes->get('View-Grouped-Summaries', 'MarketingAPIController::View-Grouped-Summaries');
        $routes->match(['GET', 'POST'], 'MyMI-Gold/Tasks/Add', 'WalletsAPIController::addUserGoldTasks', ['filter' => 'apiToken']);
        $routes->get('Email-Templates/create', 'EmailTemplateController::create', ['filter' => 'apiToken']);
        $routes->post('/Email-Templates/store', 'EmailTemplateController::store', ['filter' => 'apiToken']);
        $routes->get('Email-Queue', 'EmailQueueController::index', ['filter' => 'apiToken']);
        $routes->get('Email-Queue/create', 'EmailQueueController::create', ['filter' => 'apiToken']);
        $routes->post('Email-Queue/store', 'EmailQueueController::store', ['filter' => 'apiToken']);
        $routes->post('Email-Queue/processQueue', 'EmailQueueController::processQueue', ['filter' => 'apiToken']);

        // Marketing Platforms & Posting Plan
        $routes->get('getPlatforms','ManagementAPIController::getPlatforms', ['filter' => 'apiToken']);
        $routes->post('savePlatform','ManagementAPIController::savePlatform', ['filter' => 'apiToken']);
        $routes->delete('deletePlatform/(:num)','ManagementAPIController::deletePlatform/$1', ['filter' => 'apiToken']);

        $routes->get('getPlatformRules/(:segment)','ManagementAPIController::getPlatformRules/$1', ['filter' => 'apiToken']);
        $routes->post('upsertPlatformRule','ManagementAPIController::upsertPlatformRule', ['filter' => 'apiToken']);
        $routes->delete('deletePlatformRule/(:num)','ManagementAPIController::deletePlatformRule/$1', ['filter' => 'apiToken']);

        $routes->post('searchTaxonomy','ManagementAPIController::searchTaxonomy', ['filter' => 'apiToken']);
        $routes->post('saveTaxonomy','ManagementAPIController::saveTaxonomy', ['filter' => 'apiToken']);
        $routes->delete('deleteTaxonomy/(:num)','ManagementAPIController::deleteTaxonomy/$1', ['filter' => 'apiToken']);

        $routes->get('listSuggestions/(:segment)/(:segment)','ManagementAPIController::listSuggestions/$1/$2', ['filter' => 'apiToken']);
        $routes->post('saveSuggestion','ManagementAPIController::saveSuggestion', ['filter' => 'apiToken']);
        $routes->delete('deleteSuggestion/(:num)','ManagementAPIController::deleteSuggestion/$1', ['filter' => 'apiToken']);

        $routes->post('getPostingPlan','ManagementAPIController::getPostingPlan', ['filter' => 'apiToken']);
        $routes->post('composePost','ManagementAPIController::composePost', ['filter' => 'apiToken']);
    });

    // Predictions (API + CRON)
    $routes->group('Predictions', function($routes) {
        $routes->get('/', 'PredictionsAPIController::index');
        // GT-FORM-ROUTES-001: state-changing prediction routes had no auth at all and
        // several were GET. Orders now need a signed-in user and the predictions
        // switch (FEATURE_PREDICTIONS, already off by default); market admin needs admin.
        $routes->get('Liquidity/Add', 'PredictionsAPIController::addLiquidity', ['filter' => ['apiAdmin', 'feature:predictions']]);
        $routes->get('Liquidity/Remove', 'PredictionsAPIController::removeLiquidity', ['filter' => ['apiAdmin', 'feature:predictions']]);
        $routes->get('Markets', 'PredictionsAPIController::markets');
        $routes->get('Market/(:num)', 'PredictionsAPIController::view/$1');
        $routes->get('Markets/Create', 'PredictionsAPIController::createMarket', ['filter' => ['apiAdmin', 'feature:predictions']]);
        $routes->get('Markets/Settle/(:num)', 'PredictionsAPIController::settle/$1', ['filter' => ['apiAdmin', 'feature:predictions']]);
        $routes->get('Orders/Place', 'PredictionsAPIController::placeOrder', ['filter' => ['login', 'feature:predictions']]);
        $routes->get('Orders/Cancel', 'PredictionsAPIController::cancelOrder', ['filter' => ['login', 'feature:predictions']]);
        $routes->get('Portfolio', 'PredictionsAPIController::portfolio', ['filter' => 'login']);
        $routes->get('Settlements', 'PredictionsAPIController::settlements', ['filter' => 'login']);
        $routes->post('PlaceOrder', 'PredictionsAPIController::placeOrder', ['filter' => ['login', 'feature:predictions']]);
        $routes->post('CancelOrder', 'PredictionsAPIController::cancelOrder', ['filter' => ['login', 'feature:predictions']]);
        $routes->get('Cron/Distribute-Fees', 'PredictionsAPIController::cronDistributeFees', ['filter' => 'cronKey']);
        $routes->get('Cron/Fetch-Market-Data', 'PredictionsAPIController::cronFetchMarketData', ['filter' => 'cronKey']);
        $routes->get('Cron/Fetch-User-Data', 'PredictionsAPIController::cronFetchUserData', ['filter' => 'cronKey']);
        $routes->get('Cron/Settle-Markets', 'PredictionsAPIController::cronSettleMarkets', ['filter' => 'cronKey']);
        $routes->get('Cron/Expire-Markets', 'PredictionsAPIController::cronExpireMarkets', ['filter' => 'cronKey']);
        $routes->get('Cron/Update-Market-Prices', 'PredictionsAPIController::cronUpdateMarketPrices', ['filter' => 'cronKey']);
        $routes->get('Cron/Update-Market-States', 'PredictionsAPIController::cronUpdateMarketStates', ['filter' => 'cronKey']);
        $routes->get('Cron/Update-User-Positions', 'PredictionsAPIController::cronUpdateUserPositions', ['filter' => 'cronKey']);
        $routes->get('Cron/Update-User-Stakes', 'PredictionsAPIController::cronUpdateUserStakes', ['filter' => 'cronKey']);
        $routes->get('Cron/Update-User-Fees', 'PredictionsAPIController::cronUpdateUserFees', ['filter' => 'cronKey']);
        $routes->get('Cron/Update-User-PnL', 'PredictionsAPIController::cronUpdateUserPnL', ['filter' => 'cronKey']);
        $routes->get('Cron/Update-User-Rankings', 'PredictionsAPIController::cronUpdateUserRankings', ['filter' => 'cronKey']);
        $routes->get('Cron/Update-User-Leaderboard', 'PredictionsAPIController::cronUpdateUserLeaderboard', ['filter' => 'cronKey']);
        $routes->get('Cron/Update-User-Stats', 'PredictionsAPIController::cronUpdateUserStats', ['filter' => 'cronKey']);
        $routes->get('Cron/Update-User-Notifications', 'PredictionsAPIController::cronUpdateUserNotifications', ['filter' => 'cronKey']);
        $routes->get('Cron/Process-Expired-Markets', 'PredictionsAPIController::cronProcessExpiredMarkets', ['filter' => 'cronKey']);
        $routes->get('Cron/Process-Settled-Markets', 'PredictionsAPIController::cronProcessSettledMarkets', ['filter' => 'cronKey']);
        $routes->get('Cron/Process-User-Orders', 'PredictionsAPIController::cronProcessUserOrders', ['filter' => 'cronKey']);
        $routes->get('Cron/Process-User-Positions', 'PredictionsAPIController::cronProcessUserPositions', ['filter' => 'cronKey']);
        $routes->get('Cron/Process-User-Stakes', 'PredictionsAPIController::cronProcessUserStakes', ['filter' => 'cronKey']);
        $routes->get('Cron/Process-User-Fees', 'PredictionsAPIController::cronProcessUserFees', ['filter' => 'cronKey']);
        $routes->get('Cron/Process-User-PnL', 'PredictionsAPIController::cronProcessUserPnL', ['filter' => 'cronKey']);
        $routes->get('Cron/Process-User-Rankings', 'PredictionsAPIController::cronProcessUserRankings', ['filter' => 'cronKey']);
        $routes->get('Cron/Process-User-Leaderboard', 'PredictionsAPIController::cronProcessUserLeaderboard', ['filter' => 'cronKey']);
        $routes->get('Cron/Process-User-Stats', 'PredictionsAPIController::cronProcessUserStats', ['filter' => 'cronKey']);
        $routes->get('Cron/Process-User-Notifications', 'PredictionsAPIController::cronProcessUserNotifications', ['filter' => 'cronKey']);
        $routes->get('Cron/Process-User-Settlements', 'PredictionsAPIController::cronProcessUserSettlements', ['filter' => 'cronKey']);
        $routes->get('Cron/Lock', 'PredictionsAPIController::lock', ['filter' => 'cronKey']);
        $routes->get('Cron/Rebalance', 'PredictionsAPIController::rebalanceOdds', ['filter' => 'cronKey']);
        $routes->get('Cron/Unlock', 'PredictionsAPIController::unlock', ['filter' => 'cronKey']);
        $routes->get('Latest', 'PredictionsAPIController::latest');
    });

    $routes->group('Solana', function($routes) {
        $routes->get('getMarketPrice/(:segment)', 'SolanaAPIController::get/$1');
        $routes->get('getCoinAmount/(:segment)', 'SolanaAPIController::getCoinAmount/$1');
        $routes->get('getMarketPrice', 'SolanaAPIController::getMarketPrice');
        $routes->get('getTokenPrice/(:segment)', 'SolanaAPIController::getTokenPrice/$1');
        $routes->get('getExchangePrice/(:segment)', 'SolanaAPIController::getExchangePrice/$1');
        $routes->get('getAssetsData', 'SolanaAPIController::getAssetsData');
        $routes->get('provisionDefaultWallet', 'SolanaAPIController::provisionDefaultWallet');
        $routes->get('updatePrices', 'SolanaAPIController::updateSolanaPrices', ['filter' => 'apiAdmin']); // API-AUTH-001: price job trigger
        $routes->get('updateTokens', 'SolanaAPIController::updateSolanaTokens', ['filter' => 'apiAdmin']); // API-AUTH-001: token job trigger

        // New Routes - Codex Pull Request https://github.com/MillennialInvestments/MyMIWallet/pull/35/files#diff-bfda09f2b1b5c0bbb67e81be1c5a9e3f3c0abcff17f9890caa17e3557bb25653R1-R4
        $routes->get('health', 'SolanaAPIController::health');
        $routes->get('wallet/(:segment)/balance', 'SolanaAPIController::getBalance/$1');
        $routes->get('wallet/(:segment)/tokens', 'SolanaAPIController::getTokenAccounts/$1');
        $routes->post('transfer', 'SolanaAPIController::transfer', ['filter' => ['csrf', 'apiUser', 'feature:solana_trading']]); // API-AUTH-001
        $routes->post('swap/quote', 'SolanaAPIController::quote', ['filter' => ['csrf', 'apiUser']]); // API-AUTH-001
        $routes->post('transaction/preview', 'SolanaAPIController::preview', ['filter' => ['csrf', 'apiUser']]); // API-AUTH-001
        $routes->post('swap/preview', 'SolanaAPIController::preview', ['filter' => ['csrf', 'apiUser']]); // API-AUTH-001
        $routes->post('swap/execute', 'SolanaAPIController::swap', ['filter' => ['csrf', 'apiUser', 'feature:solana_trading']]); // API-AUTH-001
        $routes->post('token/create', 'SolanaAPIController::createToken', ['filter' => ['csrf', 'apiUser', 'feature:solana_trading']]); // API-AUTH-001
        $routes->post('token/mint', 'SolanaAPIController::mint', ['filter' => ['csrf', 'apiUser', 'feature:solana_trading']]); // API-AUTH-001
    });

    $routes->group('Support', function($routes) {
        // app/Config/Routes.php (inside your existing User or API group)
        $routes->get('kb', 'SupportAPIController::kb');
        $routes->get('kb/(:segment)', 'SupportAPIController::kbArticle/$1');
    });

    $routes->group('Wallets', function($routes) {

        // ✅ Add this so /API/Wallets resolves to WalletsAPIController::index
        $routes->get('/', 'WalletsAPIController::index');
        $routes->get('summary', 'WalletsAPIController::summary');

        // (keep your existing routes)
        $routes->get('providers', 'WalletsAPIController::providers');

        // CRUD
        $routes->post('Create', 'WalletsAPIController::create');
        $routes->put('Update/(:num)', 'WalletsAPIController::update/$1');
        $routes->delete('Unlink/(:num)', 'WalletsAPIController::unlink/$1');

        // Broker links
        $routes->post('Link-Robinhood', 'WalletsAPIController::linkRobinhood');
        $routes->post('Link-Snaptrade', 'WalletsAPIController::linkSnapTrade');
        $routes->post('Snaptrade/Connect-URL', 'WalletsAPIController::getSnapTradeConnectUrl');

        // (optional legacy) leave this if you still need it, but it’s not required for the client fetch:
        $routes->post('Banking/Update/(:num)',   'WalletsAPIController::updateBank/$1');
        $routes->post('Credit/Update/(:num)',    'WalletsAPIController::updateCredit/$1');
        $routes->post('Debt/Update/(:num)',      'WalletsAPIController::updateDebt/$1');
        $routes->post('Investments/Update/(:num)','WalletsAPIController::updateInvestment/$1');
        $routes->post('Crypto/Update/(:num)',    'WalletsAPIController::updateCrypto/$1');

        // Plaid Integration Links
        $routes->get('Plaid/Config-Debug', 'WalletsAPIController::plaidConfigDebug');
        $routes->get('Plaid/Env', 'WalletsAPIController::plaidEnv');
        $routes->get('Plaid/OAuth-Return', 'WalletsAPIController::plaidOAuthReturn');
        $routes->post('Plaid/Webhook', 'WalletsAPIController::plaidWebhook');
        $routes->get('Plaid/Link-Token', 'WalletsAPIController::plaidLinkToken');
        $routes->post('Plaid/Exchange', 'WalletsAPIController::plaidExchange');
        $routes->post('Plaid/Refresh/(:num)', 'WalletsAPIController::refreshPlaidWallet/$1');
        $routes->post('Plaid/Sync-Transactions/(:num)', 'WalletsAPIController::syncPlaidTransactions/$1');

        $routes->get('/(:segment)/(:segment)', 'WalletsAPIController::index/$1/$2');

    });

    $routes->group('User', function($routes) {
        $routes->match(['GET', 'POST'], 'Comments/Add', 'UserAPIController::addComment');
    });

    // Backwards-compatible alias for pluralized /API/Users path surface.
    $routes->group('Users', function($routes) {
        $routes->match(['GET', 'POST'], 'Comments/Add', 'UserAPIController::addComment');
    });
});

// // Alerts-related public APIs
// $routes->group('Alerts', function ($routes) {
//     $routes->get('fetchMarketAuxNews/(:segment)', 'AlertsAPIController::fetchMarketAuxNews/$1');
// });

$routes->group('Blog', ['namespace' => '\App\Modules\Blog\Controllers'],  function($routes) {
    $routes->get('/', 'BlogController::index'); // Landing Page
    $routes->get('Post/(:segment)', 'BlogController::viewBlog/$1'); // Dynamic Blog Post View

    $routes->group('Earnings', function($routes) {
        $routes->get('/', 'EarningsController::index');
        $routes->get('Test', 'EarningsController::test');
        $routes->post('update', 'EarningsController::update', ['filter' => 'role:admin,team']); // edits the shared earnings calendar
        $routes->get('(:segment)', 'EarningsController::viewByDate'); // Catch any dynamic date
    });
    $routes->group('Investing', function($routes) {
        $routes->get('/', 'InvestingController::index');
        $routes->get('The-Beginners-Guide-To-Option-Trading', 'InvestingController::TheBeginnersGuideToOptionTrading');
        $routes->get('The-Fundamentals-Of-Investing', 'InvestingController::TheFundamentalsOfInvesting');
        $routes->get('Tips-For-Effective-Investment-Portfolio-Management', 'InvestingController::TipsForEffectiveInvestmentPortfolioManagement');
    });
    $routes->group('IRS', function($routes) {
        $routes->get('/', 'InvestingController::index');
        $routes->get('IRS-Expanded-Home-Energy-Tax-Credits', 'IRSController::IRSExpandedHomeEnergyTaxCredits');
    });
    $routes->group('News-And-Updates', function($routes) {
        $routes->get('/', 'UpdatesController::index');
        $routes->get('/', 'NewsAndUpdates::index');
        $routes->get('Integrating-With-Plaid', 'NewsAndUpdates::IntegratingWithPlaid');
        $routes->get('The-Roadmap-To-The-Future-Of-Finance', 'NewsAndUpdates::TheRoadmapToTheFutureOfFinance');
    });
    $routes->group('Personal-Budgeting', function($routes) {
        $routes->get('/', 'PersonalBudgetingController::index');
        $routes->get('The-Importance-of-Personal-Financial-Budgeting', 'PersonalBudgetingController::TheImportanceOfPersonalFinancialBudgeting');
    });

    $routes->get('(:segment)/(:segment)', 'BlogController::view/$1/$2');
    $routes->get('(:segment)', 'BlogController::view/$1');
});
$routes->post('earnings/update', '\App\Modules\Blog\Controllers\EarningsController::update', ['filter' => 'role:admin,team']); // edits the shared earnings calendar
$routes->get('index.php/Blog', static fn() => redirect()->to(site_url('Blog'), 301));
$routes->get('index.php/Blog/(:segment)', static fn($slug) => redirect()->to(site_url('Blog/' . $slug), 301));
$routes->get('index.php/Blog/(:segment)/(:segment)', static fn($a, $b) => redirect()->to(site_url('Blog/' . $a . '/' . $b), 301));

// Dashboard

// GT-002-03A-B1 explicit Dashboard compatibility aliases.
$routes->get('Dashboard', '\App\Modules\User\Controllers\DashboardController::index', ['filter' => ['login', 'noStore']]);
$routes->get('dashboard', '\App\Modules\User\Controllers\DashboardController::index', ['filter' => ['login', 'noStore']]);

// MyMI AI chat on TBI AIOps (docs/aiops/tbi-tenant-chat.md): one-time sign-in
// link to https://chat.mymiwallet.com for the signed-in member.
$routes->get('AI-Chat', '\App\Controllers\AIChatController::open', ['filter' => ['login', 'noStore']]);
$routes->get('ai-chat', '\App\Controllers\AIChatController::open', ['filter' => ['login', 'noStore']]);

$routes->group('Dashboard', ['namespace' => '\App\Modules\User\Controllers', 'filter' => ['login', 'noStore']], function($routes) {
    $routes->get('/', 'DashboardController::index', ['as' => 'dashboard']);
    // Backward-compatible alias for legacy singular path
    $routes->addRedirect('PropFirm', 'PropFirms', 302);
    $routes->get('Transaction-Modal/(:segment)', 'DashboardController::loadModalContent/$1', ['as' => 'load-modal-1-segment']);
    $routes->get('Transaction-Modal/(:segment)/(:segment)', 'DashboardController::loadModalContent/$1/$2', ['as' => 'load-modal-2-segment']);
    $routes->get('Transaction-Modal/(:segment)/(:segment)/(:segment)', 'DashboardController::loadModalContent/$1/$2/$3', ['as' => 'load-modal-3-segment']);
    $routes->get('Transaction-Modal/(:segment)/(:segment)/(:segment)/(:segment)', 'DashboardController::loadModalContent/$1/$2/$3/$4', ['as' => 'load-modal-4-segment']);
    $routes->get('Transaction-Modal/(:segment)/(:segment)/(:segment)/(:segment)/(:segment)', 'DashboardController::loadModalContent/$1/$2/$3/$4/$5', ['as' => 'load-modal-5-segment']);
    $routes->get('Transaction-Modal/(:segment)/(:segment)/(:segment)/(:segment)/(:segment)/(:segment)', 'DashboardController::loadModalContent/$1/$2/$3/$4/$5/$6', ['as' => 'load-modal-6-segment']);
    $routes->get('LoadingScreen', 'DashboardController::LoadingScreen', ['as' => 'loading-screen']);
    // Additional secured routes here

    // ✅ Onboarding Routes
    $routes->get('onboarding', 'DashboardController::onboarding', ['as' => 'onboarding']);
    $routes->get('checkOnboardingStatus', 'DashboardController::checkOnboardingStatus', ['as' => 'check-onboarding-status']);
    $routes->post('completeOnboardingStep/(:segment)', 'DashboardController::completeOnboardingStep/$1', ['as' => 'complete-onboarding-step']);
    $routes->get('continue-setup-modal', 'DashboardController::continueSetupModal', ['as' => 'continue-setup-modal']);
    $routes->post('setup/dismiss', 'DashboardController::dismissSetup', ['as' => 'setup-dismiss']);
    $routes->get('onboarding/progress', 'OnboardingWalkthroughController::progress', ['as' => 'onboarding-progress']);
    $routes->post('onboarding/profile', 'OnboardingWalkthroughController::saveProfile', ['as' => 'onboarding-save-profile']);
    $routes->post('onboarding/budget-income', 'OnboardingWalkthroughController::saveBudgetIncome', ['as' => 'onboarding-save-income']);
    $routes->post('onboarding/credit-debt', 'OnboardingWalkthroughController::saveCreditDebt', ['as' => 'onboarding-save-credit-debt']);
    $routes->post('onboarding/recurring-expense', 'OnboardingWalkthroughController::saveRecurringExpense', ['as' => 'onboarding-save-recurring']);
    $routes->post('onboarding/watchlist', 'OnboardingWalkthroughController::saveWatchlist', ['as' => 'onboarding-save-watchlist']);
    $routes->post('onboarding/source-welcome/complete', 'OnboardingWalkthroughController::completeSourceWelcome', ['as' => 'onboarding-complete-source-welcome']);
    $routes->post('onboarding/tour/complete', 'OnboardingWalkthroughController::completeFirstLoginTour', ['as' => 'onboarding-complete-tour']);
    $routes->post('account-completion/dismiss', 'OnboardingWalkthroughController::dismissAccountCompletion', ['as' => 'account-completion-dismiss']);
});
$routes->post('dashboard/completeOnboardingStep/(:segment)', '\App\Modules\User\Controllers\DashboardController::completeOnboardingStep/$1', ['filter' => ['login', 'noStore']]);


$routes->group('Management', ['namespace' => '\App\Modules\Management\Controllers', 'filter' => 'role:admin,team'], function($routes) {
    // GT-FORM-ROUTES-001: "Run CRON Now" on the admin dashboard (the API route needs the cron token).
    $routes->post('runCronManually', '\\App\\Modules\\APIs\\Controllers\\ManagementAPIController::runCronManuallyAsAdmin', ['filter' => 'permission:admin.access']);
    $routes->get('/', 'ManagementAdminController::index');
    $routes->get('banUnverifiedUsers', 'ManagementAdminController::banUnverifiedUsers');
    $routes->get('processQueuedEmails', 'ManagementAdminController::processQueuedEmails');
    $routes->get('resendActivationEmailsBatch', 'ManagementAdminController::resendActivationEmailsBatch');
    $routes->get('resendActivationEmailsBatchQueued', 'ManagementAdminController::resendActivationEmailsBatchQueued');
    $routes->get('sendTestActivationEmail', 'ManagementAdminController::sendTestActivationEmail');
    $routes->post('saveSuggestion', 'ManagementAdminController::saveSuggestion');
    $routes->get('Signals', 'SignalsAdminController::index');
    $routes->get('AiOps', 'AiOpsManagementAdminController::index', ['filter' => 'permission:admin.access']);
    $routes->get('Ops', 'OpsAdminController::index', ['filter' => 'permission:admin.access']);
    $routes->get('Ops/ajaxStatus', 'OpsAdminController::ajaxStatus', ['filter' => 'permission:admin.access']);
    $routes->post('Ops/ajaxDispatch', 'OpsAdminController::ajaxDispatch', ['filter' => 'permission:admin.access']);
    $routes->group('AccountRescue', ['filter' => 'permission:admin.access'], function($routes) {
        $routes->get('/', 'AccountRescueAdminController::index');
        $routes->post('lookup', 'AccountRescueAdminController::lookup');
        $routes->post('resend-activation', 'AccountRescueAdminController::resendActivation');
        $routes->post('manual-activate', 'AccountRescueAdminController::manualActivate');
        $routes->post('force-password-reset', 'AccountRescueAdminController::forcePasswordReset');
        $routes->post('unlock-account', 'AccountRescueAdminController::unlockAccount');
    });
    $routes->group('Admin', function($routes) {
        $routes->get('/', 'ManagementAdminController::index');
        $routes->get('Chat', 'ChatAdminController::index', ['filter' => 'permission:admin.access']);
        $routes->post('Chat/submit', 'ChatAdminController::submit', ['filter' => 'permission:admin.access']);
        $routes->get('Chat/history', 'ChatAdminController::history', ['filter' => 'permission:admin.access']);
    });
    $routes->group('Alerts', function($routes) {
        $routes->get('/', 'AlertsAdminController::index');
        $routes->get('Add/(:segment)', 'AlertsAdminController::add');
        $routes->post('addTradeAlert', 'AlertsAdminController::addTradeAlert');
        $routes->post('Advisor/generateNow', '\\App\\Modules\\Advisor\\Controllers\\AdvisorController::generateNow');
        $routes->post('getFullMetrics', '\\App\\Modules\\APIs\\Controllers\\AlertsAPIController::getFullMetrics');
        $routes->get('previewSignalFile/(:num)', '\\App\\Modules\\APIs\\Controllers\\AlertsAPIController::previewSignalFile/$1');
        $routes->get('Advisor/Media', 'AlertsAdminController::advisorMedia');
        $routes->post('Generate-Advisor-Package', 'AlertsAdminController::generateAdvisorPackage', ['filter' => 'auth']);
        $routes->get('Crypto/(:segment)/(:segment)', '\\App\\Modules\\Management\\Controllers\\AlertsAdminController::stockOverview/$1/$2');
        $routes->match(['GET', 'POST'], 'Audit/Emails', 'AlertsAdminController::auditEmailScraper');
        $routes->get('fetchData', 'AlertsAdminController::fetchData');
        $routes->get('Fetch/Ticker/(:segment)', 'AlertsAdminController::fetchTickerDetails/$1');
        $routes->get('Import/Tickers', 'AlertsAdminController::importTickers');
        $routes->get('Stock/(:segment)/(:segment)', '\\App\\Modules\\Management\\Controllers\\AlertsAdminController::stockOverview/$1/$2');
        $routes->get('Tasks/fetchAlerts', '\\App\\Modules\\Management\\Controllers\\AlertsAdminController::fetchData');
        $routes->get('Submit/TradingView', 'AlertsAdminController::submitTradingView');
        $routes->post('Submit/TradingView', 'AlertsAdminController::submitTradingView');
        $routes->post('submitTradingView', 'AlertsAdminController::submitTradingView');
        $routes->get('Test', 'AlertsAdminController::test');
        $routes->get('Test-Alert-Email', 'AlertsAdminController::testEmail');
        $routes->get('Test-Email', 'AlertsAdminController::sendTestEmail');
        $routes->get('Trades', 'AlertsAdminController::trades');
        $routes->get('Top-Performance/Weekly', 'AlertsAdminController::weeklyTopPerformance');
        $routes->get('weeklyTopPerformance', 'AlertsAdminController::weeklyTopPerformance');
    });
    // GT-FORM-ROUTES-001: admin pages whose views existed but were never routed.
    $routes->group('AuthHealth', ['filter' => 'permission:admin.access'], function($routes) {
        $routes->get('/', 'AuthHealthAdminController::index');
        $routes->get('details/(:num)', 'AuthHealthAdminController::details/$1');
        $routes->post('runAuthSmoke', '\\App\\Modules\\APIs\\Controllers\\ManagementAPIController::runAuthSmoke');
    });
    $routes->group('EmailOutbox', ['filter' => 'permission:admin.access'], function($routes) {
        $routes->get('/', 'EmailOutboxAdminController::index');
        $routes->post('send-test', 'EmailOutboxAdminController::sendTest');
    });
    $routes->group('Chat', ['filter' => 'permission:admin.access'], function($routes) {
        $routes->get('Usage', 'ChatUsageAdminController::index');
        $routes->post('Settings', 'ChatUsageAdminController::saveSettings');
        $routes->post('ResetUser', 'ChatUsageAdminController::resetUser');
    });
    $routes->group('Assets', function($routes) {
        $routes->get('/', 'AssetsAdminController::index');
    });
    $routes->group('Budgets', function($routes) {
        $routes->get('/', 'BudgetsAdminController::index');
    });
    $routes->group('Budgeting', function($routes) {
        $routes->get('/', 'BudgetingAdminController::index');
    });
    $routes->group('Development', function($routes) {
        $routes->get('/', 'DevelopmentAdminController::index');
    });
    $routes->group('Discord', function($routes) {
        $routes->get('/', 'DiscordAdminController::index');
        $routes->post('Channels/Save', 'DiscordAdminController::saveDiscordChannel');
        $routes->post('Channels/Delete', 'DiscordAdminController::deleteDiscordChannel');
        $routes->post('Templates/Save', 'DiscordAdminController::saveDiscordTemplate');
        $routes->post('Templates/Delete', 'DiscordAdminController::deleteDiscordTemplate');
        $routes->post('Subscriptions/Save', 'DiscordAdminController::saveDiscordSubscription');
        $routes->post('Subscriptions/Delete', 'DiscordAdminController::deleteDiscordSubscription');
        $routes->post('Policies/Save', 'DiscordAdminController::saveDiscordPolicy');
        $routes->post('Policies/Delete', 'DiscordAdminController::deleteDiscordPolicy');
    });
    $routes->group('Drip-Campaigns', function($routes) {
        $routes->get('/', 'DripCampaignAdminController::index');
        $routes->match(['GET', 'POST'], 'Create', 'DripCampaignAdminController::create');
        $routes->get('(:num)/Steps', 'DripCampaignAdminController::viewSteps/$1');
        $routes->match(['GET', 'POST'], '(:num)/Steps/Add', 'DripCampaignAdminController::addStep/$1');
        $routes->post('previewTemplate', 'DripCampaignAdminController::previewTemplate');
    });
    $routes->group('Email', function($routes) {
        $routes->get('/', 'EmailAdminController::index');
        $routes->post('addMember', 'EmailAdminController::addMember');
        $routes->get('autoScheduleDrafts', 'EmailAdminController::autoScheduleDrafts');
        $routes->get('autoScheduleLogs', 'EmailAdminController::autoScheduleLogs');
        $routes->get('campaigns', 'EmailAdminController::campaigns');
        $routes->get('campaignStats/(:num)', 'EmailAdminController::campaignStats/$1');
        $routes->post('createList', 'EmailAdminController::createList');
        $routes->get('editCampaign/(:num)', 'EmailAdminController::editCampaign/$1');
        $routes->get('previewQueuedEmail/(:num)', 'EmailAdminController::previewQueuedEmail/$1');
        $routes->get('queued', 'EmailAdminController::queued');
        $routes->post('sendCampaign', 'EmailAdminController::sendCampaign');
        $routes->post('scheduleCampaign/(:num)', 'EmailAdminController::scheduleCampaign/$1');
        $routes->post('scheduleCampaignSubmit/(:num)', 'EmailAdminController::scheduleCampaignSubmit/$1');
        $routes->post('updateCampaign/(:num)', 'EmailAdminController::updateCampaign/$1');
    });
    $routes->group('ErrorOps', function($routes) {
        $routes->get('/', 'ErrorOpsController::index');
        $routes->get('apiKpis', 'ErrorOpsController::apiKpis');
        $routes->get('apiTopControllers', 'ErrorOpsController::apiTopControllers');
        $routes->get('apiHeatmap', 'ErrorOpsController::apiHeatmap');
        $routes->get('apiPatterns', 'ErrorOpsController::apiPatterns');
    });
    $routes->group('Exchange', function($routes) {
        $routes->get('/', 'ExchangeAdminController::index');
    });
    $routes->group('Finance', function($routes) {
        $routes->get('/', 'FinanceAdminController::index');
    });
    $routes->group('How-Tos', function($routes) {
        $routes->get('/', 'HowTosAdminController::index');
        $routes->get('Employees/Account-Setup', 'HowTosAdminController::employeeAccountSetup');
        $routes->get('Employees/Email-Setup', 'HowTosAdminController::employeeEmailSetup');
    });
    $routes->group('HR', function($routes) {
        $routes->get('/', 'HRAdminController::index');
    });
    $routes->group('Investments', function($routes) {
        $routes->get('/', 'InvestmentsAdminController::index');
        $routes->get('News', 'InvestmentsAdminController::newsIndex');
    });
    $routes->group('Marketing', function($routes) {
        $routes->get('/', 'MarketingAdminController::index');
        $routes->get('Distro', '\\App\\Modules\\Management\\Controllers\\Marketing\\DistroDashboardController::index');
        $routes->get('DistroDashboard', '\\App\\Modules\\Management\\Controllers\\Marketing\\DistroDashboardController::index');
        $routes->get('Distribution', '\\App\\Modules\\Management\\Controllers\\Marketing\\DistroDashboardController::index');
        $routes->match(['GET', 'POST'], 'Add/(:segment)', 'MarketingAdminController::add/$1');
        // $routes->get('Add/(:segment)', 'MarketingAdminController::addSchedule');
        $routes->match(['POST'], 'Add-Subscriber', 'MarketingAdminController::addSubscriber');
        $routes->get('Approve-Content/(:num)', 'MarketingAdminController::approveContent/$1');
        $routes->get('Blog-Creator', 'MarketingAdminController::blogCreator');
        $routes->get('Blogs', 'MarketingAdminController::blogs');
        $routes->get('Campaigns', 'MarketingAdminController::campaigns');
        $routes->get('Content-Review', 'MarketingAdminController::contentReview');
        $routes->get('Content/Generator', 'MarketingAdminController::contentGenerator');
        $routes->get('Content-Studio', 'MarketingAdminController::contentStudio');
        $routes->get('Content/Listing', 'MarketingAdminController::contentListing');
        $routes->get('Daily-Log', 'MarketingAdminController::viewDailyLogs');
        $routes->get('Edit-Content/(:num)', 'MarketingAdminController::editContent/$1');
        $routes->get('Email/(:any)/(:any)', 'MarketingAdminController::viewEmail/$1/$2');
        $routes->get('fetchEmails', 'MarketingAdminController::fetchEmails');
        $routes->post('fetchMissingLogos', 'MarketingAdminController::fetchMissingLogos');
        $routes->get('Financial-News', 'MarketingAdminController::financialNews');
        $routes->post('generateAutomatedContent', 'MarketingAdminController::generateAutomatedContent');
        $routes->get('generateContent', 'MarketingAdminController::generateContent');
        $routes->get('generateDailyContentDigest', 'MarketingAdminController::generateDailyContentDigest');
        $routes->get('generateNewsletter', 'MarketingAdminController::generateNewsletterContent');
        $routes->get('getRecentScrapes', 'MarketingAdminController::getRecentScrapes');
        $routes->get('Grouped-Content-Drafts', 'MarketingAdminController::generateGroupedContentDrafts');
        $routes->get('Ideas', 'MarketingAdminController::ideas');
        $routes->get('Post-Creator', 'MarketingAdminController::postCreator');
        $routes->get('previewGeneratedPost/(:num)', 'MarketingAdminController::previewGeneratedPost/$1');
        $routes->get('Promote', 'MarketingAdminController::promote');
        $routes->get('Promote/(:segment)', 'MarketingAdminController::promote');
        $routes->post('PublishBlog/(:num)', '\\App\\Modules\\Management\\Controllers\\MarketingAdminController::publishBlog/$1');
        $routes->get('Research', '\\App\\Modules\\Management\\Controllers\\AlertsAdminController::research');
        $routes->get('RunContentGeneration', '\\App\\Modules\\Management\\Controllers\\MarketingAdminController::runContentGeneration');
        $routes->get('Quick-Scraper', 'MarketingAdminController::standaloneScrape');
        $routes->get('Reject-Content/(:num)', 'MarketingAdminController::rejectContent/$1');
        $routes->post('Save-Content-Edit/(:num)', 'MarketingAdminController::saveContentEdit/$1');
        $routes->get('Schedule', 'MarketingAdminController::schedule');
        $routes->get('Schedule/(:segment)', 'MarketingAdminController::schedule/$1');
        $routes->get('scheduleNewsletters', 'MarketingAdminController::scheduleNewsletterCampaign');
        $routes->match(['GET', 'POST'], 'submitDailyLog', 'MarketingAdminController::submitDailyLog');
        $routes->post('Scrape-Link', 'MarketingAdminController::scrapeLink'); // Ensure this is a POST route
        $routes->match(['GET', 'POST'], 'sendNotification', 'MarketingAdminController::sendNotification');
        $routes->get('sendNewsletter', '\\App\\Modules\\Management\\Controllers\\MarketingAdminController::sendScheduledNewsletter');
        $routes->get('Test', 'MarketingAdminController::test');
        $routes->match(['GET', 'POST'], 'Twitter', 'MarketingAdminController::twitterDashboard');
        $routes->post('GenerateContentFromTweet', 'MarketingAdminController::generateContentFromTweet');
        $routes->post('submitLargeContent', 'MarketingAdminController::submitLargeContent');
        $routes->post('submitManualContent', 'MarketingAdminController::submitManualContent');
        $routes->post('addContent', 'MarketingAdminController::addContent');
        // GT-FORM-ROUTES-001: admin pages call these API methods from the browser. The API/*
        // routes need a service token, so give the session (role:admin,team + CSRF) its own path.
        $routes->get('generateKimiSummaries', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::generateKimiSummaries');
        $routes->get('generateKimiPosts', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::generateKimiPosts');
        $routes->post('generatePostMediaContent', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::generatePostMediaContent');
        $routes->post('savePostMedia', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::savePostMedia');
        $routes->post('updateInsight', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::updateInsight');
        $routes->post('generateLivePreview', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::generateLivePreview');
        $routes->get('runKeywordBackfillBatch', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::runKeywordBackfillBatch');
        $routes->post('getPostingPlan', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::getPostingPlan');
        $routes->post('composePost', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::composePost');
        $routes->post('updateCampaignLinks', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::updateCampaignLinks');
        $routes->post('updateCampaignMessageField', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::updateCampaignMessageField');
        $routes->get('fetchGeneratedSummariesBlock', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::fetchGeneratedSummariesBlock');
        $routes->get('fetchGeneratedSummariesJson', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::fetchGeneratedSummariesJson');
        $routes->get('generatePostsFromSummary/(:num)', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::generatePostsFromSummary/$1');
        $routes->get('generateThreadFromSummary/(:num)', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::generateThreadFromSummary/$1');
        $routes->get('generateContentFromScraper', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::generateContentFromScraper');
        $routes->get('reprocessIncompleteEmails', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::reprocessIncompleteEmails');
        // generateDailyContentDigest (above) is the admin HTML/JSON variant; the control panel wants the API's status JSON.
        $routes->get('runDailyContentDigest', '\\App\\Modules\\APIs\\Controllers\\MarketingAPIController::generateDailyContentDigest');
        $routes->get('Video-Creator', 'MarketingAdminController::videoCreator');
        $routes->get('View-Email/(:segment)/(:segment)', 'MarketingAdminController::viewEmail/$1/$2');
        $routes->get('View-Grouped-Summaries', '\\App\\Modules\\Management\\Controllers\\MarketingAdminController::viewGroupedSummaries');
        $routes->match(['GET', 'POST'], 'MyMI-Gold/Tasks/Add', 'WalletsAdminController::addUserGoldTasks');
        // Define other routes for 'blog' module
        // $routes->get('Management/Marketing/Email-Templates', 'EmailTemplateController::index');
        $routes->get('Email-Templates/create', 'EmailTemplateController::create');
        $routes->post('/Email-Templates/store', 'EmailTemplateController::store');

        $routes->get('Email-Queue', 'EmailQueueController::index');
        $routes->get('Email-Queue/create', 'EmailQueueController::create');
        $routes->post('Email-Queue/store', 'EmailQueueController::store');
        $routes->post('Email-Queue/processQueue', 'EmailQueueController::processQueue');
    });
    $routes->group('Marketing/Email', function($routes) {
        $routes->get('/', '\\App\\Modules\\Management\\Controllers\\EmailAdminController::index');
    });
    $routes->group('Marketing/Exchange', function($routes) {
        $routes->get('/', '\\App\\Modules\\Management\\Controllers\\MarketingAdminController::index');
        $routes->match(['GET', 'POST'], 'Edit/(:segment)', '\\App\\Modules\\Management\\Controllers\\MarketingAdminController::edit/$1');
        $routes->get('Top-Communities', '\\App\\Modules\\Management\\Controllers\\MarketingAdminController::topCommunities');
        $routes->get('Top-Communities/(:segment)', '\\App\\Modules\\Management\\Controllers\\MarketingAdminController::topCommunities/$1');
        $routes->get('Top-Communities-Refresh/(:segment)', '\\App\\Modules\\Management\\Controllers\\MarketingAdminController::topCommunitiesRefresh/$1');
    });
    $routes->group('Operations', function($routes) {
        $routes->get('/', '\\App\\Modules\\Management\\Controllers\\OperationsAdminController::index');
    });
    // $routes->group('Support', function($routes) {
    //     $routes->get('/', 'SupportController::index');
    // });
    $routes->group('Partners', function($routes) {
        $routes->get('/', '\\App\\Modules\\Management\\Controllers\\PartnersAdminController::index');
    });
    $routes->group('Projects', function($routes) {
        $routes->get('/', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::index');
        $routes->match(['GET', 'POST'], 'Add', 'ProjectsAdminController::add');
        $routes->post('Approve/(:segment)', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::approveProject/$1');
        $routes->post('Edit/(:segment)', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::approveProject/$1');
        $routes->post('Reject/(:segment)', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::rejectProject/$1');
        $routes->get('Quick-Analysis', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::realEstateQuickAnalysis');
        $routes->get('quick-analysis', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::realEstateQuickAnalysis');
        $routes->match(['GET', 'POST'], 'Quick-Analysis/Analyze', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::runQuickAnalysis');
        $routes->match(['GET', 'POST'], 'quick-analysis/analyze', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::runQuickAnalysis');
        $routes->match(['GET', 'POST'], 'Quick-Analysis/Parse-Listing', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::parseListingUrl');
        $routes->match(['GET', 'POST'], 'quick-analysis/parse-listing', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::parseListingUrl');
        $routes->post('Quick-Analysis/Publish', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::publishQuickAnalysis');
        $routes->post('quick-analysis/publish', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::publishQuickAnalysis');
        $routes->get('Quick-Intake', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::realEstateQuickIntake');
        $routes->post('Quick-Intake', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::realEstateQuickSubmit');
        $routes->get('quick-intake', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::realEstateQuickIntake');
        $routes->post('quick-intake', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::realEstateQuickSubmit');
        $routes->match(['GET', 'POST'], 'Quick-Analysis/Generate-Contract', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::downloadAssignmentContract');
        $routes->match(['GET', 'POST'], 'quick-analysis/generate-contract', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::downloadAssignmentContract');
        $routes->match(['GET', 'POST'], 'Quick-Analysis/Export-Dscr-Package', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::downloadDscrLenderPackage');
        $routes->match(['GET', 'POST'], 'quick-analysis/export-dscr-package', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::downloadDscrLenderPackage');
        $routes->get('Buyers', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::cashBuyersIndex');
        $routes->get('buyers', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::cashBuyersIndex');
        $routes->match(['GET', 'POST'], 'Buyers/List', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::cashBuyersList');
        $routes->match(['GET', 'POST'], 'buyers/list', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::cashBuyersList');
        $routes->post('Buyers/Add', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::addCashBuyer');
        $routes->post('buyers/add', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::addCashBuyer');
        $routes->match(['GET', 'POST'], 'Buyers/Match', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::matchBuyersForDeal');
        $routes->match(['GET', 'POST'], 'buyers/match', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::matchBuyersForDeal');
        $routes->post('Buyers/Broadcast', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::broadcastDealToBuyers');
        $routes->post('buyers/broadcast', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::broadcastDealToBuyers');
        $routes->get('Deal-Finder', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::dealFinder');
        $routes->get('deal-finder', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::dealFinder');
        $routes->match(['GET', 'POST'], 'Deal-Finder/Search', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::searchDistressedDeals');
        $routes->match(['GET', 'POST'], 'deal-finder/search', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::searchDistressedDeals');
        $routes->match(['GET', 'POST'], 'Deal-Finder/Hud-Fmr', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::hudFairMarketRent');
        $routes->match(['GET', 'POST'], 'deal-finder/hud-fmr', '\\App\\Modules\\Management\\Controllers\\ProjectsAdminController::hudFairMarketRent');
        $routes->get('Distribution-Console/(:num)', 'ProjectsAdminController::distributionConsole/$1');
        $routes->get('distribution-console/(:num)', 'ProjectsAdminController::distributionConsole/$1');
        $routes->post('Execute-Distribution/(:num)', 'ProjectsAdminController::executeDistribution/$1');
        $routes->post('execute-distribution/(:num)', 'ProjectsAdminController::executeDistribution/$1');
        $routes->get('Fund', 'ProjectsAdminController::fundOverview');
        $routes->get('Fund/(:num)', 'ProjectsAdminController::fundOverview/$1');
        $routes->post('UpdateFundNAV', 'ProjectsAdminController::updateFundNAV');
        $routes->post('RecordFundDistribution', 'ProjectsAdminController::recordFundDistribution');
        $routes->post('SeedPrimaryFundProject', 'ProjectsAdminController::seedPrimaryFundProject');
        $routes->post('HideTestProjects', 'ProjectsAdminController::hideTestProjects');
        $routes->post('UpdateInvestorCompliance', 'ProjectsAdminController::updateInvestorCompliance');
        $routes->post('RecordFundCapitalFlow', 'ProjectsAdminController::recordFundCapitalFlow');
        $routes->get('ValidateFundIntegrity', 'ProjectsAdminController::validateFundIntegrity');
        $routes->get('ValidateFundIntegrity/(:num)', 'ProjectsAdminController::validateFundIntegrity/$1');
        $routes->get('ReconcileFundExchange/(:num)', 'ProjectsAdminController::reconcileFundExchange/$1');
        $routes->post('RegisterFundExchangeAsset/(:num)', 'ProjectsAdminController::registerFundExchangeAsset/$1');
    });
    $routes->group('Referrals', function($routes) {
        $routes->get('/', 'ReferralsController::index');
    });
    $routes->group('Security', function($routes) {
        $routes->get('/', '\\App\\Modules\\Management\\Controllers\\SecurityAdminController::index');
    });
    $routes->group('Services', function($routes) {
        $routes->get('/', '\\App\\Modules\\Management\\Controllers\\ServicesAdminController::index');
    });
    $routes->group('Users', function($routes) {
        $routes->get('/', '\\App\\Modules\\Management\\Controllers\\UsersAdminController::index');
        $routes->get('Profile/(:segment)', '\\App\\Modules\\Management\\Controllers\\UsersAdminController::profile');
        $routes->match(['GET', 'POST'], 'ajaxBlockUser/(:segment)', '\\App\\Modules\\Management\\Controllers\\UsersAdminController::ajaxBlockUser');
        $routes->post('ajaxBlockUser', '\\App\\Modules\\Management\\Controllers\\UsersAdminController::ajaxBlockUser');
        $routes->get('checkForSpamUsers', '\\App\\Modules\\APIs\\Controllers\\ManagementAPIController::checkForSpamUsers');
        $routes->match(['GET', 'POST'], 'ajaxBulkBanUsers', '\\App\\Modules\\Management\\Controllers\\UsersAdminController::ajaxBulkBanUsers');
    });
    $routes->group('Wallets', function($routes) {
        $routes->get('/', '\\App\\Modules\\Management\\Controllers\\WalletsAdminController::index');
        $routes->get('Reconcile', '\\App\\Modules\\Management\\Controllers\\WalletsAdminController::reconcile');
        $routes->post('EmailUserAboutIssue/(:num)/(:num)', '\\App\\Modules\\Management\\Controllers\\WalletsAdminController::emailUserAboutIssue/$1/$2');
        $routes->post('NotifyUser', '\\App\\Modules\\Management\\Controllers\\WalletsAdminController::notifyUser');
    });
    $routes->group('Web-Design', function($routes) {
        $routes->get('/', '\\App\\Modules\\Management\\Controllers\\WebDesignAdminController::index');
    });
});

$routes->group('Ops', ['namespace' => '\App\Modules\Ops\Controllers'], function($routes) {
    $routes->get('', 'OpsDashboardController::index');
    $routes->get('projects', 'OpsDashboardController::projects');
    $routes->post('projects/save', 'OpsDashboardController::saveProject');
    $routes->get('subprojects', 'OpsDashboardController::subprojects');
    $routes->post('subprojects/save', 'OpsDashboardController::saveSubproject');
    $routes->get('tasks', 'OpsDashboardController::tasks');
    $routes->post('tasks/save', 'OpsDashboardController::saveTask');
    $routes->post('import/xlsx', 'OpsDashboardController::importXlsx');
    $routes->get('export/tasks.csv', 'OpsDashboardController::exportTasksCsv');
    $routes->get('export/workbook.xlsx', 'OpsDashboardController::exportWorkbookXlsx');

});
// GT-FORM-ROUTES-001: the old "Search" group pointed at a class that does not exist
// (/Search is served by the User SearchController above). Site-wide search page + JSON API:
$routes->get('Search/All', '\\App\\Modules\\Search\\Controllers\\SearchController::view', ['filter' => 'login']);
$routes->get('API/Search', '\\App\\Modules\\Search\\Controllers\\SearchController::api', ['filter' => 'login']);
// Internal markdown docs (ROOTPATH/docs): admins only.
$routes->group('Docs', ['namespace' => '\App\Modules\Docs\Controllers', 'filter' => 'permission:admin.access'], static function ($routes) {
    $routes->get('/', 'DocsController::index');
    $routes->get('Search', 'DocsController::search');
    $routes->get('View/(:any)', 'DocsController::view/$1');
});

// Advisor
$routes->group('Advisor', ['filter' => 'login'], function($routes) {
    $routes->match(['GET', 'POST'], '/', [AdvisorController::class, 'index']);
});

// Advisors
$routes->group('Advisors', ['filter' => 'login'], function($routes) {
    $routes->match(['GET', 'POST'], '/', [AdvisorController::class, 'index']);
});

// Alerts:
$routes->group('Alerts', ['namespace' => '\App\Modules\User\Controllers', 'filter' => 'login'], function($routes) {
    $routes->match(['GET', 'POST'], '/', 'AlertsController::index');
    $routes->match(['GET', 'POST'], 'Trades', 'AlertsController::trades');
    $routes->match(['GET', 'POST'], 'filterAlerts', 'AlertsController::filterAlerts');
    $routes->get('View/(:num)', 'AlertsController::viewAlert/$1');
    $routes->get('viewAlert/(:num)', 'AlertsController::viewAlert/$1');
    $routes->get('getUserAlerts', 'AlertsController::getUserAlerts');
    $routes->get('userAlerts', 'AlertsController::getUserAlerts');
});

// Auctions:
// GT-FORM-ROUTES-001: the group had no namespace, so every route pointed at a
// controller that does not exist (App\Controllers\AuctionsController). Bids and
// new lots move MyMI Gold, so they sit behind the auctions switch (off by default).
$routes->group('Auctions', ['namespace' => '\App\Modules\User\Controllers', 'filter' => 'login'], static function($routes) {
    $routes->get('/', 'AuctionsController::index');
    $routes->get('Item/(:num)', 'AuctionsController::item/$1');
    $routes->post('Create', 'AuctionsController::create', ['filter' => ['login', 'feature:auctions']]);
    $routes->post('Bid/(:num)', 'AuctionsController::bid/$1', ['filter' => ['login', 'feature:auctions']]);
    $routes->get('Poll/(:num)', 'AuctionsController::poll/$1');
});

// Budget:
// $routes->get('Budget', 'BudgetController::index', ['namespace' => '\App\Modules\User\Controllers', 'filter' => 'login']);
$routes->group('Budget', ['namespace' => '\App\Modules\User\Controllers', 'filter' => ['login', 'noStore']], function($routes) {
    $routes->get('/', 'BudgetController::index');
    $routes->get('Search/(:any)', 'BudgetController::index');
    // --- Budget: "This Month" views ---
    // --- Budget: "This Month" views ---
    $routes->get('This-Month', 'BudgetController::thisMonth');
    $routes->get('This-Month/(:segment)', 'BudgetController::thisMonth/$1');
    $routes->get('Last-Month', 'BudgetController::lastMonth');
    $routes->get('Last-Month/(:segment)', 'BudgetController::lastMonth/$1');
    $routes->get('Next-Month', 'BudgetController::nextMonth');
    $routes->get('Next-Month/(:segment)', 'BudgetController::nextMonth/$1');
    $routes->match(['GET', 'POST'], 'Account-Manager', 'BudgetController::accountManager');
    $routes->match(['GET', 'POST'], 'Add', 'BudgetController::add');
    $routes->match(['GET', 'POST'], 'Add/(:segment)', 'BudgetController::add/$1');
    $routes->match(['GET', 'POST'], 'Approve-Recurring-Schedule/(:num)', 'BudgetController::approveRecurringSchedule/$1');

    // $routes->post('Approve-Recurring-Schedule/(:num)', 'BudgetController::approveRecurringSchedule/$1');
    $routes->match(['GET', 'POST'], 'Cancel-Account/(:segment)', 'BudgetController::cancelAccount/$1');
    $routes->match(['GET', 'POST'], 'Copy', 'BudgetController::edit');
    $routes->match(['GET', 'POST'], 'Copy/(:segment)', 'BudgetController::edit/$1');
    $routes->match(['GET', 'POST'], 'Delete-Account', 'BudgetController::deleteAccount');
    $routes->match(['GET', 'POST'], 'Delete-Account/(:segment)', 'BudgetController::deleteAccount/$1');
    $routes->match(['GET', 'POST'], 'Details', 'BudgetController::details');
    $routes->match(['GET', 'POST'], 'Details/(:segment)', 'BudgetController::details/$1');
    $routes->match(['GET', 'POST'], 'Edit', 'BudgetController::edit');
    $routes->match(['GET', 'POST'], 'Edit/(:segment)', 'BudgetController::edit/$1');
    $routes->match(['GET', 'POST'], 'Edit/(:segment)/(:segment)', 'BudgetController::edit/$1/$2');
    $routes->match(['GET', 'POST'], 'Expenses', 'BudgetController::accountOverview');
    $routes->match(['GET', 'POST'], 'Financial-Analysis', 'BudgetController::financialAnalysis');
    $routes->match(['GET', 'POST'], 'Financial-Forecaster', 'BudgetController::financialForecaster');
    // --- Budget: Forecast views ---
    $routes->get('Forecast', 'BudgetController::forecast');                   // /Budget/Forecast  (defaults to 1y)
    $routes->get('Forecast/(:segment)', 'BudgetController::forecast/$1');     // /Budget/Forecast/{1y|5y|10y|15y|30y|<months>}
    $routes->match(['GET', 'POST'], 'History', 'BudgetController::history');
    $routes->match(['GET', 'POST'], 'History/(:segment)', 'BudgetController::history');
    $routes->match(['GET', 'POST'], 'Income', 'BudgetController::accountOverview');
    $routes->match(['GET', 'POST'], 'Recurring-Account/Schedule', 'BudgetController::recurringSchedule/$1');
    $routes->match(['GET', 'POST'], 'Recurring-Account/Schedule/(:segment)', 'BudgetController::recurringSchedule/$1');
    $routes->match(['GET', 'POST'], 'Recurring-Account/Edit/(:segment)', 'BudgetController::edit/$1');
    $routes->match(['GET', 'POST'], 'Settings/(:segment)', 'BudgetController::settings/$1');
    $routes->post('Settings/Save/(:segment)', 'BudgetController::saveSettings/$1');
    $routes->match(['GET', 'POST'], 'Status/Paid/(:segment)', 'BudgetController::paid/$1');
    $routes->match(['GET', 'POST'], 'Status/Unpaid/(:segment)', 'BudgetController::unpaid/$1');
    // Add other necessary route definitions here
});

// Explicit Solana Exchange smoke-test routes for production case-sensitive URLs.
$routes->get('Exchange/Solana', '\App\Modules\Exchange\Controllers\SolanaController::index', ['filter' => 'login']);
$routes->get('Exchange/Solana/Swap', '\App\Modules\Exchange\Controllers\SolanaController::coinSwap', ['filter' => 'login']);
$routes->get('Exchange/Solana/Assets', '\App\Modules\Exchange\Controllers\SolanaController::assets', ['filter' => 'login']);
$routes->get('Exchange/Solana/Create', '\App\Modules\Exchange\Controllers\SolanaController::create', ['filter' => 'login']);

// MyMI Exchanges
$routes->group('Exchange', ['namespace' => '\App\Modules\Exchange\Controllers', 'filter' => 'login'], function($routes) {
    $routes->get('', 'ExchangeController::index', ['as' => 'mymi-exchange']);
    $routes->get('Projects/(:any)', 'ExchangeController::project/$1');
    // Trading and order management routes (money switch: feature:exchange_trading, off by default)
    $routes->post('CreateOrder', 'ExchangeController::createOrder', ['filter' => ['login', 'feature:exchange_trading']]);
    $routes->post('CancelOrder', 'ExchangeController::cancelOrder', ['filter' => ['login', 'feature:exchange_trading']]);
    $routes->post('Buy', 'ExchangeController::buy', ['filter' => ['login', 'feature:exchange_trading']]);
    $routes->post('Sell', 'ExchangeController::sell', ['filter' => ['login', 'feature:exchange_trading']]);
    $routes->post('OrderFetch', 'ExchangeController::orderFetch', ['filter' => ['login', 'feature:exchange_trading']]);
    $routes->post('UpdateOrder', 'ExchangeController::updateOrder', ['filter' => ['login', 'feature:exchange_trading']]);
    // DigiByte stays off (404) until FEATURE_DIGIBYTE=true: its library does not load yet.
    $routes->group('DigiByte', ['filter' => 'feature:digibyte'], function($routes) {
        $routes->post('fetchFrontendData', 'DigiByteController::fetchFrontendData', ['filter' => 'csrf']);
        $routes->post('provisionDefaultWallet', 'DigiByteController::provisionDefaultWallet', ['filter' => 'csrf']);
        $routes->post('disconnectWallet', 'DigiByteController::disconnectWallet', ['filter' => 'csrf']);
        $routes->post('refreshWallet', 'DigiByteController::refreshWallet', ['filter' => 'csrf']);
        $routes->post('getAssets', 'DigiByteController::getAssets', ['filter' => 'csrf']);
        $routes->post('createWallet', 'DigiByteController::createWallet', ['filter' => 'csrf']);
        $routes->post('connectWallet', 'DigiByteController::connectWallet', ['filter' => 'csrf']);
    });
    $routes->group('MetaMask', function($routes) {
        $routes->get('', 'MetaMaskController::index', ['as' => 'mymi-metamask']);
        $routes->post('connectWallet', 'MetaMaskController::connectWallet');
        $routes->post('disconnectWallet', 'MetaMaskController::disconnectWallet');
        $routes->post('refreshWallet', 'MetaMaskController::refreshWallet');
        $routes->post('getAssets', 'MetaMaskController::getAssets');
        $routes->post('generateWallet', 'MetaMaskController::generateWallet');
        $routes->post('signTransaction', 'MetaMaskController::signTransaction');
        $routes->post('verifySignature', 'MetaMaskController::verifySignature');
        $routes->post('sendAsset', 'MetaMaskController::sendAsset');
        $routes->post('getTransactionStatus', 'MetaMaskController::getTransactionStatus');
        $routes->post('getBalance', 'MetaMaskController::getBalance');
        $routes->post('validateAddress', 'MetaMaskController::validateAddress');
        $routes->post('getCurrentBlock', 'MetaMaskController::getCurrentBlock');
        $routes->post('estimateTransactionFee', 'MetaMaskController::estimateTransactionFee');
        $routes->post('getNetworkStatus', 'MetaMaskController::getNetworkStatus');
        $routes->post('deployContract', 'MetaMaskController::deployContract');
        $routes->post('callContractFunction', 'MetaMaskController::callContractFunction');
    });
    $routes->group('Solana', function($routes) {
        $routes->get('', 'SolanaController::index', ['as' => 'mymi-solana']);
        $routes->get('Test-Page', 'SolanaController::testPage', ['as' => 'mymi-solana-test-page']);
        $routes->get('Assets', 'SolanaController::assets', ['as' => 'mymi-solana-assets']);
        $routes->get('Create', 'SolanaController::create', ['as' => 'mymi-solana-create']);
        $routes->get('Wallet/Disconnect/(:segment)', 'SolanaController::disconnectWallet/$1', ['as' => 'mymi-solana-create']);
        $routes->get('Import', 'SolanaController::import', ['as' => 'mymi-solana-import']);
        $routes->get('Swap', 'SolanaController::coinSwap', ['as' => 'mymi-solana-coin-swap']);
        $routes->get('Create/Wallet', 'SolanaController::create', ['as' => 'mymi-solana-create-wallet']);
        $routes->post('Create/Wallet', 'SolanaController::create', ['filter' => 'csrf']);
        $routes->post('createSolanaWallet', 'SolanaController::createSolanaWallet', ['filter' => 'csrf']);
        $routes->post('fetchFrontendData', 'SolanaController::fetchFrontendData', ['filter' => 'csrf']);
        $routes->post('provisionDefaultWallet', 'SolanaController::provisionDefaultWallet', ['filter' => 'csrf']);
        $routes->get('Import/Wallet', 'SolanaController::importWallet', ['as' => 'mymi-solana-import-wallet']);
        $routes->post('Import/Wallet', 'SolanaController::importWallet', ['filter' => 'csrf']);
        $routes->post('updatePrices', 'SolanaController::updateSolanaPrices', ['filter' => 'csrf']);
        $routes->post('updateTokens', 'SolanaController::updateSolanaTokens', ['filter' => 'csrf']);
        $routes->get('Wallet/Verify-Ownership', 'SolanaController::verifyWalletOwnership', ['as' => 'mymi-solana-verify-wallet']);
        $routes->post('Wallet/Verify-Ownership', 'SolanaController::verifyWalletOwnership', ['filter' => 'csrf']);
        $routes->get('Wallet/Execute-Swap', 'SolanaController::executeSwap', ['as' => 'mymi-solana-execute-swap']);
        $routes->post('Wallet/Execute-Swap', 'SolanaController::executeSwap', ['filter' => 'csrf']);
        $routes->get('Wallet/ViewAssets', 'SolanaController::viewAssets', ['as' => 'mymi-solana-view-assets']);
        $routes->post('Wallet/ViewAssets', 'SolanaController::viewAssets', ['filter' => 'csrf']);
        $routes->post('Wallet/Connect', 'SolanaController::connectWallet', ['as' => 'mymi-solana-connect-wallet', 'filter' => 'csrf']);
        $routes->post('Wallet/Disconnect', 'SolanaController::disconnectWallet', ['as' => 'mymi-solana-disconnect-wallet', 'filter' => 'csrf']);
        $routes->post('Wallet/Refresh', 'SolanaController::refreshWallet', ['as' => 'mymi-solana-refresh-wallet', 'filter' => 'csrf']);
        // GT-FORM-ROUTES-001: Solana screens. Trading actions sit behind the solana_trading switch (off by default)
        // on top of the controller's own network/transaction guard.
        $routes->post('Edit-Wallet', 'SolanaController::editWallet');
        $routes->post('Swap', 'SolanaController::executeSwap', ['filter' => ['login', 'feature:solana_trading']]);
        $routes->post('Create-Token', 'SolanaController::createToken', ['filter' => ['login', 'feature:solana_trading']]);
        $routes->post('Purchase', 'SolanaController::purchaseSolana', ['filter' => ['login', 'feature:solana_trading']]);
        $routes->post('Sell', 'SolanaController::sellSolana', ['filter' => ['login', 'feature:solana_trading']]);
    });
    $routes->group('Wallet', function($routes) {
        // Wallet Integration Links Here:
        $routes->post('Connect/MetaMask', 'SolanaController::connectWallet', ['as' => 'connect-wallet-metamask', 'filter' => 'csrf']);
        $routes->post('Disconnect/MetaMask', 'SolanaController::disconnectWallet', ['as' => 'disconnect-wallet-metamask', 'filter' => 'csrf']);
        $routes->post('Refresh/MetaMask', 'SolanaController::refreshWallet', ['as' => 'refresh-wallet-metamask', 'filter' => 'csrf']);

        $routes->post('Connect/Solflare', 'SolanaController::connectWallet', ['as' => 'connect-wallet-solflare', 'filter' => 'csrf']);
        $routes->post('Disconnect/Solflare', 'SolanaController::disconnectWallet', ['as' => 'disconnect-wallet-solflare', 'filter' => 'csrf']);
        $routes->post('Refresh/Solflare', 'SolanaController::refreshWallet', ['as' => 'refresh-wallet-solflare', 'filter' => 'csrf']);

        $routes->post('Connect/Phantom', 'SolanaController::connectWallet', ['as' => 'connect-wallet-phantom', 'filter' => 'csrf']);
        $routes->post('Disconnect/Phantom', 'SolanaController::disconnectWallet', ['as' => 'disconnect-wallet-phantom', 'filter' => 'csrf']);
        $routes->post('Refresh/Phantom', 'SolanaController::refreshWallet', ['as' => 'refresh-wallet-phantom', 'filter' => 'csrf']);

        $routes->post('Connect/TrustWallet', 'SolanaController::connectWallet', ['as' => 'connect-wallet-trustwallet', 'filter' => 'csrf']);
        $routes->post('Disconnect/TrustWallet', 'SolanaController::disconnectWallet', ['as' => 'disconnect-wallet-trustwallet', 'filter' => 'csrf']);
        $routes->post('Refresh/TrustWallet', 'SolanaController::refreshWallet', ['as' => 'refresh-wallet-trustwallet', 'filter' => 'csrf']);
    });

});

// Institutes
$routes->group('Institutes', ['namespace' => '\App\Modules\User\Controllers', 'filter' => 'login'], function($routes) {
    $routes->match(['GET', 'POST'], '/', 'InstitutesController::index');
});

// Alternative links to Investment Dashboard
$routes->group('', ['namespace' => '\App\Modules\User\Controllers', 'filter' => 'login'], static function($routes) {
    $routes->match(['GET', 'POST'], 'My-Investments', 'InvestmentsController::index');
    $routes->match(['GET', 'POST'], 'My-Trades', 'InvestmentsController::index');
});

// Investments:
$routes->group('Investments', ['namespace' => '\App\Modules\User\Controllers', 'filter' => 'login'], function($routes) {
    $routes->match(['GET', 'POST'], '/', 'InvestmentsController::index');
    $routes->get('forecastModal/(:segment)', 'InvestmentsController::forecastModal/$1');
    $routes->get('API/getSymbolsByTradeType/(:segment)', 'InvestmentsController::getSymbolsByTradeType/$1');
    $routes->post('saveRetirementPlan', 'InvestmentsController::saveRetirementPlan');
    $routes->get('fetchEconomicData', 'InvestmentsController::fetchEconomicData');
    $routes->get('searchEconomicData', 'InvestmentsController::searchEconomicData');
    $routes->post('likeEconomicData', 'InvestmentsController::likeEconomicData');
    $routes->post('Account-Manager', 'InvestmentsController::accountManager'); // Account Manager to handle adding, editing, deleting Investments Records to/from Database
    $routes->match(['GET', 'POST'], 'Add', 'InvestmentsController::add'); // Add New Investment Records to Database
    $routes->match(['GET', 'POST'], 'Add/(:segment)', 'InvestmentsController::add'); // Add New Investment Records to Database
    $routes->match(['GET', 'POST'], 'Autosave', 'InvestmentsController::autoSave');
    $routes->match(['GET', 'POST'], 'Overview', 'InvestmentsController::overview');
    $routes->match(['GET', 'POST'], 'Retirement', 'InvestmentsController::retirement');
    $routes->match(['GET', 'POST'], 'Save', 'InvestmentsController::save'); // Save Investment Record Data to Database
    $routes->match(['GET', 'POST'], 'Services', 'InvestmentsController::services');
    $routes->match(['GET', 'POST'], 'Squeezes', 'InvestmentsController::squeezes');
    $routes->match(['GET', 'POST'], 'Test', 'InvestmentsController::test');
    $routes->match(['GET', 'POST'], 'Watchlist', 'InvestmentsController::watchlist');

    $routes->get('Strategies', 'InvestmentsController::getStrategies');
    $routes->post('Strategies', 'InvestmentsController::createStrategy');
    $routes->get('Strategies/(:num)', 'InvestmentsController::getStrategy/$1');
    $routes->put('Strategies/(:num)', 'InvestmentsController::updateStrategy/$1');
    $routes->delete('Strategies/(:num)', 'InvestmentsController::deleteStrategy/$1');

    $routes->get('Goals', 'InvestmentsController::getGoals');
    $routes->post('Goals', 'InvestmentsController::createGoal');
    $routes->get('Goals/(:num)', 'InvestmentsController::getGoal/$1');
    $routes->put('Goals/(:num)', 'InvestmentsController::updateGoal/$1');
    $routes->delete('Goals/(:num)', 'InvestmentsController::deleteGoal/$1');

    // Routes for the new methods related to various overviews and data
    $routes->get('Crypto-Overview', 'InvestmentsController::cryptoOverview');
    $routes->get('Economic-Data', 'InvestmentsController::economicData');
    $routes->get('Market-News', 'InvestmentsController::marketNews');
    $routes->get('MyMI-News', 'InvestmentsController::MyMINews');
    $routes->get('MyMI-Research', 'InvestmentsController::MyMIResearch');
    $routes->get('Stock-Overview', 'InvestmentsController::stockOverview');
    // Add other necessary route definitions here
});

$routes->group('investments', ['namespace' => '\App\Modules\User\Controllers', 'filter' => 'login'], function($routes) {
    $routes->get('strategies', 'InvestmentsController::getStrategies');
    $routes->post('strategies', 'InvestmentsController::createStrategy');
    $routes->get('strategies/(:num)', 'InvestmentsController::getStrategy/$1');
    $routes->put('strategies/(:num)', 'InvestmentsController::updateStrategy/$1');
    $routes->delete('strategies/(:num)', 'InvestmentsController::deleteStrategy/$1');

    $routes->get('goals', 'InvestmentsController::getGoals');
    $routes->post('goals', 'InvestmentsController::createGoal');
    $routes->get('goals/(:num)', 'InvestmentsController::getGoal/$1');
    $routes->put('goals/(:num)', 'InvestmentsController::updateGoal/$1');
    $routes->delete('goals/(:num)', 'InvestmentsController::deleteGoal/$1');
});

$routes->post('add-to-watchlist', '\App\Modules\User\Controllers\InvestmentsController::addToWatchlist', ['filter' => 'login']);
$routes->post('remove-from-watchlist', '\App\Modules\User\Controllers\InvestmentsController::removeFromWatchlist', ['filter' => 'login']);
$routes->post('add_new_wallet', '\App\Modules\User\Controllers\WalletsController::addNewWallet', ['filter' => 'login']);


// Predictions (User)
$routes->group('Predictions', ['namespace' => '\App\Modules\User\Controllers'], static function($routes) {
    $routes->get('/', 'PredictionsController::index');
    $routes->get('Markets', 'PredictionsController::markets');
    $routes->get('Market/(:num)', 'PredictionsController::view/$1');
    $routes->get('Portfolio', 'PredictionsController::portfolio', ['filter' => 'login']);
    $routes->get('Settlements', 'PredictionsController::settlements', ['filter' => 'login']);
    $routes->post('PlaceOrder', 'PredictionsController::placeOrder', ['filter' => ['login', 'feature:predictions']]);     // POST
    $routes->post('CancelOrder', 'PredictionsController::cancelOrder', ['filter' => ['login', 'feature:predictions']]);   // POST
});

// ===== Projects (User) =====
$routes->group('Projects', ['namespace' => '\App\Modules\User\Controllers'], static function($routes) {
    $routes->get('/', 'ProjectsController::index');
    $routes->get('View/(:num)', 'ProjectsController::view/$1');
    $routes->post('Commit/(:num)', 'ProjectsController::commit/$1', ['filter' => ['login', 'feature:project_investing']]);
    $routes->post('Withdraw-Commit/(:num)', 'ProjectsController::withdrawCommit/$1', ['filter' => ['login', 'feature:project_investing']]);
    $routes->get('My/Commitments', 'ProjectsController::myCommitments', ['filter' => 'login']);
    $routes->post('Request-Monthly-Withdrawal/(:num)', 'ProjectsController::requestMonthlyWithdrawal/$1', ['filter' => ['login', 'feature:project_investing']]);
    $routes->post('Accept-Private-Allocation/(:num)', 'ProjectsController::acceptPrivateAllocation/$1', ['filter' => ['login', 'feature:project_investing']]);
    $routes->get('Fund', 'ProjectsController::fund', ['filter' => 'login']);
    $routes->get('Fund/(:num)', 'ProjectsController::fund/$1', ['filter' => 'login']);
    // Issues units, so it needs a signed-in user and the investing switch (off by default) like Commit/Invest/Sell.
    $routes->post('PurchaseFundUnits', 'ProjectsController::purchaseFundUnits', ['filter' => ['login', 'feature:project_investing']]);
    // GT-FORM-ROUTES-001: dashboard project modals.
    $routes->post('SubmitCommit', 'ProjectsController::submitCommit', ['filter' => ['login', 'feature:project_investing']]);
    $routes->post('SubmitInvest', 'ProjectsController::submitInvest', ['filter' => ['login', 'feature:project_investing']]);
    $routes->post('SubmitSell', 'ProjectsController::submitSell', ['filter' => ['login', 'feature:project_investing']]);
    $routes->post('AddComment', 'ProjectsController::addComment', ['filter' => 'login']);
    $routes->post('Add', 'ProjectsController::submitProposal', ['filter' => 'login']);
    $routes->post('Commit', 'ProjectsController::submitCommit', ['filter' => ['login', 'feature:project_investing']]);
    $routes->post('Create', 'ProjectsController::submitProposal', ['filter' => 'login']);
    $routes->post('reportRevenue', 'ProjectsController::reportRevenue', ['filter' => 'login']);
    // Real Estate Private Equity & Syndication
    $routes->get('Real-Estate', 'ProjectsController::realEstateMarketplace');
    $routes->get('real-estate', 'ProjectsController::realEstateMarketplace');
    $routes->get('Real-Estate/(:num)', 'ProjectsController::realEstateDetail/$1');
    $routes->get('real-estate/(:num)', 'ProjectsController::realEstateDetail/$1');
    $routes->match(['GET', 'POST'], 'ProForma-Calculate', 'ProjectsController::proFormaCalculate');
    $routes->match(['GET', 'POST'], 'proforma-calculate', 'ProjectsController::proFormaCalculate');
    $routes->post('Invest-Crypto/(:num)', 'ProjectsController::investCrypto/$1', ['filter' => ['login', 'feature:project_investing']]);
    $routes->post('invest-crypto/(:num)', 'ProjectsController::investCrypto/$1', ['filter' => ['login', 'feature:project_investing']]);
    $routes->post('Report-RealEstate-Revenue', 'ProjectsController::reportRealEstateRevenue', ['filter' => 'login']);
    $routes->post('report-realestate-revenue', 'ProjectsController::reportRealEstateRevenue', ['filter' => 'login']);
});

// Top-level Real Estate routes for direct navigation
$routes->get('Real-Estate', '\App\Modules\User\Controllers\ProjectsController::realEstateMarketplace');
$routes->get('real-estate', '\App\Modules\User\Controllers\ProjectsController::realEstateMarketplace');
$routes->get('Real-Estate/(:num)', '\App\Modules\User\Controllers\ProjectsController::realEstateDetail/$1');
$routes->get('real-estate/(:num)', '\App\Modules\User\Controllers\ProjectsController::realEstateDetail/$1');

// Blog:
$routes->group('Announcements', ['namespace' => '\App\Modules\Blog\Controllers'], function($routes) {
    $routes->get('/', 'AnnouncementsController::index');
    // Define other routes for 'blog' module
});


// Legacy route compatibility aliases for logged errors
$routes->group('', ['namespace' => '\App\Modules\Management\Controllers'], static function($routes) {
    $routes->get('Assets', '\\App\\Modules\\Management\\Controllers\\AssetsAdminController::index', ['filter' => 'login']);
});
$routes->group('', ['namespace' => '\App\Modules\ScriptStudio\Controllers'], static function($routes) {
    $routes->get('Marketplace', 'ScriptStudioController::marketplace');
});
$routes->group('API/Investments', ['namespace' => '\App\Modules\User\Controllers'], static function($routes) {
    $routes->get('GetUserWatchlist/(:segment)', 'InvestmentsController::getUserWatchlist/$1');
    $routes->get('Economy/latest', 'EconomyController::latest');
});

// Script Studio Module
$routes->group('ScriptStudio', ['namespace' => '\\App\\Modules\\ScriptStudio\\Controllers'], function($routes) {
    $routes->get('/', 'ScriptStudioController::index');
    $routes->get('Marketplace', 'ScriptStudioController::marketplace');
    $routes->get('Create', 'ScriptStudioController::create');
    $routes->post('Store', 'ScriptStudioController::store');
    $routes->get('Edit/(:num)', 'ScriptStudioController::edit/$1');
    $routes->post('Update/(:num)', 'ScriptStudioController::update/$1');
    $routes->get('Preview/(:num)', 'ScriptStudioController::preview/$1');
    $routes->get('Export/(:num)/(:segment)', 'ScriptStudioController::export/$1/$2');
});

// Public: How It Works (new public views)
$routes->group('How-It-Works', ['namespace' => '\\App\\Modules\\Blog\\Controllers'], static function ($routes) {
    $routes->get('', 'HowItWorksController::index');

    $routes->get('Daily-Financial-News', 'HowItWorksController::DailyFinancialNews');
    $routes->get('Investing', 'HowItWorksController::InvestmentPortfolioManagement');
    $routes->get('Investment-Portfolio-Management', 'HowItWorksController::InvestmentPortfolioManagement');
    $routes->get('MyMI-Gold', 'HowItWorksController::MyMIGold');
    $routes->get('What-Is-MyMI-Gold', 'HowItWorksController::MyMIGold');
    $routes->get('Personal-Budgeting', 'HowItWorksController::PersonalBudgeting');
    $routes->get('Purchase-MyMI-Gold', 'HowItWorksController::PurchaseMyMIGold');
    $routes->get('Setting-Financial-Goals', 'HowItWorksController::SettingFinancialGoals');
    $routes->get('crypto', 'HowItWorksController::show/crypto');
    $routes->get('alerts', 'HowItWorksController::show/alerts');
    $routes->get('projects', 'HowItWorksController::show/projects');
    $routes->get('security', 'HowItWorksController::show/security');
    $routes->get('pricing', 'HowItWorksController::show/pricing');

    // Catch-all MUST be last
    $routes->get('(:segment)', 'HowItWorksController::show/$1');
});

// Legacy API aliases for external callers that still hit exact historical paths.
$routes->group('API', ['namespace' => '\\App\\Modules\\APIs\\Controllers'], static function ($routes) {
    $routes->match(['GET', 'POST'], 'Alerts/fetchEmailAlerts', 'AlertsAPIController::fetchEmailAlerts');
    $routes->match(['GET', 'POST'], 'Management/Run-CRON-Tasks', 'ManagementAPIController::Run_CRON_Tasks', ['filter' => 'cronKey']);
    $routes->match(['GET', 'POST'], 'management/run-cron-tasks', 'ManagementAPIController::Run_CRON_Tasks', ['filter' => 'cronKey']);
});

// Customer Support:
$routes->group('Support', ['namespace' => '\App\Modules\Support\Controllers'], function($routes) {
    $routes->get('ticket/(:num)', 'SupportTicketController::show/$1');
    $routes->post('ticket/(:num)/reply', 'SupportTicketController::reply/$1');
    $routes->get('tickets', 'SupportTicketController::index');
    $routes->get('/', 'SupportController::index');
    $routes->get('Account', 'AccountSupportController::index');
    $routes->post('resendActivation', 'AccountSupportController::resendActivation');
    $routes->post('sendPasswordReset', 'AccountSupportController::sendPasswordReset');
    $routes->get('Article/(:segment)', 'SupportController::article/$1');
    $routes->get('Article', 'SupportController::article');
    $routes->get('Discord', 'SupportController::discordOnboarding');
    $routes->get('FAQ', 'SupportController::view/FAQ');
    $routes->get('Feedback', 'SupportController::view/Feedback');
    $routes->post('Feedback', 'SupportController::submitArticleFeedback');
    $routes->post('Manager', 'SupportController::submitRequest');
    $routes->post('Response', 'SupportController::submitRequest');
    $routes->get('Test', 'SupportController::view/Test');
    $routes->get('Test-Email', 'SupportController::view/Test-Email');
    $routes->get('(:any)', 'SupportController::view/$1');
});

$routes->get('help/account', '\\App\\Modules\\Support\\Controllers\\AccountSupportController::index', ['filter' => 'login']);

// User - Referrals
// $routes->match(['GET', 'POST'], 'My-Referrals', '\App\Modules\User\Controllers\ReferralController::index', ['filter' => 'login']);

$routes->group('My-Referrals', ['namespace' => '\App\Modules\User\Controllers', 'filter' => 'login'], function($routes) {
    $routes->match(['GET', 'POST'], '/', 'ReferralController::index');
});
$routes->group('Referrals', ['namespace' => '\App\Modules\User\Controllers', 'filter' => 'login'], function($routes) {
    $routes->match(['GET', 'POST'], '/', 'ReferralController::index');
    $routes->match(['GET', 'POST'], 'Create', 'ReferralController::create');
    $routes->match(['GET', 'POST'], 'sendReferralEmail', 'ReferralController::sendReferralEmail');
    $routes->match(['GET', 'POST'], 'share', 'ReferralController::share');
    $routes->match(['GET', 'POST'], 'My_Referrals', 'ReferralController::My_Referrals');
    $routes->match(['GET', 'POST'], 'processPayments', 'ReferralController::processPayments');
});
// GT-FORM-ROUTES-001: referral program application (was CodeIgniter 3 Application_Manager).
$routes->group('Referral-Program', ['namespace' => '\App\Modules\User\Controllers', 'filter' => 'login'], function($routes) {
    $routes->get('Apply', 'ReferralController::Apply');
    $routes->post('Apply', 'ReferralController::submitApplication');
    $routes->get('Success', 'ReferralController::Success');
    $routes->get('Agreement', 'ReferralController::Marketing_Affiliate_Program_Agreement');
    $routes->get('Applications', 'ReferralController::New_Affiliate_Information', ['filter' => 'permission:admin.access']);
    $routes->post('Activate/(:num)', 'ReferralController::Activate_Affiliate/$1', ['filter' => 'permission:admin.access']);
});

// User - Wallets
$routes->group('Wallets', ['namespace' => '\App\Modules\User\Controllers', 'filter' => ['login', 'noStore']], function($routes) {
    $routes->get('/', 'WalletsController::index', ['as' => 'wallets.index']);
    $routes->match(['GET', 'POST'], 'All', 'WalletsController::all', ['as' => 'wallets.all']);
    $routes->match(['GET', 'POST'], 'Account-Manager', 'WalletsController::accountManager', ['as' => 'wallets.account-manager']);
    $routes->match(['GET', 'POST'], 'Add', 'WalletsController::add', ['as' => 'wallets.add']);
    $routes->match(['GET', 'POST'], 'Add/(:segment)', 'WalletsController::add/$1', ['as' => 'wallets.add.segment']);
    $routes->match(['GET', 'POST'], 'Add/(:segment)/(:segment)', 'WalletsController::addFetch/$1/$2', ['as' => 'wallets.add.segment.segment']);
    $routes->match(['GET', 'POST'], 'Add/Bank-Account', 'WalletsController::createBankeAccount', ['as' => 'wallets.add.bank-account']);
    $routes->match(['GET', 'POST'], 'Connect-Bank-Account', 'WalletsController::add', ['as' => 'wallets.connect-bank-account']);
    $routes->match(['GET', 'POST'], 'Attach-Account', 'WalletsController::attachAccount', ['as' => 'wallets.attach-account']);
    $routes->match(['GET', 'POST'], 'Attach-Account/(:segment)/(:segment)/(:segment)', 'WalletsController::attachAccount/$1/$2/$3', ['as' => 'wallets.attach-account.segment.segment.segment']);
    $routes->match(['GET', 'POST'], 'Bank', 'WalletsController::bank', ['as' => 'wallets.bank']);
    $routes->match(['GET', 'POST'], 'Banking', 'WalletsController::banking', ['as' => 'wallets.banking']);
    $routes->match(['GET', 'POST'], 'Banking/Add/Account/(:segment)', 'WalletsController::add', ['as' => 'wallets.banking.add.account.segment']);
    $routes->match(['GET', 'POST'], 'Banking/(:segment)', 'WalletsController::addAccount', ['as' => 'wallets.banking.segment']);
    $routes->match(['GET', 'POST'], 'Banking/Details/(:segment)', 'WalletsController::details/$1', ['as' => 'wallets.banking.details.segment']);
    $routes->match(['GET', 'POST'], 'Credit/Details/(:segment)', 'WalletsController::details/$1', ['as' => 'wallets.credit.details.segment']);
    $routes->match(['GET', 'POST'], 'Debt/Details/(:segment)', 'WalletsController::details/$1', ['as' => 'wallets.debt.details.segment']);
    $routes->match(['GET', 'POST'], 'Investment/Details/(:segment)', 'WalletsController::details/$1', ['as' => 'wallets.investment.details.segment']);
    $routes->match(['GET', 'POST'], 'Crypto/Details/(:segment)', 'WalletsController::details/$1', ['as' => 'wallets.crypto.details.segment']);
    $routes->match(['GET', 'POST'], 'Delete/(:segment)/(:segment)', 'WalletsController::delete/$1/$2', [
        'as' => 'wallets.delete.type.id',
    ]);
    $routes->match(['GET', 'POST'], 'Banking/Edit/Account/(:segment)', 'WalletsController::editBankAccount/$1', ['as' => 'wallets.banking.edit.account.segment']);
    $routes->match(['GET', 'POST'], 'Checking', 'WalletsController::checking', ['as' => 'wallets.checking']);
    $routes->match(['GET', 'POST'], 'Credit/Edit/Account/(:segment)', 'WalletsController::editCreditAccount/$1');
    $routes->match(['GET', 'POST'], 'Crypto', 'WalletsController::crypto', ['as' => 'wallets.crypto']);
    $routes->match(['GET', 'POST'], 'Create', 'WalletsController::generateWallet', ['as' => 'wallets.create']); // Previously /Wallets/Address-Generator
    $routes->match(['GET', 'POST'], 'Credit', 'WalletsController::index', ['as' => 'wallets.credit']);
    $routes->match(['GET', 'POST'], 'Credit/Details/(:segment)', 'WalletsController::details/$1');
    $routes->match(['GET', 'POST'], 'Coin-Swap', 'WalletsController::coinSwap', ['as' => 'wallets.coin-swap']);
    $routes->match(['GET', 'POST'], 'Coin-Swap/(:segment)', 'WalletsController::coinSwap/$1', ['as' => 'wallets.coin-swap.segment']);
    $routes->match(['GET', 'POST'], 'Complete/Purchase', 'WalletsController::completePurchase', ['as' => 'wallets.complete.purchase']);
    $routes->match(['GET', 'POST'], 'Confirm-Deposit', 'WalletsController::confirmDeposit', ['as' => 'wallets.confirm.deposit']);
    $routes->match(['GET', 'POST'], 'Debt', 'WalletsController::debt', ['as' => 'wallets.debt']);
    $routes->match(['GET', 'POST'], 'Debt/Details/(:segment)', 'WalletsController::details/$1', ['as' => 'wallets.debt.details.segment']);
    $routes->match(['GET', 'POST'], 'Debt/Edit/Account/(:segment)', 'WalletsController::editDebtAccount/$1', ['as' => 'wallets.debt.edit.account.segment']);
    $routes->match(['GET', 'POST'], 'Deposit', 'WalletsController::deposit', ['as' => 'wallets.deposit']);
    $routes->match(['GET', 'POST'], 'Deposit/Fetch', 'WalletsController::addDepositFetch', ['as' => 'wallets.deposit.fetch']);
    $routes->match(['GET', 'POST'], 'Deposit/Complete', 'WalletsController::depositComplete', ['as' => 'wallets.deposit.complete']);
    $routes->match(['GET', 'POST'], 'Deposit/Complete/(:segment)', 'WalletsController::depositComplete/$1', ['as' => 'wallets.deposit.complete.segment']);
    $routes->match(['GET', 'POST'], 'Deposit/(:segment)', 'WalletsController::deposit/$1', ['as' => 'wallets.deposit.segment']);
    $routes->match(['GET', 'POST'], 'Deposit/Funds', 'WalletsController::deposit', ['as' => 'wallets.deposit.funds']);
    $routes->match(['GET', 'POST'], 'Details', 'WalletsController::details', ['as' => 'wallets.details']);
    $routes->match(['GET', 'POST'], 'Edit', 'WalletsController::edit', ['as' => 'wallets.edit']);
    $routes->match(['GET', 'POST'], 'Edit/(:segment)', 'WalletsController::edit/$1', ['as' => 'wallets.edit.segment']); // Previously /Wallets/Address-Generator
    $routes->match(['GET', 'POST'], 'Edit/(:segment)/(:segment)', 'WalletsController::edit/$1/$2', ['as' => 'wallets.edit.segment.segment']); // Previously /Wallets/Address-Generator
    $routes->match(['GET', 'POST'], 'Feature-Manager', 'WalletsController::featureManager', ['as' => 'wallets.feature-manager']);
    $routes->match(['GET', 'POST'], 'Generate-Wallet', 'WalletsController::generateWallet', ['as' => 'wallets.generate-wallet']);
    $routes->match(['GET', 'POST'], 'Investments', 'WalletsController::investments', ['as' => 'wallets.investments']);
    $routes->match(['GET', 'POST'], 'Investment/Details/(:segment)', 'WalletsController::details/$1', ['as' => 'wallets.investment.details']);
    $routes->match(['GET', 'POST'], 'Investment/Edit/Account/(:segment)', 'WalletsController::editInvestAccount/$1', ['as' => 'wallets.investment.edit']);
    $routes->match(['GET', 'POST'], 'Link-Account', 'WalletsController::linkAccount', ['as' => 'wallets.link-account']);
    $routes->match(['GET', 'POST'], 'Link-Account/(:segment)', 'WalletsController::linkAccount/$1', ['as' => 'wallets.link-account.segment']);
    $routes->match(['GET', 'POST'], 'Link-Account/(:segment)/(:segment)', 'WalletsController::linkAccount/$1', ['as' => 'wallets.link-account.segment.segment']);
    $routes->match(['GET', 'POST'], 'Link-Account/Success', 'WalletsController::linkAccountSuccess', ['as' => 'wallets.link-account.success']);
    $routes->match(['GET', 'POST'], 'Link-Account/Success/(:segment)', 'WalletsController::linkAccountSuccess/$1', ['as' => 'wallets.link-account.success.segment']);
    $routes->match(['GET', 'POST'], 'Manager', 'WalletsController::walletManager', ['as' => 'wallets.manager']);
    // GT-FORM-ROUTES-001: was GET/POST at Wallets/Wallets/..., unreachable from the views and unverified.
    $routes->post('MyMIGPayPalCallback', 'WalletsController::handleMyMIGPayPalCallback', ['filter' => ['login', 'noStore', 'feature:mymigold_purchases']]);
    $routes->match(['GET', 'POST'], 'Purchase', 'WalletsController::purchase');
    $routes->match(['GET', 'POST'], 'Purchase-Manager', 'WalletsController::purchaseManager');
    $routes->match(['GET', 'POST'], 'Purchase/(:segment)', 'WalletsController::purchase');
    $routes->match(['GET', 'POST'], 'Purchase/Memberships/Customize', 'WalletsController::customizeMembership');
    $routes->match(['GET', 'POST'], 'Purchase/Memberships/Success', 'WalletsController::purchaseMembershipSuccess');
    $routes->match(['GET', 'POST'], 'Purchase/Memberships/(:segment)', 'WalletsController::purchase');
    $routes->match(['GET', 'POST'], 'Purchase/Memberships/(:segment)/(:segment)', 'WalletsController::purchase');
    // $routes->match(['GET', 'POST'], 'Purchase/MyMI-Gold', 'WalletsController::purchaseGold');
    $routes->match(['GET', 'POST'], 'Purchase/(:segment)/Complete', 'WalletsController::purchaseComplete');
    $routes->match(['GET', 'POST'], 'Purchase/Complete/(:segment)', 'WalletsController::purchaseComplete/$1');
    $routes->match(['GET', 'POST'], 'Purchase/Complete/(:segment)/(:segment)', 'WalletsController::purchaseComplete/$1/$2');
    $routes->match(['GET', 'POST'], 'Purchase/MyMI-Gold', 'WalletsController::purchaseMyMIGold', ['filter' => ['login', 'noStore', 'feature:mymigold_purchases']]);
    // $routes->match(['GET', 'POST'], 'Purchase/Complete/MyMI-Gold', 'WalletsController::purchaseMyMIGold');
    // $routes->match(['GET', 'POST'], 'Purchase/Complete/MyMI-Gold/(:segment)', 'WalletsController::purchaseMyMIGold');
    // $routes->match(['GET', 'POST'], 'Purchase/MyMI-Gold/Complete/(:segment)', 'WalletsController::purchaseComplete/$1');
    $routes->match(['GET', 'POST'], 'Purchase/MyMIGold/Security/(:segment)', 'WalletsController::securityViolation');
    // Transfers between wallets are not built (and would move money behind a switch);
    // the old route rendered a view that does not exist.
    $routes->get('Transfer-Funds', static fn() => redirect()->to(site_url('Wallets')), ['as' => 'wallets.transfer-funds']);
    $routes->get('Statement/(:num)', 'WalletsController::generateStatement/$1', ['as' => 'wallets.statement']);
    $routes->match(['GET', 'POST'], 'Wallet-Generator', 'WalletsController::walletGenerator', ['as' => 'wallets.generator']);
    $routes->match(['GET', 'POST'], 'Wallet-Selection', '\\App\\Modules\\User\\Controllers\\WalletsController::walletSelection', ['as' => 'wallets.selection']);
    $routes->match(['GET', 'POST'], 'Wallet-Transactions', 'WalletsController::walletTransaction', ['as' => 'wallets.transactions']);
    $routes->match(['GET', 'POST'], 'Wallet-Transaction/(:segment)', 'WalletsController::walletTransaction/$1', ['as' => 'wallets.transactions.segment']);
    $routes->match(['GET', 'POST'], 'Withdraw', 'WalletsController::withdraw', ['as' => 'wallets.withdraw']); // Previously /Wallets/Withdraw-Funds
    $routes->match(['GET', 'POST'], 'Withdraw/(:segment)', 'WalletsController::withdraw/$1', ['as' => 'wallets.withdraw.segment']); // Previously /Wallets/Withdraw-Funds
    $routes->match(['GET', 'POST'], 'Withdraw/Fetch', 'WalletsController::addWithdrawFetch', ['as' => 'wallets.withdraw.fetch']);
    // Add other necessary route definitions here
});

// Top-level aliases for legacy form actions
$routes->match(['GET', 'POST'], 'Deposit-Funds', '\App\Modules\User\Controllers\WalletsController::deposit', ['filter' => ['login', 'noStore']]);
$routes->match(['GET', 'POST'], 'Withdraw-Funds', '\App\Modules\User\Controllers\WalletsController::withdraw', ['filter' => ['login', 'noStore']]);
$routes->match(['GET', 'POST'], 'Web_Design/Test_Page_Email', '\App\Modules\Management\Controllers\APIAdminController::Test_Page_Email', ['filter' => ['login', 'noStore']]);
$routes->match(['GET', 'POST'], 'Content-Creator', '\App\Modules\Management\Controllers\WebDesignAdminController::contentCreator', ['filter' => ['role:admin,team']]);
$routes->match(['GET', 'POST'], 'CFA/Analysis/Application/Account_Manager', '\App\Modules\Advisor\Controllers\AdvisorController::cfaAccountManager', ['filter' => 'csrf']);

// User - Wallets Legacy & Form Endpoints (GT-FORM-ROUTES-001)
$routes->group('User/Wallets', ['namespace' => '\App\Modules\User\Controllers', 'filter' => ['login', 'noStore']], static function ($routes) {
    $routes->match(['GET', 'POST'], 'Wallet_Manager', 'WalletsController::walletManager');
    $routes->match(['GET', 'POST'], 'Wallet_Transaction', 'WalletsController::walletTransaction');
    $routes->match(['GET', 'POST'], 'Purchase_Coins_Transaction', 'WalletsController::purchaseCoinsTransaction');
    $routes->match(['GET', 'POST'], 'Wallet_Generator', 'WalletsController::walletGenerator');
});

// Plaid & Institutions compatibility routes (GT-FORM-ROUTES-001)
$routes->group('Institutions/Integrations', ['namespace' => '\App\Modules\APIs\Controllers', 'filter' => ['login']], static function ($routes) {
    $routes->post('savePublicToken', 'WalletsAPIController::plaidExchange');
    $routes->post('exchange_public_token', 'WalletsAPIController::plaidExchange');
    $routes->post('create_wallet', 'WalletsAPIController::create');
});

$routes->group('api', ['namespace' => '\App\Modules\APIs\Controllers', 'filter' => ['login']], static function ($routes) {
    $routes->get('create_link_token', 'WalletsAPIController::plaidLinkToken');
    $routes->post('exchange_public_token', 'WalletsAPIController::plaidExchange');
    $routes->get('data', 'WalletsAPIController::index');
    $routes->get('is_account_connected', 'WalletsAPIController::summary');
});

// // Management - Admin:
// $routes->group('Management', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'ManagementController::index');
//     // $routes->get('How-Tos', 'ManagementController::howTos');
//     // Define other routes for 'blog' module
// });

// // Management - Marketing:
// $routes->group('Marketing', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'MarketingController::index');
//     // Define other routes for 'blog' module
// });

// Features:
$routes->group('Features', ['namespace' => '\App\Modules\Advertise\Controllers'], function($routes) {
    // The Advertise Features views were a "replace this stub" placeholder and two
    // missing files, so these URLs send visitors to the real features page.
    $routes->get('/', static fn() => redirect()->to(site_url('How-It-Works/features-and-plans'), 301));
    $routes->get('Brokerage-Integrations', static fn() => redirect()->to(site_url('How-It-Works/features-and-plans'), 301));
    $routes->get('Brokerage-Integration', static fn() => redirect()->to(site_url('How-It-Works/features-and-plans'), 301));
    $routes->get('MyMI-Gold', '\\App\\Modules\\Blog\\Controllers\\HowItWorks::MyMIGold');
    // Define other routes for 'blog' module
});

$routes->addRedirect('Features/Advanced-Investment-Portfoio-Manager', 'Features/Advanced-Investment-Portfolio-Manager', 301);
$routes->addRedirect('Premium-Features/Due-Diligence-Database', 'Features/Brokerage-Integrations', 301);
$routes->addRedirect('Premium-Features/Advanced-Charting', 'Features/Brokerage-Integrations', 301);
$routes->addRedirect('Premium-Features/Advanced-Trade-Tracker', 'Investments/Trade-Tracker', 301);
$routes->addRedirect('Premium-Features/Wallets', 'Wallets/Manager', 301);
$routes->addRedirect('Premium_Features/Brokerage-Integrations', 'Features/Brokerage-Integrations', 301);
$routes->addRedirect('How-To-Guides', 'Knowledgebase/Tutorials', 301);
$routes->addRedirect('Budget/Financial-Institute', 'Budget/Account-Manager', 301);
$routes->addRedirect('Budget/Financial-Advisors', 'Advisor', 301);
$routes->addRedirect('Investments/Reports', 'Investments/Trade-Tracker', 301);

$routes->group('Management', ['namespace' => '\App\Modules\Management\Controllers', 'filter' => 'role:admin,team'], function ($routes) {
    $routes->get('API', 'APIAdminController::index');
    $routes->get('API/(:segment)', 'APIAdminController::index');
    $routes->get('Docs', 'DocsAdminController::index');
    $routes->get('Docs/(:any)', 'DocsAdminController::browse/$1');
});

// KnowlegeBase:
$routes->group('Knowledgebase', ['namespace' => '\App\Modules\User\Controllers'], function($routes) {
    $routes->get('/', 'KnowledgebaseController::index');
    $routes->get('Account-And-Billing', 'KnowledgebaseController::accountBilling');
    $routes->get('Assets', 'KnowledgebaseController::assets');
    // $routes->get('Getting-Started', 'KnowledgebaseController::gettingStarted');
    $routes->get('Integrating-Wallets', 'KnowledgebaseController::integratingWallets');
    $routes->get('Investor-Profile', 'KnowledgebaseController::investorProfile');
    $routes->get('KYC-Verification', 'KnowledgebaseController::KYCVerification');
    $routes->get('MyMI-Partnerships', 'KnowledgebaseController::partnerships');
    $routes->get('Promoted-Articles', 'KnowledgebaseController::promotedArticles');
    $routes->get('Technical-Support', 'KnowledgebaseController::technicalSupport');
    $routes->get('Trade-Tracker', 'KnowledgebaseController::tradeTracker');
    $routes->get('Tutorials', 'KnowledgebaseController::tutorials');
    $routes->get('Types-Of-Accounts', 'KnowledgebaseController::typesOfAccounts');
    $routes->get('(:any)', 'KnowledgebaseController::show/$1');
    // Define other routes for 'blog' module
});

// News And Updates:
// $routes->group('Blog/News-And-Updates', ['namespace' => '\App\Modules\Blog\Controllers'], function($routes) {
//     $routes->get('/', 'NewsAndUpdates::index');
//     $routes->get('Integrating-With-Plaid', 'NewsAndUpdates::IntegratingWithPlaid');
//     $routes->get('The-Roadmap-To-The-Future-Of-Finance', 'NewsAndUpdates::TheRoadmapToTheFutureOfFinance');
//     // Define other routes for 'blog' module
// });

// User - Subscribe
$routes->group('Subscribe', ['namespace' => '\App\Modules\Blog\Controllers'], function($routes) {
    $routes->get('/', 'SubscribeController::index');
    $routes->get('/Daily-Financial-News', 'SubscribeController::index');
    $routes->match(['GET', 'POST'], 'Submit', 'SubscribeController::submit');
    // Define other routes for 'blog' module
});

// // User - Getting Started
// $routes->group('Getting-Started', ['namespace' => '\App\Modules\Blog\Controllers'], function($routes) {
//     $routes->get('/', 'SubscribeController::index');
//     // Define other routes for 'blog' module
// });

$routes->post('debug', function () {
    return "Debugging route works!";
});

// 🔁 DEV-ONLY ERROR TEST ROUTES
if (ENVIRONMENT !== 'production') {
    $routes->get('test-403', function () {
        return service('response')
            ->setStatusCode(403)
            ->setBody(view('errors/html/error_403'));
    });

    $routes->get('test-404', function () {
        throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Page not found.');
    });

    $routes->get('test-500', function () {
        throw new \RuntimeException('Intentional 500 error for testing.');
    });

    $routes->get('test-504', function () {
        return service('response')
            ->setStatusCode(504)
            ->setBody(view('errors/html/error_504'));
    });
}
// // Alerts API Group - Handles Trade Alerts, Social Media, and Voiceovers
// $routes->group('API/Alerts', ['namespace' => '\App\Modules\APIs\Controllers'], function ($routes) {
//     $routes->match(['GET', 'POST'], 'addTradeAlert', 'AlertsController::addTradeAlert');
//     $routes->match(['GET', 'POST'], 'getFilteredAlerts', 'AlertsController::getFilteredAlerts');
//     $routes->match(['GET', 'POST'], 'fetchEmailAlerts', 'AlertsController::fetchEmailAlerts');
//     $routes->match(['GET', 'POST'], 'forceFetchEmails', 'AlertsController::forceFetchEmails');
//     $routes->match(['GET', 'POST'], 'forceFetchTickers', 'AlertsController::forceFetchTickers');
//     $routes->match(['GET', 'POST'], 'manageTradeAlert', 'AlertsController::manageTradeAlert');
//     $routes->match(['GET', 'POST'], 'markAlertAsSentAndSendEmail/(:segment)', 'AlertsController::markAlertAsSentAndSendEmail/$1');
//     $routes->match(['GET', 'POST'], 'updateTradeAlerts', 'AlertsController::updateTradeAlerts');
//     $routes->match(['GET', 'POST'], 'processAlerts', 'AlertsController::processAlerts');
//     $routes->match(['GET', 'POST'], 'processTradeAlerts', 'AlertsController::processTradeAlerts');
//     $routes->match(['GET', 'POST'], 'sendAlert', 'AlertsController::sendAlert');
//     $routes->match(['GET', 'POST'], 'sendDiscordAlerts', 'AlertsController::sendDiscordAlerts');
//     $routes->match(['GET', 'POST'], 'sendDiscordAlertsBySymbol/(:segment)', 'AlertsController::sendDiscordAlertsBySymbol/$1');
//     $routes->match(['GET', 'POST'], 'storeMarketingContent', 'AlertsController::storeMarketingContent');
//     $routes->match(['GET', 'POST'], 'updateChartOverride', 'AlertsController::updateChartOverride');
//     $routes->match(['GET', 'POST'], 'updateExchange', 'AlertsController::updateExchange');

//     // Trade Alert Creation & Management
//     $routes->match(['GET', 'POST'], 'submitTradeAlert', 'AlertsController::submitTradeAlert');
//     $routes->match(['GET', 'POST'], 'getTradeAlertDetails', 'AlertsController::getTradeAlertDetails');

//     // Voiceover and Marketing Content
//     $routes->match(['GET', 'POST'], 'generateVoiceoverScript', 'AlertsController::generateVoiceoverScript');
//     $routes->match(['GET', 'POST'], 'generateVoiceoverAndMarketingContent', 'AlertsController::generateVoiceoverAndMarketingContent');
//     $routes->match(['GET', 'POST'], 'generateAndStoreVoiceover', 'AlertsController::generateAndStoreVoiceover');

//     // Social Media & Marketing
//     $routes->match(['GET', 'POST'], 'generateSocialMediaPosts', 'AlertsController::generateSocialMediaPosts');
//     $routes->match(['GET', 'POST'], 'postMarketingContentToSocials', 'AlertsController::postMarketingContentToSocials');
// });

// Alerts API Group - Handles Trade Alerts, Social Media, and Voiceovers
// $routes->group('API/Management', ['namespace' => '\App\Modules\APIs\Controllers'], function ($routes) {
//     $routes->match(['GET', 'POST'], 'ajaxGetActiveUsers', 'ManagementController::ajaxGetActiveUsers');
//     $routes->match(['GET', 'POST'], 'ajaxGetInactiveUsers', 'ManagementController::ajaxGetInactiveUsers');
//     $routes->match(['GET', 'POST'], 'checkForSpamUsers', 'ManagementController::checkForSpamUsers');
//     $routes->match(['GET', 'POST'], 'Marketing/cronAnalyzeContent', 'ManagementController::cronAnalyzeContent');
//     $routes->match(['GET', 'POST'], 'Marketing/cronFetchAndGenerateNews', 'ManagementController::cronFetchAndGenerateNews');
//     $routes->match(['GET', 'POST'], 'Marketing/cronFetchMarketingEmails', 'ManagementController::cronFetchMarketingEmails');
//     $routes->match(['GET', 'POST'], 'Marketing/cronFetchInbox', 'ManagementController::cronFetchInbox');
//     $routes->match(['GET', 'POST'], 'generateTodaysStory', 'ManagementController::generateTodaysStory');
//     $routes->match(['GET', 'POST'], 'Marketing/generateContent', 'ManagementController::cronFetchAndGenerateNews');
//     $routes->match(['GET', 'POST'], 'Marketing/generateContentFromScraper', 'ManagementController::generateContentFromScraper');
//     $routes->match(['GET', 'POST'], 'Marketing/generateContentDigestFromStored', 'ManagementController::generateContentDigestFromStored');
//     $routes->match(['GET', 'POST'], 'Marketing/generateDailyContentDigest', 'ManagementController::generateDailyContentDigest');
//     $routes->match(['GET', 'POST'], 'Marketing/massResendActivationEmails', 'ManagementController::massResendActivationEmails');
//     $routes->match(['CLI', 'GET', 'POST'], 'Run-CRON-Tasks', 'ManagementController::runCRONTasks');
//     $routes->get('fetchEmailsToTempScraper', 'ManagementController::fetchEmailsToTempScraper');
//     $routes->get('getUsers', 'ManagementController::getUsers');
//     $routes->get('getReferrals', 'ManagementController::getReferrals');
//     $routes->get('getAlerts', 'ManagementController::getAlerts');
//     $routes->get('getNews', 'ManagementController::getNews');
//     $routes->get('getAssets', 'ManagementController::getAssets');
//     $routes->get('getSupport', 'ManagementController::getSupport');
//     $routes->get('processTempEmailsToScraper', 'ManagementController::processTempEmailsToScraper');

//     $routes->get('distributeTodaysNewsContent', 'ManagementController::distributeTodaysNewsContent');
//     $routes->get('exportPostJson/(:num)', 'ManagementController::exportPostJson/$1');
//     $routes->get('fetchNewsEmails', 'ManagementController::fetchNewsEmails');
//     $routes->get('generatePostsFromSummary/(:num)', 'ManagementController::generatePostsFromSummary/$1');
//     $routes->get('generateVoiceScriptManually', 'ManagementController::generateVoiceScriptManually');
//     $routes->get('processAllTradeAlerts', 'ManagementController::processAllTradeAlerts');
//     $routes->get('runCronManually', 'ManagementController::runCronManually');
//     $routes->get('runDailyAlphaVantageDataPipeline', 'ManagementController::runDailyAlphaVantageDataPipeline');
//     $routes->get('sendToZapierManually', 'ManagementController::sendToZapierManually');
//     $routes->get('scrapeAndGenerateTodaysStoryFromInbox', 'ManagementController::scrapeAndGenerateTodaysStoryFromInbox');
//     $routes->get('sharePost/(:num)/(:segment)', 'ManagementController::sharePost/$1/$2');
//     $routes->get('sendAllDiscordAlerts', 'ManagementController::sendAllDiscordAlerts');
//     $routes->get('updateMarketDataForAlerts', 'ManagementController::updateMarketDataForAlerts');
// });

// Alerts API Group - Handles Trade Alerts, Social Media, and Voiceovers
// $routes->group('API/Users', ['namespace' => '\App\Modules\APIs\Controllers'], function ($routes) {
//     $routes->match(['GET', 'POST'], 'Comments/Add', 'UserController::addComment');
// });


// // Management - Admins:
// $routes->group('Management/Admin', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'AdminController::index');
//     // Define other routes for 'blog' module
// });

// // Management - API:
// $routes->group('Management/API', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'APIController::index');
//     // Define other routes for 'blog' module
// });

// // Management - Assets:
// $routes->group('Management/Assets', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'AssetsController::index');
//     // Define other routes for 'blog' module
// });

// // Management - Budgets:
// $routes->group('Management/Budgets', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'BudgetsController::index');
//     // Define other routes for 'blog' module
// });

// // Management - Budgeting:
// $routes->group('Management/Budgeting', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'BudgetingController::index');
//     // Define other routes for 'blog' module
// });

// // Management - Exchange:
// $routes->group('Management/Exchange', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'ExchangeController::index');
//     // Define other routes for 'blog' module
// });

// // Management - Exchange:
// $routes->group('Management/How-Tos', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'HowTosController::index');
//     $routes->get('Employees/Account-Setup', 'HowTosController::employeeAccountSetup');
//     $routes->get('Employees/Email-Setup', 'HowTosController::employeeEmailSetup');
//     // Define other routes for 'blog' module
// });

// // Management - Alert Management:
// $routes->group('Management/Alerts', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'AlertsController::index');
//     $routes->get('Add/(:segment)', 'AlertsController::add');
//     $routes->get('addTradeAlert', 'AlertsController::addTradeAlert');
//     $routes->get('fetchData', 'AlertsController::fetchData');
//     $routes->get('Fetch/Ticker/(:segment)', 'AlertsController::fetchTickerDetails/$1');
//     $routes->get('Import/Tickers', 'AlertsController::importTickers');
//     $routes->get('Tasks/fetchAlerts', 'Management\AlertsController::fetchData');
//     $routes->get('Test', 'AlertsController::testEmail');
//     $routes->get('Test-Email', 'AlertsController::sendTestEmail');
//     $routes->get('Trades', 'AlertsController::trades');
//     // Define other routes for 'blog' module
// });

// // Management - Marketing:
// $routes->group('Management/Marketing', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'MarketingController::index');
//     $routes->match(['GET', 'POST'], 'Add/(:segment)', 'MarketingController::add/$1');
//     // $routes->get('Add/(:segment)', 'MarketingController::addSchedule');
//     $routes->match(['POST'], 'Add-Subscriber', 'MarketingController::addSubscriber');
//     $routes->get('Approve-Content/(:num)', 'MarketingController::approveContent/$1');
//     $routes->get('Blog-Creator', 'MarketingController::blogCreator');
//     $routes->get('Blogs', 'MarketingController::blogs');
//     $routes->get('Campaigns', 'MarketingController::campaigns');
//     $routes->get('Content-Review', 'MarketingController::contentReview');
//     $routes->get('Content/Generator', 'MarketingController::contentGenerator');
//     $routes->get('Content/Listing', 'MarketingController::contentListing');
//     $routes->get('Daily-Log', 'MarketingController::viewDailyLogs');
//     $routes->get('Edit-Content/(:num)', 'MarketingController::editContent/$1');
//     $routes->get('Email/(:any)/(:any)', 'MarketingController::viewEmail/$1/$2');
//     $routes->get('fetchEmails', 'MarketingController::fetchEmails');
//     $routes->post('fetchMissingLogos', 'MarketingController::fetchMissingLogos');
//     $routes->get('Financial-News', 'MarketingController::financialNews');
//     $routes->post('generateAutomatedContent', 'MarketingController::generateAutomatedContent');
//     $routes->get('generateContent', 'MarketingController::generateContent');
//     $routes->get('generateDailyContentDigest', 'MarketingController::generateDailyContentDigest');
//     $routes->get('generateNewsletter', 'MarketingController::generateNewsletterContent');
//     $routes->get('getRecentScrapes', 'MarketingController::getRecentScrapes');
//     $routes->get('Ideas', 'MarketingController::ideas');
//     $routes->get('Post-Creator', 'MarketingController::postCreator');
//     $routes->get('previewGeneratedPost/(:num)', 'MarketingController::previewGeneratedPost/$1');
//     $routes->get('Promote', 'MarketingController::promote');
//     $routes->get('Promote/(:segment)', 'MarketingController::promote');
//     $routes->post('PublishBlog/(:num)', 'Management\MarketingController::publishBlog/$1');
//     $routes->get('RunContentGeneration', 'Management\MarketingController::runContentGeneration');
//     $routes->get('Quick-Scraper', 'MarketingController::standaloneScrape');
//     $routes->get('Reject-Content/(:num)', 'MarketingController::rejectContent/$1');
//     $routes->post('Save-Content-Edit/(:num)', 'MarketingController::saveContentEdit/$1');
//     $routes->get('Schedule', 'MarketingController::schedule');
//     $routes->get('Schedule/(:segment)', 'MarketingController::schedule/$1');
//     $routes->get('scheduleNewsletters', 'MarketingController::scheduleNewsletterCampaign');
//     $routes->get('submitDailyLog', 'MarketingController::submitDailyLog');
//     $routes->get('Large-Content/Form', 'MarketingController::submitLargeContentForm');
//     $routes->post('submitLargeContent', 'MarketingController::submitLargeContent');
//     $routes->post('Scrape-Link', 'MarketingController::scrapeLink'); // Ensure this is a POST route
//     $routes->get('sendNotification', 'MarketingController::sendNotification');
//     $routes->get('sendNewsletter', 'MarketingController::sendScheduleNewsletter');
//     $routes->get('Test', 'MarketingController::test');
//     $routes->get('Twitter', 'MarketingController::twitterDashboard');
//     $routes->get('Video-Creator', 'MarketingController::videoCreator');
//     $routes->match(['GET', 'POST'], 'MyMI-Gold/Tasks/Add', 'WalletsController::addUserGoldTasks');
//     // Define other routes for 'blog' module
//     // $routes->get('Management/Marketing/Email-Templates', 'EmailTemplateController::index');
//     $routes->get('Email-Templates/create', 'EmailTemplateController::create');
//     $routes->post('/Email-Templates/store', 'EmailTemplateController::store');

//     $routes->get('Email-Queue', 'EmailQueueController::index');
//     $routes->get('Email-Queue/create', 'EmailQueueController::create');
//     $routes->post('Email-Queue/store', 'EmailQueueController::store');
//     $routes->post('Email-Queue/processQueue', 'EmailQueueController::processQueue');

// });

// // Management - Marketing:
// $routes->group('Management/Marketing/Exchanges', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'MarketingController::index');
//     $routes->match(['GET', 'POST'], 'Edit/(:segment)', 'MarketingController::edit/$1');
//     $routes->get('Top-Communities', 'MarketingController::topCommunities');
//     $routes->get('Top-Communities/(:segment)', 'MarketingController::topCommunities/$1');
//     // $routes->match(['GET', 'POST'], 'MyMI-Gold/Tasks/Add', 'WalletsController::addUserGoldTasks');
//     // Define other routes for 'blog' module
// });

// // Management - Partners:
// $routes->group('Management/Partners', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'PartnersController::index');
//     // Define other routes for 'blog' module
// });

// // Management - Projects:
// $routes->group('Management/Projects', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'ProjectsController::index');
//     $routes->post('Approve/(:segment)', 'ProjectsController::approveProject/$1');
//     $routes->post('Edit/(:segment)', 'ProjectsController::approveProject/$1');
//     $routes->post('Reject/(:segment)', 'ProjectsController::rejectProject/$1');
//     // Define other routes for 'blog' module
// });

// // Management - Referrals:
// $routes->group('Management/Referrals', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'ReferralsController::index');
//     // Define other routes for 'blog' module
// });

// // Management - Services:
// $routes->group('Management/Services', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'ServicesController::index');
//     // Define other routes for 'blog' module
// });

// // Management - Security:
// $routes->group('Management/Security', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'SecurityController::index');
//     // Define other routes for 'blog' module
// });

// // Management - Support:
// $routes->group('Management/Support', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'SupportController::index');
//     // Define other routes for 'blog' module
// });

// // Management - Users:
// $routes->group('Management/Users', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'UsersController::index');
//     $routes->get('Profile/(:segment)', 'UsersController::profile');
//     $routes->match(['GET', 'POST'], 'ajaxBlockUser/(:segment)', 'UsersController::ajaxBlockUser');
//     $routes->match(['GET', 'POST'], 'ajaxBulkBanUsers', 'UsersController::ajaxBulkBanUsers');
//     // Define other routes for 'blog' module
// });

// // Management - Wallets:
// $routes->group('Management/Wallets', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'WalletsController::index');
//     // Define other routes for 'blog' module
// });

// // Management - Web Design:
// $routes->group('Management/Web-Design', ['namespace' => '\App\Modules\Management\Controllers'], function($routes) {
//     $routes->get('/', 'WebDesignController::index');
//     // Define other routes for 'blog' module
// });


// // Blog:
// $routes->group('Blog', ['namespace' => '\App\Modules\Blog\Controllers'], function($routes) {
//     $routes->get('/', 'BlogController::index'); // Landing Page
//     $routes->get('Post/(:segment)', 'BlogController::viewBlog/$1'); // Dynamic Blog Post View
//     // Define other routes for 'blog' module
// });

// // Blog - Investing:
// $routes->group('Blog/Earnings', ['namespace' => '\App\Modules\Blog\Controllers'], function($routes) {
//     $routes->get('/', 'EarningsController::index');
//     $routes->get('Test', 'EarningsController::test');
//     $routes->get('(:segment)', 'EarningsController::viewByDate'); // Catch any dynamic date
//     $routes->get('(:segment)', 'EarningsController::viewByDate'); // Catch any dynamic date
// });


// // Blog - Investing:
// $routes->group('Blog/Investing', ['namespace' => '\App\Modules\Blog\Controllers'], function($routes) {
//     $routes->get('/', 'InvestingController::index');
//     $routes->get('The-Beginners-Guide-To-Option-Trading', 'InvestingController::TheBeginnersGuideToOptionTrading');
//     $routes->get('The-Fundamentals-Of-Investing', 'InvestingController::TheFundamentalsOfInvesting');
//     $routes->get('Tips-For-Effective-Investment-Portfolio-Management', 'InvestingController::TipsForEffectiveInvestmentPortfolioManagement');
//     // Define other routes for 'blog' module
// });

// // Blog - IRS News And Updates:
// $routes->group('Blog/IRS', ['namespace' => '\App\Modules\Blog\Controllers'], function($routes) {
//     $routes->get('/', 'InvestingController::index');
//     $routes->get('IRS-Expanded-Home-Energy-Tax-Credits', 'IRSController::IRSExpandedHomeEnergyTaxCredits');
//     // Define other routes for 'blog' module
// });

// // Blog -  News And Updates:
// $routes->group('Blog/News-And-Updates', ['namespace' => '\App\Modules\Blog\Controllers'], function($routes) {
//     $routes->get('/', 'UpdatesController::index');
//     $routes->get('Integrating-With-Plaid', 'UpdatesController::IntegratingWithPlaid');
//     $routes->get('The-Roadmap-To-The-Future-Of-Finance', 'UpdatesController::TheRoadmapToTheFutureOfFinance');
//     // Define other routes for 'blog' module
// });

// // Blog - Personal Budgeting:
// $routes->group('Blog/Personal-Budgeting', ['namespace' => '\App\Modules\Blog\Controllers'], function($routes) {
//     $routes->get('/', 'PersonalBudgetingController::index');
//     $routes->get('The-Importance-of-Personal-Financial-Budgeting', 'PersonalBudgetingController::TheImportanceOfPersonalFinancialBudgeting');
//     // Define other routes for 'blog' module
// });
// APIs - Bitcoin (PSBT + broadcast)
$routes->group('API/Bitcoin', ['namespace' => '\App\Modules\APIs\Controllers', 'filter' => 'apiToken'], static function($routes) {
    $routes->post('buildUnsignedPsbt', '\\App\\Modules\\APIs\\Controllers\\BitcoinAPIController::buildUnsignedPsbt');
    $routes->post('broadcastSignedTx', '\\App\\Modules\\APIs\\Controllers\\BitcoinAPIController::broadcastSignedTx');
});

$routes->group('API/Alerts', ['namespace' => '\\App\\Modules\\APIs\\Controllers'], static function($routes) {
    $routes->match(['GET', 'POST'], 'processBrokerEmails', '\\App\\Modules\\APIs\\Controllers\\AlertsAPIController::processBrokerEmails');
    $routes->match(['GET', 'POST'], 'processAllEmails', '\\App\\Modules\\APIs\\Controllers\\AlertsAPIController::processAllEmails');
    $routes->get('previewScraper/(:num)', '\\App\\Modules\\APIs\\Controllers\\AlertsAPIController::previewScraper/$1');
    $routes->get('scanner', 'AlertsAPIController::scanner', ['filter' => 'internalToken']);
    // Centralized Inbound Webhook & User Alerts
    $routes->post('webhook/(:segment)', 'AlertWebhookAPIController::receiveWebhook/$1');
    $routes->post('regenerateWebhook', 'AlertWebhookAPIController::regenerateWebhook', ['filter' => 'login']);
    $routes->get('userAlerts', 'AlertWebhookAPIController::userAlerts', ['filter' => 'login']);
    $routes->post('dismissAlert/(:num)', 'AlertWebhookAPIController::dismissAlert/$1', ['filter' => 'login']);
});

$routes->group('API/Admin/PayPalSmokeTest', ['namespace' => '\App\Modules\APIs\Controllers', 'filter' => 'login'], static function($routes) {
    $routes->post('audit', 'PayPalSmokeTestAPIController::audit');
    $routes->post('probe', 'PayPalSmokeTestAPIController::probe');
    $routes->post('simulate', 'PayPalSmokeTestAPIController::simulate');
});

$routes->group('API/Options', ['namespace' => '\App\Modules\APIs\Controllers'], static function($routes) {
    $routes->post('webhook', 'OptionsWebhookController::receiveWebhook');
    $routes->get('candidates', 'OptionsWebhookController::candidates');
    $routes->get('positions', 'OptionsWebhookController::positions', ['filter' => 'login']);
});

$routes->group('system', static function($routes) {
    $routes->get('healthz', 'System\HealthController::healthz');
    $routes->get('diag',    'System\HealthController::diag');
});

$routes->get('Subscribe/Daily-Financial-News', static function () {
    return redirect()->to(site_url('Subscribe'));
});
$routes->get('Blog/Investing/(:any)', static function () {
    return redirect()->to(site_url('Blog/Investing'));
});


// Tax user module (nested under User module)
$routes->group('Tax', ['namespace' => '\\App\\Modules\\User\\Tax\\Controllers', 'filter' => 'login'], static function ($routes) {
    $routes->get('/', 'Tax::index');
    $routes->match(['GET', 'POST'], 'create', 'Tax::create');
    $routes->get('edit/(:num)', 'Tax::edit/$1');
    $routes->get('view/(:num)', 'Tax::view/$1');
    $routes->get('preview/(:num)', 'Tax::preview/$1');
    $routes->post('ajax/saveLine', 'Tax::ajaxSaveLine');
    $routes->post('ajax/saveAllocation', 'Tax::ajaxSaveAllocation');
    $routes->get('ajax/recalc/(:num)', 'Tax::ajaxRecalc/$1');
    $routes->get('export/json/(:num)', 'Tax::exportJson/$1');
    $routes->get('export/csv/(:num)', 'Tax::exportCsv/$1');
});

// Tax admin module nested under Management
$routes->group('Admin/Tax', ['namespace' => '\\App\\Modules\\Management\\TaxAdmin\\Controllers', 'filter' => ['login', 'role:admin,team']], static function ($routes) {
    $routes->get('/', 'TaxConfig::index');
    $routes->get('Templates', 'TaxConfig::templates');
    $routes->match(['GET', 'POST'], 'Templates/edit/(:num)', 'TaxConfig::editTemplate/$1');
    $routes->match(['GET', 'POST'], 'Jurisdictions', 'TaxConfig::jurisdictions');
    $routes->get('Rates', 'TaxConfig::rates');
    $routes->match(['GET', 'POST'], 'Rates/create', 'TaxConfig::createRate');
    $routes->match(['GET', 'POST'], 'Rates/edit/(:num)', 'TaxConfig::editRate/$1');
});

// Read-only ops snapshot for the TBI AIOps watch. Its own token (MYMI_OPS_STATUS_TOKEN), GET only.
$routes->get('API/Ops/watch-status', '\App\Controllers\Ops\OpsStatusController::index', ['filter' => 'opsStatusToken']);

$routes->group('API/Ops', ['namespace' => '\App\Modules\APIs\Controllers', 'filter' => 'internalToken'], static function ($routes) {
    $routes->get('healthcheck', '\App\Modules\Ops\Controllers\OpsController::healthcheck');
    $routes->post('app/update', '\App\Modules\Ops\Controllers\OpsController::appUpdate');
    $routes->get('commands', '\App\Modules\Ops\Controllers\OpsController::commands');

    $routes->post('public-pages/import', '\\App\\Modules\\APIs\\Controllers\\OpsPublicPagesAPIController::import');
    $routes->post('public-pages/run', '\\App\\Modules\\APIs\\Controllers\\OpsPublicPagesAPIController::run');
    $routes->get('public-pages/report', '\\App\\Modules\\APIs\\Controllers\\OpsPublicPagesAPIController::report');
});

$routes->group('API/AiOps', ['namespace' => '\App\Modules\APIs\Controllers', 'filter' => 'internalToken'], static function ($routes) {
    $routes->get('snapshot', '\App\Modules\AIOps\Controllers\AIOpsController::snapshot');
    $routes->get('gaps/docs', '\App\Modules\AIOps\Controllers\AIOpsController::docsGaps');
    $routes->post('watch', '\App\Modules\AIOps\Controllers\AIOpsController::watch');
});

$routes->group('API', ['namespace' => '\App\Modules\APIs\Controllers', 'filter' => 'internalToken'], static function ($routes) {
    $routes->get('Logs/summary', '\App\Modules\Logs\Controllers\LogsController::summary');
    $routes->post('ContentEngine/run', '\App\Modules\ContentEngine\Controllers\ContentEngineController::run');
    $routes->get('ContentEngine/drafts/(:segment)', '\App\Modules\ContentEngine\Controllers\ContentEngineController::draft/$1');
    $routes->get('Chat/health', '\App\Modules\Chat\Controllers\ChatController::health');
    $routes->get('Chat/usage', '\App\Modules\Chat\Controllers\ChatController::usage');
});

// MyMI Economic Intelligence public read-only page
$routes->get('Economic-Intelligence', '\\App\\Controllers\\EconomicIntelligenceController::index');
// Economic dashboard widget + cron endpoints
$routes->group('Dashboard/Economy', ['namespace' => '\App\Modules\User\Controllers'], static function($routes) {
    $routes->get('', 'EconomyController::index', ['filter' => 'login']);
    $routes->get('Widget', 'EconomyController::dashboardWidget', ['filter' => 'login']);
});
$routes->group('investments/economy', ['namespace' => '\App\Modules\User\Controllers'], static function($routes) {
    $routes->post('update_all', 'EconomyController::updateAll', ['filter' => ['permission:admin.access', 'csrf']]);
});
$routes->group('investments', ['namespace' => '\App\Modules\APIs\Controllers'], static function($routes) {
    $routes->get('fundamentals/(:segment)', 'InvestmentsAPIController::fundamentals/$1');
});

// GT-FORM-ROUTES-001: Email Queue and Template Admin Routes
$routes->group('email-queue', ['namespace' => '\App\Modules\Management\Controllers\Marketing', 'filter' => 'role:admin,team'], function($routes) {
    $routes->get('/', 'EmailQueueAdminController::index');
    $routes->get('create', 'EmailQueueAdminController::create');
    $routes->post('store', 'EmailQueueAdminController::store');
    $routes->post('processQueue', 'EmailQueueAdminController::processQueue');
});
$routes->group('email-templates', ['namespace' => '\App\Modules\Management\Controllers\Marketing', 'filter' => 'role:admin,team'], function($routes) {
    $routes->get('/', 'EmailTemplateAdminController::index');
    $routes->get('create', 'EmailTemplateAdminController::create');
    $routes->post('store', 'EmailTemplateAdminController::store');
});

// GT-FORM-ROUTES-001: Newsletter & Marketing Social/Notification Admin Routes
$routes->post('newsletter/store', '\App\Controllers\NewsletterController::store', ['filter' => 'role:admin,team']);
$routes->group('marketing', ['namespace' => '\App\Modules\Management\Controllers', 'filter' => 'role:admin,team'], function($routes) {
    $routes->match(['GET', 'POST'], 'sendNotification', 'MarketingAdminController::sendNotification');
    $routes->match(['GET', 'POST'], 'postToFacebook', 'MarketingAdminController::postToFacebook');
    $routes->match(['GET', 'POST'], 'postToGroup', 'MarketingAdminController::postToGroup');
});

// GT-FORM-ROUTES-001: Admin Paginated Marketing API Routes (Session Auth)
$routes->group('API/Management', ['namespace' => '\App\Modules\APIs\Controllers', 'filter' => 'role:admin,team'], function($routes) {
    $routes->get('getGeneratedPostsPaginated', 'MarketingAPIController::getGeneratedPostsPaginated');
    $routes->get('sharePost/(:num)/(:segment)', 'ManagementAPIController::sharePost/$1/$2');
    $routes->get('fetchBufferPaginated', 'MarketingAPIController::fetchBufferPaginated');
});

// GT-FORM-ROUTES-001: User Timezone Offset Sync Route
$routes->post('YourController/setUserTimezone', static function () {
    $offset = (int) service('request')->getPost('timezoneOffset');
    session()->set('timezone_offset', $offset);
    return service('response')->setJSON(['status' => 'success', 'offset' => $offset]);
});

if (is_file(APPPATH . 'Modules/PropFirms/Config/Routes.php')) {
    require APPPATH . 'Modules/PropFirms/Config/Routes.php';
}

// MyMI Sports: NFL running back prop analytics (read-only, no wagering)
if (is_file(APPPATH . 'Modules/Sports/Config/Routes.php')) {
    require APPPATH . 'Modules/Sports/Config/Routes.php';
}

// BEGIN MyMI Solana public web route exposure
// Explicit public aliases for Solana Exchange smoke-tested URLs.
// These aliases preserve existing controller methods and do not enable minting/broadcasting.
$routes->get('Exchange/Solana', '\App\Modules\Exchange\Controllers\SolanaController::index');
$routes->get('Exchange/Solana/Swap', '\App\Modules\Exchange\Controllers\SolanaController::coinSwap');
$routes->get('Exchange/Solana/Assets', '\App\Modules\Exchange\Controllers\SolanaController::assets');
$routes->get('Exchange/Solana/Create', '\App\Modules\Exchange\Controllers\SolanaController::create');
$routes->get('API/Solana/health', '\App\Modules\APIs\Controllers\SolanaAPIController::health');
// END MyMI Solana public web route exposure

// MYMI-XCHAIN-001 W6: MyMI Exchange paper trading routes
$routes->group('Exchange/Paper', ['namespace' => '\App\Modules\Exchange\Controllers', 'filter' => ['login', 'noStore', 'feature:exchange_paper']], static function ($routes) {
    $routes->get('/', 'PaperExchangeController::index');
    $routes->post('Order', 'PaperExchangeController::order');
    $routes->post('Cancel', 'PaperExchangeController::cancel');
    $routes->get('Balances', 'PaperExchangeController::balances');
});

// MYMI-XCHAIN-001 W7: MyMI Coin accredited offering routes under MDIT Reg D 506(c)
$routes->group('Offerings/MyMI-Coin', ['namespace' => '\App\Modules\User\Controllers', 'filter' => ['login', 'noStore', 'feature:mymicoin_offering']], static function ($routes) {
    $routes->get('/', 'MyMICoinOfferingController::index');
    $routes->post('Interest', 'MyMICoinOfferingController::interest');
    $routes->post('Deposit', 'MyMICoinOfferingController::deposit');
    $routes->post('Mint', 'MyMICoinOfferingController::mint');
});

