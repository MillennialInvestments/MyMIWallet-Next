<?php

declare(strict_types=1);

namespace App\Modules\User\Controllers;

use App\Controllers\BaseUserController;
use App\Models\Options\OptionsPositionModel;
use App\Models\Options\OptionsScanCandidateModel;
use App\Services\Options\OptionsScannerEngine;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

#[\AllowDynamicProperties]
class OptionsController extends BaseUserController
{
    private OptionsScanCandidateModel $candidateModel;
    private OptionsPositionModel $positionModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        helper(['directory', 'form', 'file', 'url']);
        $this->candidateModel = new OptionsScanCandidateModel();
        $this->positionModel = new OptionsPositionModel();
    }

    /**
     * Options Opportunity Scanner & Momentum Manager Dashboard.
     */
    public function index()
    {
        // setCurrentUser()/preparePageData() do not exist on this controller (500).
        $data = [
            'pageTitle'  => 'Options Momentum | MyMI Wallet',
            'page_title' => 'MyMI Options Opportunity Scanner & Trade Momentum Manager',
        ];

        $userId = (int) ($this->cuID ?? session('user_id') ?? 0);
        $campaignManager = new \App\Services\Options\OptionsCampaignManager();

        // The options tables come from migration 2026-10-26-000100; show an
        // empty dashboard rather than a 500 where it has not run.
        $db = db_connect();
        $rawPositions = $db->tableExists('bf_options_positions') ? $this->positionModel->getActivePositions($userId) : [];
        $campaigns = [];
        foreach ($rawPositions as $pos) {
            $campaigns[] = $campaignManager->calculateFromPosition($pos);
        }

        $data['activePositions'] = $rawPositions;
        $data['campaigns'] = $campaigns;
        $data['topOpportunities'] = $db->tableExists('bf_options_scan_candidates') ? $this->candidateModel->getTopOpportunities(15) : [];

        return $this->renderTheme('UserModule\Views\Investments\Options_Momentum_Dashboard', $data);
    }
}
