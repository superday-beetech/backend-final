<?php

declare(strict_types=1);

namespace Modules\Inventory\Services\Receipt;

use Config\Database;
use Modules\Accounting\Services\AccountingService;
use RuntimeException;
use Throwable;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Exceptions\DomainException;
use Modules\Core\Services\Notifications\NotificationService;
use Modules\Inventory\Models\ProductBatchModel;
use Modules\Inventory\Models\StockMovementModel;
use Modules\Procurement\Models\GoodsReceiptModel;
use Modules\Procurement\Models\PurchaseOrderModel;
use Modules\Inventory\Services\InventoryBalanceService;
use Modules\Inventory\Services\InventoryPolicyService;
use Modules\Inventory\Services\Support\InventoryTenantContext;
use Modules\Inventory\Services\Support\InventoryValidationHelpers;

class GoodsReceiptPostingService
{
    use InventoryValidationHelpers;

    protected $db;

    protected GoodsReceiptModel $goodsReceiptModel;
    protected ProductBatchModel $productBatchModel;
    protected StockMovementModel $stockMovementModel;
    protected PurchaseOrderModel $purchaseOrderModel;
    private InventoryBalanceService $inventoryBalances;
    private InventoryPolicyService $inventoryPolicies;
    private InventoryTenantContext $tenant;

    public function __construct()
    {
        $this->db = Database::connect(config(DatabaseConnect::class)->con);
        $this->goodsReceiptModel = new GoodsReceiptModel();
        $this->productBatchModel = new ProductBatchModel();
        $this->stockMovementModel = new StockMovementModel();
        $this->purchaseOrderModel = new PurchaseOrderModel();
        $this->inventoryBalances = new InventoryBalanceService($this->db);
        $this->inventoryPolicies = new InventoryPolicyService($this->db);
        $this->tenant = new InventoryTenantContext();
    }

