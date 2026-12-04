<?php

namespace App\Modules\Blog\Controllers;

use Config\Services; 
use Config\{SiteSettings, SocialMedia}; 
use App\Models\{MyMIGoldModel, PageSEOModel, SubscribeModel, UserModel};
use App\Libraries\MyMIAnalytics;
use CodeIgniter\API\ResponseTrait;
use App\Controllers\UserController; 

#[\AllowDynamicProperties]
class HowItWorks extends UserController
{
    use ResponseTrait;
    private $myMIAnalytics;
    private $MyMIGoldModel;
    private $pageSEOModel;
    protected $siteSettings;
    private $subscribeModel;
    private $userModel;

    public function initController(\CodeIgniter\HTTP\RequestInterface $request, \CodeIgniter\HTTP\ResponseInterface $response, \Psr\Log\LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        helper(['directory', 'form', 'file', 'url']);

        $this->myMIAnalytics = new MyMIAnalytics();
        // No BaseController getter exists for this name, and the declared
        // property hides __get(), so it must be set here (getCoinValue() on null).
        $this->MyMIGoldModel = new MyMIGoldModel();
        $this->pageSEOModel = new PageSEOModel();
        $this->session = Services::session();
        $this->subscribeModel = new SubscribeModel();
        // $this->userModel = new UserModel();
        $this->siteSettings = config('SiteSettings');
        $cuID = $this->session->get('user_id') ?? 0;
    }

    public function index()
    {
        $uri = $this->request->getUri();
        $content = view('App\Modules\Blog\Views\HowItWorks\index', $this->getViewFileData($uri));
        return $this->renderPage('Home', 'Automated', $content);
    }

    public function DetermineYourFinancialGoals()
    {
        $uri = $this->request->getUri();
        $content = view('App\Modules\Blog\Views\HowItWorks\Determining_Your_Financial_Goals', $this->getViewFileData($uri));
        return $this->renderPage('Home', 'Automated', $content);
    }

    public function MyMIGold() {
        $this->MyMIGoldModel ??= new MyMIGoldModel();
        $getCoinValue = ['current_value' => '0.00'];
        $getInitialCoinValue = null;
        try {
            $getCoinValue = $this->MyMIGoldModel->getCoinValue();
            $getInitialCoinValue = $this->MyMIGoldModel->getInitialCoinValue();
        } catch (\Throwable $e) {
            log_message('error', 'HowItWorks::MyMIGold value fetch failed: {msg}', ['msg' => $e->getMessage()]);
        }

        $uri = $this->request->getUri();

        $viewFileData = [
            'getCoinValue' => $getCoinValue,
            'getInitialCoinValue' => $getInitialCoinValue
        ];
        // Merge site settings with other data
        $data = array_merge($this->getViewFileData($uri), $viewFileData);

        // Pass the structured data array to the view
        $content = view('App\Modules\Blog\Views\HowItWorks\MyMI_Gold', $data);
        return $this->renderPage('Home', 'Automated', $content);
    }

    public function PurchaseMyMIGold() {
        $this->MyMIGoldModel ??= new MyMIGoldModel();
        $getCoinValue = ['current_value' => '0.00'];
        $getInitialCoinValue = null;
        try {
            $getCoinValue = $this->MyMIGoldModel->getCoinValue();
            $getInitialCoinValue = $this->MyMIGoldModel->getInitialCoinValue();
        } catch (\Throwable $e) {
            log_message('error', 'HowItWorks::PurchaseMyMIGold value fetch failed: {msg}', ['msg' => $e->getMessage()]);
        }

        $uri = $this->request->getUri();

        $viewFileData = [
            'getCoinValue' => $getCoinValue,
            'getInitialCoinValue' => $getInitialCoinValue
        ];
        // Merge site settings with other data
        $data = array_merge($this->getViewFileData($uri), $viewFileData);

        // Pass the structured data array to the view
        $content = view('App\Modules\Blog\Views\HowItWorks\Purchase_MyMI_Gold', $data);
        return $this->renderPage('Home', 'Automated', $content);
    }

    public function PersonalBudgeting()
    {
        $uri = $this->request->getUri();
        $content = view('App\Modules\Blog\Views\HowItWorks\Personal_Budgeting', $this->getViewFileData($uri));
        return $this->renderPage('Home', 'Automated', $content);
    }

    // Additional methods...

    private function renderPage($pageName, $pageType, $content)
    {
        $cuID = $this->session->get('user_id') ?? 0;
        $reportingData = $this->getMyMIAnalytics()->reporting($cuID);
        $uri = $this->request->getUri();
        $siteSettings = $this->getSiteSettings();

        $pageTitle = $this->getPageTitle($pageName);
        $seoData = $this->pageSEOModel->getPageSEOByName($pageName);
        $seoData = $this->ensureSEOData($seoData, $pageTitle);

        $viewFileData = [
            'pageType' => $pageType,
            'pageName' => $pageName,
            'pageTitle' => $pageTitle,
            'reportingData' => $reportingData,
            'seoData' => $seoData,
            'cuID' => $cuID,
            'content' => $content,
            'siteSettings' => $this->siteSettings ?? config('SiteSettings'),
            'uri' => $uri,
            'userAgent' => method_exists($this->request, 'getUserAgent') ? $this->request->getUserAgent() : null,
        ];

        // Merge site settings with other data
        $data = array_merge($viewFileData, $siteSettings, [
            // 'addValueHere' => $addValueHere,
        ]);
        return view('themes/public/layouts/index', $data);
    }

    private function getViewFileData($uri)
    {
        $data = [];
        for ($i = 1; $i <= 5; $i++) {
            $data['pageURI' . chr(64 + $i)] = $uri->getTotalSegments() >= $i ? $uri->getSegment($i, '') : '';
        }
        return $data;
    }  

    private function getSiteSettings() {
        $settings = $this->siteSettings;
        return [
            'siteOperations' => $settings->siteOperations,
            'educateOperations' => $settings->educateOperations,
            'budgetOperations' => $settings->budgetOperations,
            'investmentOperations' => $settings->investmentOperations,
            'integrationOperations' => $settings->integrationOperations,
            'newsOperations' => $settings->newsOperations,
            'referralOperations' => $settings->referralOperations,
            'debtOperations' => $settings->debtOperations,
            'retirementOperations' => $settings->retirementOperations,
            'assetOperations' => $settings->assetOperations,
            'exchangeOperations' => $settings->exchangeOperations,
            'marketplaceOperations' => $settings->marketplaceOperations,
            'partnerOperations' => $settings->partnerOperations,
            'bettingOperations' => $settings->bettingOperations
            // Add any additional settings here if needed
        ];
    }

    private function getPageTitle($pageName)
    {
        $thisURL = current_url();
        return str_replace(['/', '-'], [' | ', ' '], $thisURL);
    }
    
    private function ensureSEOData($seoData, $pageTitle)
    {
        if (empty($seoData)) {
            $seoData = [
                'page_name' => $pageTitle,
                'page_title' => $pageTitle,
                'page_url' => current_url(),
                'page_sitemap_url' => base_url('/sitemap.xml'),
                'page_image' => base_url('/assets/images/default-seo-image.png'),
                'meta_description' => 'Default meta description for ' . $pageTitle,
                'meta_keywords' => 'default,keywords,for,' . str_replace(' ', ',', strtolower($pageTitle))
            ];
            
            $this->pageSEOModel->saveOrUpdatePageSEO($seoData);
        }
    
        return $seoData;
    }    

    public function render(string $view, array $data = [], array $options = []): string
    {
        return $this->renderTheme($view, $data);
    }
}
