<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;
use CodeIgniter\Filters\DebugToolbar;
use CodeIgniter\Filters\Honeypot;
use CodeIgniter\Filters\InvalidChars;
use CodeIgniter\Filters\SecureHeaders;

class Filters extends BaseConfig
{
    public function __construct()
    {
        parent::__construct();

        // Keep DebugToolbar out of production responses.
        if (ENVIRONMENT !== 'production') {
            $after = $this->globals['after'] ?? [];
            $hasToolbar = array_key_exists('toolbar', $after) || in_array('toolbar', $after, true);
            if (! $hasToolbar) {
                $this->globals['after'][] = 'toolbar';
            }
        }
    }

    /**
     * Configures aliases for Filter classes to
     * make reading things nicer and simpler.
     *
     * @var array<string, class-string|list<class-string>> [filter_name => classname]
     *                                                     or [filter_name => [classname1, classname2, ...]]
     */
    public array $aliases = [
        // PATCH: session security filters
        // CodeIgniter 4.7 has no Filters\ResponseCache; its page-cache filter is PageCache.
        'responsecache' => \CodeIgniter\Filters\PageCache::class,
        'sessionTracker'  => \App\Filters\SessionTrackerFilter::class,
        'sessionRevoked'  => \App\Filters\SessionRevokedFilter::class,
        // PATCH: register RBAC permission filter
        'permission'     => \App\Filters\PermissionFilter::class,
        'role' => \App\Filters\RoleFilter::class,
        // PATCH: API token authentication filter
        'apiToken'       => \App\Filters\ApiTokenAuthFilter::class,
        'internalToken' => \App\Filters\InternalTokenFilter::class,
        'opsStatusToken' => \App\Filters\OpsStatusTokenFilter::class,
        // PATCH: feature flag route filter
        'feature'        => \App\Filters\FeatureFlagFilter::class,
        // PATCH: anti-abuse filters
        'ratelimit'     => \App\Filters\RateLimitFilter::class,
        'throttle'      => \App\Filters\ThrottleFilter::class,
        'captcha'       => \App\Filters\CaptchaFilter::class,
        'emailVerified' => \App\Filters\EmailVerifiedFilter::class,
        'idempotency'  => \App\Filters\IdempotencyFilter::class,
        'marketingZapierIngress' => \App\Filters\MarketingZapierIngressFilter::class,
        'paypalWebhook'  => \App\Filters\PayPalWebhookFilter::class,
        // PATCH: observability filters
        'observability' => \App\Filters\ObservabilityFilter::class,
        'jsonException' => \App\Filters\JsonExceptionFilter::class,
        'maintenance'   => \App\Filters\MaintenanceModeFilter::class,
        'login'         => \App\Filters\LoginFilter::class,
        'authcheck'     => \App\Filters\AuthCheckFilter::class,
        'twofactor'     => \App\Filters\TwoFactorFilter::class,
        'apiAdmin'      => \App\Filters\ApiAdminFilter::class,
        'apiUser'       => \App\Filters\AuthCheckFilter::class,
        'csrf'          => \App\Filters\CsrfDebugFilter::class,
        'auth'          => \App\Filters\AuthFilter::class,  
        'cronKey'       => \App\Filters\CronKeyFilter::class,   
        'noStore'       => \App\Filters\NoStoreFilter::class,
        'no-cache'      => \App\Filters\NoCacheFilter::class,
        // 'csp'           => \App\Filters\CspFilter::class,
        
        'cspoff'        => \App\Filters\CspOff::class,
        'securityHeaders' => \App\Filters\SecurityHeadersFilter::class,
        'toolbar'       => DebugToolbar::class,
        'honeypot'      => Honeypot::class,
        'invalidchars'  => InvalidChars::class,
        // 'secureheaders' => SecureHeaders::class,
        // Safe no-op filter to satisfy routes that reference "except"
        'except'        => \App\Filters\ExceptFilter::class,
        'requestLifecycle' => \App\Filters\RequestLifecycleLogger::class,
        'botBlocker'    => \App\Filters\BotBlocker::class,
        'domainfilter' => \App\Filters\DomainFilter::class,
        // Framework filters for $required below (same classes CodeIgniter's base config uses).
        'forcehttps'    => \CodeIgniter\Filters\ForceHTTPS::class,
        'pagecache'     => \CodeIgniter\Filters\PageCache::class,
        'performance'   => \CodeIgniter\Filters\PerformanceMetrics::class,
    ];

