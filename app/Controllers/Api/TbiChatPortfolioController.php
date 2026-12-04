<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use CodeIgniter\Controller;
use App\Libraries\TbiChat\TbiChatPortfolio;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * GET /API/TbiChat/portfolio: the chat member's own totals for the MyMI AI
 * chat on TBI AIOps (Phase 4, read-only). The member id comes from a grant
 * MyMI itself signed from the member's MyMI session when they opened AI Chat
 * (TbiChatPortfolio::grant, MyMI-only key), never from the query string or
 * the chat. Logs ids and reasons only, never amounts.
 */
class TbiChatPortfolioController extends Controller
{
    public function show(): ResponseInterface
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $this->response->setHeader('X-Robots-Tag', 'noindex');
        $portfolio = TbiChatPortfolio::fromEnv();
        if (! $portfolio->enabled()) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'not_found']);
        }
        $now = time();
        $verified = $portfolio->verify($this->request->getHeaderLine('Authorization'), $now);
        if (! $verified['ok']) {
            log_message('notice', 'tbi_chat portfolio refused reason={reason}', ['reason' => $verified['reason']]);

            return $this->response->setStatusCode(401)->setJSON(['ok' => false, 'error' => 'unauthorized']);
        }
        try {
            $exec = Services::dashboardService()->getExecutiveDashboardSummary($verified['user']);
        } catch (Throwable $e) {
            log_message('warning', 'tbi_chat portfolio summary failed user={user}: {err}', ['user' => $verified['user'], 'err' => $e->getMessage()]);

            return $this->response->setStatusCode(503)->setJSON(['ok' => false, 'error' => 'unavailable']);
        }
        log_message('info', 'tbi_chat portfolio read user={user}', ['user' => $verified['user']]);

        return $this->response->setStatusCode(200)->setJSON(TbiChatPortfolio::summarize(is_array($exec) ? $exec : [], $now));
    }
}