    public function postGoodsReceipt(
        int $receiptId,
        array $batchBreakdown,
        int $userId,
        array $serialBreakdown = []
    ): array {
        $tenant = $this->tenant->current();

        $this->db->transBegin();

        try {
            // Resolve parent PO without locking the child receipt first.
            // The receipt-to-PO relation is immutable after draft creation.
            $receiptReference = $this->db->table('goods_receipts')
                ->select('id, purchase_order_id, location_id')
                ->where('id', $receiptId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('deleted_at', null)
                ->get()
                ->getRowArray();

            if (!$receiptReference) {
                throw new RuntimeException('Goods Receipt tidak ditemukan.');
            }

            $locationId = $this->inventoryBalances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) ($receiptReference['location_id'] ?? 0)
            );

            $purchaseOrderId = (int) $receiptReference['purchase_order_id'];

            // Global lock order: purchase_orders -> purchase_order_items
            // -> goods_receipts -> goods_receipt_items.
            $purchaseOrder = $this->db->query(
                'SELECT * FROM purchase_orders
                 WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
                 FOR UPDATE',
                [$purchaseOrderId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();

            if (!$purchaseOrder) {
                throw new RuntimeException('Purchase Order tidak ditemukan.');
            }

            // Lock PO lines before either receipt header or receipt lines.
            $lockedPoItems = $this->db->query(
                'SELECT id FROM purchase_order_items
                 WHERE purchase_order_id = ?
                 ORDER BY id ASC
                 FOR UPDATE',
                [$purchaseOrderId]
            )->getResultArray();

            if ($lockedPoItems === []) {
                throw new RuntimeException('Purchase Order belum memiliki item.');
            }

            // Lock Goods Receipt only after the PO aggregate has been locked.
            $receipt = $this->db->query(
                'SELECT * FROM goods_receipts
                 WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
                   AND deleted_at IS NULL
                 FOR UPDATE',
                [$receiptId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();

            if (!$receipt || (int) $receipt['purchase_order_id'] !== $purchaseOrderId) {
                throw new RuntimeException('Goods Receipt tidak ditemukan atau relasi PO berubah.');
            }

            if ($receipt['status'] !== 'draft') {
                throw new RuntimeException('Goods Receipt harus berstatus draft.');
            }

            // Tanggal penerimaan tidak boleh di masa depan (mencegah layer FIFO
            // dengan received_at di masa depan yang merusak urutan FIFO).
            $receivedDate = trim((string) ($receipt['received_date'] ?? ''));
            if (!$this->isValidDate($receivedDate)) {
                throw new RuntimeException('Tanggal penerimaan Goods Receipt tidak valid.');
            }
            if ($receivedDate > date('Y-m-d')) {
                throw new RuntimeException('Tanggal penerimaan Goods Receipt tidak boleh di masa depan.');
            }

            // Finally lock receipt lines.
            $items = $this->db->query(
                'SELECT * FROM goods_receipt_items
                 WHERE goods_receipt_id = ?
                 ORDER BY id ASC
                 FOR UPDATE',
                [$receiptId]
            )->getResultArray();

            if (empty($items)) {
                throw new RuntimeException(
                    'Goods Receipt belum memiliki item.'
                );
            }

            // 4. Hitung penerimaan receipt ini dalam satuan dasar.
            $currentReceived = [];

            foreach ($items as $item) {
                $poItemId = (int) ($item['purchase_order_item_id'] ?? 0);

                if ($poItemId <= 0) {
                    throw new RuntimeException(
                        'Receipt item harus terhubung dengan item Purchase Order.'
                    );
                }

                $currentReceived[$poItemId] =
                    ($currentReceived[$poItemId] ?? 0)
                    + (float) $item['quantity_base'];
            }

            // 5. Ambil kuantitas PO dan penerimaan posted dalam satuan dasar.
            $poItems = $this->db->query(
                'SELECT
                poi.id,
                poi.quantity_base,
                COALESCE(
                    SUM(
                        CASE
                            WHEN gr.status = "posted"
                             AND gr.id != ?
                            THEN gri.quantity_base
                            ELSE 0
                        END
                    ),
                    0
                ) AS posted_quantity_base
             FROM purchase_order_items poi
              INNER JOIN purchase_orders po
                ON po.id = poi.purchase_order_id
               AND po.organization_id = ?
               AND po.organization_unit_id = ?
             LEFT JOIN goods_receipt_items gri
                ON gri.purchase_order_item_id = poi.id
             LEFT JOIN goods_receipts gr
                ON gr.id = gri.goods_receipt_id
               AND gr.organization_id = ?
               AND gr.organization_unit_id = ?
             WHERE poi.purchase_order_id = ?
             GROUP BY poi.id, poi.quantity_base',
                [
                    $receiptId,
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $purchaseOrderId,
                ]
            )->getResultArray();

            if (empty($poItems)) {
                throw new RuntimeException(
                    'Purchase Order belum memiliki item.'
                );
            }

            // 6. Validasi agar penerimaan tidak melebihi jumlah PO.
            foreach ($poItems as $poItem) {
                $poItemId = (int) $poItem['id'];

                $orderedQuantity = (float) $poItem['quantity_base'];
                $postedQuantity = (float) $poItem['posted_quantity_base'];
                $currentQuantity = (float) (
                    $currentReceived[$poItemId] ?? 0
                );

                $totalReceived = $postedQuantity + $currentQuantity;

                if ($totalReceived - $orderedQuantity > 0.0001) {
                    throw DomainException::validation("Jumlah penerimaan produk pada PO item {$poItemId} melebihi jumlah pesanan.");
                }
            }

            // Pastikan receipt item hanya mengacu ke PO item milik PO ini.
            $validPoItemIds = array_map(
                static fn ($item) => (int) $item['id'],
                $poItems
            );

            foreach (array_keys($currentReceived) as $poItemId) {
                if (!in_array($poItemId, $validPoItemIds, true)) {
                    throw new RuntimeException(
                        "Purchase Order item {$poItemId} tidak ditemukan."
                    );
                }
            }

            // 7. Buat batch dan stock movement dalam satuan dasar.
            $createdBatches = [];
            $accountingAmounts = [
                'inventory_asset' => '0.0000',
                'purchase_expense' => '0.0000',
            ];

            foreach ($items as $item) {
                $itemId = (int) $item['id'];

                $productId = (int) $item['product_id'];
                $policy = $this->inventoryPolicies->resolve(
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $productId
                );
                $batchRows = $batchBreakdown[$itemId] ?? [];
                $serialRows = $serialBreakdown[$itemId] ?? [];

                if (!is_array($batchRows)) {
                    throw DomainException::validation("Format rincian batch untuk receipt item {$itemId} tidak valid.");
                }
                if (!is_array($serialRows)) {
                    throw DomainException::validation("Format rincian serial untuk receipt item {$itemId} tidak valid.");
                }

                $receivedQuantity = (float) $item['quantity_received'];
                $conversionFactor = (float) $item['conversion_factor'];
                $unitCost = (float) $item['unit_cost'];

                if (
                    !is_finite($receivedQuantity) ||
                    $receivedQuantity <= 0
                ) {
                    throw DomainException::validation("Jumlah penerimaan receipt item {$itemId} tidak valid.");
                }

                if (
                    !is_finite($conversionFactor) ||
                    $conversionFactor <= 0
                ) {
                    throw DomainException::validation("Faktor konversi receipt item {$itemId} tidak valid.");
                }

                if (!is_finite($unitCost) || $unitCost < 0) {
                    throw DomainException::validation("Harga satuan receipt item {$itemId} tidak valid.");
                }

                // Harga pokok per satuan dasar.
                $baseUnitCost = round(
                    $unitCost / $conversionFactor,
                    6
                );

                // Accrue the actual received value once per receipt line.
                // Quantity and unit cost are both expressed in the receipt unit.
                $lineAmount = bcmul(
                    (string) $item['quantity_received'],
                    (string) $item['unit_cost'],
                    4
                );
                $accountingKey = $policy['stock_managed']
                    ? 'inventory_asset'
                    : 'purchase_expense';
                $accountingAmounts[$accountingKey] = bcadd(
                    $accountingAmounts[$accountingKey],
                    $lineAmount,
                    4
                );

                // Policy-driven receipt behavior: non-stock products do not create
                // inventory ledger rows; untracked products use the neutral batch key 0.
                if (!$policy['stock_managed']) {
                    if ($batchRows !== [] || $serialRows !== []) {
                        throw DomainException::validation("Produk non-persediaan tidak boleh menerima rincian lot atau serial pada receipt item {$itemId}.");
                    }
                    continue;
                }

                if ($policy['tracking_method'] === 'none') {
                    if ($batchRows !== [] || $serialRows !== []) {
                        throw DomainException::validation("Produk tanpa tracking tidak boleh menerima rincian lot atau serial pada receipt item {$itemId}.");
                    }

                    $quantityBase = round($receivedQuantity * $conversionFactor, 3);
                    if ($quantityBase <= 0) {
                        throw DomainException::validation("Jumlah penerimaan receipt item {$itemId} tidak valid.");
                    }

                    $movementId = $this->stockMovementModel->insert([
                        'product_id' => $productId,
                        'organization_id' => $tenant['organization_id'],
                        'organization_unit_id' => $tenant['organization_unit_id'],
                        'location_id' => $locationId,
                        'batch_id' => null,
                        'movement_type' => 'in',
                        'reference_type' => 'goods_receipt',
                        'reference_id' => $receiptId,
                        'quantity_in' => $quantityBase,
                        'quantity_out' => 0,
                        'unit_cost' => $baseUnitCost,
                        'notes' => 'Goods Receipt ' . $receipt['receipt_number'],
                        'created_by' => $userId,
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);

                    if (!$movementId) {
                        throw new RuntimeException('Gagal mencatat stock movement untuk produk tanpa tracking.');
                    }

                    $this->inventoryBalances->receiveInventory(
                        $tenant['organization_id'],
                        $tenant['organization_unit_id'],
                        $locationId,
                        $productId,
                        null,
                        $quantityBase,
                        $baseUnitCost,
                        $receipt['received_date'],
                        null,
                        'goods_receipt',
                        $receiptId
                    );

                    continue;
                }

                if ($policy['tracking_method'] === 'serial') {
                    if ($batchRows !== []) {
                        throw DomainException::validation("Produk serial tidak boleh menerima rincian lot pada receipt item {$itemId}.");
                    }

                    $quantityBase = round($receivedQuantity * $conversionFactor, 3);
                    if ($quantityBase <= 0 || abs($quantityBase - round($quantityBase)) > 0.0001) {
                        throw DomainException::validation("Jumlah satuan dasar produk serial harus berupa bilangan bulat pada receipt item {$itemId}.");
                    }

                    if (count($serialRows) !== (int) round($quantityBase)) {
                        throw DomainException::validation("Jumlah serial harus sama dengan jumlah satuan dasar ({$quantityBase}) pada receipt item {$itemId}.");
                    }

                    $seenSerials = [];
                    foreach ($serialRows as $serialRow) {
                        if (!is_array($serialRow)) {
                            throw DomainException::validation("Format serial pada receipt item {$itemId} tidak valid.");
                        }

                        $serialNumber = trim((string) ($serialRow['serial_number'] ?? ''));
                        if ($serialNumber === '' || mb_strlen($serialNumber) > 120) {
                            throw DomainException::validation("Nomor serial wajib diisi dan maksimal 120 karakter pada receipt item {$itemId}.");
                        }

                        $serialKey = mb_strtolower($serialNumber);
                        if (isset($seenSerials[$serialKey])) {
                            throw DomainException::validation("Nomor serial {$serialNumber} dikirim lebih dari satu kali.");
                        }
                        $seenSerials[$serialKey] = true;

                        $expiredAt = $serialRow['expired_at'] ?? null;
                        if ($expiredAt !== null && $expiredAt !== '' && (!is_string($expiredAt) || !$this->isValidDate($expiredAt))) {
                            throw DomainException::validation("Tanggal kedaluwarsa serial {$serialNumber} tidak valid.");
                        }
                        if ($policy['requires_expiry'] && empty($expiredAt)) {
                            throw DomainException::validation("Tanggal kedaluwarsa wajib diisi untuk serial {$serialNumber}.");
                        }

                        $exists = $this->db->table('product_batches')
                            ->where('organization_id', $tenant['organization_id'])
                            ->where('organization_unit_id', $tenant['organization_unit_id'])
                            ->where('serial_number', $serialNumber)
                            ->countAllResults();
                        if ($exists > 0) {
                            throw DomainException::validation("Nomor serial {$serialNumber} sudah terdaftar pada organisasi ini.");
                        }

                        $serialBatchId = $this->productBatchModel->insert([
                            'lot_code' => $this->generateLotCode(),
                            'product_id' => $productId,
                            'organization_id' => $tenant['organization_id'],
                            'organization_unit_id' => $tenant['organization_unit_id'],
                            'goods_receipt_item_id' => $itemId,
                            'source_type' => 'goods_receipt',
                            'source_id' => $receiptId,
                            'source_line_id' => $itemId,
                            'batch_number' => null,
                            'serial_number' => $serialNumber,
                            'expired_at' => $expiredAt ?: null,
                            'received_quantity' => 1,
                            'quantity_remaining' => 1,
                            'unit_cost' => $baseUnitCost,
                            'status' => 'available',
                        ]);

                        if (!$serialBatchId || (int) $serialBatchId < 1) {
                            throw DomainException::validation("Gagal membuat identitas serial {$serialNumber}.");
                        }

                        $movementId = $this->stockMovementModel->insert([
                            'product_id' => $productId,
                            'organization_id' => $tenant['organization_id'],
                            'organization_unit_id' => $tenant['organization_unit_id'],
                            'location_id' => $locationId,
                            'batch_id' => (int) $serialBatchId,
                            'movement_date' => $receipt['received_date'],
                            'movement_type' => 'in',
                            'reference_type' => 'goods_receipt',
                            'reference_id' => $receiptId,
                            'quantity_in' => 1,
                            'quantity_out' => 0,
                            'unit_cost' => $baseUnitCost,
                            'notes' => 'Penerimaan serial ' . $serialNumber,
                            'created_by' => $userId,
                            'created_at' => date('Y-m-d H:i:s'),
                        ]);

                        if (!$movementId) {
                            throw DomainException::validation("Gagal mencatat mutasi penerimaan serial {$serialNumber}.");
                        }

                        $this->inventoryBalances->receiveInventory(
                            $tenant['organization_id'],
                            $tenant['organization_unit_id'],
                            $locationId,
                            $productId,
                            (int) $serialBatchId,
                            1,
                            $baseUnitCost,
                            $receipt['received_date'],
                            $expiredAt ?: null,
                            'goods_receipt',
                            $receiptId
                        );

                        // Persist the supplier-provided serial/expiry detail against the GR item.
                        if (!$this->db->table('goods_receipt_item_lines')->insert([
                            'goods_receipt_item_id' => $itemId,
                            'batch_number' => null,
                            'serial_number' => $serialNumber,
                            'expired_at' => $expiredAt ?: null,
                            'quantity' => 1,
                            'created_at' => date('Y-m-d H:i:s'),
                            'updated_at' => date('Y-m-d H:i:s'),
                        ])) {
                            throw DomainException::validation("Gagal menyimpan detail serial {$serialNumber} pada Goods Receipt.");
                        }

                        if (!$this->db->table('inventory_serials')->insert([
                            'organization_id' => $tenant['organization_id'],
                            'organization_unit_id' => $tenant['organization_unit_id'],
                            'product_id' => $productId,
                            'batch_id' => (int) $serialBatchId,
                            'location_id' => $locationId,
                            'serial_number' => $serialNumber,
                            'status' => 'in_stock',
                            'warranty_until' => null,
                            'unit_cost' => $baseUnitCost,
                        ])) {
                            throw DomainException::validation("Gagal mendaftarkan serial {$serialNumber} pada inventory.");
                        }

                        $createdBatches[] = (int) $serialBatchId;
                    }

                    continue;
                }

                if ($serialRows !== []) {
                    throw DomainException::validation("Rincian serial tidak boleh dikirim untuk produk tracking lot pada receipt item {$itemId}.");
                }

                if ($batchRows === []) {
                    throw new RuntimeException("Rincian lot untuk receipt item {$itemId} belum tersedia.");
                }

                if ($policy['requires_expiry']) {
                    foreach ($batchRows as $batchRow) {
                        if (!is_array($batchRow) || empty($batchRow['expired_at'])) {
                            throw new RuntimeException("Tanggal kedaluwarsa wajib diisi untuk receipt item {$itemId}.");
                        }
                    }
                }
                $allocatedQuantity = 0.0;

                foreach ($batchRows as $batch) {
                    if (!is_array($batch)) {
                        throw new RuntimeException(
                            'Format rincian batch tidak valid.'
                        );
                    }

                    $batchNumber = trim(
                        (string) ($batch['batch_number'] ?? '')
                    );
                    $batchNumber = $batchNumber !== '' ? $batchNumber : null;

                    // External lot/batch number is optional descriptive data.
                    // The internal lot identity is generated for every stock layer.
                    $quantity = $batch['quantity'] ?? 0;
                    $expiredAt = $batch['expired_at'] ?? null;

                    if (
                        !is_numeric($quantity) ||
                        !is_finite((float) $quantity) ||
                        (float) $quantity <= 0
                    ) {
                        throw new RuntimeException(
                            'Jumlah batch harus lebih besar dari nol.'
                        );
                    }

                    $quantity = (float) $quantity;

                    if (
                        $expiredAt !== null &&
                        (
                            !is_string($expiredAt) ||
                            !$this->isValidDate($expiredAt)
                        )
                    ) {
                        throw new RuntimeException(
                            'Format tanggal kedaluwarsa tidak valid.'
                        );
                    }

                    // Konversi ke satuan dasar produk.
                    $quantityBase = round(
                        $quantity * $conversionFactor,
                        3
                    );

                    if ($quantityBase <= 0) {
                        throw new RuntimeException(
                            'Jumlah batch dalam satuan dasar tidak valid.'
                        );
                    }

                    // Akumulasi menggunakan satuan Goods Receipt.
                    $allocatedQuantity += $quantity;

                    // Buat Product Batch.
                    $batchId = $this->productBatchModel->insert([
                        'lot_code'              => $this->generateLotCode(),
                        'product_id'            => (int) $item['product_id'],
                        'organization_id'       => $tenant['organization_id'],
                        'organization_unit_id'  => $tenant['organization_unit_id'],
                        'goods_receipt_item_id' => $itemId,
                        'source_type'           => 'goods_receipt',
                        'source_id'             => $receiptId,
                        'source_line_id'        => $itemId,
                        'batch_number'          => $batchNumber,
                        'expired_at'            => $expiredAt,
                        'received_quantity'     => $quantityBase,
                        'quantity_remaining'    => $quantityBase,
                        'unit_cost'             => $baseUnitCost,
                        'status'                => 'available',
                    ]);

                    if (!$batchId) {
                        throw new RuntimeException(
                            'Gagal membuat product batch.'
                        );
                    }

                    // Catat Stock Movement dalam satuan dasar.
                    $movementId = $this->stockMovementModel->insert([
                        'product_id'     => (int) $item['product_id'],
                        'organization_id' => $tenant['organization_id'],
                        'organization_unit_id' => $tenant['organization_unit_id'],
                        'location_id'    => $locationId,
                        'batch_id'       => (int) $batchId,
                        'movement_date'  => $receipt['received_date'],
                        'movement_type'  => 'in',
                        'reference_type' => 'goods_receipt',
                        'reference_id'   => $receiptId,
                        'quantity_in'    => $quantityBase,
                        'quantity_out'   => 0,
                        'unit_cost'      => $baseUnitCost,
                        'notes'          => 'Goods Receipt ' . $receipt['receipt_number'],
                        'created_by'     => $userId,
                        'created_at'     => date('Y-m-d H:i:s'),
                    ]);

                    if (!$movementId) {
                        throw new RuntimeException(
                            'Gagal mencatat stock movement.'
                        );
                    }

                    $this->inventoryBalances->receiveInventory(
                        $tenant['organization_id'],
                        $tenant['organization_unit_id'],
                        $locationId,
                        (int) $item['product_id'],
                        (int) $batchId,
                        $quantityBase,
                        $baseUnitCost,
                        $receipt['received_date'],
                        $expiredAt,
                        'goods_receipt',
                        $receiptId
                    );

                    // Keep the receipt-line detail as the auditable source of supplier lot data.
                    if (!$this->db->table('goods_receipt_item_lines')->insert([
                        'goods_receipt_item_id' => $itemId,
                        'batch_number' => $batchNumber,
                        'serial_number' => null,
                        'expired_at' => $expiredAt ?: null,
                        'quantity' => $quantity,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s'),
                    ])) {
                        throw new RuntimeException('Gagal menyimpan detail batch pada Goods Receipt.');
                    }

                    $createdBatches[] = (int) $batchId;
                }

                // Total alokasi batch harus sama dengan jumlah receipt item.
                if (
                    abs($allocatedQuantity - $receivedQuantity) > 0.0001
                ) {
                    throw DomainException::validation("Total batch tidak sama dengan jumlah penerimaan pada item {$itemId}.");
                }
            }

            // 8. Update Goods Receipt menjadi posted.
            if (!$this->goodsReceiptModel->update($receiptId, [
                'status'     => 'posted',
                'updated_by' => $userId,
            ])) {
                throw new RuntimeException(
                    'Gagal memperbarui status Goods Receipt.'
                );
            }

            // 9. Tentukan status Purchase Order berdasarkan satuan dasar.
            $allReceived = true;

            foreach ($poItems as $poItem) {
                $poItemId = (int) $poItem['id'];

                $orderedQuantity = (float) $poItem['quantity_base'];
                $postedQuantity = (float) $poItem['posted_quantity_base'];
                $currentQuantity = (float) (
                    $currentReceived[$poItemId] ?? 0
                );

                $totalReceived = $postedQuantity + $currentQuantity;

                if ($totalReceived + 0.0001 < $orderedQuantity) {
                    $allReceived = false;
                    break;
                }
            }

            $purchaseOrderStatus = $allReceived
                ? 'received'
                : 'partial';

            if (!$this->purchaseOrderModel->update($purchaseOrderId, [
                'status'     => $purchaseOrderStatus,
                'updated_by' => $userId,
            ])) {
                throw new RuntimeException(
                    'Gagal memperbarui status Purchase Order.'
                );
            }

            // 10. Post the accounting accrual on the same DB connection and transaction.
            (new AccountingService($this->db))->postGoodsReceipt(
                $receiptId,
                (string) $receipt['receipt_number'],
                (string) $receipt['received_date'],
                $accountingAmounts,
                $userId,
                $tenant
            );

            // 11. Commit transaction.
            if ($this->db->transStatus() === false) {
                throw new RuntimeException(
                    'Transaksi inventory gagal.'
                );
            }

            $this->db->transCommit();

            // Notify the PO creator after the inventory/accounting transaction commits.
            $poCreatorId = (int) ($purchaseOrder['created_by'] ?? 0);
            if ($poCreatorId > 0 && $poCreatorId !== $userId) {
                try {
                    (new NotificationService())->createForUser([
                        'organization_id' => $tenant['organization_id'],
                        'organization_unit_id' => $tenant['organization_unit_id'],
                        'recipient_user_id' => $poCreatorId,
                        'created_by' => $userId,
                        'category' => 'procurement',
                        'severity' => 'success',
                        'title' => 'Penerimaan barang diposting',
                        'message' => 'Goods Receipt ' . (string) $receipt['receipt_number'] . ' untuk PO ' . (string) ($purchaseOrder['order_number'] ?? $purchaseOrderId) . ' telah diposting.',
                        'source_module' => 'Procurement',
                        'entity_type' => 'goods_receipt',
                        'entity_id' => $receiptId,
                        'dedupe_key' => 'goods-receipt-posted:' . $receiptId,
                    ]);
                } catch (Throwable $notificationError) {
                    log_message('error', '[GoodsReceiptPostingService] Notification failed: ' . $notificationError->getMessage());
                }
            }

            return [
                'receipt_id'            => $receiptId,
                'receipt_number'        => $receipt['receipt_number'],
                'status'                => 'posted',
                'purchase_order_id'     => $purchaseOrderId,
                'purchase_order_status' => $purchaseOrderStatus,
                'batch_ids'             => $createdBatches,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }
}
