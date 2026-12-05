<?php
namespace App\Modules\ScriptStudio\Controllers;

use App\Controllers\BaseController;
use CodeIgniter\Exceptions\PageNotFoundException;
use App\Modules\ScriptStudio\Libraries\ScriptEngine;
use App\Modules\ScriptStudio\Models\ScriptModel;

class ScriptStudioController extends BaseController
{
    protected ScriptModel $scriptModel;
    protected ScriptEngine $scriptEngine;

    /** @var string[] */
    protected array $platformOptions = [
        'TradingView',
        'ThinkOrSwim',
        'MetaTrader',
        'NinjaTrader',
        'TrendSpider',
        'Custom',
    ];

    /** @var string[] */
    protected array $languageOptions = [
        'PineScript',
        'ThinkScript',
        'MQL4',
        'MQL5',
        'EasyLanguage',
        'JavaScript',
        'Custom',
    ];

    /** @var string[] */
    protected array $logicTypeOptions = ['Study', 'Scanner', 'Strategy'];

    public function initController(\CodeIgniter\HTTP\RequestInterface $request, \CodeIgniter\HTTP\ResponseInterface $response, \Psr\Log\LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        helper(['form', 'text']);
        $this->scriptModel  = new ScriptModel();
        $this->scriptEngine = new ScriptEngine();
    }

    /**
     * Scripts belong to whoever created them. index/edit/update used to list
     * and change every member's scripts, and store() saved created_by from
     * Shield's user_id(), which is null on this site's login (2026-12-05).
     */
    private function currentUserId(): int
    {
        return (int) ($this->resolveCurrentUserId() ?? 0);
    }

    private function tableReady(): bool
    {
        return db_connect()->tableExists('bf_script_studio');
    }

    /** @return array<string, mixed> */
    private function findOwned(int $id): array
    {
        $uid    = $this->currentUserId();
        $script = $uid > 0 && $this->tableReady() ? $this->scriptModel->where('created_by', $uid)->find($id) : null;
        if (! $script) {
            throw PageNotFoundException::forPageNotFound('Script not found');
        }

        return $script;
    }

    /** Your own scripts, or anyone's published ones. @return array<string, mixed> */
    private function findViewable(int $id): array
    {
        $script = $this->tableReady() ? $this->scriptModel->find($id) : null;
        $uid    = $this->currentUserId();
        if (! $script || ((int) ($script['is_published'] ?? 0) !== 1 && ($uid <= 0 || (int) ($script['created_by'] ?? 0) !== $uid))) {
            throw PageNotFoundException::forPageNotFound('Script not found');
        }

        return $script;
    }

    public function index(): string
    {
        $uid     = $this->currentUserId();
        $scripts = $uid > 0 && $this->tableReady()
            ? $this->scriptModel->where('created_by', $uid)->orderBy('created_at', 'desc')->findAll()
            : [];

        return view('App\\Modules\\ScriptStudio\\Views\\index', [
            'scripts'           => $scripts,
            'platformOptions'   => $this->platformOptions,
            'languageOptions'   => $this->languageOptions,
            'logicTypeOptions'  => $this->logicTypeOptions,
        ]);
    }

    public function marketplace(): string
    {
        $scripts = ! $this->tableReady() ? [] : $this->scriptModel
            ->where('is_published', 1)
            ->orderBy('created_at', 'desc')
            ->findAll();

        return view('App\\Modules\\ScriptStudio\\Views\\marketplace', [
            'scripts' => $scripts,
        ]);
    }

    public function create(): string
    {
        return view('App\\Modules\\ScriptStudio\\Views\\create_edit', [
            'platformOptions'  => $this->platformOptions,
            'languageOptions'  => $this->languageOptions,
            'logicTypeOptions' => $this->logicTypeOptions,
            'validation'       => \Config\Services::validation(),
        ]);
    }