    /**
     * Required filters run for every response, including redirects returned by a
     * before filter (login/authcheck), the 404 override and cached pages, which
     * skip the global after filters. The framework defaults are kept; the only
     * addition is securityHeaders (2026-12-05: guest redirects and 404 pages
     * went out without any security headers).
     *
     * @var array{before: list<string>, after: list<string>}
     */
    public array $required = [
        'before' => [
            'forcehttps',
            'pagecache',
        ],
        'after' => [
            'securityHeaders',
            'pagecache',
            'performance',
            'toolbar',
        ],
    ];

    /**
     * List of filter aliases that are always
     * applied before and after every request.
     *
     * @var array<string, array<string, array<string, string>>>|array<string, list<string>>
     */
    public array $globals = [
        'pre_system' => ['domainfilter'],
        'before' => [
            'maintenance' => [
                'except' => [
                    'csp-report',
                    'Maintenance',
                    'Support',
                    'Support/*',
                    'API/*',
                    'api/*',
                    'Management/*',
                    'Ops/*',
                    'chat/*',
                ],
            ],
            // PATCH: request observability
            'botBlocker',
            'requestLifecycle',
            'observability',
            'ratelimit',
            'throttle',
            'sessionRevoked',
            'csrf' => [
                'except' => [
                    'csp-report',
                    'API/*',
                    'api/*',
                    'debugbar*',
                    '_debugbar*',
                    'test-403',
                    'test-404',
                    'test-500',
                    'test-504',
                ],
            ],
            // 'csrf' => [
            //     'except' => [
            //         'register',
            //         'Discord/register',
            //         'Facebook/register',
            //         'Monetized-Content/register',
            //         'ITT/register',
            //         'Solana/register',
            //         'TBI/register',
            //         'Manee/register',
            //         'Twitter/register',
            //         'X/register',
            //         'Budget/Account-Manager',
            //         'Management/Marketing/fetchMissingLogos',
            //         'Investments/Account-Manager',
            //         'Projects/Add',
            //         'API/Alerts/*',
            //         'API/Management/*',
            //         'API/Webhooks/*',
            //         'Management/Users',
            //         'Management/Users/*',
            //         // 'Exchange/Solana/fetchFrontendData',
            //         'activate-account',
            //         'activate-account/*',
            //         'Auth/activate-account',
            //         'Auth/activate-account/*',
            //         'index.php/Exchange/Solana/fetchFrontendData',
            //         'Exchange/Solana/fetchFrontendData',
            //         'index.php/Exchange/Solana/provisionDefaultWallet',
            //         'Exchange/Solana/provisionDefaultWallet',
            //     ],
            // ],
            'authcheck' => [
                'except' => [
                    'csp-report',
                    'login',
                    'register',
                    'register/*',
                    '*/register',
                    '*/register/*',
                    'register/success',
                    'forgot',
                    'reset',
                    'forgot-password',
                    'reset-password',
                    'activate',
                    'activate/*',
                    'health',
                    'healthz',
                    'system/healthz',
                    'system/diag',
                    'status',
                    'landing',
                    'landing/*',
                    'api/health',
                    'API/Health',
                    'API/health',
                    'Auth/forgot-password',
                    'Auth/reset-password',
                    'activate-account',
                    'activate-account/*',
                    'resend-activation',
                    'resend-activate-account',
                    'Auth/activate-account',
                    'Auth/activate-account/*',
                    'auth/provider/*',
                    'auth/provider/*/callback',
                    'Auth/provider/*',
                    'Auth/provider/*/callback',
                    '/Apex/*',
                    '/API/*',
                    '/API/Management/*',
                    '/APIs/*',
                    'About-Us',
                    'Blog',
                    '/Blog/*',
                    'Corporate-Earnings',
                    '/Corporate-Earnings/*',
                    'Economic-Calendar',
                    '/Economic-Calendar/*',
                    'Getting-Started',
                    '/Getting-Started/*',
                    '/How-It-Works',
                    '/How-It-Works/*',
                    // Public marketing URLs (they redirect to How-It-Works).
                    'Features',
                    'Features/*',
                    'pricing',
                    'Pricing',
                    'security',
                    'roadmap',
                    '/Memberships',
                    '/Memberships/*',
                    '/Alerts/Preview/*',
                    '/Preview/*',
                    '/Privacy-Policy',
                    '/Legal/Privacy-Policy',
                    '/Terms-Of-Service',
                    '/Legal/Terms-And-Conditions',
                    'Blog',
                    'Blog/*',
                    'blog',
                    'blog/*',
                    'News',
                    'News/*',
                    'news',
                    'news/*',
                    'Support',
                    'Support/*',
                    'help/account',
                    'help/account/*',
                    '/help/account',
                    '/help/account/*',
                    '/TBI',
                    '/TBI/*',
                    '/Tim',
                    '/Tim/*',
                    '/Discord',
                    '/Discord/*',
                    '/Facebook',
                    
                    '/Facebook/*',
                    '/ITT',
                    '/ITT/*',
                    '/Monetized-Creators',
                    '/Monetized-Creators/*',
                    '/Alicia',
                    '/Alicia/*',
                    '/AnneAlicia',
                    '/AnneAlicia/*',
                    'Projects/Real-Estate',
                    'Projects/Real-Estate/*',
                    'Projects/real-estate',
                    'Projects/real-estate/*',
                    'Real-Estate',
                    'Real-Estate/*',
                    'real-estate',
                    'real-estate/*',
                    '/Projects/Real-Estate',
                    '/Projects/Real-Estate/*',
                    '/Projects/real-estate',
                    '/Projects/real-estate/*',
                    '/Real-Estate',
                    '/Real-Estate/*',
                    '/real-estate',
                    '/real-estate/*',
                    '/Deon',
                    '/Deon/*',
                    '/Dubose',
                    '/Dubose/*',
                    '/Jasmine',
                    '/Jasmine/*',
                    '/Jailin',
                    '/Jailin/*',
                    '/Jeremy',
                    '/Jeremy/*',
                    '/Kristie',
                    '/Kristie/*',
                    '/Ken',
                    '/Ken/*',
                    '/Manee',
                    '/Manee/*',
                    '/MattCardon',
                    '/MattCardon/*',
                    '/MattHill',
                    '/MattHill/*',
                    '/Michael',
                    '/Michael/*',
                    '/LinkedIn',
                    '/LinkedIn/*',
                    '/Support',
                    '/Support/*',
                    '/Twitter',
                    '/Twitter/*',
                    '/X',
                    '/X/*',
                    '/YouTube',
                    '/YouTube/*',
                    '/',
                    'debugbar*',
                    '_debugbar*',
                ],
            ],
            // GTM-020: hold users with 2FA on at the challenge until verified.
            'twofactor',
        ],
        'after' => [
            'toolbar' => [
                'except' => [
                    'register/success',
                    'index.php/register/success',
                    'index.php?debugbar',
                    'debugbar*',
                ],
            ],
            // 'csp' => ['except' => ['API/*', 'assets/*']],
            // GTM-030 security headers + report-only CSP now run from $required['after'].
            'sessionTracker',
            'requestLifecycle',
            'observability',
            'jsonException',
            // 'honeypot',
            // 'secureheaders',
        ],
    ];

