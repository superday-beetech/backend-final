<?php

declare(strict_types=1);

namespace Modules\Master\Controllers\API\V1;

use App\Core\ApiController;
use Modules\Master\Libraries\HtmlRenderer;
use Modules\Master\Libraries\TemplateBindingResolver;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Master\Models\PrintTemplateModel;
use Psr\Log\LoggerInterface;

class PrintTemplatesController extends ApiController
{
    protected $modelName = PrintTemplateModel::class;
    protected $format    = 'json';

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);
    }

    public function index()
    {
        $organizationId = $this->currentOrganizationId();
        if ($organizationId === null) return $this->apiFail('Konteks organisasi aktif tidak ditemukan.', 422);
        $this->ensurePosDefault($organizationId);
        $builder = $this->model
            ->select('id, organization_id, name, type, paper_type, paper_config, design_json, is_default, is_active, created_by, created_at, updated_at')
            ->groupStart()->where('organization_id', $organizationId)->orWhere('organization_id', null)->groupEnd()
            ->where('is_active', 1);
        $type = trim((string) $this->request->getGet('type'));
        if ($type !== '') $builder->where('type', $type);
        $rows = $builder->orderBy('is_default', 'DESC')->orderBy('updated_at', 'DESC')->findAll();
        return $this->respond(['data' => array_map(fn (array $row): array => $this->hydrateRow($row), $rows)]);
    }

    public function show($id = null)
    {
        if ($id === null || ! ctype_digit((string) $id)) {
            return $this->apiFail('ID tidak valid.', 422);
        }
        $row = $this->findVisibleTemplate((int) $id);
        if ($row === null) {
            return $this->apiFail('Template tidak ditemukan.', 404);
        }
        return $this->respond(['data' => $this->hydrateRow($row)]);
    }

    public function create()
    {
        $payload = $this->request->getJSON(true);
        if (! is_array($payload)) {
            return $this->apiFail('Body harus JSON.', 422);
        }

        $allowed = ['name', 'type', 'paper_type', 'paper_config', 'design_json'];
        $payload = array_intersect_key($payload, array_flip($allowed));
        if (isset($payload['paper_type'])) {
            $payload['paper_type'] = strtolower((string) $payload['paper_type']);
        }

        $error = $this->validatePayload($payload);
        if ($error !== null) {
            return $this->apiFail($error, 422);
        }

        $userId = $this->currentUserId();
        if ($userId === null) {
            return $this->apiFail('User tidak terautentikasi.', 401);
        }

        $organizationId = $this->currentOrganizationId();
        if ($organizationId === null) return $this->apiFail('Konteks organisasi aktif tidak ditemukan.', 422);
        $payload = $this->encodeJsonFields($payload);
        $payload['organization_id'] = $organizationId;
        $payload['is_active'] = 1;
        $payload['is_default'] = 0;
        if ($payload['type'] === 'pos' && $payload['paper_type'] === '80mm') {
            $hasDefault = $this->model->where('organization_id', $organizationId)
                ->where('type', 'pos')->where('is_default', 1)->first();
            $payload['is_default'] = $hasDefault === null ? 1 : 0;
        }
        $payload['created_by'] = $userId;
        $payload['updated_by'] = $userId;

        $id = $this->model->insert($payload);
        if ($id === false) {
            return $this->apiFail('Gagal menyimpan template.', 422, ['errors' => $this->model->errors()]);
        }

        $row = $this->findOwnedTemplate((int) $id);
        if ($row === null) {
            return $this->apiFail('Gagal memuat data setelah disimpan.', 500);
        }
        return $this->respondCreated(['data' => $this->hydrateRow($row)]);
    }

    public function update($id = null)
    {
        if ($id === null || ! ctype_digit((string) $id)) {
            return $this->apiFail('ID tidak valid.', 422);
        }
        $existing = $this->findOwnedTemplate((int) $id);
        if ($existing === null) {
            return $this->apiFail('Template tidak ditemukan.', 404);
        }

        $payload = $this->request->getJSON(true);
        if (! is_array($payload)) {
            return $this->apiFail('Body harus JSON.', 422);
        }

        $allowed = ['name', 'type', 'paper_type', 'paper_config', 'design_json'];
        $payload = array_intersect_key($payload, array_flip($allowed));
        if (isset($payload['paper_type'])) {
            $payload['paper_type'] = strtolower((string) $payload['paper_type']);
        }

        $error = $this->validatePayload($payload, true);
        if ($error !== null) {
            return $this->apiFail($error, 422);
        }

        if (!empty($existing['is_default'])) {
            $nextType = strtolower((string) ($payload['type'] ?? $existing['type']));
            $nextPaper = strtolower((string) ($payload['paper_type'] ?? $existing['paper_type']));
            if ($nextType !== 'pos' || $nextPaper !== '80mm') {
                return $this->apiFail('Template default POS harus tetap menggunakan kertas 80mm.', 422);
            }
        }

        $payload = $this->encodeJsonFields($payload);
        $payload['updated_by'] = $this->currentUserId();

        if (! $this->model->update($id, $payload)) {
            return $this->apiFail('Gagal memperbarui template.', 422, ['errors' => $this->model->errors()]);
        }
        $row = $this->findOwnedTemplate((int) $id);
        if ($row === null) {
            return $this->apiFail('Gagal memuat data setelah diperbarui.', 500);
        }
        return $this->respond(['data' => $this->hydrateRow($row)]);
    }

    public function delete($id = null)
    {
        if ($id === null || ! ctype_digit((string) $id)) {
            return $this->apiFail('ID tidak valid.', 422);
        }
        $row = $this->findOwnedTemplate((int) $id);
        if ($row === null) {
            return $this->apiFail('Template tidak ditemukan.', 404);
        }
        if (! $this->model->delete($id)) {
            return $this->apiFail('Gagal menghapus template.', 500);
        }
        return $this->respondDeleted(['data' => ['id' => (int) $id]]);
    }

    /** GET/POST /print-templates/{id}/render */
    public function render($id = null)
    {
        if ($id === null || ! ctype_digit((string) $id)) {
            return $this->apiFail('ID tidak valid.', 422);
        }
        $template = $this->findVisibleTemplate((int) $id);
        if ($template === null) {
            return $this->apiFail('Template tidak ditemukan.', 404);
        }

        $data = $this->request->getJSON(true)['data']
            ?? $this->resolveContextData($this->request->getGet());

        $design = $this->decodeJson($template['design_json'] ?? '{}');
        $paper  = $this->decodeJson($template['paper_config'] ?? '{}');

        if (is_array($design['rows'] ?? null)) {
            $html = (new \Modules\Master\Libraries\ReceiptLayoutRenderer())->render($paper, $design['rows'], $data);
        } elseif (($template['type'] ?? '') === 'label') {
            [$labelPaper, $labelElements] = $this->normalizeLabelDesign($paper, $design);
            $html = (new HtmlRenderer(new TemplateBindingResolver()))->render($labelPaper, $labelElements, $data, $design['logo'] ?? null);
        } else {
            $renderer = new HtmlRenderer(new TemplateBindingResolver());
            $html = $renderer->render($paper, $design['elements'] ?? [], $data, $design['logo'] ?? null);
        }

        return $this->response
            ->setHeader('Content-Type', 'text/html; charset=utf-8')
            ->setBody($html);
    }

    /** GET /print-templates/{id}/render.pdf?inline=1 */
    public function renderPdf($id = null)
    {
        if ($id === null || ! ctype_digit((string) $id)) {
            return $this->apiFail('ID tidak valid.', 422);
        }
        $template = $this->findVisibleTemplate((int) $id);
        if ($template === null) {
            return $this->apiFail('Template tidak ditemukan.', 404);
        }

        $data = $this->request->getJSON(true)['data']
            ?? $this->resolveContextData($this->request->getGet());

        $design = $this->decodeJson($template['design_json'] ?? '{}');
        $paper  = $this->decodeJson($template['paper_config'] ?? '{}');

        if (is_array($design['rows'] ?? null)) {
            $inner = (new \Modules\Master\Libraries\ReceiptLayoutRenderer())->render($paper, $design['rows'], $data);
        } elseif (($template['type'] ?? '') === 'label') {
            [$labelPaper, $labelElements] = $this->normalizeLabelDesign($paper, $design);
            $inner = (new HtmlRenderer(new TemplateBindingResolver()))->render($labelPaper, $labelElements, $data, $design['logo'] ?? null);
        } else {
            $renderer = new HtmlRenderer(new TemplateBindingResolver());
            $inner = $renderer->render($paper, $design['elements'] ?? [], $data);
        }
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8">'
            . '<style>@page { margin: 0; } body { margin: 0; }</style>'
            . '</head><body>' . $inner . '</body></html>';

        $dompdf = new \Dompdf\Dompdf();
        $dompdf->loadHtml($html);
        $paperType = strtolower((string) ($paper['type'] ?? $template['paper_type'] ?? 'a4'));
        if ($paperType === 'custom' && (($template['type'] ?? '') === 'label' || ($paper['unit'] ?? '') === 'px')) {
            $widthPt = max(1.0, (float) ($paper['width'] ?? 378) * 0.75);
            $heightPt = max(1.0, (float) ($paper['height'] ?? 567) * 0.75);
            $dompdf->setPaper([0, 0, $widthPt, $heightPt]);
        } elseif (in_array($paperType, ['custom', 'label'], true)) {
            $widthMm = max(20.0, min(300.0, (float) ($paper['width'] ?? 100)));
            $heightMm = max(20.0, min(1000.0, (float) ($paper['height'] ?? 150)));
            $dompdf->setPaper([0, 0, $widthMm * 72 / 25.4, $heightMm * 72 / 25.4]);
        } elseif (in_array($paperType, ['58mm', '80mm'], true)) {
            $widthMm = $paperType === '58mm' ? 58.0 : 80.0;
            $rowCount = count($design['rows'] ?? []);
            $itemCount = count($data['sale']['items'] ?? $data['items'] ?? []);
            $blockCount = 0;
            foreach (($design['rows'] ?? []) as $row) {
                foreach (($row['columns'] ?? []) as $column) $blockCount += count($column['blocks'] ?? []);
            }
            $heightMm = max(100.0, min(1000.0, 28 + ($rowCount * 8) + ($blockCount * 5) + ($itemCount * 8)));
            $dompdf->setPaper([0, 0, $widthMm * 72 / 25.4, $heightMm * 72 / 25.4]);
        } else {
            $dompdf->setPaper(strtoupper($paperType ?: 'A4'), (string) ($paper['orientation'] ?? 'portrait'));
        }
        $dompdf->render();

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="template-' . $id . '.pdf"')
            ->setBody($dompdf->output());
    }


    /** Set the single POS default for the active organization. */
    public function setDefault($id = null)
    {
        if ($id === null || !ctype_digit((string) $id)) {
            return $this->apiFail('ID tidak valid.', 422);
        }
        $row = $this->findOwnedTemplate((int) $id);
        if ($row === null) {
            return $this->apiFail('Template tidak ditemukan.', 404);
        }
        if ((int) ($row['is_active'] ?? 0) !== 1) {
            return $this->apiFail('Template nonaktif tidak dapat dijadikan default.', 422);
        }
        if (strtolower((string) ($row['type'] ?? '')) !== 'pos' || strtolower((string) ($row['paper_type'] ?? '')) !== '80mm') {
            return $this->apiFail('Default POS wajib menggunakan tipe POS dan kertas standar 80mm.', 422);
        }

        $db = \Config\Database::connect('apps');
        $db->transBegin();
        $db->table('print_templates')
            ->where('organization_id', $this->currentOrganizationId())
            ->where('type', 'pos')
            ->update(['is_default' => 0]);
        $db->table('print_templates')
            ->where('id', (int) $id)
            ->where('organization_id', $this->currentOrganizationId())
            ->update(['is_default' => 1, 'updated_by' => $this->currentUserId(), 'updated_at' => date('Y-m-d H:i:s')]);
        if ($db->transStatus() === false) {
            $db->transRollback();
            return $this->apiFail('Gagal menetapkan template default.', 500);
        }
        $db->transCommit();
        return $this->respond(['data' => $this->findOwnedTemplate((int) $id)]);
    }

    private function ensurePosDefault(int $organizationId): void
    {
        $existing = $this->model->where('organization_id', $organizationId)
            ->where('type', 'pos')->where('paper_type', '80mm')
            ->where('is_default', 1)->first();
        if ($existing !== null && (int) ($existing['is_active'] ?? 0) === 1) return;
        if ($existing !== null) {
            $this->model->update((int) $existing['id'], ['is_default' => 0]);
        }

        $userId = $this->currentUserId();
        if ($userId === null) return;
        $design = [
            'version' => 2,
            'rows' => [[
                'id' => 'default-row',
                'columns' => [[
                    'id' => 'default-column',
                    'blocks' => [
                        ['id' => 'default-logo', 'type' => 'logo', 'label' => 'Logo', 'props' => ['url' => '', 'align' => 'center']],
                        ['id' => 'default-company', 'type' => 'company', 'label' => 'Nama Usaha', 'props' => ['text' => 'ACN', 'align' => 'center', 'bold' => true, 'fontSize' => 16]],
                        ['id' => 'default-divider-1', 'type' => 'divider', 'label' => 'Pemisah', 'props' => ['style' => 'dashed']],
                        ['id' => 'default-sale', 'type' => 'sale_info', 'label' => 'Informasi Transaksi', 'props' => ['align' => 'left']],
                        ['id' => 'default-customer', 'type' => 'customer', 'label' => 'Pelanggan', 'props' => ['align' => 'left']],
                        ['id' => 'default-items', 'type' => 'items_table', 'label' => 'Rincian Barang', 'props' => []],
                        ['id' => 'default-totals', 'type' => 'totals', 'label' => 'Total', 'props' => ['align' => 'right']],
                        ['id' => 'default-barcode', 'type' => 'barcode', 'label' => 'Kode Transaksi', 'props' => ['value' => '', 'binding' => 'sale.sale_number']],
                        ['id' => 'default-divider-2', 'type' => 'divider', 'label' => 'Pemisah', 'props' => ['style' => 'dashed']],
                        ['id' => 'default-footer', 'type' => 'text', 'label' => 'Terima kasih telah berbelanja.', 'props' => ['text' => 'Terima kasih telah berbelanja. Simpan struk ini sebagai bukti transaksi.', 'align' => 'center', 'fontSize' => 10]],
                    ],
                ]],
            ]],
            'paperSettings' => ['size' => '80mm', 'width' => 80, 'padding' => 3],
        ];

        try {
            $inserted = $this->model->insert([
                'organization_id' => $organizationId,
                'name' => 'Struk POS Standar 80mm',
                'type' => 'pos',
                'paper_type' => '80mm',
                'paper_config' => ['type' => '80mm', 'width' => 80, 'padding' => 3, 'orientation' => 'portrait'],
                'design_json' => $design,
                'is_default' => 1,
                'is_active' => 1,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);
            if ($inserted === false) {
                log_message('warning', '[PrintTemplatesController] Failed to seed POS default: ' . json_encode($this->model->errors()));
            }
        } catch (\Throwable $e) {
            // Concurrent first requests may race; the unique key is the final guard.
            $winner = $this->model->where('organization_id', $organizationId)
                ->where('type', 'pos')->where('is_default', 1)->first();
            if ($winner === null) {
                log_message('error', '[PrintTemplatesController] POS default seed failed: ' . $e->getMessage());
            }
        }
    }

    /** Convert label-designer pixel coordinates into the millimetre-based print renderer schema. */
    private function normalizeLabelDesign(array $paper, array $design): array
    {
        $pxToMm = 25.4 / 96;
        $normalizedPaper = [
            'width' => max(1, (float) ($paper['width'] ?? 378) * $pxToMm),
            'height' => max(1, (float) ($paper['height'] ?? 567) * $pxToMm),
            'orientation' => (string) ($paper['orientation'] ?? 'portrait'),
        ];
        $elements = [];
        foreach (($design['elements'] ?? []) as $element) {
            if (!is_array($element)) continue;
            $type = (string) ($element['type'] ?? 'text');
            $props = is_array($element['props'] ?? null) ? $element['props'] : [];
            $renderType = match ($type) {
                'qrcode' => 'qr',
                default => $type,
            };
            $label = match ($type) {
                'text' => (string) ($props['text'] ?? $element['label'] ?? ''),
                'barcode' => (string) ($props['barcodeValue'] ?? ''),
                'qrcode' => (string) ($props['qrValue'] ?? ''),
                default => '',
            };
            $elements[] = [
                'type' => $renderType,
                'x' => (float) ($element['x'] ?? 0) * $pxToMm,
                'y' => (float) ($element['y'] ?? 0) * $pxToMm,
                'width' => max(0.1, (float) ($element['width'] ?? 40) * $pxToMm),
                'height' => max(0.1, (float) ($element['height'] ?? 20) * $pxToMm),
                'rotation' => (float) ($element['rotation'] ?? 0),
                'props' => [
                    'label' => $label,
                    'src' => (string) ($props['url'] ?? ''),
                    'fontSize' => max(5, min(96, (float) ($props['fontSize'] ?? 11) * 0.75)),
                    'fontWeight' => (string) ($props['fontWeight'] ?? 'normal'),
                    'align' => (string) ($props['textAlign'] ?? 'left'),
                    'color' => (string) ($props['color'] ?? '#000000'),
                ],
            ];
        }
        return [$normalizedPaper, $elements];
    }

    private function findVisibleTemplate(int $id): ?array
    {
        $organizationId = $this->currentOrganizationId();
        if ($organizationId === null) return null;
        return $this->model->groupStart()
            ->where('organization_id', $organizationId)
            ->orWhere('organization_id', null)
            ->groupEnd()->where('id', $id)->where('is_active', 1)->first();
    }

    private function findOwnedTemplate(int $id): ?array
    {
        $organizationId = $this->currentOrganizationId();
        if ($organizationId === null) return null;
        return $this->model->where('id', $id)->where('organization_id', $organizationId)->first();
    }

    private function currentOrganizationId(): ?int
    {
        $userId = $this->currentUserId();
        if ($userId === null) return null;
        $context = (new \Modules\Core\Services\OrganizationContextResolver())->resolve($userId);
        $id = (int) ($context['organization_id'] ?? $context['organization']['id'] ?? 0);
        return $id > 0 ? $id : null;
    }

    // ---------- helpers ----------
    private function hydrateRow(array $row): array
    {
        $row['paper_config'] = $this->decodeJson($row['paper_config'] ?? null);
        $row['design_json']  = $this->decodeJson($row['design_json'] ?? null);
        return $row;
    }
    private function encodeJsonFields(array $p): array
    {
        foreach (['paper_config', 'design_json'] as $f) {
            if (array_key_exists($f, $p) && (is_array($p[$f]) || is_object($p[$f]))) {
                $p[$f] = json_encode($p[$f], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        return $p;
    }
    private function validatePayload(array $p, bool $partial = false): ?string
    {
        $required = $partial ? [] : ['name', 'type', 'paper_type', 'paper_config', 'design_json'];
        foreach ($required as $f) {
            if (! array_key_exists($f, $p) || $p[$f] === '' || $p[$f] === null) {
                return "Field '{$f}' wajib diisi.";
            }
        }
        if (
            array_key_exists('paper_type', $p) && $p['paper_type'] !== null
            && ! in_array($p['paper_type'], ['a4', 'a5', '58mm', '80mm', 'custom'], true)
        ) {
            return "paper_type harus salah satu: a4, a5, 58mm, 80mm, custom.";
        }
        foreach (['paper_config', 'design_json'] as $jf) {
            if (! array_key_exists($jf, $p)) continue;
            $v = $p[$jf];
            if ($v === null || $v === '') {
                if (! $partial) return "Field '{$jf}' wajib diisi.";
                continue;
            }
            if (is_string($v)) {
                json_decode($v, true);
                if (json_last_error() !== JSON_ERROR_NONE) return "Field '{$jf}' bukan JSON valid.";
                if (strlen($v) > 1048576) return "Field '{$jf}' maksimal 1 MB.";
                $v = json_decode($v, true);
            } elseif (!is_array($v) && !is_object($v)) {
                return "Field '{$jf}' harus object/array atau string JSON.";
            }
            if ($jf === 'design_json' && is_array($v) && array_key_exists('elements', $v)) {
                $elements = $v['elements'];
                if (!is_array($elements) || count($elements) > 500) return 'Desain label maksimal 500 elemen.';
                $allowedElements = ['text', 'barcode', 'qrcode', 'image'];
                foreach ($elements as $element) {
                    if (!is_array($element) || !in_array($element['type'] ?? '', $allowedElements, true)) {
                        return 'Tipe elemen label tidak valid.';
                    }
                    if (!is_array($element['props'] ?? [])) return 'Properti elemen label tidak valid.';
                    foreach (['x', 'y', 'width', 'height', 'rotation'] as $dimension) {
                        if (!isset($element[$dimension]) || !is_numeric($element[$dimension]) || !is_finite((float) $element[$dimension])) {
                            return "Dimensi '{$dimension}' pada elemen label harus berupa angka valid.";
                        }
                    }
                    if ((float) $element['width'] <= 0 || (float) $element['height'] <= 0
                        || (float) $element['width'] > 3000 || (float) $element['height'] > 3000
                        || abs((float) $element['x']) > 10000 || abs((float) $element['y']) > 10000) {
                        return 'Ukuran atau posisi elemen label berada di luar batas.';
                    }
                }
            }
            if (($p['type'] ?? '') === 'label' && $jf === 'design_json'
                && (!is_array($v) || !array_key_exists('elements', $v))) {
                return 'Template label harus memiliki daftar elements.';
            }
            if ($jf === 'design_json' && is_array($v) && array_key_exists('rows', $v)) {
                $rows = $v['rows'];
                if (!is_array($rows) || count($rows) < 1 || count($rows) > 100) return 'Desain struk harus memiliki 1 sampai 100 baris.';
                $allowedBlocks = ['company', 'logo', 'divider', 'sale_info', 'customer', 'items_table', 'totals', 'barcode', 'qr_code', 'spacer', 'text'];
                foreach ($rows as $row) {
                    if (!is_array($row) || !is_array($row['columns'] ?? null) || count($row['columns']) < 1 || count($row['columns']) > 3) return 'Setiap baris harus memiliki 1 sampai 3 kolom.';
                    foreach ($row['columns'] as $column) {
                        if (!is_array($column) || !is_array($column['blocks'] ?? null) || count($column['blocks']) > 100) return 'Struktur blok template tidak valid.';
                        foreach ($column['blocks'] as $block) {
                            if (!is_array($block) || !in_array($block['type'] ?? '', $allowedBlocks, true) || !is_array($block['props'] ?? [])) return 'Tipe atau properti blok template tidak valid.';
                        }
                    }
                }
            }
        }
        return null;
    }
    private function decodeJson($v)
    {
        if (is_string($v) && $v !== '') {
            $d = json_decode($v, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $d;
            }
        }
        return $v;
    }
    private function currentUserId(): ?int
    {
        $user = auth()->user();
        return $user?->id;
    }
    private function resolveContextData(array $query): array
    {
        if (empty($query['sale_id'])) return [];
        $userId = $this->currentUserId();
        if ($userId === null) return [];
        try {
            $sale = \Modules\Sales\Services\SalesServiceFactory::build()
                ->getSaleDetail((int) $query['sale_id'], $userId);
            if (!is_array($sale)) return [];
            return ['sale' => $sale, 'items' => $sale['items'] ?? []];
        } catch (\Throwable $e) {
            log_message('warning', '[PrintTemplatesController] Failed to resolve POS sale context: ' . $e->getMessage());
            return [];
        }
    }
}