    public function store()
    {
        $payload = $this->validateAndFormatInput();
        if ($payload === null) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $uid = $this->currentUserId();
        if ($uid <= 0) {
            return redirect()->to('login');
        }
        $payload['created_by'] = $uid;

        $this->scriptModel->insert($payload);

        return redirect()->to('ScriptStudio')->with('message', 'Script created successfully.');
    }

    public function edit(int $id): string
    {
        $script = $this->findOwned($id);

        return view('App\\Modules\\ScriptStudio\\Views\\create_edit', [
            'script'           => $this->prepareScriptForForm($script),
            'platformOptions'  => $this->platformOptions,
            'languageOptions'  => $this->languageOptions,
            'logicTypeOptions' => $this->logicTypeOptions,
            'validation'       => \Config\Services::validation(),
        ]);
    }

    public function update(int $id)
    {
        $this->findOwned($id);

        $payload = $this->validateAndFormatInput($id);
        if ($payload === null) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $payload['id'] = $id;
        unset($payload['created_by']);
        $this->scriptModel->save($payload);

        return redirect()->to('ScriptStudio')->with('message', 'Script updated successfully.');
    }

    public function preview(int $id): string
    {
        $script = $this->findViewable($id);

        return view('App\\Modules\\ScriptStudio\\Views\\preview_emulator', [
            'script'              => $script,
            'pineScriptExport'    => $this->scriptEngine->convertToPineScript($script['code_raw'] ?? ''),
            'thinkScriptExport'   => $this->scriptEngine->convertToThinkScript($script['code_raw'] ?? ''),
            'documentationHtml'   => $this->scriptEngine->renderMarkdown($script['documentation'] ?? $script['description'] ?? ''),
            'tags'                => $this->scriptEngine->tagsToArray($script['tags'] ?? []),
        ]);
    }

    public function export(int $id, string $format)
    {
        $script = $this->findViewable($id);

        $format = strtolower($format);
        $filename = ($script['slug'] ?? 'script') . '.' . ($format === 'pinescript' ? 'pine' : 'txt');

        if ($format === 'pinescript') {
            $content = $this->scriptEngine->convertToPineScript($script['code_raw'] ?? '');
        } elseif ($format === 'thinkscript') {
            $content = $this->scriptEngine->convertToThinkScript($script['code_raw'] ?? '');
        } else {
            throw PageNotFoundException::forPageNotFound('Export format not supported');
        }

        return $this->response
            ->setContentType('text/plain')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($content);
    }

    protected function validateAndFormatInput(?int $id = null): ?array
    {
        $rules = $this->scriptModel->getRules();

        if (! $this->validate($rules)) {
            return null;
        }

        $data = $this->validator->getValidated();

        $data['slug']          = $this->generateSlug($data['title'], $id);
        $data['tags']          = $this->scriptEngine->normalizeTags($this->request->getPost('tags'));
        $data['code_emulated'] = $this->scriptEngine->buildEmulatedCode($data['language'], $data['code_raw'] ?? '');
        $data['is_published']  = (int) ($this->request->getPost('is_published') ? 1 : 0);
        $price                 = (float) ($this->request->getPost('price') ?? 0);
        $data['price']         = number_format($price, 2, '.', '');
        $data['documentation'] = $this->request->getPost('documentation');

        return $data;
    }

    protected function generateSlug(string $title, ?int $ignoreId = null): string
    {
        $base = url_title($title, '-', true) ?: 'script';
        $slug = $base;
        $counter = 1;

        while ($this->slugExists($slug, $ignoreId)) {
            $slug = $base . '-' . $counter;
            $counter++;
        }

        return $slug;
    }

    protected function slugExists(string $slug, ?int $ignoreId = null): bool
    {
        $builder = $this->scriptModel->builder();
        $builder->where('slug', $slug);
        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }

    protected function prepareScriptForForm(array $script): array
    {
        $script['tags'] = $this->scriptEngine->tagsToString($script['tags'] ?? '');

        return $script;
    }
}