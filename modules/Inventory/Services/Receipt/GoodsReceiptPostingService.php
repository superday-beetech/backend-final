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

    /**
     * Void a posted receipt only when every source-linked valuation layer is
     * untouched and no invoice/return has consumed its commercial quantity.
     */
    public function voidGoodsReceipt(int $receiptId, string $reason, int $userId): array
    {
        $reason = trim($reason);
        if ($receiptId < 1 || $reason === '' || mb_strlen($reason) > 500) {
            throw DomainException::validation('ID dan alasan pembatalan Goods Receipt wajib diisi.');
        }
        $tenant = $this->tenant->current();
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi inventory.');
        }
        try {
            $receiptRef = $this->db->table('goods_receipts')
                ->select('id, purchase_order_id')
                ->where('id', $receiptId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('deleted_at', null)
                ->get()->getRowArray();
            if (!$receiptRef) {
                throw DomainException::notFound('Goods Receipt tidak ditemukan pada unit aktif.');
            }
            $purchaseOrderId = (int) $receiptRef['purchase_order_id'];
            $purchaseOrder = $this->db->query(
                'SELECT * FROM purchase_orders
                 WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
                 FOR UPDATE',
                [$purchaseOrderId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();
            if (!$purchaseOrder) {
                throw DomainException::notFound('Purchase Order asal tidak ditemukan.');
            }
            $this->db->query(
                'SELECT id FROM purchase_order_items WHERE purchase_order_id = ? ORDER BY id ASC FOR UPDATE',
                [$purchaseOrderId]
            )->getResultArray();
            $receipt = $this->db->query(
                'SELECT * FROM goods_receipts
                 WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
                   AND deleted_at IS NULL
                 FOR UPDATE',
                [$receiptId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();
            if (!$receipt || $receipt['status'] !== 'posted') {
                throw DomainException::conflict('Hanya Goods Receipt posted yang dapat dibatalkan.');
            }

            $items = $this->db->query(
                'SELECT * FROM goods_receipt_items
                 WHERE goods_receipt_id = ? ORDER BY id ASC FOR UPDATE',
                [$receiptId]
            )->getResultArray();
            if ($items === []) {
                throw DomainException::conflict('Goods Receipt tidak memiliki item untuk dibalik.');
            }

            $receiptItemIds = array_map(static fn (array $row): int => (int) $row['id'], $items);
            $placeholders = implode(',', array_fill(0, count($receiptItemIds), '?'));
            $invoiceUse = $this->db->query(
                "SELECT COUNT(*) AS total
                 FROM purchase_invoice_receipt_allocations pira
                 INNER JOIN purchase_invoice_items pii ON pii.id = pira.purchase_invoice_item_id
                 INNER JOIN purchase_invoices pi ON pi.id = pii.purchase_invoice_id
                 WHERE pira.goods_receipt_item_id IN ({$placeholders})
                   AND pi.status <> 'void' AND pi.deleted_at IS NULL
                   AND pi.organization_id = ? AND pi.organization_unit_id = ?",
                [...$receiptItemIds, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();
            if ((int) ($invoiceUse['total'] ?? 0) > 0) {
                throw DomainException::conflict('Goods Receipt tidak dapat dibatalkan karena sudah ditautkan ke invoice. Batalkan atau lepaskan invoice terlebih dahulu.');
            }
            $returnUse = $this->db->query(
                "SELECT COUNT(*) AS total
                 FROM purchase_return_items pri
                 INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                 WHERE pri.goods_receipt_item_id IN ({$placeholders})
                   AND pr.status = 'posted'
                   AND pr.organization_id = ? AND pr.organization_unit_id = ?",
                [...$receiptItemIds, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();
            if ((int) ($returnUse['total'] ?? 0) > 0) {
                throw DomainException::conflict('Goods Receipt tidak dapat dibatalkan karena sudah memiliki retur supplier posted.');
            }

            $layers = $this->db->query(
                "SELECT id, goods_receipt_item_id
                 FROM inventory_layers
                 WHERE organization_id = ? AND organization_unit_id = ?
                   AND source_type = 'goods_receipt' AND source_id = ?
                 ORDER BY id ASC FOR UPDATE",
                [$tenant['organization_id'], $tenant['organization_unit_id'], $receiptId]
            )->getResultArray();
            $changedBatches = $this->db->query(
                "SELECT COUNT(*) AS total
                 FROM product_batches pb
                 INNER JOIN goods_receipt_items gri ON gri.id = pb.goods_receipt_item_id
                 WHERE gri.goods_receipt_id = ?
                   AND pb.organization_id = ? AND pb.organization_unit_id = ?
                   AND pb.quantity_remaining <> pb.received_quantity",
                [$receiptId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();
            if ((int) ($changedBatches['total'] ?? 0) > 0) {
                throw DomainException::conflict('Goods Receipt tidak dapat dibatalkan karena kuantitas salah satu batch sudah berubah.');
            }
            $batchLayersMissing = $this->db->query(
                "SELECT COUNT(*) AS total
                 FROM product_batches pb
                 INNER JOIN goods_receipt_items gri ON gri.id = pb.goods_receipt_item_id
                 LEFT JOIN inventory_layers il
                   ON il.batch_id = pb.id
                  AND il.organization_id = pb.organization_id
                  AND il.organization_unit_id = pb.organization_unit_id
                  AND il.source_type = 'goods_receipt'
                  AND il.source_id = ?
                 WHERE gri.goods_receipt_id = ?
                   AND pb.organization_id = ? AND pb.organization_unit_id = ?
                   AND il.id IS NULL",
                [$receiptId, $receiptId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();
            if ((int) ($batchLayersMissing['total'] ?? 0) > 0) {
                throw DomainException::conflict('Lapisan valuasi batch tidak lengkap. Goods Receipt tidak dapat dibatalkan otomatis.');
            }
            $expectedStockItems = 0;
            $layerCounts = [];
            foreach ($layers as $layer) {
                $receiptItemId = (int) $layer['goods_receipt_item_id'];
                $layerCounts[$receiptItemId] = ($layerCounts[$receiptItemId] ?? 0) + 1;
            }
            foreach ($items as $item) {
                $policy = $this->inventoryPolicies->resolve(
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    (int) $item['product_id']
                );
                if ($policy['stock_managed']) {
                    $expectedStockItems++;
                    if (($layerCounts[(int) $item['id']] ?? 0) < 1) {
                        throw DomainException::conflict('Sumber lapisan stok Goods Receipt tidak lengkap. Gunakan retur/penyesuaian stok untuk koreksi.');
                    }
                }
            }
            if ($expectedStockItems > 0 && $layers === []) {
                throw DomainException::conflict('Goods Receipt ini dibuat sebelum pelacakan sumber lapisan stok tersedia. Gunakan retur/penyesuaian stok untuk koreksi.');
            }

            foreach ($layers as $layer) {
                $reversed = $this->inventoryBalances->reverseReceiptLayer(
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    (int) $layer['id'],
                    $receiptId
                );
                $movementId = $this->stockMovementModel->insert([
                    'product_id' => $reversed['product_id'],
                    'organization_id' => $tenant['organization_id'],
                    'organization_unit_id' => $tenant['organization_unit_id'],
                    'location_id' => $reversed['location_id'],
                    'batch_id' => $reversed['batch_id'],
                    'movement_type' => 'out',
                    'reference_type' => 'goods_receipt_void',
                    'reference_id' => $receiptId,
                    'quantity_in' => 0,
                    'quantity_out' => $reversed['quantity'],
                    'unit_cost' => $reversed['unit_cost'],
                    'notes' => 'Pembatalan Goods Receipt ' . $receipt['receipt_number'],
                    'created_by' => $userId,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                if (!$movementId) {
                    throw new RuntimeException('Gagal mencatat mutasi pembalik Goods Receipt.');
                }
            }

            $this->db->query(
                "UPDATE product_batches pb
                 INNER JOIN goods_receipt_items gri ON gri.id = pb.goods_receipt_item_id
                 SET pb.quantity_remaining = 0, pb.status = 'depleted', pb.updated_at = ?
                 WHERE gri.goods_receipt_id = ?
                   AND pb.organization_id = ? AND pb.organization_unit_id = ?
                   AND pb.quantity_remaining = pb.received_quantity",
                [date('Y-m-d H:i:s'), $receiptId, $tenant['organization_id'], $tenant['organization_unit_id']]
            );

            (new AccountingService($this->db))->reverseGoodsReceipt(
                $receiptId,
                (string) $receipt['receipt_number'],
                $userId,
                $tenant
            );
            $this->db->table('goods_receipts')
                ->where('id', $receiptId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->update([
                    'status' => 'cancelled',
                    'void_reason' => $reason,
                    'voided_by' => $userId,
                    'voided_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

            $otherPostedReceipts = (int) $this->db->table('goods_receipts')
                ->where('purchase_order_id', $purchaseOrderId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('status', 'posted')
                ->where('deleted_at', null)
                ->countAllResults();
            if (in_array((string) $purchaseOrder['status'], ['received', 'partial'], true)) {
                $this->purchaseOrderModel->update($purchaseOrderId, [
                    'status' => $otherPostedReceipts > 0 ? 'partial' : 'approved',
                    'updated_by' => $userId,
                ]);
            }

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Transaksi pembatalan Goods Receipt gagal.');
            }
            if (!$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan pembatalan Goods Receipt.');
            }
            return ['receipt_id' => $receiptId, 'status' => 'cancelled'];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function postGoodsReceipt(
        int $receiptId,
        array $batchBreakdown,
        int $userId,
        array $serialBreakdown = []
    ): array {
        $tenant = $this->tenant->current();

        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi inventory.');
        }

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
                        if (is_string($expiredAt) && $expiredAt !== '' && $expiredAt < date('Y-m-d')) {
                            throw DomainException::validation("Serial {$serialNumber} sudah kedaluwarsa dan tidak dapat diterima sebagai stok baru.");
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
                    if (is_string($expiredAt) && $expiredAt !== '' && $expiredAt < date('Y-m-d')) {
                        throw DomainException::validation(
                            'Batch ' . ($batchNumber ?? '(tanpa nomor lot)') . ' sudah kedaluwarsa dan tidak dapat diterima sebagai stok baru.'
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

            if (!$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan posting Goods Receipt.');
            }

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
