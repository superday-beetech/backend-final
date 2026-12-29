<?php

declare(strict_types=1);

namespace Modules\Procurement\Controllers\API\V1;

use App\Core\ApiController;
use App\Enum\ApiErrorCode;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Modules\Core\Config\DatabaseConnect;
use Modules\Procurement\Services\ProcurementService;
use Modules\Procurement\Services\ProcurementPolicyConfigurationService;
use Throwable;
use RuntimeException;
use InvalidArgumentException;
use Dompdf\Options;
use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class PurchaseApiController extends ApiController
{
    protected $db;

    protected ProcurementService $procurementService;

    public function __construct()
    {
        $dbGroup = config(DatabaseConnect::class);
        $this->db = Database::connect($dbGroup->con);

        $this->procurementService = new ProcurementService();
    }

    /* ------------------------------------------------------------------
     | Helper
     * ----------------------------------------------------------------- */

    /**
     * Adapter error agar seluruh endpoint memakai kontrak ApiController (RFC 9457).
     */
    private function respondError(string $message, int $status): ResponseInterface
    {
        return $this->apiFail(
            ApiErrorCode::fromHttpStatus($status),
            $message,
            statusOverride: $status
        );
    }

    /**
     * Header + item PO, dibatasi tenant. Dipakai bersama oleh detail/create/update/approve
     * agar bentuk response konsisten.
     */
    private function loadOrderDetail(int $id, array $tenant, bool $includeApprovalEvents = false): ?array
    {
        $order = $this->db->table('purchase_orders po')
            ->select([
                'po.*',
                's.name AS supplier_name',
                's.phone AS supplier_phone',
                's.email AS supplier_email',
                's.address AS supplier_address',
            ])
            ->join(
                'suppliers s',
                's.id = po.supplier_id AND s.organization_id = po.organization_id',
                'left'
            )
            ->where('po.id', $id)
            ->where('po.organization_id', $tenant['organization_id'])
            ->where('po.organization_unit_id', $tenant['organization_unit_id'])
            ->where('po.deleted_at', null)
            ->get()
            ->getRowArray();

        if (!$order) {
            return null;
        }

        $items = $this->db->table('purchase_order_items poi')
            ->select([
                'poi.*',
                'p.sku',
                'p.name AS product_name',
                'p.barcode',
                'u.name AS unit_name',
                'u.abbreviation AS unit_abbreviation',
                'pu.is_base',
                'pu.is_purchase_unit',
                'pu.is_sale_unit',
            ])
            ->join(
                'products p',
                'p.id = poi.product_id AND p.organization_id = ' . (int) $tenant['organization_id'],
                'left'
            )
            ->join('units u', 'u.id = poi.unit_id', 'left')
            ->join(
                'product_units pu',
                'pu.product_id = poi.product_id AND pu.unit_id = poi.unit_id',
                'left'
            )
            ->where('poi.purchase_order_id', $id)
            ->orderBy('poi.id', 'ASC')
            ->get()
            ->getResultArray();

        $progress = $this->loadPurchaseOrderItemProgress($id, $tenant);

        $hasRemaining = false;

        foreach ($items as &$item) {
            $itemId = (int) $item['id'];

            $ordered = bcadd(
                (string) $item['quantity'],
                '0',
                4
            );

            $received = bcadd(
                $progress[$itemId]['quantity_received'] ?? '0',
                '0',
                4
            );

            $reserved = bcadd(
                $progress[$itemId]['quantity_reserved'] ?? '0',
                '0',
                4
            );

            $allocated = bcadd($received, $reserved, 4);

            $remaining = bcsub($ordered, $allocated, 4);

            if (bccomp($remaining, '0', 4) < 0) {
                $remaining = '0.0000';
            }

            $item['quantity_received'] = $received;
            $item['quantity_reserved'] = $reserved;
            $item['quantity_remaining'] = $remaining;

            if (bccomp($remaining, '0', 4) > 0) {
                $hasRemaining = true;
            }
        }

        unset($item);

        $allowedStatuses = ['approved', 'ordered', 'partial'];

        $order['can_receive'] =
            in_array($order['status'], $allowedStatuses, true)
            && $hasRemaining;

        $order['items'] = $items;
        if ($includeApprovalEvents) {
            $order['approval_events'] = $this->db->table('purchase_order_approval_events')
                ->where('purchase_order_id', $id)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->orderBy('created_at', 'ASC')
                ->orderBy('id', 'ASC')
                ->get()
                ->getResultArray();

            $currentRound = $this->db->table('purchase_order_workflow_steps')
                ->selectMax('workflow_round', 'current_round')
                ->where('purchase_order_id', $id)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->get()->getRowArray();
            $round = (int) ($currentRound['current_round'] ?? 0);
            $order['workflow_round'] = $round;
            $order['workflow_steps'] = $round > 0
                ? $this->db->table('purchase_order_workflow_steps')
                    ->where('purchase_order_id', $id)
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->where('workflow_round', $round)
                    ->orderBy('step_order', 'ASC')
                    ->get()->getResultArray()
                : [];
            $order['workflow_complete'] = $round > 0
                && count(array_filter(
                    $order['workflow_steps'],
                    static fn (array $step): bool => ($step['status'] ?? null) !== 'approved'
                )) === 0;
        }

        return $order;
    }

    private function loadPurchaseOrderItemProgress(
        int $purchaseOrderId,
        array $tenant
    ): array {
        $rows = $this->db->query(
            <<<'SQL'
        SELECT
            gri.purchase_order_item_id,

            COALESCE(
                SUM(
                    CASE
                        WHEN gr.status = 'posted'
                        THEN gri.quantity_received
                        ELSE 0
                    END
                ),
                0
            ) AS quantity_received,

            COALESCE(
                SUM(
                    CASE
                        WHEN gr.status = 'draft'
                        THEN gri.quantity_received
                        ELSE 0
                    END
                ),
                0
            ) AS quantity_reserved

        FROM goods_receipt_items gri

        INNER JOIN goods_receipts gr
            ON gr.id = gri.goods_receipt_id
           AND gr.organization_id = ?
           AND gr.organization_unit_id = ?
           AND gr.deleted_at IS NULL

        WHERE gr.purchase_order_id = ?

        GROUP BY gri.purchase_order_item_id
        SQL,
            [
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                $purchaseOrderId,
            ]
        )->getResultArray();

        $progress = [];

        foreach ($rows as $row) {
            $progress[(int) $row['purchase_order_item_id']] = [
                'quantity_received' => (string) $row['quantity_received'],
                'quantity_reserved' => (string) $row['quantity_reserved'],
            ];
        }

        return $progress;
    }

    /**
     * GET /api/v1/procurement/purchase-api/policy-configuration
     * Returns editable purchasing policies and values at each supported scope.
     */
    public function policyConfiguration(): ResponseInterface
    {
        try {
            $tenant = $this->procurementService->currentTenant();
            $configuration = (new ProcurementPolicyConfigurationService($this->db))
                ->getConfiguration(
                    (int) $tenant['organization_id'],
                    (int) $tenant['organization_unit_id']
                );

            return $this->apiOk(
                $configuration,
                'Konfigurasi kebijakan Procurement berhasil dimuat.'
            );
        } catch (Throwable $exception) {
            return $this->handleException($exception);
        }
    }

    /* ------------------------------------------------------------------
     | Endpoint
     * ----------------------------------------------------------------- */

    /**
     * GET /purchase-orders
     * Query: search, status, supplier_id, page, per_page
     */
    public function index()
    {
        try {
            $tenant = $this->procurementService->currentTenant();

            $page = max(1, (int) $this->request->getGet('page'));
            $perPage = min(100, max(1, (int) ($this->request->getGet('per_page') ?: 10)));

            $builder = $this->db->table('purchase_orders po')
                ->select(['po.*', 's.name AS supplier_name'])
                ->join('suppliers s', 's.id = po.supplier_id AND s.organization_id = po.organization_id', 'left')
                ->where('po.organization_id', $tenant['organization_id'])
                ->where('po.organization_unit_id', $tenant['organization_unit_id'])
                ->where('po.deleted_at', null);

            $search = trim((string) $this->request->getGet('search'));
            if ($search !== '') {
                $builder->groupStart()
                    ->like('po.order_number', $search)
                    ->orLike('s.name', $search)
                    ->groupEnd();
            }

            $status = trim((string) $this->request->getGet('status'));
            if ($status !== '') {
                if (!preg_match('/^[a-z_]{1,30}$/', $status)) {
                    return $this->respondError('Status tidak valid.', 400);
                }
                $builder->where('po.status', $status);
            }

            $rawSupplierId = $this->request->getGet('supplier_id');
            if ($rawSupplierId !== null && $rawSupplierId !== '') {
                $supplierId = $this->validId($rawSupplierId);
                if ($supplierId === null) {
                    return $this->respondError('supplier_id tidak valid.', 400);
                }
                $builder->where('po.supplier_id', $supplierId);
            }

            $total = (clone $builder)->countAllResults();
            $totalPages = (int) ceil($total / $perPage);

            $orders = $builder
                ->orderBy('po.id', 'DESC')
                ->limit($perPage, ($page - 1) * $perPage)
                ->get()
                ->getResultArray();

            $orders = array_map(function (array $order) use ($tenant): array {
                $detail = $this->loadOrderDetail(
                    (int) $order['id'],
                    $tenant
                );

                $order['can_receive'] = (bool) ($detail['can_receive'] ?? false);

                return $order;
            }, $orders);

            return $this->apiOk(
                [
                    'items'      => $orders,
                    'pagination' => [
                        'page'        => $page,
                        'per_page'    => $perPage,
                        'total'       => $total,
                        'total_pages' => $totalPages,
                        'has_next'    => $page < $totalPages,
                        'has_prev'    => $page > 1,
                    ],
                ],
                'Data Purchase Order berhasil diambil.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengambil data Purchase Order.');
        }
    }

    /**
     * GET /purchase-orders/{id}
     */
    public function detail($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->respondError('ID Purchase Order tidak valid.', 400);
        }

        try {
            $order = $this->loadOrderDetail($id, $this->procurementService->currentTenant(), true);

            if ($order === null) {
                return $this->respondError('Purchase Order tidak ditemukan.', 404);
            }

            return $this->apiOk($order, 'Detail Purchase Order berhasil diambil.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengambil detail Purchase Order.');
        }
    }

    /**
     * GET /purchase-api/number-preview
     */
    public function numberPreview()
    {
        try {
            return $this->apiOk(
                [
                    'order_number' => $this->procurementService
                        ->previewPurchaseNumber(),
                ],
                'Preview nomor Purchase Order berhasil dibuat.'
            );
        } catch (Throwable $e) {
            return $this->handleException(
                $e,
                'Gagal membuat preview nomor Purchase Order.'
            );
        }
    }

    /**
     * POST /purchase-orders
     */
    public function create()
    {
        try {
            $data = $this->getRequestData();
            if ($data === null) {
                return $this->respondError('Payload JSON tidak valid.', 400);
            }

            $userId = $this->procurementService->currentUserId();
            $orderId = $this->procurementService->createPurchaseOrder($data, $userId);

            return $this->apiOk(
                $this->loadOrderDetail($orderId, $this->procurementService->currentTenant(), true),
                'Purchase Order berhasil dibuat.',
                201
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Terjadi kesalahan saat membuat Purchase Order.');
        }
    }

    /**
     * PUT /purchase-orders/{id}
     */
    public function update($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->respondError('ID Purchase Order tidak valid.', 400);
        }

        try {
            $data = $this->getRequestData();
            if ($data === null) {
                return $this->respondError('Payload JSON tidak valid.', 400);
            }

            $userId = $this->procurementService->currentUserId();
            $this->procurementService->updatePurchaseOrder($id, $data, $userId);

            return $this->apiOk(
                $this->loadOrderDetail($id, $this->procurementService->currentTenant()),
                'Purchase Order berhasil diperbarui.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Terjadi kesalahan saat memperbarui Purchase Order.');
        }
    }

    /**
     * GET /purchase-api/workflowConfig
     * Pengaturan workflow PO untuk organisasi/unit aktif.
     */
    public function workflowConfigView()
    {
        try {
            $userId = $this->procurementService->currentUserId();
            if (!service('accessControl')->hasPermission($userId, 'procurement.workflow.manage')) {
                throw \Modules\Core\Exceptions\DomainException::forbidden('Anda tidak memiliki izin mengelola workflow Purchase Order.');
            }

            $tenant = $this->procurementService->currentTenant();
            $config = $this->db->table('purchase_order_workflow_configs')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('is_active', 1)
                ->orderBy('id', 'DESC')
                ->get()->getRowArray();

            $permissions = Database::connect()->table('auth_permissions')
                ->select('name, description')
                ->whereIn('name', [
                    'procurement.purchase-api.review',
                    'procurement.purchase-api.approve',
                    'procurement.purchase-api.final-approve',
                ])
                ->orderBy('name', 'ASC')
                ->get()->getResultArray();

            return $this->apiOk([
                'config' => $config ? [
                    'id' => (int) $config['id'],
                    'workflow_name' => (string) $config['workflow_name'],
                    'steps' => json_decode((string) $config['steps_json'], true) ?: [],
                    'updated_at' => $config['updated_at'],
                ] : [
                    'id' => null,
                    'workflow_name' => 'Default Purchase Order',
                    'steps' => [[
                        'key' => 'final_approve',
                        'label' => 'Persetujuan Akhir',
                        'permission' => 'procurement.purchase-api.approve',
                    ]],
                    'updated_at' => null,
                ],
                'permissions' => $permissions,
            ], 'Konfigurasi workflow Purchase Order berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat konfigurasi workflow Purchase Order.');
        }
    }

    /**
     * POST /purchase-api/workflowConfig
     * Membuat versi konfigurasi baru; snapshot PO yang telah diajukan tidak berubah.
     */
    public function workflowConfigAction()
    {
        try {
            $userId = $this->procurementService->currentUserId();
            if (!service('accessControl')->hasPermission($userId, 'procurement.workflow.manage')) {
                throw \Modules\Core\Exceptions\DomainException::forbidden('Anda tidak memiliki izin mengelola workflow Purchase Order.');
            }

            $payload = $this->getRequestData();
            if (!is_array($payload)) {
                return $this->respondError('Payload konfigurasi workflow tidak valid.', 400);
            }

            $name = trim((string) ($payload['workflow_name'] ?? ''));
            $steps = $payload['steps'] ?? null;
            if ($name === '' || mb_strlen($name) > 120 || !is_array($steps) || count($steps) < 1 || count($steps) > 20) {
                return $this->respondError('Nama workflow dan 1–20 tahap wajib diisi.', 422);
            }

            $allowedKeys = ['review', 'approve', 'final_approve'];
            $allowedPermissions = [
                'procurement.purchase-api.review',
                'procurement.purchase-api.approve',
                'procurement.purchase-api.final-approve',
            ];
            if (($steps[array_key_last($steps)]['key'] ?? null) !== 'final_approve') {
                return $this->respondError('Tahap terakhir wajib berupa Persetujuan Akhir.', 422);
            }

            $permissionDb = Database::connect();
            $normalized = [];
            foreach (array_values($steps) as $index => $step) {
                if (!is_array($step)) {
                    return $this->respondError('Definisi tahap workflow tidak valid.', 422);
                }
                $key = trim((string) ($step['key'] ?? ''));
                $label = trim((string) ($step['label'] ?? ''));
                $permission = trim((string) ($step['permission'] ?? ''));
                if (!in_array($key, $allowedKeys, true)
                    || ($key === 'final_approve' && $index !== count($steps) - 1)
                    || $label === '' || mb_strlen($label) > 120
                    || !in_array($permission, $allowedPermissions, true)) {
                    return $this->respondError('Tahap atau permission workflow tidak valid.', 422);
                }
                $registered = $permissionDb->table('auth_permissions')
                    ->where('name', $permission)->countAllResults() > 0;
                if (!$registered) {
                    return $this->respondError('Permission tahap belum terdaftar pada RBAC: ' . $permission, 422);
                }
                $normalized[] = ['key' => $key, 'label' => $label, 'permission' => $permission];
            }

            $tenant = $this->procurementService->currentTenant();
            $lockName = sprintf(
                'po_wf_%d_%d',
                (int) $tenant['organization_id'],
                (int) $tenant['organization_unit_id']
            );
            $lock = $this->db->query('SELECT GET_LOCK(?, 10) AS acquired', [$lockName])->getRowArray();
            if ((int) ($lock['acquired'] ?? 0) !== 1) {
                throw \Modules\Core\Exceptions\DomainException::conflict(
                    'Workflow PO sedang diperbarui oleh pengguna lain. Silakan coba kembali.'
                );
            }

            try {
                if (!$this->db->transBegin()) {
                    throw new RuntimeException('Tidak dapat memulai transaksi konfigurasi workflow.');
                }
                $deactivated = $this->db->table('purchase_order_workflow_configs')
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->where('is_active', 1)
                    ->update(['is_active' => 0, 'updated_at' => date('Y-m-d H:i:s')]);
                if ($deactivated === false) {
                    throw new RuntimeException('Gagal menonaktifkan konfigurasi workflow sebelumnya.');
                }

                $inserted = $this->db->table('purchase_order_workflow_configs')->insert([
                    'organization_id' => $tenant['organization_id'],
                    'organization_unit_id' => $tenant['organization_unit_id'],
                    'workflow_name' => $name,
                    'steps_json' => json_encode($normalized, JSON_THROW_ON_ERROR),
                    'is_active' => 1,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                if ($inserted === false || !$this->db->transStatus()) {
                    throw new RuntimeException('Gagal menyimpan konfigurasi workflow Purchase Order.');
                }
                $configId = (int) $this->db->insertID();
                if (!$this->db->transCommit()) {
                    throw new RuntimeException('Gagal melakukan commit konfigurasi workflow.');
                }
            } catch (Throwable $e) {
                $this->db->transRollback();
                throw $e;
            } finally {
                $this->db->query('SELECT RELEASE_LOCK(?)', [$lockName]);
            }

            return $this->apiOk([
                'id' => $configId,
                'workflow_name' => $name,
                'steps' => $normalized,
            ], 'Konfigurasi workflow baru berhasil diaktifkan.', 201);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal menyimpan konfigurasi workflow Purchase Order.');
        }
    }

    /**
     * POST /purchase-orders/{id}/approve
     * Transisi pending -> approved setelah diajukan dan diperiksa approver.
     *
     * Pasang filter permission di route (mis. procurement.approve);
     * controller ini tidak mengecek permission sendiri.
     */
    public function approve($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->respondError('ID Purchase Order tidak valid.', 400);
        }

        try {
            $data = $this->getRequestData();
            $expectedStepId = null;
            if (is_array($data) && array_key_exists('workflow_step_id', $data)) {
                $expectedStepId = $this->validId($data['workflow_step_id']);
                if ($expectedStepId === null) {
                    return $this->respondError('ID tahap workflow tidak valid.', 400);
                }
            }

            $userId = $this->procurementService->currentUserId();
            $this->procurementService->approvePurchaseOrder($id, $userId, $expectedStepId);

            return $this->apiOk(
                $this->loadOrderDetail($id, $this->procurementService->currentTenant(), true),
                'Tahap persetujuan Purchase Order berhasil diproses.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Terjadi kesalahan saat menyetujui Purchase Order.');
        }
    }

    /**
     * POST /purchase-orders/{id}/submit
     * Draft/rejected -> pending.
     */
    public function submit($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->respondError('ID Purchase Order tidak valid.', 400);
        }

        try {
            $userId = $this->procurementService->currentUserId();
            $this->procurementService->submitPurchaseOrder($id, $userId);
            return $this->apiOk(
                $this->loadOrderDetail($id, $this->procurementService->currentTenant(), true),
                'Purchase Order berhasil diajukan untuk persetujuan.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengajukan Purchase Order.');
        }
    }

    /**
     * POST /purchase-orders/{id}/reject
     */
    public function reject($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->respondError('ID Purchase Order tidak valid.', 400);
        }

        try {
            $data = $this->getRequestData();
            if (!is_array($data)) {
                return $this->respondError('Payload penolakan tidak valid.', 400);
            }
            $userId = $this->procurementService->currentUserId();
            $this->procurementService->rejectPurchaseOrder(
                $id,
                (string) ($data['reason'] ?? ''),
                $userId
            );
            return $this->apiOk(
                $this->loadOrderDetail($id, $this->procurementService->currentTenant(), true),
                'Purchase Order berhasil ditolak.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal menolak Purchase Order.');
        }
    }

    /**
     * DELETE /purchase-orders/{id}
     */
    /**
     * POST /purchase-orders/{id}/cancel
     */
    public function cancel($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->respondError('ID Purchase Order tidak valid.', 400);
        }
        try {
            $data = $this->getRequestData();
            if (!is_array($data)) {
                return $this->respondError('Payload pembatalan tidak valid.', 400);
            }
            $userId = $this->procurementService->currentUserId();
            $this->procurementService->cancelPurchaseOrder(
                $id,
                (string) ($data['reason'] ?? ''),
                $userId
            );
            return $this->apiOk(
                $this->loadOrderDetail($id, $this->procurementService->currentTenant(), true),
                'Sisa Purchase Order berhasil dibatalkan.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal membatalkan Purchase Order.');
        }
    }

    public function delete($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->respondError('ID Purchase Order tidak valid.', 400);
        }

        try {
            $this->procurementService->deletePurchaseOrder($id);

            return $this->apiOk(null, 'Purchase Order berhasil dihapus.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Terjadi kesalahan saat menghapus Purchase Order.');
        }
    }

    /**
 * GET /purchase-orders/{id}/for-receipt
 *
 * Detail PO untuk form Goods Receipt.
 * Menyertakan quantity_received, quantity_remaining, dan can_receive
 * per item (draft + posted), agar frontend bisa membatasi input
 * dan menentukan PO mana yang masih bisa menerima barang.
 */
    public function purchaseOrderForReceipt($id = null)
    {
        $id = $this->validId($id);

        if ($id === null) {
            return $this->respondError('ID Purchase Order tidak valid.', 400);
        }

        try {
            $result = $this->procurementService->getPurchaseOrderForReceipt($id);

            return $this->apiOk($result, 'Detail Purchase Order untuk penerimaan berhasil diambil.');
        } catch (Throwable $e) {
            return $this->handleException(
                $e,
                'Gagal mengambil detail Purchase Order untuk penerimaan.'
            );
        }
    }



    /**
     * GET /purchase-api/payment-monitoring
     * Ringkasan kewajiban PO dan detail item. Pembayaran invoice dialokasikan
     * secara proporsional ke item berdasarkan nilai total item invoice.
     */
    public function paymentMonitoring()
    {
        try {
            $tenant = $this->procurementService->currentTenant();
            $page = max(1, (int) ($this->request->getGet('page') ?: 1));
            $perPage = min(100, max(1, (int) ($this->request->getGet('per_page') ?: 20)));
            $search = trim((string) ($this->request->getGet('search') ?? ''));
            $supplierId = (int) ($this->request->getGet('supplier_id') ?? 0);
            $orderId = (int) ($this->request->getGet('purchase_order_id') ?? 0);

            $where = 'po.organization_id = ? AND po.organization_unit_id = ? AND po.deleted_at IS NULL';
            $params = [$tenant['organization_id'], $tenant['organization_unit_id']];
            if ($supplierId > 0) {
                $where .= ' AND po.supplier_id = ?';
                $params[] = $supplierId;
            }
            if ($search !== '') {
                $where .= ' AND (po.order_number LIKE ? OR s.name LIKE ?)';
                $params[] = '%' . $search . '%';
                $params[] = '%' . $search . '%';
            }

            $baseSql = "
                SELECT po.id, po.order_number, po.order_date, po.expected_date, po.status AS order_status,
                       po.total_amount AS order_amount, po.supplier_id, s.name AS supplier_name,
                       COALESCE((SELECT SUM(gri.quantity_received * gri.unit_cost)
                           FROM goods_receipts gr INNER JOIN goods_receipt_items gri ON gri.goods_receipt_id = gr.id
                           WHERE gr.purchase_order_id = po.id AND gr.organization_id = po.organization_id
                             AND gr.organization_unit_id = po.organization_unit_id AND gr.status = 'posted'
                             AND gr.deleted_at IS NULL), 0) AS received_amount,
                       COALESCE((SELECT SUM(pri.uninvoiced_quantity_base * (gri.unit_cost / NULLIF(gri.conversion_factor, 0)))
                           FROM purchase_return_items pri
                           INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                           INNER JOIN goods_receipt_items gri ON gri.id = pri.goods_receipt_item_id
                           INNER JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id
                           WHERE gr.purchase_order_id = po.id AND pr.status = 'posted'
                             AND pr.organization_id = po.organization_id
                             AND pr.organization_unit_id = po.organization_unit_id
                             AND gr.organization_id = po.organization_id
                             AND gr.organization_unit_id = po.organization_unit_id), 0) AS uninvoiced_return_amount,
                       COALESCE((SELECT SUM(
                           GREATEST(
                               gri.quantity_base
                               - (SELECT COALESCE(SUM(pira.quantity_base_allocated), 0)
                                    FROM purchase_invoice_receipt_allocations pira
                                    INNER JOIN purchase_invoice_items pii ON pii.id = pira.purchase_invoice_item_id
                                    INNER JOIN purchase_invoices pi ON pi.id = pii.purchase_invoice_id
                                   WHERE pira.goods_receipt_item_id = gri.id
                                     AND pira.organization_id = po.organization_id
                                     AND pira.organization_unit_id = po.organization_unit_id
                                     AND pi.organization_id = po.organization_id
                                     AND pi.organization_unit_id = po.organization_unit_id
                                     AND pi.status = 'posted' AND pi.deleted_at IS NULL)
                               - (SELECT COALESCE(SUM(pri.uninvoiced_quantity_base), 0)
                                    FROM purchase_return_items pri
                                    INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                                   WHERE pri.goods_receipt_item_id = gri.id
                                     AND pr.status = 'posted'
                                     AND pr.organization_id = po.organization_id
                                     AND pr.organization_unit_id = po.organization_unit_id),
                               0
                           ) * (gri.unit_cost / NULLIF(gri.conversion_factor, 0))
                       )
                           FROM goods_receipts gr
                           INNER JOIN goods_receipt_items gri ON gri.goods_receipt_id = gr.id
                           WHERE gr.purchase_order_id = po.id
                             AND gr.organization_id = po.organization_id
                             AND gr.organization_unit_id = po.organization_unit_id
                             AND gr.status = 'posted' AND gr.deleted_at IS NULL), 0) AS unbilled_received_amount,
                       COALESCE((SELECT SUM(pi.total_amount)
                           FROM purchase_invoices pi
                           WHERE pi.purchase_order_id = po.id
                             AND pi.organization_id = po.organization_id
                             AND pi.organization_unit_id = po.organization_unit_id
                             AND pi.status = 'posted' AND pi.deleted_at IS NULL), 0) AS invoiced_amount,
                       COALESCE((SELECT SUM(pra.credit_amount)
                           FROM purchase_return_invoice_allocations pra
                           INNER JOIN purchase_invoices pi ON pi.id = pra.purchase_invoice_id
                           WHERE pi.purchase_order_id = po.id
                             AND pi.organization_id = po.organization_id
                             AND pi.organization_unit_id = po.organization_unit_id
                             AND pi.status = 'posted' AND pi.deleted_at IS NULL
                             AND pra.organization_id = po.organization_id
                             AND pra.organization_unit_id = po.organization_unit_id), 0) AS return_credit_amount,
                       COALESCE((SELECT SUM(
                           CASE WHEN (
                               SELECT COALESCE(SUM(pii2.total_amount), 0)
                               FROM purchase_invoice_items pii2
                               WHERE pii2.purchase_invoice_id = pi.id
                           ) > 0 THEN
                             (SELECT COALESCE(SUM(spa.allocated_amount), 0)
                              FROM supplier_payment_allocations spa
                              WHERE spa.purchase_invoice_id = pi.id
                                AND spa.organization_id = pi.organization_id
                                AND spa.organization_unit_id = pi.organization_unit_id
                                AND spa.voided_at IS NULL)
                             * pii.total_amount / (
                               SELECT COALESCE(SUM(pii2.total_amount), 0)
                               FROM purchase_invoice_items pii2
                               WHERE pii2.purchase_invoice_id = pi.id
                             )
                           ELSE 0 END)
                           FROM purchase_order_items poi
                           INNER JOIN purchase_invoice_items pii ON pii.purchase_order_item_id = poi.id
                           INNER JOIN purchase_invoices pi ON pi.id = pii.purchase_invoice_id
                           WHERE poi.purchase_order_id = po.id AND pi.organization_id = po.organization_id
                             AND pi.organization_unit_id = po.organization_unit_id
                             AND pi.status = 'posted' AND pi.deleted_at IS NULL), 0) AS paid_amount,
                       COALESCE((SELECT SUM(GREATEST(pi.total_amount
                           - (SELECT COALESCE(SUM(spa.allocated_amount), 0)
                              FROM supplier_payment_allocations spa
                              WHERE spa.purchase_invoice_id = pi.id
                                AND spa.organization_id = pi.organization_id
                                AND spa.organization_unit_id = pi.organization_unit_id
                                AND spa.voided_at IS NULL)
                           - (SELECT COALESCE(SUM(pra.credit_amount), 0)
                              FROM purchase_return_invoice_allocations pra
                              WHERE pra.purchase_invoice_id = pi.id
                                AND pra.organization_id = pi.organization_id
                                AND pra.organization_unit_id = pi.organization_unit_id), 0))
                           FROM purchase_invoices pi
                           WHERE pi.purchase_order_id = po.id AND pi.organization_id = po.organization_id
                             AND pi.organization_unit_id = po.organization_unit_id
                             AND pi.status = 'posted' AND pi.deleted_at IS NULL
                             AND pi.due_date IS NOT NULL AND pi.due_date < CURRENT_DATE()), 0) AS overdue_amount
                FROM purchase_orders po
                INNER JOIN suppliers s ON s.id = po.supplier_id AND s.organization_id = po.organization_id
                WHERE {$where}";

            if ($orderId > 0) {
                $orderParams = array_merge($params, [$orderId]);
                $order = $this->db->query($baseSql . ' AND po.id = ? LIMIT 1', $orderParams)->getRowArray();
                if (!$order) {
                    return $this->respondError('Purchase Order tidak ditemukan.', 404);
                }

                $items = $this->db->query(
                    "SELECT poi.id AS purchase_order_item_id, poi.product_id, poi.quantity AS ordered_quantity,
                            poi.unit_cost, poi.subtotal AS ordered_amount, p.sku, p.name AS product_name,
                            u.name AS unit_name,
                            (SELECT GROUP_CONCAT(DISTINCT pi.invoice_number ORDER BY pi.invoice_date SEPARATOR ', ')
                             FROM purchase_invoice_items pii INNER JOIN purchase_invoices pi ON pi.id = pii.purchase_invoice_id
                             WHERE pii.purchase_order_item_id = poi.id AND pi.organization_id = ?
                               AND pi.organization_unit_id = ? AND pi.status = 'posted' AND pi.deleted_at IS NULL) AS invoice_numbers,
                            COALESCE((SELECT SUM(gri.quantity_received)
                                FROM goods_receipt_items gri
                                INNER JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id
                                WHERE gri.purchase_order_item_id = poi.id AND gr.status = 'posted'
                                  AND gr.organization_id = ? AND gr.organization_unit_id = ? AND gr.deleted_at IS NULL), 0) AS received_quantity,
                            COALESCE((SELECT SUM(gri.quantity_received * gri.unit_cost)
                                FROM goods_receipt_items gri
                                INNER JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id
                                WHERE gri.purchase_order_item_id = poi.id AND gr.status = 'posted'
                                  AND gr.organization_id = ? AND gr.organization_unit_id = ? AND gr.deleted_at IS NULL), 0) AS received_amount,
                            COALESCE((SELECT SUM(pri.uninvoiced_quantity_base * (gri.unit_cost / NULLIF(gri.conversion_factor, 0)))
                                FROM purchase_return_items pri
                                INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                                INNER JOIN goods_receipt_items gri ON gri.id = pri.goods_receipt_item_id
                                INNER JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id
                                WHERE gri.purchase_order_item_id = poi.id AND pr.status = 'posted'
                                  AND pr.organization_id = ? AND pr.organization_unit_id = ?
                                  AND gr.organization_id = ? AND gr.organization_unit_id = ?), 0) AS uninvoiced_return_amount,
                            COALESCE((SELECT SUM(
                                GREATEST(
                                    gri.quantity_base
                                    - (SELECT COALESCE(SUM(pira.quantity_base_allocated), 0)
                                         FROM purchase_invoice_receipt_allocations pira
                                         INNER JOIN purchase_invoice_items pii ON pii.id = pira.purchase_invoice_item_id
                                         INNER JOIN purchase_invoices pi ON pi.id = pii.purchase_invoice_id
                                        WHERE pira.goods_receipt_item_id = gri.id
                                          AND pira.organization_id = po.organization_id
                                          AND pira.organization_unit_id = po.organization_unit_id
                                          AND pi.organization_id = po.organization_id
                                          AND pi.organization_unit_id = po.organization_unit_id
                                          AND pi.status = 'posted' AND pi.deleted_at IS NULL)
                                    - (SELECT COALESCE(SUM(pri.uninvoiced_quantity_base), 0)
                                         FROM purchase_return_items pri
                                         INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                                        WHERE pri.goods_receipt_item_id = gri.id
                                          AND pr.status = 'posted'
                                          AND pr.organization_id = po.organization_id
                                          AND pr.organization_unit_id = po.organization_unit_id),
                                    0
                                ) * (gri.unit_cost / NULLIF(gri.conversion_factor, 0))
                            )
                                FROM goods_receipt_items gri
                                INNER JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id
                                WHERE gri.purchase_order_item_id = poi.id
                                  AND gr.organization_id = po.organization_id
                                  AND gr.organization_unit_id = po.organization_unit_id
                                  AND gr.status = 'posted' AND gr.deleted_at IS NULL), 0) AS unbilled_received_amount,
                            COALESCE((SELECT SUM(
                                CASE WHEN invoice_lines.line_total > 0
                                    THEN pi.total_amount * pii.total_amount / invoice_lines.line_total
                                    ELSE 0 END
                            )
                                FROM purchase_invoice_items pii
                                INNER JOIN purchase_invoices pi ON pi.id = pii.purchase_invoice_id
                                INNER JOIN (
                                    SELECT purchase_invoice_id, SUM(total_amount) AS line_total
                                    FROM purchase_invoice_items
                                    GROUP BY purchase_invoice_id
                                ) invoice_lines ON invoice_lines.purchase_invoice_id = pi.id
                                WHERE pii.purchase_order_item_id = poi.id AND pi.organization_id = ?
                                  AND pi.organization_unit_id = ? AND pi.status = 'posted' AND pi.deleted_at IS NULL), 0) AS invoiced_amount,
                            COALESCE((SELECT SUM(pra.credit_amount)
                                FROM purchase_return_invoice_allocations pra
                                INNER JOIN goods_receipt_items gri ON gri.id = pra.goods_receipt_item_id
                                INNER JOIN purchase_invoices pi ON pi.id = pra.purchase_invoice_id
                                WHERE gri.purchase_order_item_id = poi.id
                                  AND pi.organization_id = ? AND pi.organization_unit_id = ?
                                  AND pi.status = 'posted' AND pi.deleted_at IS NULL
                                  AND pra.organization_id = ? AND pra.organization_unit_id = ?), 0) AS return_credit_amount,
                            COALESCE((SELECT SUM(CASE WHEN invoice_lines.line_total > 0 THEN
                                (SELECT COALESCE(SUM(spa.allocated_amount), 0)
                                 FROM supplier_payment_allocations spa
                                 WHERE spa.purchase_invoice_id = pi.id
                                   AND spa.organization_id = pi.organization_id
                                   AND spa.organization_unit_id = pi.organization_unit_id
                                   AND spa.voided_at IS NULL)
                                * pii.total_amount / invoice_lines.line_total ELSE 0 END)
                                FROM purchase_invoice_items pii
                                INNER JOIN purchase_invoices pi ON pi.id = pii.purchase_invoice_id
                                INNER JOIN (
                                    SELECT purchase_invoice_id, SUM(total_amount) AS line_total
                                    FROM purchase_invoice_items
                                    GROUP BY purchase_invoice_id
                                ) invoice_lines ON invoice_lines.purchase_invoice_id = pi.id
                                WHERE pii.purchase_order_item_id = poi.id AND pi.organization_id = ?
                                  AND pi.organization_unit_id = ? AND pi.status = 'posted' AND pi.deleted_at IS NULL), 0) AS paid_amount
                     FROM purchase_order_items poi
                     INNER JOIN purchase_orders po ON po.id = poi.purchase_order_id
                     LEFT JOIN products p ON p.id = poi.product_id
                     LEFT JOIN units u ON u.id = poi.unit_id
                     WHERE poi.purchase_order_id = ? ORDER BY poi.id",
                    [
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                        $orderId,
                    ]
                )->getResultArray();

                foreach ($items as &$item) {
                    $invoiced = (string) $item['invoiced_amount'];
                    $returnCredit = (string) $item['return_credit_amount'];
                    $paid = bccomp((string) $item['paid_amount'], $invoiced, 2) > 0 ? $invoiced : (string) $item['paid_amount'];
                    $item['paid_amount'] = $paid;
                    $netInvoiced = bcsub($invoiced, $returnCredit, 2);
                    if (bccomp($netInvoiced, '0.00', 2) < 0) {
                        $netInvoiced = '0.00';
                    }
                    $item['outstanding_amount'] = bccomp($netInvoiced, $paid, 2) > 0 ? bcsub($netInvoiced, $paid, 2) : '0.00';
                    $item['unbilled_received_amount'] = (string) $item['unbilled_received_amount'];
                    $item['payment_status'] = bccomp($invoiced, '0.00', 2) <= 0
                        ? (bccomp((string) $item['received_amount'], '0.00', 2) > 0 ? 'not_invoiced' : 'not_received')
                        : (bccomp($item['outstanding_amount'], '0.00', 2) <= 0 ? 'paid' : (bccomp($paid, '0.00', 2) <= 0 ? 'unpaid' : 'partial'));
                }
                unset($item);
                $order['items'] = $items;
                $orderPaid = bccomp((string) $order['paid_amount'], (string) $order['invoiced_amount'], 2) > 0
                    ? (string) $order['invoiced_amount'] : (string) $order['paid_amount'];
                $order['paid_amount'] = $orderPaid;
                $netInvoiced = bcsub((string) $order['invoiced_amount'], (string) $order['return_credit_amount'], 2);
                if (bccomp($netInvoiced, '0.00', 2) < 0) {
                    $netInvoiced = '0.00';
                }
                $order['outstanding_amount'] = bccomp($netInvoiced, $orderPaid, 2) > 0
                    ? bcsub($netInvoiced, $orderPaid, 2) : '0.00';
                $order['unbilled_received_amount'] = (string) $order['unbilled_received_amount'];
                $order['payments'] = $this->db->query(
                    "SELECT sp.id, sp.payment_number, sp.payment_date, sp.payment_method,
                            sp.reference_number, pi.invoice_number, spa.allocated_amount, spa.allocation_date
                     FROM supplier_payment_allocations spa
                     INNER JOIN supplier_payments sp ON sp.id = spa.supplier_payment_id
                     INNER JOIN purchase_invoices pi ON pi.id = spa.purchase_invoice_id
                     WHERE pi.purchase_order_id = ? AND pi.organization_id = ?
                       AND pi.organization_unit_id = ? AND pi.status = 'posted' AND pi.deleted_at IS NULL
                       AND spa.organization_id = ? AND spa.organization_unit_id = ? AND spa.voided_at IS NULL
                       AND sp.organization_id = ? AND sp.organization_unit_id = ? AND sp.status = 'posted'
                     ORDER BY spa.allocation_date DESC, spa.id DESC",
                    [
                        $orderId,
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                    ]
                )->getResultArray();
                return $this->apiOk($order, 'Detail monitoring pembayaran PO berhasil dimuat.');
            }

            $countRow = $this->db->query(
                "SELECT COUNT(*) AS total FROM purchase_orders po
                 INNER JOIN suppliers s ON s.id = po.supplier_id AND s.organization_id = po.organization_id
                 WHERE {$where}",
                $params
            )->getRowArray();
            $total = (int) ($countRow['total'] ?? 0);
            $rows = $this->db->query(
                $baseSql . " ORDER BY po.order_date DESC, po.id DESC LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage),
                $params
            )->getResultArray();

            $aggregate = $this->db->query(
                "SELECT COUNT(*) AS total_orders,
                        COALESCE(SUM(m.received_amount), 0) AS received_amount,
                        COALESCE(SUM(m.invoiced_amount), 0) AS invoiced_amount,
                        COALESCE(SUM(m.return_credit_amount), 0) AS return_credit_amount,
                        COALESCE(SUM(m.uninvoiced_return_amount), 0) AS uninvoiced_return_amount,
                        COALESCE(SUM(m.unbilled_received_amount), 0) AS unbilled_received_amount,
                        COALESCE(SUM(m.paid_amount), 0) AS paid_amount,
                        COALESCE(SUM(GREATEST(m.invoiced_amount - m.paid_amount - m.return_credit_amount, 0)), 0) AS outstanding_amount,
                        COALESCE(SUM(m.overdue_amount), 0) AS overdue_amount
                 FROM ({$baseSql}) m",
                $params
            )->getRowArray();
            $summary = [
                'total_orders' => (int) ($aggregate['total_orders'] ?? 0),
                'received_amount' => (string) ($aggregate['received_amount'] ?? '0.00'),
                'invoiced_amount' => (string) ($aggregate['invoiced_amount'] ?? '0.00'),
                'return_credit_amount' => (string) ($aggregate['return_credit_amount'] ?? '0.00'),
                'uninvoiced_return_amount' => (string) ($aggregate['uninvoiced_return_amount'] ?? '0.00'),
                'unbilled_received_amount' => (string) ($aggregate['unbilled_received_amount'] ?? '0.00'),
                'paid_amount' => (string) ($aggregate['paid_amount'] ?? '0.00'),
                'outstanding_amount' => (string) ($aggregate['outstanding_amount'] ?? '0.00'),
                'overdue_amount' => (string) ($aggregate['overdue_amount'] ?? '0.00'),
            ];
            foreach ($rows as &$row) {
                $invoiced = (string) $row['invoiced_amount'];
                $returnCredit = (string) $row['return_credit_amount'];
                $paid = bccomp((string) $row['paid_amount'], $invoiced, 2) > 0 ? $invoiced : (string) $row['paid_amount'];
                $row['paid_amount'] = $paid;
                $netInvoiced = bcsub($invoiced, $returnCredit, 2);
                if (bccomp($netInvoiced, '0.00', 2) < 0) {
                    $netInvoiced = '0.00';
                }
                $row['outstanding_amount'] = bccomp($netInvoiced, $paid, 2) > 0 ? bcsub($netInvoiced, $paid, 2) : '0.00';
                $row['unbilled_received_amount'] = (string) $row['unbilled_received_amount'];
                $row['payment_status'] = bccomp($invoiced, '0.00', 2) <= 0
                    ? (bccomp((string) $row['received_amount'], '0.00', 2) > 0 ? 'not_invoiced' : 'not_received')
                    : (bccomp($row['outstanding_amount'], '0.00', 2) <= 0 ? 'paid' : (bccomp($paid, '0.00', 2) <= 0 ? 'unpaid' : 'partial'));
            }
            unset($row);

            return $this->apiOk([
                'items' => $rows,
                'summary' => $summary,
                'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total,
                    'total_pages' => (int) ceil($total / $perPage)],
                'allocation_method' => 'Pro rata berdasarkan nilai total item invoice; pembayaran yang belum dialokasikan ke invoice tidak dihitung sebagai pembayaran barang.',
            ], 'Monitoring pembelian dan pembayaran supplier berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat monitoring pembayaran supplier.');
        }
    }

    /**
     * Ekspor Purchase Order menggunakan filter daftar yang sama dan cakupan tenant aktif.
     */
    public function exportCsv(): ResponseInterface
    {
        try {
            $data = $this->getPurchaseOrderExportData();
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['LAPORAN PURCHASE ORDER']);
            fputcsv($stream, ['Total Data', $data['total']]);
            fputcsv($stream, ['Dicetak', date('d-m-Y H:i:s')]);
            fputcsv($stream, []);
            $columns = $this->purchaseOrderExportColumns();
            fputcsv($stream, array_column($columns, 'label'));
            foreach ($data['items'] as $item) {
                $row = [];
                foreach ($columns as $column) {
                    $value = $item[$column['field']] ?? '';
                    $row[] = $column['type'] === 'number'
                        ? (float) $value
                        : $this->exportSafeText($value);
                }
                fputcsv($stream, $row);
            }
            rewind($stream);
            $content = (string) stream_get_contents($stream);
            fclose($stream);
            return $this->exportDownload('purchase-order.csv', $content, 'text/csv; charset=UTF-8');
        } catch (Throwable $e) {
            return $this->exportError($e);
        }
    }

    public function exportExcel(): ResponseInterface
    {
        $spreadsheet = null;
        $bufferLevel = ob_get_level();
        try {
            $data = $this->getPurchaseOrderExportData();
            $columns = $this->purchaseOrderExportColumns();
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Purchase Order');
            $lastColumn = Coordinate::stringFromColumnIndex(count($columns));
            $sheet->mergeCells("A1:{$lastColumn}1");
            $sheet->setCellValue('A1', 'LAPORAN PURCHASE ORDER');
            $sheet->mergeCells("A2:{$lastColumn}2");
            $sheet->setCellValue('A2', 'Total Data: ' . $data['total']);
            $sheet->mergeCells("A3:{$lastColumn}3");
            $sheet->setCellValue('A3', 'Dicetak: ' . date('d-m-Y H:i:s'));
            foreach ($columns as $index => $column) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($index + 1) . '5', $column['label']);
            }
            $rowNumber = 6;
            foreach ($data['items'] as $item) {
                foreach ($columns as $index => $column) {
                    $cell = Coordinate::stringFromColumnIndex($index + 1) . $rowNumber;
                    $value = $item[$column['field']] ?? '';
                    if ($column['type'] === 'number') {
                        $sheet->setCellValue($cell, (float) $value);
                    } else {
                        $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                    }
                }
                $rowNumber++;
            }
            $sheet->getStyle("A1:{$lastColumn}5")->getFont()->setBold(true);
            $sheet->freezePane('A6');
            $sheet->setAutoFilter("A5:{$lastColumn}" . max(5, $rowNumber - 1));
            foreach (range(1, count($columns)) as $index) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setAutoSize(true);
            }
            ob_start();
            (new Xlsx($spreadsheet))->save('php://output');
            $content = (string) ob_get_clean();
            return $this->exportDownload('purchase-order.xlsx', $content, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        } catch (Throwable $e) {
            while (ob_get_level() > $bufferLevel) {
                ob_end_clean();
            }
            return $this->exportError($e);
        } finally {
            if ($spreadsheet instanceof Spreadsheet) {
                $spreadsheet->disconnectWorksheets();
            }
        }
    }

    public function exportPdf(): ResponseInterface
    {
        try {
            $data = $this->getPurchaseOrderExportData();
            $columns = $this->purchaseOrderExportColumns();
            $html = '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:8px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #bbb;padding:4px;text-align:left}th{background:#eee}</style></head><body><h1>Laporan Purchase Order</h1>';
            $html .= '<p>Total data: ' . (int) $data['total'] . ' | Dicetak: ' . htmlspecialchars(date('d-m-Y H:i:s'), ENT_QUOTES, 'UTF-8') . '</p><table><thead><tr>';
            foreach ($columns as $column) {
                $html .= '<th>' . htmlspecialchars($column['label'], ENT_QUOTES, 'UTF-8') . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($data['items'] as $item) {
                $html .= '<tr>';
                foreach ($columns as $column) {
                    $value = $item[$column['field']] ?? '';
                    $html .= '<td>' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table></body></html>';
            $options = new Options();
            $options->set('isRemoteEnabled', false);
            $options->set('defaultFont', 'DejaVu Sans');
            $pdf = new Dompdf($options);
            $pdf->loadHtml($html, 'UTF-8');
            $pdf->setPaper('A4', 'landscape');
            $pdf->render();
            return $this->exportDownload('purchase-order.pdf', $pdf->output(), 'application/pdf');
        } catch (Throwable $e) {
            return $this->exportError($e);
        }
    }

    private function getPurchaseOrderExportData(): array
    {
        $tenant = $this->procurementService->currentTenant();

        $builder = $this->db->table('purchase_orders po')
            ->select(['po.*', 's.name AS supplier_name'])
            ->join('suppliers s', 's.id = po.supplier_id AND s.organization_id = po.organization_id', 'left')
            ->where('po.organization_id', $tenant['organization_id'])
            ->where('po.organization_unit_id', $tenant['organization_unit_id'])
            ->where('po.deleted_at', null);

        $search = trim((string) ($this->request->getGet('search') ?? ''));
        if ($search !== '') {
            $builder->groupStart()
                ->like('po.order_number', $search)
                ->orLike('s.name', $search)
                ->groupEnd();
        }

        $status = trim((string) ($this->request->getGet('status') ?? ''));
        if ($status !== '') {
            if (!preg_match('/^[a-z_]{1,30}$/', $status)) {
                throw new InvalidArgumentException('Status Purchase Order tidak valid.');
            }
            $builder->where('po.status', $status);
        }

        $rawSupplierId = $this->request->getGet('supplier_id');
        if ($rawSupplierId !== null && $rawSupplierId !== '') {
            if (!ctype_digit((string) $rawSupplierId) || (int) $rawSupplierId < 1) {
                throw new InvalidArgumentException('supplier_id tidak valid.');
            }
            $builder->where('po.supplier_id', (int) $rawSupplierId);
        }
        $total = (int) (clone $builder)->countAllResults();
        if ($total > 5000) {
            throw new InvalidArgumentException('Hasil ekspor melebihi batas 5.000 baris. Persempit filter terlebih dahulu.');
        }
        $items = $builder->orderBy('po.id', 'DESC')->limit(5001)->get()->getResultArray();
        if (count($items) !== $total) {
            throw new RuntimeException('Jumlah data berubah saat ekspor. Silakan ulangi ekspor.');
        }
        return ['items' => $items, 'total' => $total];
    }

    private function purchaseOrderExportColumns(): array
    {
        return [
            ['label' => 'Nomor PO', 'field' => 'order_number', 'type' => 'text'],
            ['label' => 'Supplier', 'field' => 'supplier_name', 'type' => 'text'],
            ['label' => 'Tanggal PO', 'field' => 'order_date', 'type' => 'text'],
            ['label' => 'Tanggal Diharapkan', 'field' => 'expected_date', 'type' => 'text'],
            ['label' => 'Mode', 'field' => 'purchase_mode', 'type' => 'text'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'text'],
            ['label' => 'Subtotal', 'field' => 'subtotal', 'type' => 'number'],
            ['label' => 'Diskon', 'field' => 'discount_amount', 'type' => 'number'],
            ['label' => 'Pajak', 'field' => 'tax_amount', 'type' => 'number'],
            ['label' => 'Total', 'field' => 'total_amount', 'type' => 'number'],
            ['label' => 'Catatan', 'field' => 'notes', 'type' => 'text'],
        ];
    }

    private function exportSafeText(mixed $value): string
    {
        $text = (string) ($value ?? '');
        return preg_match('/^[\\s]*[=+\\-@]/u', $text) ? "'" . $text : $text;
    }

    private function exportDownload(string $filename, string $content, string $mime): ResponseInterface
    {
        return $this->response->setStatusCode(200)
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($content))
            ->setBody($content);
    }

    private function exportError(Throwable $e): ResponseInterface
    {
        if ($e instanceof InvalidArgumentException) {
            return $this->response->setStatusCode(422)->setJSON([
                'status' => 'error',
                'message' => $e->getMessage(),
            ]);
        }
        log_message('error', '[PurchaseApiController] Export gagal: {message}', ['message' => $e->getMessage()]);
        return $this->response->setStatusCode(500)->setJSON([
            'status' => 'error',
            'message' => 'Gagal mengekspor laporan Purchase Order.',
        ]);
    }


}