    /**
     * List of filter aliases that works on a
     * particular HTTP method (GET, POST, etc.).
     *
     * Example:
     * 'post' => ['foo', 'bar']
     *
     * If you use this, you should disable auto-routing because auto-routing
     * permits any HTTP method to access a controller. Accessing the controller
     * with a method you don't expect could bypass the filter.
     */
    public array $methods = [];

    /**
     * List of filter aliases that should run on any
     * before or after URI patterns.
     *
     * Example:
     * 'isLoggedIn' => ['before' => ['account/*', 'profiles/*']]
     */
    public array $filters = [

        // GTM-027: admin-only write APIs (admin session, or X-Cron-Key / X-Internal-Token).
        'apiAdmin' => [
            'before' => [
                'api/aiops/manual-run',
                'API/CoinVault/approveContribution/*',
                'API/CoinVault/rejectContribution/*',
                'API/CoinVault/approvePayout/*',
                'API/CoinVault/rejectPayout/*',
                'API/Discord/enqueue',
                'API/Discord/broadcast',
                'API/Discord/register-guild-commands',
                'API/Discord/messageHook',
                'API/Discord/webhook',
                'API/Discord/test',
                'API/Discord/purge-dead',
                'API/Management/Chat/*',
                'API/Alerts/addTradeAlert',
                'API/Alerts/createTradeAlert',
                'API/Alerts/createTradeAlert/*',
                'API/Alerts/Alerts/generateAdvisorMediaFromAlert',
                'API/Alerts/Alerts/generateAdvisorMediaFromAlert/*',
                'API/Alerts/hideTradeAlert',
                'API/Alerts/manageTradeAlert',
                'API/Alerts/markAlertAsSentAndSendEmail/*',
                'API/Alerts/processAlerts',
                'API/Alerts/processEmailAlerts',
                'API/Alerts/processTradeAlerts',
                'API/Alerts/processTradeBatch',
                'API/Alerts/sendAlert',
                'API/Alerts/storeMarketingContent',
                'API/Alerts/updateBatchPrices',
                'API/Alerts/updateChartOverride',
                'API/Alerts/updateExchange',
                'API/Alerts/updateTradeAlerts',
                'API/Alerts/generateVoiceoverScript',
                'API/Alerts/generateVoiceoverAndMarketingContent',
                'API/Alerts/generateAndStoreVoiceover',
                'API/Alerts/generateSocialMediaPosts',
                'API/Alerts/postMarketingContentToSocials',
                'API/Alerts/gen-keys',
                'API/Auctions/settle/*',
                'API/Auctions/escrow/*',
                'API/Email/createDraftCampaign',
                'API/Email/scheduleCampaignApi/*',
                'API/Email/deleteCampaign/*',
                'API/Email/sendMassTestCampaign',
                'API/eSports/lockEscrow',
                'API/eSports/cancelEvent',
                'API/eSports/settlePayouts',
                'API/Investments/news',
                'API/Investments/news/*',
                'API/Marketing/Distro/*',
                'API/Wallets/Plaid/Config-Debug',
            ],
        ],
        // GTM-027: signed-in user write APIs (JSON 401 when signed out).
        'apiUser' => [
            'before' => [
                'API/AI/LinkSettings',
                'API/Alerts/generateTradeAlertSummary',
                'API/Alerts/getLatestPrices',
                'API/Alerts/submitTradeAlert',
                'API/Auctions/fmv',
                'API/Auctions/topup',
                'API/eSports/createEvent',
                'API/eSports/joinEvent',
                'API/Investments/validateSymbol',
                'API/Predictions/PlaceOrder',
                'API/Predictions/CancelOrder',
                'API/Wallets/Banking/Update/*',
                'API/Wallets/Credit/Update/*',
                'API/Wallets/Debt/Update/*',
                'API/Wallets/Investments/Update/*',
                'API/Wallets/Crypto/Update/*',
                'API/User/Comments/Add',
                'API/Users/Comments/Add',
            ],
        ],
        'login' => [
            'before' => [
                'Dashboard',
                'Dashboard/*',
                'Account',
                'Account/*',
                'Budget',
                'Budget/*',
                'Investments',
                'Investments/*',
                'Wallets',
                'Wallets/*',
            ],
        ],

        'no-cache' => [
            'after' => [
                'login',
                'logout',
                'auth/*',
                'Auth/*',
                'forgot',
                'forgot-password',
                'reset-password',
                'activate',
                'activate-account',
                'activate-account/*',
                'resend-activation',
                'resend-activate-account',
            ],
        ],
        'cronKey' => [
            'before' => [
                'API/Alerts/fetchEmailAlerts',
                'API/Alerts/distributeAlerts',
                'API/Alerts/sendDiscordAlerts',
                'API/Alerts/processBrokerEmails',
                'API/Alerts/processAllEmails',
                'API/Alerts/fetchEmailsOnly',
                'API/Alerts/sendDiscordAlertsBySymbol',
                'API/Alerts/sendDiscordAlertsBySymbol/*',
            ],
        ],
        'csrf' => [
            'before' => [
                'login',
                'logout',
                'register',
                'register/*',
                '*/register',
                '*/register/*',
                'forgot',
                'forgot-password',
                'reset-password',
                'activate',
                'activate-account',
                'activate-account/*',
                'resend-activation',
                'resend-activate-account',
                'Auth/*',
            ],
            'except' => [
                'API/*',
                'api/*',
                'debugbar*',
                '_debugbar*',
            ],
        ],
    ];
}
