<?php namespace App\Modules\User\Controllers;

use App\Controllers\BaseUserController;

use Config\Services;
use Myth\Auth\Authorization\GroupModel;
use Config\{Auth, SiteSettings, SocialMedia};
use App\Libraries\{MyMIInstitutes, MyMIBudget, MyMIDashboard, MyMIUser};
use App\Models\{AccountsModel, InstitutesModel, BudgetModel, UserModel};
use CodeIgniter\API\ResponseTrait;

#[\AllowDynamicProperties]
class InstitutesController extends BaseUserController
{
    protected $auth;
    protected $helpers = ['auth', 'form', 'url'];
    protected $library;
    protected $session;
    protected $siteSettings;
    protected $institutesModel;
    protected $budgetModel;
    protected $userModel;

    public function initController(\CodeIgniter\HTTP\RequestInterface $request, \CodeIgniter\HTTP\ResponseInterface $response, \Psr\Log\LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->auth = service('authentication');
        $this->session = Services::session();
        $this->siteSettings = config('SiteSettings');
        $this->debug = $this->siteSettings->debug;
        $this->institutesModel = new InstitutesModel();
        $this->budgetModel = new BudgetModel();
        // $this->userModel = new UserModel();
//         $this->MyMIInstitutes = new MyMIInstitutes(); // replaced by BaseController getter
//         $this->MyMIBudget = new MyMIBudget(); // replaced by BaseController getter
//         $this->MyMIDashboard = new MyMIDashboard(); // replaced by BaseController getter
        
    }

    public function commonData(): array
    {
        $this->data = parent::commonData();
        $this->data['siteSettings'] = $this->siteSettings;
        $this->data['beta'] = (string)$this->siteSettings->beta;
        $this->data['uri'] = $this->request->getUri();
        $this->data['userAgent'] = $this->request->getUserAgent();
        $this->data['date'] = $this->siteSettings->date;
        $this->data['time'] = $this->siteSettings->time;
        $this->data['hostTime'] = $this->siteSettings->hostTime;
        $this->data['cuID'] = $this->cuID;
        // Each value used to repeat a full user/budget/dashboard lookup and read
        // keys that are missing for new accounts (500 on the staging crawl).
        $user      = (array) ($this->getMyMIUser()->getUserInformation($this->cuID) ?? []);
        $budget    = (array) ($this->getMyMIBudget()->allUserBudgetInfo($this->cuID) ?? []);
        $dashboard = (array) ($this->getMyMIDashboard()->dashboardInfo($this->cuID) ?? []);
        $solana    = (array) ($this->getMyMIDashboard()->getCryptoAccount($this->cuID, 'Solana') ?? []);
        $this->data['cuRole'] = $user['cuRole'] ?? 4;
        $this->data['cuUserType'] = $user['cuUserType'] ?? '';
        $this->data['cuEmail'] = $user['cuEmail'] ?? '';
        $this->data['cuDisplayName'] = $user['cuDisplayName'] ?? '';
        $this->data['cuUsername'] = $user['cuUsername'] ?? '';
        $this->data['cuNameInitials'] = $user['cuNameInitials'] ?? '';
        $this->data['cuKYC'] = $user['cuKYC'] ?? '';
        $this->data['totalAccountBalance'] = $budget['totalAccountBalance'] ?? null;
        $this->data['totalAccountBalanceFMT'] = $budget['totalAccountBalanceFMT'] ?? null;
        $this->data['cuSolanaDW'] = $solana['accountInfo'] ?? null;
        $this->data['completedGoals'] = $dashboard['progressGoalData']['completions'] ?? null;
        $this->data['pendingGoals'] = $dashboard['progressGoalData']['goals'] ?? null;
        $this->data['promotionalBanners'] = $dashboard['promotionalBanners'] ?? null;
        $this->data['getIncomeYTDSummary'] = $this->budgetModel->getIncomeYTDSummary($this->cuID);
        $this->data['getExpenseYTDSummary'] = $this->budgetModel->getExpenseYTDSummary($this->cuID);
        return $this->data;
}

    /** The library was never assigned (the BaseController getter it points to does not exist). */
    private function institutes(): MyMIInstitutes
    {
        return $this->MyMIInstitutes ??= new MyMIInstitutes();
    }

    public function index()
    {
        $this->data['pageTitle'] = 'Financial Institutions | MyMI Wallet | The Future of Finance';
        $this->commonData();
        $this->data['institutes'] = db_connect()->tableExists('bf_users_financial_institutions')
            ? $this->institutes()->getAllInstitutes()
            : [];
        return $this->renderTheme('App\Modules\User\Views\Institutes\index', $this->data);
    }

    public function register()
    {
        if (strtolower($this->request->getMethod()) == 'post') {
            $instituteData = [
                'user_id' => $this->request->getPost('user_id'),
                'name' => $this->request->getPost('name'),
                'specialty' => $this->request->getPost('specialty'),
                'location' => $this->request->getPost('location'),
                'contact' => $this->request->getPost('contact'),
                'bio' => $this->request->getPost('bio'),
                'certifications' => $this->request->getPost('certifications'),
                'experience' => $this->request->getPost('experience'),
                'fee_structure' => $this->request->getPost('fee_structure')
            ];
            $this->institutes()->registerInstitute($instituteData);
            return redirect()->to('/Institutes');
        }

        $this->data['pageTitle'] = 'Register Financial Institution | MyMI Wallet | The Future of Finance';
        $this->commonData();
        $this->data['users'] = $this->userModel->findAll();
        return $this->renderTheme('App\Modules\User\Views\Institutes\register', $this->data);
    }

    public function view($id)
    {
        $this->data['pageTitle'] = 'View Financial Institution | MyMI Wallet | The Future of Finance';
        $this->commonData();
        $this->data['institute'] = $this->institutes()->getInstitute($id);
        return $this->renderTheme('App\Modules\User\Views\Institutes\view', $this->data);
    }

    public function edit($id)
    {
        if (strtolower($this->request->getMethod()) == 'post') {
            $instituteData = [
                'name' => $this->request->getPost('name'),
                'specialty' => $this->request->getPost('specialty'),
                'location' => $this->request->getPost('location'),
                'contact' => $this->request->getPost('contact'),
                'bio' => $this->request->getPost('bio'),
                'certifications' => $this->request->getPost('certifications'),
                'experience' => $this->request->getPost('experience'),
                'fee_structure' => $this->request->getPost('fee_structure')
            ];
            $this->institutes()->updateInstitute($id, $instituteData);
            return redirect()->to('/Institutes/view/' . $id);
        }

        $this->data['pageTitle'] = 'Edit Financial Institution | MyMI Wallet | The Future of Finance';
        $this->commonData();
        $this->data['institute'] = $this->institutes()->getInstitute($id);
        return $this->renderTheme('App\Modules\User\Views\Institutes\edit', $this->data);
    }

    public function delete($id)
    {
        $this->institutes()->deleteInstitute($id);
        return redirect()->to('/Institutes');
    }

    public function filterBySpecialty($specialty)
    {
        $this->data['pageTitle'] = 'Financial Institutions | MyMI Wallet | The Future of Finance';
        $this->commonData();
        $this->data['institutes'] = $this->institutes()->getInstitutesBySpecialty($specialty);
        return $this->renderTheme('App\Modules\User\Views\Institutes\index', $this->data);
    }
}
?>
