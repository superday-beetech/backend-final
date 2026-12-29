<?php

declare(strict_types=1);

namespace Modules\Procurement\Services;

use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\Database;
use DateTime;
use DateTimeImmutable;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Exceptions\DomainException;
use Modules\Core\Services\OrganizationContextService;
use Modules\Core\Services\Notifications\NotificationService;
use Modules\Master\Models\ProductModel;
use Modules\Master\Models\SupplierModel;
use Modules\Master\Services\ProductUnitService;
use Modules\Procurement\Models\GoodsReceiptItemModel;
use Modules\Procurement\Models\GoodsReceiptModel;
use Modules\Procurement\Models\PurchaseOrderItemModel;
use Modules\Procurement\Models\PurchaseOrderModel;
use Modules\Procurement\Services\ProcurementPolicyConfigurationService;
use RuntimeException;
use Throwable;

/**
 * Catatan arsitektur:
 * - Semua kegagalan bisnis memakai Modules\Core\Exceptions\DomainException
 *   (pesan aman ke client, diproses ApiController::handleException()).
 * - Exception lain (DB/bug) tidak pernah dikirim ke client.
 * - Nilai uang/qty dihitung dengan bcmath (string), bukan float.
 * - Pastikan semua model di bawah memakai DB group yang SAMA dengan $this->db,
 *   supaya transaksi benar-benar mencakup seluruh query.
 */
class ProcurementService
{
    private const MAX_ITEMS   = 200;
    private const QTY_SCALE   = 3;
    private const COST_SCALE  = 2;
    private const MONEY_SCALE = 2;

    protected $db;

    protected SupplierModel $supplierModel;
    protected ProductModel $productModel;
    protected ProductUnitService $productUnitService;
    protected PurchaseOrderModel $purchaseOrderModel;
    protected PurchaseOrderItemModel $purchaseOrderItemModel;
    protected GoodsReceiptModel $goodsReceiptModel;
    protected GoodsReceiptItemModel $goodsReceiptItemModel;

    protected DatabaseConnect $dbGroup;
    private ?array $tenantContext = null;
    private ?array $resolvedProcurementPolicy = null;

    public function __construct()
    {
        $this->dbGroup = config(DatabaseConnect::class);
        $this->db = Database::connect($this->dbGroup->con);

        $this->supplierModel = new SupplierModel();
        $this->productModel = new ProductModel();
        $this->productUnitService = new ProductUnitService();

        $this->purchaseOrderModel = new PurchaseOrderModel();
        $this->purchaseOrderItemModel = new PurchaseOrderItemModel();
        $this->goodsReceiptModel = new GoodsReceiptModel();
        $this->goodsReceiptItemModel = new GoodsReceiptItemModel();
    }

    /* ------------------------------------------------------------------
     | Konteks user & tenant (public agar controller memakai sumber yang sama)
     * ----------------------------------------------------------------- */

    public function currentUserId(): int
    {
        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);

        if ($userId < 1) {
            throw DomainException::unauthorized('User tidak terautentikasi.');
        }

        return $userId;
    }

    /**
     * @return array{organization_id:int, organization_unit_id:int}
     */
    public function currentTenant(): array
    {
        if ($this->tenantContext !== null) {
            return $this->tenantContext;
        }

        $context = (new OrganizationContextService())->getCurrentContext($this->currentUserId());
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);

        if ($organizationId < 1 || $unitId < 1) {
            throw DomainException::forbidden('Konteks organisasi dan unit aktif wajib dipilih.');
        }

        return $this->tenantContext = [
            'organization_id'      => $organizationId,
            'organization_unit_id' => $unitId,
        ];
    }


    public function previewGoodsReceiptNumber(): string
    {
        $tenant = $this->currentTenant();

        $context = (new OrganizationContextService())
            ->getCurrentContext($this->currentUserId());

        $locationCode = strtoupper(trim(
            (string) ($context['unit']['code'] ?? '')
        ));

        if ($locationCode === '') {
            throw DomainException::forbidden(
                'Kode unit aktif belum tersedia.'
            );
        }
        $documentNumberService = service('DocumentNumberService');

        return  $documentNumberService->preview(
            'good_receipt',
            $locationCode,
            $tenant['organization_id'],
            $tenant['organization_unit_id']
        );
    }


    /**
     * Preview nomor PO otomatis. Menggabungkan counter dengan nomor historis
     * agar preview tidak kembali ke 000001 saat counter belum ada/tertinggal.
     */
    public function previewPurchaseNumber(): string
    {
        $tenant = $this->currentTenant();
        $context = (new OrganizationContextService())
            ->getCurrentContext($this->currentUserId());

        $locationCode = strtoupper(trim(
            (string) ($context['unit']['code'] ?? '')
        ));
        $locationCode = preg_replace('/[^A-Z0-9]/', '', $locationCode) ?? '';

        if ($locationCode === '') {
            throw DomainException::forbidden('Kode unit aktif belum tersedia.');
        }

        $preview = service('DocumentNumberService')->preview(
            'purchase_order',
            $locationCode,
            $tenant['organization_id'],
            $tenant['organization_unit_id']
        );

        if (preg_match('/^(.*-)([0-9]{6})$/', $preview, $matches) !== 1) {
            throw new RuntimeException('Format preview nomor Purchase Order tidak valid.');
        }

        $numberPrefix = $matches[1];
        $counterNext = (int) $matches[2];

        // Query tetap menghitung nomor dari PO soft-deleted agar tidak dipakai ulang.
        $rows = $this->db->table('purchase_orders')
            ->select('order_number')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->like('order_number', $numberPrefix, 'after')
            ->get()
            ->getResultArray();

        $maxSequence = 0;
        $pattern = '/^' . preg_quote($numberPrefix, '/') . '([0-9]{6})$/';

        foreach ($rows as $row) {
            $number = (string) ($row['order_number'] ?? '');
            if (preg_match($pattern, $number, $sequence) === 1) {
                $maxSequence = max($maxSequence, (int) $sequence[1]);
            }
        }

        $nextNumber = max($counterNext, $maxSequence + 1);

        if ($nextNumber > 999999) {
            throw DomainException::conflict('Batas nomor Purchase Order harian telah tercapai.');
        }

        return $numberPrefix . sprintf('%06d', $nextNumber);
    }


    /* ------------------------------------------------------------------
     | Use case
     * ----------------------------------------------------------------- */

    public function createPurchaseOrder(array $data, int $userId): int
    {
        $data = $this->validatePurchaseOrder($data);
        $tenant = $this->currentTenant();

        return $this->transactional(function () use ($data, $tenant, $userId): int {
            $orderNumber = $data['order_number'];

            $context = (new OrganizationContextService())
                ->getCurrentContext($userId);

            $locationCode = strtoupper(trim(
                (string) ($context['unit']['code'] ?? '')
            ));
            $locationCode = preg_replace('/[^A-Z0-9]/', '', $locationCode) ?? '';

            if ($locationCode !== '') {
                // Kunci counter untuk menyerialkan PO manual dan otomatis pada scope yang sama.
                $this->synchronizePurchaseOrderCounter($tenant, $locationCode);
            }

            if ($data['number_mode'] === 'auto') {
                if ($locationCode === '') {
                    throw DomainException::forbidden('Kode unit aktif belum tersedia.');
                }

                $orderNumber = service('DocumentNumberService')->next(
                    'purchase_order',
                    $locationCode,
                    $tenant['organization_id'],
                    $tenant['organization_unit_id']
                );
            }

            $this->assertOrderNumberAvailable($orderNumber, $tenant);
            $this->assertSupplierExists($data['supplier_id'], $tenant);
            $calc = $this->buildLines($data, $tenant);

            $orderId = $this->purchaseOrderModel->insert([
                'order_number'         => $orderNumber,
                'organization_id'      => $tenant['organization_id'],
                'organization_unit_id' => $tenant['organization_unit_id'],
                'supplier_id'          => $data['supplier_id'],
                'purchase_mode'        => $data['purchase_mode'] ?? 'delivery',
                'order_date'           => $data['order_date'],
                'expected_date'        => $data['expected_date'],
                'status'               => 'draft',
                'subtotal'             => $calc['subtotal'],
                'discount_amount'      => $calc['discount_amount'],
                'tax_amount'           => $calc['tax_amount'],
                'total_amount'         => $calc['total_amount'],
                'notes'                => $data['notes'],
                'created_by'           => $userId,
                'updated_by'           => $userId,
            ]);

            if (!$orderId) {
                $this->failWrite('Gagal menyimpan Purchase Order.');
            }

            $this->insertLines((int) $orderId, $calc['lines']);

            return (int) $orderId;
        });
    }

    /**
     * Menyamakan counter PO dengan nomor yang sudah pernah dipakai pada tanggal aktif.
     * Baris soft-deleted tetap dihitung agar nomor tidak pernah dipakai ulang.
     * Upsert pada unique scope counter menjadi titik serialisasi antar-request.
     */
    private function synchronizePurchaseOrderCounter(array $tenant, string $locationCode): void
    {
        $now = new DateTimeImmutable('now');
        $dateKey = $now->format('Ymd');
        $timestamp = $now->format('Y-m-d H:i:s');

        $type = $this->db->table('document_number_types')
            ->select('prefix')
            ->where('document_type', 'purchase_order')
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        $prefix = strtoupper(trim((string) ($type['prefix'] ?? '')));

        // Mode manual tetap boleh dipakai meskipun konfigurasi nomor otomatis belum aktif.
        // Untuk mode otomatis, DocumentNumberService::next() akan menolak konfigurasi yang hilang.
        if ($prefix === '') {
            return;
        }

        // Pastikan row counter ada, lalu kunci sebelum membaca nomor historis.
        // Semua create PO (manual maupun otomatis) melewati lock ini.
        $scope = [
            'document_type'        => 'purchase_order',
            'date_key'             => $dateKey,
            'organization_id'      => $tenant['organization_id'],
            'organization_unit_id' => $tenant['organization_unit_id'],
            'location_code'        => '',
        ];

        $ensure = $this->db->query(
            'INSERT INTO document_number_counters
                (
                    document_type,
                    date_key,
                    organization_id,
                    organization_unit_id,
                    location_code,
                    next_number,
                    created_at,
                    updated_at
                )
             VALUES (?, ?, ?, ?, ?, 1, ?, ?)
             ON DUPLICATE KEY UPDATE updated_at = updated_at',
            [
                $scope['document_type'],
                $scope['date_key'],
                $scope['organization_id'],
                $scope['organization_unit_id'],
                $scope['location_code'],
                $timestamp,
                $timestamp,
            ]
        );

        if ($ensure === false) {
            throw new RuntimeException('Gagal menyiapkan counter Purchase Order.');
        }

        $counter = $this->db->query(
            'SELECT next_number
             FROM document_number_counters
             WHERE document_type = ?
               AND date_key = ?
               AND organization_id = ?
               AND organization_unit_id = ?
               AND location_code = ?
             FOR UPDATE',
            [
                $scope['document_type'],
                $scope['date_key'],
                $scope['organization_id'],
                $scope['organization_unit_id'],
                $scope['location_code'],
            ]
        );

        if ($counter === false || $counter->getRowArray() === null) {
            throw new RuntimeException('Counter Purchase Order gagal dikunci.');
        }

        $numberPrefix = sprintf('%s-%s-%s-', $prefix, $locationCode, $dateKey);

        // Tidak memfilter deleted_at: nomor PO terhapus tetap dianggap pernah dipakai.
        $rows = $this->db->table('purchase_orders')
            ->select('order_number')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->like('order_number', $numberPrefix, 'after')
            ->get()
            ->getResultArray();

        $maxSequence = 0;
        $pattern = '/^' . preg_quote($numberPrefix, '/') . '([0-9]{6})$/';

        foreach ($rows as $row) {
            $number = (string) ($row['order_number'] ?? '');

            if (preg_match($pattern, $number, $matches) === 1) {
                $maxSequence = max($maxSequence, (int) $matches[1]);
            }
        }

        if ($maxSequence >= 999999) {
            throw DomainException::conflict('Batas nomor Purchase Order harian telah tercapai.');
        }

        $update = $this->db->query(
            'UPDATE document_number_counters
             SET next_number = GREATEST(next_number, ?), updated_at = ?
             WHERE document_type = ?
               AND date_key = ?
               AND organization_id = ?
               AND organization_unit_id = ?
               AND location_code = ?',
            [
                $maxSequence + 1,
                $timestamp,
                $scope['document_type'],
                $scope['date_key'],
                $scope['organization_id'],
                $scope['organization_unit_id'],
                $scope['location_code'],
            ]
        );

        if ($update === false) {
            throw new RuntimeException('Gagal menyelaraskan counter Purchase Order.');
        }
    }

    /**
     * Hanya PO draft tanpa Goods Receipt yang dapat diubah.
     */
    public function updatePurchaseOrder(int $orderId, array $data, int $userId): bool
    {
        $data = $this->validatePurchaseOrder($data);
        $tenant = $this->currentTenant();

        if ($data['number_mode'] !== 'manual') {
            throw DomainException::validation('Nomor Purchase Order saat edit harus menggunakan mode manual.');
        }

        return $this->transactional(function () use ($orderId, $data, $tenant, $userId): bool {
            // Urutan lock global: header PO -> item PO.
            $order = $this->lockOrder($orderId, $tenant);
            $this->assertDraft($order, 'diubah');
            $this->lockItems($orderId);
            $this->assertNoReceipt($orderId, $tenant, 'diubah');

            $this->assertOrderNumberAvailable($data['order_number'], $tenant, $orderId);
            $this->assertSupplierExists($data['supplier_id'], $tenant);
            $calc = $this->buildLines($data, $tenant);

            $updated = $this->purchaseOrderModel->update($orderId, [
                'order_number'    => $data['order_number'],
                'supplier_id'     => $data['supplier_id'],
                'order_date'      => $data['order_date'],
                'expected_date'   => $data['expected_date'],
                'purchase_mode'   => $data['purchase_mode'] ?? ($order['purchase_mode'] ?? 'delivery'),
                'subtotal'        => $calc['subtotal'],
                'discount_amount' => $calc['discount_amount'],
                'tax_amount'      => $calc['tax_amount'],
                'total_amount'    => $calc['total_amount'],
                'notes'           => $data['notes'],
                'updated_by'      => $userId,
            ]);

            if ($updated === false) {
                $this->failWrite('Gagal memperbarui Purchase Order.');
            }

            // Ganti seluruh detail dengan data terbaru.
            $this->db->table('purchase_order_items')
                ->where('purchase_order_id', $orderId)
                ->delete();

            $this->insertLines($orderId, $calc['lines']);

            return true;
        });
    }

    /**
     * Ajukan PO untuk persetujuan. PO draft dan rejected dapat diajukan.
     */
    /**
     * Start a new immutable workflow round from the active unit configuration.
     * Each stage snapshots its required RBAC permission and enforces it before transition.
     */
    public function submitPurchaseOrder(int $orderId, int $userId): bool
    {
        $tenant = $this->currentTenant();
        $this->assertPurchaseOrderPermission($userId, 'procurement.purchase-api.submit');

        return $this->transactional(function () use ($orderId, $userId, $tenant): bool {
            $order = $this->lockOrder($orderId, $tenant);
            $fromStatus = (string) ($order['status'] ?? '');

            if (!in_array($fromStatus, ['draft', 'rejected'], true)) {
                throw DomainException::conflict('Hanya PO draft atau ditolak yang dapat diajukan untuk persetujuan.');
            }
            if ($this->lockItems($orderId) === []) {
                throw DomainException::conflict('Purchase Order tidak memiliki item dan tidak dapat diajukan.');
            }
            $this->assertNoReceipt($orderId, $tenant, 'diajukan ulang');

            $config = $this->db->table('purchase_order_workflow_configs')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('is_active', 1)
                ->orderBy('id', 'DESC')
                ->get()->getRowArray();

            // A unit without an explicit workflow uses the single-operator
            // path: one final approval action. Multi-staff organizations can
            // configure multiple sequential steps with per-stage RBAC permissions.
            $definitions = $config
                ? json_decode((string) $config['steps_json'], true)
                : [
                    ['key' => 'final_approve', 'label' => 'Persetujuan Akhir'],
                ];

            if (!is_array($definitions) || count($definitions) < 1 || count($definitions) > 20) {
                throw DomainException::conflict('Konfigurasi alur persetujuan PO tidak valid (1–20 tahap).');
            }

            $allowedKeys = ['approve', 'review', 'final_approve'];
            $lastDefinition = $definitions[count($definitions) - 1] ?? null;
            if (!is_array($lastDefinition) || ($lastDefinition['key'] ?? null) !== 'final_approve') {
                throw DomainException::conflict('Tahap terakhir workflow PO wajib berupa Persetujuan Akhir.');
            }
            $roundRow = $this->db->query(
                'SELECT workflow_round AS current_round
                 FROM purchase_order_workflow_steps
                 WHERE purchase_order_id = ? AND organization_id = ? AND organization_unit_id = ?
                 ORDER BY workflow_round DESC LIMIT 1 FOR UPDATE',
                [$orderId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();
            $round = (int) ($roundRow['current_round'] ?? 0) + 1;

            foreach (array_values($definitions) as $index => $definition) {
                if (!is_array($definition)) {
                    throw DomainException::conflict('Definisi tahap persetujuan PO tidak valid.');
                }
                $key = (string) ($definition['key'] ?? '');
                $label = trim((string) ($definition['label'] ?? ''));
                $permission = trim((string) ($definition['permission'] ?? $this->permissionForWorkflowStep($key)));
                if (!in_array($key, $allowedKeys, true) || $label === '' || mb_strlen($label) > 120
                    || $permission === '' || mb_strlen($permission) > 190 || preg_match('/^[a-z0-9._*-]+$/', $permission) !== 1
                    || ($key === 'final_approve' && $index !== count($definitions) - 1)) {
                    throw DomainException::conflict('Tahap workflow tidak valid. Persetujuan Akhir hanya boleh menjadi tahap terakhir.');
                }
                $ok = $this->db->table('purchase_order_workflow_steps')->insert([
                    'purchase_order_id' => $orderId,
                    'organization_id' => $tenant['organization_id'],
                    'organization_unit_id' => $tenant['organization_unit_id'],
                    'workflow_config_id' => $config ? (int) $config['id'] : null,
                    'workflow_round' => $round,
                    'step_order' => $index + 1,
                    'step_key' => $key,
                    'step_label' => $label,
                    'required_permission' => $permission,
                    'status' => $index === 0 ? 'waiting' : 'queued',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                if ($ok === false) {
                    throw new RuntimeException('Gagal membuat snapshot tahap persetujuan PO.');
                }
            }

            $updated = $this->purchaseOrderModel->update($orderId, [
                'status' => 'pending',
                'updated_by' => $userId,
            ]);
            if ($updated === false) {
                $this->failWrite('Gagal mengajukan Purchase Order untuk persetujuan.');
            }

            $this->recordPurchaseOrderApprovalEvent(
                $orderId,
                $tenant,
                $fromStatus === 'rejected' ? 'resubmitted' : 'submitted',
                $fromStatus,
                'pending',
                $userId,
                null
            );
            return true;
        });
    }

    /**
     * Complete exactly the current sequential step. The PO becomes approved
     * only after the final configured step has been completed.
     */
    public function approvePurchaseOrder(int $orderId, int $userId, ?int $expectedStepId = null): bool
    {
        $tenant = $this->currentTenant();

        return $this->transactional(function () use ($orderId, $userId, $tenant, $expectedStepId): bool {
            $order = $this->lockOrder($orderId, $tenant);
            if (($order['status'] ?? null) !== 'pending') {
                throw DomainException::conflict('Hanya PO yang sedang menunggu persetujuan dapat diproses.');
            }
            if ($this->lockItems($orderId) === []) {
                throw DomainException::conflict('Purchase Order tidak memiliki item.');
            }

            $roundRow = $this->db->table('purchase_order_workflow_steps')
                ->selectMax('workflow_round', 'current_round')
                ->where('purchase_order_id', $orderId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->get()->getRowArray();
            $activeRound = (int) ($roundRow['current_round'] ?? 0);
            if ($activeRound < 1) {
                // Backward compatibility for pending POs created before workflow
                // snapshots existed: preserve their former one-click approval.
                $now = date('Y-m-d H:i:s');
                $inserted = $this->db->table('purchase_order_workflow_steps')->insert([
                    'purchase_order_id' => $orderId,
                    'organization_id' => $tenant['organization_id'],
                    'organization_unit_id' => $tenant['organization_unit_id'],
                    'workflow_config_id' => null,
                    'workflow_round' => 1,
                    'step_order' => 1,
                    'step_key' => 'final_approve',
                    'step_label' => 'Persetujuan Akhir (Legacy)',
                    'required_permission' => 'procurement.purchase-api.approve',
                    'status' => 'waiting',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                if ($inserted === false) {
                    throw new RuntimeException('Gagal menyiapkan tahap persetujuan untuk PO lama.');
                }
                $activeRound = 1;
            }
            $current = $activeRound > 0
                ? $this->db->query(
                    "SELECT * FROM purchase_order_workflow_steps
                     WHERE purchase_order_id = ? AND organization_id = ? AND organization_unit_id = ?
                       AND workflow_round = ? AND status = 'waiting'
                     ORDER BY step_order ASC LIMIT 1 FOR UPDATE",
                    [$orderId, $tenant['organization_id'], $tenant['organization_unit_id'], $activeRound]
                )->getRowArray()
                : null;

            if (!$current) {
                throw DomainException::conflict('Tahap persetujuan aktif tidak ditemukan. Ajukan ulang PO atau periksa konfigurasi workflow.');
            }
            $stepCount = (int) $this->db->table('purchase_order_workflow_steps')
                ->where('purchase_order_id', $orderId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('workflow_round', (int) $current['workflow_round'])
                ->countAllResults();

            if ($expectedStepId !== null && $expectedStepId !== (int) $current['id']) {
                throw DomainException::conflict(
                    'Tahap persetujuan telah berubah. Muat ulang PO sebelum memproses tahap berikutnya.'
                );
            }
            if ($expectedStepId === null && $stepCount > 1) {
                throw DomainException::validation(
                    'ID tahap workflow wajib dikirim untuk persetujuan multi-tahap. Muat ulang PO.'
                );
            }

            // Configured workflows require delegated actors; prevent self-approval and same-user stage completion.
            $this->assertWorkflowActorSeparation($order, $current, $userId, $tenant);
            $this->assertWorkflowPermission($userId, $current);

            $now = date('Y-m-d H:i:s');
            $stepUpdate = $this->db->table('purchase_order_workflow_steps')
                ->where('id', (int) $current['id'])
                ->where('status', 'waiting')
                ->update([
                    'status' => 'approved',
                    'actor_id' => $userId,
                    'acted_at' => $now,
                    'updated_at' => $now,
                ]);
            if ($stepUpdate === false || $this->db->affectedRows() !== 1) {
                throw DomainException::conflict('Tahap persetujuan sudah diproses oleh pengguna lain. Muat ulang data PO.');
            }

            $next = $this->db->table('purchase_order_workflow_steps')
                ->where('purchase_order_id', $orderId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('workflow_round', (int) $current['workflow_round'])
                ->where('status', 'queued')
                ->orderBy('step_order', 'ASC')
                ->get()->getRowArray();

            if ($next) {
                $promoted = $this->db->table('purchase_order_workflow_steps')
                    ->where('id', (int) $next['id'])
                    ->where('purchase_order_id', $orderId)
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->where('workflow_round', (int) $current['workflow_round'])
                    ->where('status', 'queued')
                    ->update(['status' => 'waiting', 'updated_at' => $now]);

                // A workflow must never advance its PO header while the next
                // step remains queued. Treat a lost/competing transition as a
                // conflict so the whole transaction (including this approval)
                // is rolled back instead of leaving an unprocessable PO.
                if ($promoted === false || $this->db->affectedRows() !== 1) {
                    throw DomainException::conflict(
                        'Tahap persetujuan berikutnya berubah secara bersamaan. Muat ulang data PO.'
                    );
                }

                $toStatus = 'pending';
            } else {
                $toStatus = 'approved';
            }

            $updated = $this->purchaseOrderModel->update($orderId, [
                'status' => $toStatus,
                'updated_by' => $userId,
            ]);
            if ($updated === false) {
                $this->failWrite('Gagal memperbarui status persetujuan Purchase Order.');
            }

            $this->recordPurchaseOrderApprovalEvent(
                $orderId, $tenant, 'step_approved', 'pending', $toStatus, $userId, null
            );
            return true;
        });
    }

    /**
     * Enforce separation of duties for explicitly configured approval workflows.
     * Legacy/default one-step approvals remain backward compatible when no
     * workflow configuration snapshot exists.
     */
    private function assertWorkflowActorSeparation(
        array $order,
        array $currentStep,
        int $userId,
        array $tenant
    ): void {
        if ((int) ($currentStep['workflow_config_id'] ?? 0) < 1) {
            return;
        }

        $previousActors = $this->db->table('purchase_order_workflow_steps')
            ->select('actor_id')
            ->where('purchase_order_id', (int) $order['id'])
            ->where('organization_id', (int) $tenant['organization_id'])
            ->where('organization_unit_id', (int) $tenant['organization_unit_id'])
            ->where('workflow_round', (int) $currentStep['workflow_round'])
            ->where('step_order <', (int) $currentStep['step_order'])
            ->where('status', 'approved')
            ->where('actor_id IS NOT NULL', null, false)
            ->get()->getResultArray();

        PurchaseOrderWorkflowDutyPolicy::assertCanAct(
            $order,
            $currentStep,
            $userId,
            array_map(static fn (array $row): int => (int) $row['actor_id'], $previousActors)
        );
    }

    /**
     * Reject the current step. Resubmission starts a fresh immutable workflow round.
     */
    public function rejectPurchaseOrder(int $orderId, string $reason, int $userId): bool
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw DomainException::validation('Alasan penolakan Purchase Order wajib diisi (maksimal 500 karakter).');
        }

        $tenant = $this->currentTenant();
        return $this->transactional(function () use ($orderId, $reason, $userId, $tenant): bool {
            $order = $this->lockOrder($orderId, $tenant);
            if (($order['status'] ?? null) !== 'pending') {
                throw DomainException::conflict('Hanya PO yang sedang menunggu persetujuan dapat ditolak.');
            }

            $roundRow = $this->db->table('purchase_order_workflow_steps')
                ->selectMax('workflow_round', 'current_round')
                ->where('purchase_order_id', $orderId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->get()->getRowArray();
            $activeRound = (int) ($roundRow['current_round'] ?? 0);
            if ($activeRound < 1) {
                // Keep legacy pending POs rejectable after workflow rollout.
                $now = date('Y-m-d H:i:s');
                $inserted = $this->db->table('purchase_order_workflow_steps')->insert([
                    'purchase_order_id' => $orderId,
                    'organization_id' => $tenant['organization_id'],
                    'organization_unit_id' => $tenant['organization_unit_id'],
                    'workflow_config_id' => null,
                    'workflow_round' => 1,
                    'step_order' => 1,
                    'step_key' => 'final_approve',
                    'step_label' => 'Persetujuan Akhir (Legacy)',
                    'status' => 'waiting',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                if ($inserted === false) {
                    throw new RuntimeException('Gagal menyiapkan tahap persetujuan untuk PO lama.');
                }
                $activeRound = 1;
            }
            $current = $activeRound > 0
                ? $this->db->query(
                    "SELECT * FROM purchase_order_workflow_steps
                     WHERE purchase_order_id = ? AND organization_id = ? AND organization_unit_id = ?
                       AND workflow_round = ? AND status = 'waiting'
                     ORDER BY step_order ASC LIMIT 1 FOR UPDATE",
                    [$orderId, $tenant['organization_id'], $tenant['organization_unit_id'], $activeRound]
                )->getRowArray()
                : null;
            if (!$current) {
                throw DomainException::conflict('Tahap persetujuan aktif tidak ditemukan.');
            }
            // Rejection is also an approval-stage action and follows the same duty separation.
            $this->assertWorkflowActorSeparation($order, $current, $userId, $tenant);
            $this->assertPurchaseOrderPermission($userId, 'procurement.purchase-api.reject');
            $this->assertWorkflowPermission($userId, $current);

            $now = date('Y-m-d H:i:s');
            $stepUpdate = $this->db->table('purchase_order_workflow_steps')
                ->where('id', (int) $current['id'])
                ->where('status', 'waiting')
                ->update([
                    'status' => 'rejected', 'actor_id' => $userId,
                    'acted_at' => $now, 'reason' => $reason, 'updated_at' => $now,
                ]);
            if ($stepUpdate === false || $this->db->affectedRows() !== 1) {
                throw DomainException::conflict('Tahap persetujuan sudah diproses oleh pengguna lain. Muat ulang data PO.');
            }
            $this->db->table('purchase_order_workflow_steps')
                ->where('purchase_order_id', $orderId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('workflow_round', (int) $current['workflow_round'])
                ->where('status', 'queued')
                ->update(['status' => 'skipped', 'updated_at' => $now]);

            $updated = $this->purchaseOrderModel->update($orderId, [
                'status' => 'rejected', 'updated_by' => $userId,
            ]);
            if ($updated === false) {
                $this->failWrite('Gagal menolak Purchase Order.');
            }
            $this->recordPurchaseOrderApprovalEvent(
                $orderId, $tenant, 'rejected', 'pending', 'rejected', $userId, $reason
            );
            return true;
        });
    }

    private function permissionForWorkflowStep(string $key): string
    {
        return match ($key) {
            'review' => 'procurement.purchase-api.review',
            'final_approve' => 'procurement.purchase-api.approve',
            default => 'procurement.purchase-api.approve',
        };
    }

    /**
     * RBAC is the sole authority for who may process each workflow stage.
     * Legacy snapshots without a stage permission retain the former grant.
     *
     * @param array<string, mixed> $step
     */
    private function assertWorkflowPermission(int $userId, array $step): void
    {
        $permission = trim((string) ($step['required_permission'] ?? ''));
        if ($permission === '') {
            $permission = 'procurement.purchase-api.approve';
        }
        $this->assertPurchaseOrderPermission($userId, $permission);
    }

    private function assertPurchaseOrderPermission(int $userId, string $permission): void
    {
        if (!service('accessControl')->hasPermission($userId, $permission)) {
            throw DomainException::forbidden(
                'Anda tidak memiliki permission ' . $permission . ' untuk tindakan Purchase Order ini.'
            );
        }
    }

    /**
     * Simpan ledger status persetujuan di transaksi yang sama dengan perubahan PO.
     */
    private function recordPurchaseOrderApprovalEvent(
        int $orderId,
        array $tenant,
        string $eventType,
        string $fromStatus,
        string $toStatus,
        int $actorId,
        ?string $reason
    ): void {
        $inserted = $this->db->table('purchase_order_approval_events')->insert([
            'purchase_order_id' => $orderId,
            'organization_id' => $tenant['organization_id'],
            'organization_unit_id' => $tenant['organization_unit_id'],
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'actor_id' => $actorId,
            'reason' => $reason,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        if ($inserted === false) {
            throw new RuntimeException('Gagal menyimpan riwayat persetujuan Purchase Order.');
        }
    }

    /**
     * Close the unreceived remainder of an approved/partially received PO.
     * Posted GR history is retained; draft GR reservations must be released first.
     */
    public function cancelPurchaseOrder(int $orderId, string $reason, int $userId): bool
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw DomainException::validation('Alasan pembatalan Purchase Order wajib diisi (maksimal 500 karakter).');
        }
        $tenant = $this->currentTenant();

        return $this->transactional(function () use ($orderId, $reason, $userId, $tenant): bool {
            $order = $this->lockOrder($orderId, $tenant);
            $fromStatus = (string) ($order['status'] ?? '');
            if (!in_array($fromStatus, ['draft', 'pending', 'rejected', 'approved', 'ordered', 'partial'], true)) {
                throw DomainException::conflict('Purchase Order ini sudah selesai atau dibatalkan.');
            }
            $this->lockItems($orderId);
            $draftReceipts = $this->db->table('goods_receipts')
                ->where('purchase_order_id', $orderId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('status', 'draft')
                ->where('deleted_at', null)
                ->countAllResults();
            if ($draftReceipts > 0) {
                throw DomainException::conflict('Hapus atau selesaikan seluruh draft Goods Receipt sebelum membatalkan sisa Purchase Order.');
            }

            // Close every outstanding approval step in the same transaction.
            // Otherwise a cancelled pending PO would still display an actionable
            // "waiting" step in its approval history.
            $closedSteps = $this->db->table('purchase_order_workflow_steps')
                ->where('purchase_order_id', $orderId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->whereIn('status', ['waiting', 'queued'])
                ->update([
                    'status' => 'skipped',
                    'reason' => $reason,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

            if ($closedSteps === false) {
                throw new RuntimeException('Gagal menutup tahap workflow Purchase Order.');
            }

            $existingNotes = trim((string) ($order['notes'] ?? ''));
            $cancelNote = '[DIBATALKAN] ' . $reason;
            $notes = $existingNotes === '' ? $cancelNote : $existingNotes . PHP_EOL . $cancelNote;
            $updated = $this->purchaseOrderModel->update($orderId, [
                'status' => 'cancelled',
                'notes' => $notes,
                'updated_by' => $userId,
            ]);
            if ($updated === false) {
                $this->failWrite('Gagal membatalkan sisa Purchase Order.');
            }

            // Status dan audit harus berada dalam transaksi yang sama.
            $this->recordPurchaseOrderApprovalEvent(
                $orderId,
                $tenant,
                'cancelled',
                $fromStatus,
                'cancelled',
                $userId,
                $reason
            );

            return true;
        });
    }

    /**
     * Soft delete. Hanya PO draft tanpa Goods Receipt aktif yang dapat dihapus.
     * Nomor PO tetap tercadang (tidak dipakai ulang) karena unique index mencakup baris terhapus.
     */
    public function deletePurchaseOrder(int $orderId): bool
    {
        $tenant = $this->currentTenant();
        $userId = $this->currentUserId();

        return $this->transactional(function () use ($orderId, $tenant, $userId): bool {
            $order = $this->lockOrder($orderId, $tenant);
            $this->assertDraft($order, 'dihapus');
            $this->lockItems($orderId);
            $this->assertNoReceipt($orderId, $tenant, 'dihapus');

            // Soft delete: header ditandai terhapus, baris item dipertahankan untuk audit.
            $this->db->table('purchase_orders')
                ->where('id', $orderId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('deleted_at', null)
                ->update([
                    'deleted_at' => date('Y-m-d H:i:s'),
                    'deleted_by' => $userId,
                    'updated_by' => $userId,
                ]);

            if ($this->db->affectedRows() !== 1) {
                throw new RuntimeException('Gagal menghapus Purchase Order.');
            }



            log_message('notice', sprintf(
                '[Procurement] PO #%d (%s) dihapus oleh user %d (org %d, unit %d).',
                $orderId,
                $order['order_number'] ?? '-',
                $userId,
                $tenant['organization_id'],
                $tenant['organization_unit_id']
            ));

            return true;
        });
    }

    /* ------------------------------------------------------------------
     | Goods Receipt (draft)
     * ----------------------------------------------------------------- */

    private const GR_ALLOWED_PO_STATUS = ['approved', 'ordered', 'partial'];

    /**
 * Detail PO untuk form Goods Receipt.
 * Menyertakan progress penerimaan per item (draft + posted).
 */

    public function getPurchaseOrderForReceipt(int $orderId): array
    {
        $tenant = $this->currentTenant();

        /*
         * Ambil header PO berdasarkan tenant aktif.
         */
        $order = $this->db->table('purchase_orders po')
            ->select('po.*, s.name AS supplier_name')
            ->join(
                'suppliers s',
                's.id = po.supplier_id AND s.organization_id = po.organization_id',
                'left'
            )
            ->where('po.id', $orderId)
            ->where('po.organization_id', $tenant['organization_id'])
            ->where('po.organization_unit_id', $tenant['organization_unit_id'])
            ->where('po.deleted_at', null)
            ->get()
            ->getRowArray();

        if (!$order) {
            throw DomainException::notFound(
                'Purchase Order tidak ditemukan.'
            );
        }

        /*
         * Pisahkan kuantitas GR posted dan draft.
         *
         * posted = sudah diterima
         * draft  = masih direservasi
         */
        $receivedRows = $this->db->query(
            "SELECT
            gri.purchase_order_item_id AS id,

            COALESCE(
                SUM(
                    CASE
                        WHEN gr.status = 'posted'
                        THEN gri.quantity_received
                        ELSE 0
                    END
                ),
                0
            ) AS quantity_received_total,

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

        WHERE gr.purchase_order_id = ?
          AND gr.organization_id = ?
          AND gr.organization_unit_id = ?
          AND gr.deleted_at IS NULL
          AND gr.status IN ('draft', 'posted')

        GROUP BY gri.purchase_order_item_id",
            [
                $orderId,
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
            ]
        )->getResultArray();

        $received = [];

        foreach ($receivedRows as $row) {
            $received[(int) $row['id']] = [
                'quantity_received_total' => (string) $row['quantity_received_total'],
                'quantity_reserved'       => (string) $row['quantity_reserved'],
            ];
        }

        /*
         * Ambil item PO.
         */
        $items = $this->db->table('purchase_order_items poi')
            ->select('poi.*, p.name AS product_name, p.sku')
            ->join('products p', 'p.id = poi.product_id', 'left')
            ->where('poi.purchase_order_id', $orderId)
            ->orderBy('poi.id', 'ASC')
            ->get()
            ->getResultArray();

        $mappedItems = [];

        foreach ($items as $item) {
            $itemId = (int) $item['id'];

            $progress = $received[$itemId] ?? [
                'quantity_received_total' => '0',
                'quantity_reserved'       => '0',
            ];

            $ordered = bcadd(
                (string) $item['quantity'],
                '0',
                self::QTY_SCALE
            );

            $receivedTotal = bcadd(
                $progress['quantity_received_total'],
                '0',
                self::QTY_SCALE
            );

            $reserved = bcadd(
                $progress['quantity_reserved'],
                '0',
                self::QTY_SCALE
            );

            /*
             * Total alokasi tidak boleh melampaui pesanan.
             */
            $allocated = bcadd(
                $receivedTotal,
                $reserved,
                self::QTY_SCALE
            );

            $remaining = bcsub(
                $ordered,
                $allocated,
                self::QTY_SCALE
            );

            $mappedItems[] = [
                'id'                      => $itemId,
                'product_id'              => (int) $item['product_id'],
                'product_name'            => $item['product_name'] ?? null,
                'sku'                     => $item['sku'] ?? null,
                'unit_id'                 => (int) $item['unit_id'],
                'quantity'                => $ordered,
                'quantity_received_total' => $receivedTotal,
                'quantity_reserved'       => $reserved,
                'quantity_remaining'      => $remaining,
                'unit_cost'               => (string) $item['unit_cost'],
            ];
        }

        /*
         * PO hanya bisa menerima jika:
         * - status PO diizinkan;
         * - memiliki item;
         * - minimal satu item masih memiliki sisa.
         */
        $canReceive = in_array(
            $order['status'] ?? null,
            self::GR_ALLOWED_PO_STATUS,
            true
        )
            && $mappedItems !== []
            && array_filter(
                $mappedItems,
                static fn (array $item): bool =>
                    bccomp(
                        $item['quantity_remaining'],
                        '0',
                        self::QTY_SCALE
                    ) > 0
            ) !== [];

        return [
            'id'            => (int) $order['id'],
            'order_number'  => $order['order_number'],
            'supplier_name' => $order['supplier_name'] ?? null,
            'status'        => $order['status'],
            'can_receive'   => $canReceive,
            'items'         => $mappedItems,
        ];
    }

    /**
     * Membuat Goods Receipt berstatus draft.
     *
     * Aturan:
     * - Harga satuan SELALU mengikuti harga item PO (unit_cost dari client diabaikan).
     * - Total penerimaan (GR draft + posted) per item tidak boleh melebihi qty PO.
     * - Satuan diwariskan dari item PO.
     *
     * Payload: receipt_number, purchase_order_id, received_date, supplier_delivery_number?,
     *          notes?, items[{purchase_order_item_id, quantity_received, notes?}]
     */

    public function createGoodsReceipt(array $data, int $userId): int
    {
        $data = $this->validateGoodsReceiptPayload($data);
        $tenant = $this->currentTenant();

        return $this->transactional(function () use ($data, $tenant, $userId): int {
            $purchaseOrderId = (int) $data['purchase_order_id'];
            $locationId = $this->resolveGoodsReceiptLocationId(
                $data['location_id'] ?? null,
                $tenant
            );

            /*
             * Global lock order:
             * purchase_orders
             * -> purchase_order_items
             * -> goods_receipts
             * -> goods_receipt_items
             *
             * Lock PO membuat proses GR untuk PO yang sama berjalan serial.
             */
            $order = $this->lockOrder($purchaseOrderId, $tenant);

            if (!in_array(
                $order['status'] ?? null,
                self::GR_ALLOWED_PO_STATUS,
                true
            )) {
                throw DomainException::conflict(
                    'Goods Receipt hanya dapat dibuat dari Purchase Order yang sudah disetujui atau dipesan.'
                );
            }

            if ($this->lockItems($purchaseOrderId) === []) {
                throw DomainException::conflict(
                    'Purchase Order belum memiliki item.'
                );
            }

            if (
                $data['received_date']
                < substr((string) $order['order_date'], 0, 10)
            ) {
                throw DomainException::validation(
                    'Tanggal penerimaan tidak boleh sebelum tanggal order Purchase Order.'
                );
            }

            if ($data['number_mode'] === 'auto') {
                $context = (new OrganizationContextService())
                    ->getCurrentContext($this->currentUserId());

                $locationCode = strtoupper(trim(
                    (string) ($context['unit']['code'] ?? '')
                ));

                if ($locationCode === '') {
                    throw DomainException::forbidden(
                        'Kode unit aktif belum tersedia.'
                    );
                }

                $receiptNumber = service('DocumentNumberService')->next(
                    'good_receipt',
                    $locationCode,
                    $tenant['organization_id'],
                    $tenant['organization_unit_id']
                );
            } else {
                $receiptNumber = $data['receipt_number'];
            }

            $this->assertReceiptNumberAvailable(
                $receiptNumber,
                $tenant
            );

            /*
             * Ambil seluruh item PO.
             * quantity_base merupakan generated column database.
             */
            $poItems = [];

            $poItemRows = $this->db->table('purchase_order_items')
                ->where('purchase_order_id', $purchaseOrderId)
                ->orderBy('id', 'ASC')
                ->get()
                ->getResultArray();

            foreach ($poItemRows as $row) {
                $poItems[(int) $row['id']] = $row;
            }

            /*
             * Akumulasi penerimaan berdasarkan status:
             *
             * posted = barang sudah resmi diterima
             * draft  = kuantitas masih direservasi
             *
             * Keduanya diperhitungkan untuk mencegah over-receipt.
             */
            $receivedRows = $this->db->query(
                "SELECT
                gri.purchase_order_item_id AS id,

                COALESCE(
                    SUM(
                        CASE
                            WHEN gr.status = 'posted'
                            THEN gri.quantity_received
                            ELSE 0
                        END
                    ),
                    0
                ) AS quantity_received_total,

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

            WHERE gr.purchase_order_id = ?
              AND gr.organization_id = ?
              AND gr.organization_unit_id = ?
              AND gr.deleted_at IS NULL
              AND gr.status IN ('draft', 'posted')

            GROUP BY gri.purchase_order_item_id",
                [
                    $purchaseOrderId,
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                ]
            )->getResultArray();

            $received = [];

            foreach ($receivedRows as $row) {
                $received[(int) $row['id']] = [
                    'quantity_received_total' => bcadd(
                        (string) $row['quantity_received_total'],
                        '0',
                        self::QTY_SCALE
                    ),
                    'quantity_reserved' => bcadd(
                        (string) $row['quantity_reserved'],
                        '0',
                        self::QTY_SCALE
                    ),
                ];
            }

            $lines = [];
            $submittedItems = [];
            $poSubtotal = bcadd((string) ($order['subtotal'] ?? '0'), '0', 2);
            $poHeaderDiscount = bcadd((string) ($order['discount_amount'] ?? '0'), '0', 2);
            $headerDiscountByItem = [];
            $remainingHeaderDiscount = $poHeaderDiscount;
            foreach ($poItemRows as $position => $orderLine) {
                $lineGross = $this->bcRound(
                    bcmul((string) $orderLine['quantity'], (string) $orderLine['unit_cost'], 8),
                    2
                );
                $lineNet = bcsub($lineGross, (string) ($orderLine['discount_amount'] ?? '0'), 2);
                if ($position === array_key_last($poItemRows)) {
                    $share = $remainingHeaderDiscount;
                } elseif ($poHeaderDiscount === '0.00' || bccomp($poSubtotal, '0', 2) <= 0) {
                    $share = '0.00';
                } else {
                    $share = $this->bcRound(
                        bcdiv(bcmul($poHeaderDiscount, $lineNet, 8), $poSubtotal, 8),
                        2
                    );
                    if (bccomp($share, $remainingHeaderDiscount, 2) > 0) {
                        $share = $remainingHeaderDiscount;
                    }
                    if (bccomp($share, $lineNet, 2) > 0) {
                        $share = $lineNet;
                    }
                }
                $headerDiscountByItem[(int) $orderLine['id']] = $share;
                $remainingHeaderDiscount = bcsub($remainingHeaderDiscount, $share, 2);
            }

            foreach ($data['items'] as $index => $item) {
                $n = $index + 1;

                $poItemId = (int) $item['purchase_order_item_id'];

                /*
                 * Satu item PO hanya boleh muncul sekali dalam satu GR.
                 */
                if (isset($submittedItems[$poItemId])) {
                    throw DomainException::validation(
                        "Item {$n}: item Purchase Order tidak boleh dikirim lebih dari satu kali."
                    );
                }

                $submittedItems[$poItemId] = true;

                $poItem = $poItems[$poItemId] ?? null;

                if ($poItem === null) {
                    throw DomainException::notFound(
                        "Item {$n}: item Purchase Order {$poItemId} tidak ditemukan pada PO ini."
                    );
                }

                $quantityReceived = bcadd(
                    (string) $item['quantity_received'],
                    '0',
                    self::QTY_SCALE
                );

                if (bccomp($quantityReceived, '0', self::QTY_SCALE) <= 0) {
                    throw DomainException::validation(
                        "Item {$n}: jumlah penerimaan harus lebih besar dari nol."
                    );
                }

                $ordered = bcadd(
                    (string) $poItem['quantity'],
                    '0',
                    self::QTY_SCALE
                );

                $progress = $received[$poItemId] ?? [
                    'quantity_received_total' => '0',
                    'quantity_reserved'       => '0',
                ];

                /*
                 * Total alokasi = posted + draft.
                 */
                $alreadyReceived = bcadd(
                    $progress['quantity_received_total'],
                    $progress['quantity_reserved'],
                    self::QTY_SCALE
                );

                $remaining = bcsub(
                    $ordered,
                    $alreadyReceived,
                    self::QTY_SCALE
                );

                if (bccomp($remaining, '0', self::QTY_SCALE) <= 0) {
                    throw DomainException::conflict(
                        "Item {$n}: kuantitas pesanan sudah terpenuhi."
                    );
                }

                if (
                    bccomp(
                        $quantityReceived,
                        $remaining,
                        self::QTY_SCALE
                    ) > 0
                ) {
                    throw DomainException::conflict(
                        "Item {$n}: jumlah penerimaan melebihi sisa pesanan (sisa {$remaining})."
                    );
                }

                /*
                 * Faktor konversi diwariskan dari PO.
                 * Tidak menerima faktor konversi dari frontend.
                 */
                $conversionFactor = $this->decimal(
                    $poItem['conversion_factor'] ?? null,
                    8,
                    "Faktor konversi item {$n}"
                );

                if (bccomp($conversionFactor, '0', 8) <= 0) {
                    throw DomainException::validation(
                        "Faktor konversi item {$n} harus lebih besar dari nol."
                    );
                }

                /*
                 * Validasi hasil konversi.
                 *
                 * quantity_base tetap dihitung otomatis oleh database
                 * pada saat INSERT goods_receipt_items.
                 */
                $quantityBase = $this->bcRound(
                    bcmul(
                        $quantityReceived,
                        $conversionFactor,
                        12
                    ),
                    3
                );

                if (bccomp($quantityBase, '0', 3) <= 0) {
                    throw DomainException::validation(
                        "Jumlah penerimaan dasar item {$n} tidak valid."
                    );
                }

                /*
                 * Jangan kirim quantity_base ke INSERT.
                 * Kolom tersebut adalah GENERATED ALWAYS AS STORED.
                 */
                // Apply item and header discounts to inventory cost before GR posting.
                // Header discount is prorated over each PO line's post-line-discount subtotal.
                $lineGross = $this->bcRound(
                    bcmul((string) $poItem['quantity'], (string) $poItem['unit_cost'], 8),
                    2
                );
                $lineNet = bcsub($lineGross, (string) ($poItem['discount_amount'] ?? '0'), 2);
                if (bccomp($lineNet, '0', 2) < 0) {
                    throw DomainException::conflict('Nilai bersih item PO tidak valid untuk valuasi penerimaan.');
                }
                $headerShare = (string) ($headerDiscountByItem[$poItemId] ?? '0.00');
                $netLineValue = bcsub($lineNet, $headerShare, 2);
                $netUnitCost = bcdiv($netLineValue, (string) $poItem['quantity'], 6);

                $lines[] = [
                    'purchase_order_item_id' => $poItemId,
                    'product_id'             => (int) $poItem['product_id'],
                    'unit_id'                => (int) $poItem['unit_id'],
                    'conversion_factor'      => $conversionFactor,
                    'quantity_received'      => $quantityReceived,
                    'unit_cost'              => $netUnitCost,
                    'notes'                  => $item['notes'] ?? null,
                ];
            }

            if ($lines === []) {
                throw DomainException::validation(
                    'Goods Receipt harus memiliki minimal satu item.'
                );
            }

            /*
             * Simpan header GR dalam status draft.
             * Belum ada perubahan stok pada tahap ini.
             */
            $receiptId = $this->goodsReceiptModel->insert([
                'organization_id'          => $tenant['organization_id'],
                'organization_unit_id'     => $tenant['organization_unit_id'],
                'receipt_number'           => $receiptNumber,
                'purchase_order_id'        => $purchaseOrderId,
                'supplier_id'              => (int) $order['supplier_id'],
                'location_id'              => $locationId,
                'received_date'            => $data['received_date'],
                'supplier_delivery_number' => $data['supplier_delivery_number'] ?? null,
                'status'                   => 'draft',
                'notes'                    => $data['notes'] ?? null,
                'created_by'               => $userId,
                'updated_by'               => $userId,
            ]);

            if (!$receiptId) {
                $this->failWrite(
                    'Gagal menyimpan Goods Receipt.',
                    'Nomor Goods Receipt sudah digunakan.'
                );
            }

            $rows = array_map(
                static fn (array $line): array => $line + [
                    'goods_receipt_id' => (int) $receiptId,
                ],
                $lines
            );

            if ($this->goodsReceiptItemModel->insertBatch($rows) === false) {
                throw new RuntimeException(
                    'Gagal menyimpan detail Goods Receipt.'
                );
            }

            return (int) $receiptId;
        });
    }


    /**
     * Soft delete Goods Receipt.
     * Hanya GR berstatus draft. GR posted TIDAK dapat dihapus: stok sudah tercatat,
     * koreksinya harus lewat proses void/retur tersendiri.
     * Baris item dipertahankan untuk audit.
     */
    public function deleteGoodsReceipt(int $receiptId): bool
    {
        $tenant = $this->currentTenant();
        $userId = $this->currentUserId();

        return $this->transactional(function () use ($receiptId, $tenant, $userId): bool {
            // Resolve PO induk tanpa me-lock GR lebih dulu (relasi GR -> PO tidak berubah).
            $reference = $this->db->table('goods_receipts')
                ->select('id, purchase_order_id')
                ->where('id', $receiptId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('deleted_at', null)
                ->get()
                ->getRowArray();

            if (!$reference) {
                throw DomainException::notFound('Goods Receipt tidak ditemukan.');
            }

            $purchaseOrderId = (int) $reference['purchase_order_id'];

            // Urutan lock global: PO -> item PO -> GR -> item GR.
            // Lock PO membuat penghapusan serial dengan pembuatan/posting GR lain pada PO yang sama.
            $this->lockOrder($purchaseOrderId, $tenant);
            $this->lockItems($purchaseOrderId);

            $receipt = $this->db->query(
                'SELECT * FROM goods_receipts
                 WHERE id = ? AND organization_id = ? AND organization_unit_id = ? AND deleted_at IS NULL
                 FOR UPDATE',
                [$receiptId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();

            if (!$receipt || (int) $receipt['purchase_order_id'] !== $purchaseOrderId) {
                throw DomainException::conflict('Goods Receipt tidak ditemukan atau relasi PO berubah.');
            }

            if (($receipt['status'] ?? null) !== 'draft') {
                throw DomainException::conflict('Hanya Goods Receipt berstatus draft yang dapat dihapus.');
            }

            $this->db->query(
                'SELECT id FROM goods_receipt_items
                 WHERE goods_receipt_id = ?
                 ORDER BY id ASC
                 FOR UPDATE',
                [$receiptId]
            )->getResultArray();

            $this->db->table('goods_receipts')
                ->where('id', $receiptId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('deleted_at', null)
                ->update([
                    'deleted_at' => date('Y-m-d H:i:s'),
                    'deleted_by' => $userId,
                    'updated_by' => $userId,
                ]);

            if ($this->db->affectedRows() !== 1) {
                throw new RuntimeException('Gagal menghapus Goods Receipt.');
            }

            log_message('notice', sprintf(
                '[Procurement] GR #%d (%s) di-soft-delete oleh user %d (org %d, unit %d).',
                $receiptId,
                $receipt['receipt_number'] ?? '-',
                $userId,
                $tenant['organization_id'],
                $tenant['organization_unit_id']
            ));

            return true;
        });
    }

    /**
     * Resolve lokasi penerimaan di dalam tenant aktif. Jika client tidak
     * mengirim location_id, gunakan lokasi default aktif unit tersebut.
     */
    private function resolveGoodsReceiptLocationId(?int $requestedId, array $tenant): int
    {
        $builder = $this->db->table('inventory_locations')
            ->select('id')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('is_active', 1);

        if ($requestedId !== null) {
            $builder->where('id', $requestedId);
        } else {
            $builder->orderBy('is_default', 'DESC')->orderBy('id', 'ASC');
        }

        $location = $builder->get()->getRowArray();
        if (!$location) {
            throw DomainException::validation(
                $requestedId !== null
                    ? 'Lokasi penerimaan tidak ditemukan atau bukan milik unit aktif.'
                    : 'Unit aktif belum memiliki lokasi persediaan aktif. Buat atau aktifkan lokasi sebelum menerima barang.'
            );
        }

        return (int) $location['id'];
    }

    private function validateGoodsReceiptPayload(array $data): array
    {
        // $receiptNumber = $this->requiredString($data, 'receipt_number', 50); // sesuaikan panjang kolom
        $numberMode = $data['number_mode'] ?? (
            isset($data['receipt_number'])
    && trim((string) $data['receipt_number']) !== ''
        ? 'manual'
        : 'auto'
        );

        if (!in_array($numberMode, ['auto', 'manual'], true)) {
            throw DomainException::validation(
                'Mode nomor Goods Receipt tidak valid.'
            );
        }

        $receiptNumber = $numberMode === 'manual'
            ? $this->requiredString($data, 'receipt_number', 50)
            : null;

        $receivedDate = $this->requiredString($data, 'received_date', 10);

        if (!$this->isValidDate($receivedDate)) {
            throw DomainException::validation('Format received_date harus YYYY-MM-DD.');
        }

        if ($receivedDate > (new DateTimeImmutable('today'))->format('Y-m-d')) {
            throw DomainException::validation('Tanggal penerimaan tidak boleh di masa depan.');
        }

        $purchaseOrderId = filter_var($data['purchase_order_id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($purchaseOrderId === false) {
            throw DomainException::validation('Purchase Order ID tidak valid.');
        }

        $rawItems = $data['items'] ?? null;
        if (!is_array($rawItems) || $rawItems === []) {
            throw DomainException::validation('Goods Receipt harus memiliki minimal satu item.');
        }
        if (count($rawItems) > self::MAX_ITEMS) {
            throw DomainException::validation('Jumlah item maksimal ' . self::MAX_ITEMS . '.');
        }

        $items = [];
        $seen = [];

        foreach (array_values($rawItems) as $index => $item) {
            $n = $index + 1;

            if (!is_array($item)) {
                throw DomainException::validation("Item {$n}: format tidak valid.");
            }

            $poItemId = filter_var($item['purchase_order_item_id'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);

            if ($poItemId === false) {
                throw DomainException::validation("Item {$n}: purchase_order_item_id tidak valid.");
            }

            if (isset($seen[$poItemId])) {
                throw DomainException::validation(
                    "Item {$n}: item Purchase Order {$poItemId} muncul lebih dari sekali."
                );
            }
            $seen[$poItemId] = true;

            $quantity = $this->decimal($item['quantity_received'] ?? null, self::QTY_SCALE, "Item {$n}: quantity_received");
            if (bccomp($quantity, '0', self::QTY_SCALE) <= 0) {
                throw DomainException::validation("Item {$n}: quantity_received harus lebih dari 0.");
            }

            // unit_cost dari client sengaja diabaikan: harga mengikuti PO.
            $items[] = [
                'purchase_order_item_id' => $poItemId,
                'quantity_received'      => $quantity,
                'notes'                  => isset($item['notes']) && is_string($item['notes']) ? $item['notes'] : null,
            ];
        }

        $locationId = null;
        if (isset($data['location_id']) && $data['location_id'] !== '') {
            $locationId = filter_var($data['location_id'], FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            if ($locationId === false) {
                throw DomainException::validation('Lokasi penerimaan tidak valid.');
            }
        }

        return [
            'number_mode'              => $numberMode,
            'location_id'              => $locationId,
            'receipt_number'           => $receiptNumber,
            'received_date'            => $receivedDate,
            'purchase_order_id'        => $purchaseOrderId,
            'supplier_delivery_number' => $this->optionalString($data, 'supplier_delivery_number', 50),
            'notes'                    => $this->optionalString($data, 'notes', 1000),
            'items'                    => $items,
        ];
    }

    private function optionalString(array $data, string $field, int $maxLength): ?string
    {
        $value = $data[$field] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (!is_string($value) || mb_strlen(trim($value)) > $maxLength) {
            throw DomainException::validation("Field {$field} tidak valid (maksimal {$maxLength} karakter).");
        }

        return trim($value);
    }

    /**
     * Pre-check ramah. Sengaja TIDAK memfilter deleted_at (nomor GR terhapus tetap tercadang).
     * Penjaga sebenarnya: UNIQUE INDEX (organization_id, receipt_number).
     */
    private function assertReceiptNumberAvailable(string $number, array $tenant): void
    {
        $exists = $this->db->query(
            'SELECT id FROM goods_receipts WHERE organization_id = ? AND receipt_number = ? LIMIT 1',
            [$tenant['organization_id'], $number]
        )->getRowArray();

        if ($exists) {
            throw DomainException::conflict('Nomor Goods Receipt sudah digunakan.');
        }
    }

    /* ------------------------------------------------------------------
     | Transaksi
     * ----------------------------------------------------------------- */

    private function transactional(callable $callback): mixed
    {
        $this->db->transBegin();

        try {
            $result = $callback();

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Transaksi Purchase Order gagal.');
            }

            if (!$this->db->transCommit()) {
                throw new RuntimeException('Gagal melakukan commit transaksi Purchase Order.');
            }

            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();

            // Duplicate key (mis. unique index order_number) -> 409, bukan 500.
            if ($e instanceof DatabaseException && (int) $e->getCode() === 1062) {
                throw new DomainException('Data duplikat: nomor dokumen sudah digunakan.', 409, [], null, $e);
            }

            throw $e;
        }
    }

    /**
     * Dipakai saat DBDebug=false (query gagal mengembalikan false, bukan exception).
     */
    private function failWrite(
        string $message,
        string $duplicateMessage = 'Nomor Purchase Order sudah digunakan.'
    ): never {
        if ((int) ($this->db->error()['code'] ?? 0) === 1062) {
            throw DomainException::conflict($duplicateMessage);
        }

        throw new RuntimeException($message);
    }

    /* ------------------------------------------------------------------
     | Lock & guard
     * ----------------------------------------------------------------- */

    private function lockOrder(int $orderId, array $tenant): array
    {
        $order = $this->db->query(
            'SELECT * FROM purchase_orders
             WHERE id = ? AND organization_id = ? AND organization_unit_id = ? AND deleted_at IS NULL
             FOR UPDATE',
            [$orderId, $tenant['organization_id'], $tenant['organization_unit_id']]
        )->getRowArray();

        if (!$order) {
            throw DomainException::notFound('Purchase Order tidak ditemukan.');
        }

        return $order;
    }

    private function lockItems(int $orderId): array
    {
        return $this->db->query(
            'SELECT id FROM purchase_order_items
             WHERE purchase_order_id = ?
             ORDER BY id ASC
             FOR UPDATE',
            [$orderId]
        )->getResultArray();
    }

    private function assertDraft(array $order, string $action): void
    {
        if (($order['status'] ?? null) !== 'draft') {
            throw DomainException::conflict(
                "Hanya Purchase Order berstatus draft yang dapat {$action}."
            );
        }
    }

    private function assertNoReceipt(int $orderId, array $tenant, string $action): void
    {
        $count = $this->db->table('goods_receipts')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('purchase_order_id', $orderId)
            ->where('deleted_at', null)
            ->countAllResults();

        if ($count > 0) {
            throw DomainException::conflict(
                "Purchase Order sudah memiliki Goods Receipt dan tidak dapat {$action}."
            );
        }
    }

    /**
     * Pre-check ramah. Sengaja TIDAK memfilter deleted_at: nomor PO yang sudah
     * di-soft-delete tidak boleh dipakai ulang. Penjaga sebenarnya adalah
     * UNIQUE INDEX (organization_id, order_number) di database.
     */
    private function assertOrderNumberAvailable(string $number, array $tenant, ?int $exceptId = null): void
    {
        $sql = 'SELECT id FROM purchase_orders WHERE organization_id = ? AND order_number = ?';
        $params = [$tenant['organization_id'], $number];

        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }

        if ($this->db->query($sql . ' LIMIT 1', $params)->getRowArray()) {
            throw DomainException::conflict('Nomor Purchase Order sudah digunakan.');
        }
    }

    private function assertSupplierExists(int $supplierId, array $tenant): void
    {
        $supplier = $this->supplierModel
            ->where('organization_id', $tenant['organization_id'])
            ->find($supplierId);

        if (!$supplier) {
            throw DomainException::notFound('Supplier tidak ditemukan.');
        }
    }

    /**
     * Resolve the tenant's purchasing limits once per service instance.
     *
     * @return array{max_item_discount_percent:float,max_header_discount_percent:float}
     */
    private function procurementPolicy(array $tenant): array
    {
        if ($this->resolvedProcurementPolicy !== null) {
            return $this->resolvedProcurementPolicy;
        }

        return $this->resolvedProcurementPolicy = (new ProcurementPolicyConfigurationService($this->db))
            ->resolve(
                (int) $tenant['organization_id'],
                (int) $tenant['organization_unit_id']
            );
    }

    /* ------------------------------------------------------------------
     | Perhitungan item & total
     * ----------------------------------------------------------------- */

    /**
     * @param array $data hasil validatePurchaseOrder()
     * @return array{lines:array, subtotal:string, discount_amount:string, tax_amount:string, total_amount:string}
     */
    private function buildLines(array $data, array $tenant): array
    {
        $productIds = array_values(array_unique(array_column($data['items'], 'product_id')));

        // ASUMSI: products punya organization_id & model mengembalikan array.
        $products = $this->productModel
            ->where('organization_id', $tenant['organization_id'])
            ->whereIn('id', $productIds)
            ->findAll();

        $foundIds = array_map('intval', array_column($products, 'id'));

        foreach ($productIds as $productId) {
            if (!in_array($productId, $foundIds, true)) {
                throw DomainException::notFound('Produk ID ' . $productId . ' tidak ditemukan.');
            }
        }

        $lines = [];
        $subtotal = '0.00';
        $policy = $this->procurementPolicy($tenant);

        foreach ($data['items'] as $index => $item) {
            $n = $index + 1;

            // Validasi satuan pembelian produk.
            $unit = $this->productUnitService->resolveUnit(
                $item['product_id'],
                $item['unit_id'],
                'purchase'
            );

            $gross = $this->bcRound(
                bcmul($item['quantity'], $item['unit_cost'], 8),
                self::MONEY_SCALE
            );

            if (bccomp($item['discount_amount'], $gross, self::MONEY_SCALE) > 0) {
                throw DomainException::validation("Item {$n}: diskon melebihi nilai item.");
            }

            $itemDiscountLimit = $this->bcRound(
                bcdiv(
                    bcmul($gross, number_format($policy['max_item_discount_percent'], 4, '.', ''), 8),
                    '100',
                    8
                ),
                self::MONEY_SCALE
            );
            if (bccomp($item['discount_amount'], $itemDiscountLimit, self::MONEY_SCALE) > 0) {
                throw DomainException::validation(
                    "Item {$n}: diskon melebihi batas kebijakan Procurement ({$policy['max_item_discount_percent']}%)."
                );
            }

            $lineSubtotal = bcsub($gross, $item['discount_amount'], self::MONEY_SCALE);
            $subtotal = bcadd($subtotal, $lineSubtotal, self::MONEY_SCALE);

            $lines[] = [
                'product_id'        => $item['product_id'],
                'unit_id'           => $item['unit_id'],
                'conversion_factor' => $unit['conversion_factor'],
                'quantity'          => $item['quantity'],
                'unit_cost'         => $item['unit_cost'],
                'discount_amount'   => $item['discount_amount'],
                'subtotal'          => $lineSubtotal,
                'notes'             => $item['notes'],
            ];
        }

        if (bccomp($data['discount_amount'], $subtotal, self::MONEY_SCALE) > 0) {
            throw DomainException::validation('Diskon melebihi subtotal Purchase Order.');
        }

        $headerDiscountLimit = $this->bcRound(
            bcdiv(
                bcmul($subtotal, number_format($policy['max_header_discount_percent'], 4, '.', ''), 8),
                '100',
                8
            ),
            self::MONEY_SCALE
        );
        if (bccomp($data['discount_amount'], $headerDiscountLimit, self::MONEY_SCALE) > 0) {
            throw DomainException::validation(
                "Diskon total Purchase Order melebihi batas kebijakan Procurement ({$policy['max_header_discount_percent']}%)."
            );
        }

        $total = bcadd(
            bcsub($subtotal, $data['discount_amount'], self::MONEY_SCALE),
            $data['tax_amount'],
            self::MONEY_SCALE
        );

        return [
            'lines'           => $lines,
            'subtotal'        => $subtotal,
            'discount_amount' => $data['discount_amount'],
            'tax_amount'      => $data['tax_amount'],
            'total_amount'    => $total,
        ];
    }

    private function insertLines(int $orderId, array $lines): void
    {
        $rows = array_map(
            static fn (array $line): array => $line + ['purchase_order_id' => $orderId],
            $lines
        );

        if ($this->purchaseOrderItemModel->insertBatch($rows) === false) {
            throw new RuntimeException('Gagal menyimpan detail Purchase Order.');
        }
    }

    /* ------------------------------------------------------------------
     | Validasi & normalisasi payload
     * ----------------------------------------------------------------- */

    /**
     * Memvalidasi sekaligus menormalkan payload.
     * Angka dikembalikan sebagai string desimal (aman untuk bcmath).
     */
    private function validatePurchaseOrder(array $data): array
    {
        $numberMode = $data['number_mode'] ?? (
            isset($data['order_number']) && trim((string) $data['order_number']) !== ''
                ? 'manual'
                : 'auto'
        );

        if (!in_array($numberMode, ['auto', 'manual'], true)) {
            throw DomainException::validation('Mode nomor Purchase Order tidak valid.');
        }

        $orderNumber = $numberMode === 'manual'
            ? $this->requiredString($data, 'order_number', 50)
            : null;

        $orderDate = $this->requiredString($data, 'order_date', 10);

        if (!$this->isValidDate($orderDate)) {
            throw DomainException::validation('Tanggal order tidak valid.');
        }

        $supplierId = filter_var($data['supplier_id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($supplierId === false) {
            throw DomainException::validation('Supplier tidak valid.');
        }

        $purchaseMode = $data['purchase_mode'] ?? null;
        if ($purchaseMode !== null && !in_array($purchaseMode, ['delivery', 'pickup'], true)) {
            throw DomainException::validation('Metode pembelian tidak valid.');
        }

        $expectedDate = $data['expected_date'] ?? null;
        if ($expectedDate === '') {
            $expectedDate = null;
        }
        if ($expectedDate !== null) {
            if (!$this->isValidDate($expectedDate)) {
                throw DomainException::validation('Tanggal estimasi tidak valid.');
            }
            if ($expectedDate < $orderDate) {
                throw DomainException::validation('Tanggal estimasi tidak boleh sebelum tanggal order.');
            }
        }

        $rawItems = $data['items'] ?? null;
        if (!is_array($rawItems) || $rawItems === []) {
            throw DomainException::validation('Purchase Order harus memiliki minimal satu item.');
        }
        if (count($rawItems) > self::MAX_ITEMS) {
            throw DomainException::validation('Jumlah item maksimal ' . self::MAX_ITEMS . '.');
        }

        $items = [];
        $seen = [];

        foreach (array_values($rawItems) as $index => $item) {
            $n = $index + 1;

            if (!is_array($item)) {
                throw DomainException::validation("Item {$n}: format tidak valid.");
            }

            $productId = filter_var($item['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $unitId = filter_var($item['unit_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($productId === false || $unitId === false) {
                throw DomainException::validation("Item {$n}: product_id atau unit_id tidak valid.");
            }

            $key = $productId . ':' . $unitId;
            if (isset($seen[$key])) {
                throw DomainException::validation("Item {$n}: produk dan satuan yang sama sudah ada di item lain.");
            }
            $seen[$key] = true;

            $quantity = $this->decimal($item['quantity'] ?? null, self::QTY_SCALE, "Item {$n}: quantity");
            if (bccomp($quantity, '0', self::QTY_SCALE) <= 0) {
                throw DomainException::validation("Item {$n}: quantity harus lebih dari 0.");
            }

            $items[] = [
                'product_id'      => $productId,
                'unit_id'         => $unitId,
                'quantity'        => $quantity,
                'unit_cost'       => $this->decimal($item['unit_cost'] ?? null, self::COST_SCALE, "Item {$n}: unit_cost"),
                'discount_amount' => $this->decimal($item['discount_amount'] ?? 0, self::MONEY_SCALE, "Item {$n}: diskon"),
                'notes'           => isset($item['notes']) && is_string($item['notes']) ? $item['notes'] : null,
            ];
        }

        return [
            'number_mode'     => $numberMode,
            'order_number'    => $orderNumber,
            'order_date'      => $orderDate,
            'expected_date'   => $expectedDate,
            'supplier_id'     => $supplierId,
            'purchase_mode'   => $purchaseMode,
            'discount_amount' => $this->decimal($data['discount_amount'] ?? 0, self::MONEY_SCALE, 'Diskon'),
            'tax_amount'      => $this->decimal($data['tax_amount'] ?? 0, self::MONEY_SCALE, 'Pajak'),
            'notes'           => isset($data['notes']) && is_string($data['notes']) ? $data['notes'] : null,
            'items'           => $items,
        ];
    }

    private function requiredString(array $data, string $field, int $maxLength): string
    {
        $value = $data[$field] ?? null;

        if (!is_string($value) || trim($value) === '') {
            throw DomainException::validation("Field {$field} wajib diisi.");
        }

        $value = trim($value);

        if (mb_strlen($value) > $maxLength) {
            throw DomainException::validation("Field {$field} maksimal {$maxLength} karakter.");
        }

        return $value;
    }

    /**
     * Angka >= 0, tanpa notasi ilmiah/INF, maksimal $scale desimal.
     * Mengembalikan string desimal ber-skala tetap.
     */
    private function decimal(mixed $value, int $scale, string $label): string
    {
        if (is_int($value) || is_float($value)) {
            if (is_float($value) && !is_finite($value)) {
                throw DomainException::validation("{$label} tidak valid.");
            }
            $value = number_format((float) $value, $scale, '.', '');
        }

        if (
            !is_string($value)
            || !preg_match('/^\d{1,12}(\.\d{1,' . $scale . '})?$/', trim($value))
        ) {
            throw DomainException::validation(
                "{$label} tidak valid (angka >= 0, maksimal {$scale} desimal)."
            );
        }

        return bcadd(trim($value), '0', $scale);
    }

    /** Pembulatan half-up untuk string bcmath. */
    private function bcRound(string $number, int $scale): string
    {
        $half = '0.' . str_repeat('0', $scale) . '5';

        return bccomp($number, '0', $scale + 1) >= 0
            ? bcadd($number, $half, $scale)
            : bcsub($number, $half, $scale);
    }

    private function isValidDate(mixed $date): bool
    {
        if (!is_string($date)) {
            return false;
        }

        $parsed = DateTime::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
