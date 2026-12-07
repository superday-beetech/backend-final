<?php

declare(strict_types=1);

namespace Modules\Procurement\Controllers\API\V1;

use App\Core\ApiController;
use App\Enum\ApiErrorCode;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Modules\Core\Config\DatabaseConnect;
use Modules\Inventory\Services\InventoryService;
use Modules\Procurement\Services\ProcurementService;
use RuntimeException;
use Throwable;

/**
 * Semua logika bisnis ada di service:
 *  - ProcurementService::createGoodsReceipt()  (draft)
 *  - InventoryService::postGoodsReceipt()      (posting stok)
 *
 * Pasang filter permission di route, terpisah untuk create dan post
 * (post mengubah stok), mis. procurement.gr.create dan procurement.gr.post.
 */
class GoodsReceiptApiController extends ApiController
{
    protected $db;

    protected ProcurementService $procurementService;
    protected InventoryService $inventoryService;


    public function __construct()
    {
        $dbGroup = config(DatabaseConnect::class);
        $this->db = Database::connect($dbGroup->con);

        $this->procurementService = new ProcurementService();
        $this->inventoryService = new InventoryService();
    }

    private function respondError(string $message, int $status): ResponseInterface
    {
        return $this->apiFail(
            ApiErrorCode::fromHttpStatus($status),
            $message,
            statusOverride: $status
        );
    }


    /**
     * Header + item GR, dibatasi tenant.
     *
     * Progress item:
     * - quantity_received_total: akumulasi GR posted.
     * - quantity_reserved_total: akumulasi GR draft.
     * - quantity_remaining: sisa PO setelah posted dan draft.
     *
     * Batch ditampilkan dalam satuan dasar produk karena product_batches
     * menyimpan received_quantity dalam satuan dasar.
     */
    private function loadReceiptDetail(int $id, array $tenant): ?array
    {
        $receipt = $this->db->table('goods_receipts gr')
            ->select([
                'gr.*',
                'po.order_number',
                'po.supplier_id',
                's.name AS supplier_name',
                's.phone AS supplier_phone',
                's.email AS supplier_email',
                's.address AS supplier_address',
            ])
            ->join(
                'purchase_orders po',
                'po.id = gr.purchase_order_id'
                    . ' AND po.organization_id = gr.organization_id'
                    . ' AND po.organization_unit_id = gr.organization_unit_id',
                'left'
            )
            ->join(
                'suppliers s',
                's.id = po.supplier_id AND s.organization_id = po.organization_id',
                'left'
            )
            ->where('gr.id', $id)
            ->where('gr.organization_id', $tenant['organization_id'])
            ->where('gr.organization_unit_id', $tenant['organization_unit_id'])
            ->where('gr.deleted_at', null)
            ->get()
            ->getRowArray();

        if (!$receipt) {
            return null;
        }

        $items = $this->db->table('goods_receipt_items gri')
            ->select([
                'gri.id',
                'gri.goods_receipt_id',
                'gri.purchase_order_item_id',
                'gri.product_id',
                'gri.quantity_received',
                'gri.unit_id',
                'gri.conversion_factor',
                'gri.quantity_base',
                'gri.unit_cost',
                'gri.notes',

                'poi.quantity AS ordered_quantity',
                'poi.quantity_base AS ordered_quantity_base',

                'p.sku',
                'p.name AS product_name',

                'u.name AS unit_name',
                'u.abbreviation AS unit_abbreviation',
            ])
            ->join(
                'purchase_order_items poi',
                'poi.id = gri.purchase_order_item_id',
                'left'
            )
            ->join(
                'products p',
                'p.id = gri.product_id',
                'left'
            )
            ->join(
                'units u',
                'u.id = gri.unit_id',
                'left'
            )
            ->where('gri.goods_receipt_id', $id)
            ->orderBy('gri.id', 'ASC')
            ->get()
            ->getResultArray();

        if (empty($items)) {
            $receipt['items'] = [];
            return $receipt;
        }

        /*
         * Ambil progres seluruh GR untuk PO yang sama.
         * GR posted = penerimaan aktual.
         * GR draft  = kuantitas yang sedang direservasi.
         *
         * Semua angka di sini memakai satuan item GR/PO,
         * konsisten dengan quantity_received pada PO detail.
         */
        $progressRows = $this->db->query(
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
            ) AS quantity_reserved_total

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
                (int) $receipt['purchase_order_id'],
            ]
        )->getResultArray();

        $progress = [];

        foreach ($progressRows as $row) {
            $progress[(int) $row['purchase_order_item_id']] = [
                'quantity_received_total' => (string) $row['quantity_received_total'],
                'quantity_reserved_total' => (string) $row['quantity_reserved_total'],
            ];
        }

        /*
         * Ambil batch yang dibuat dari setiap item GR ini.
         * received_quantity dan quantity_remaining pada product_batches
         * disimpan dalam satuan dasar produk.
         */
        $receiptItemIds = array_map(
            static fn (array $item): int => (int) $item['id'],
            $items
        );

        $batchRows = $this->db->table('product_batches pb')
            ->select([
                'pb.id',
                'pb.goods_receipt_item_id',
                'pb.batch_number',
                'pb.expired_at',
                'pb.received_quantity',
                'pb.quantity_remaining',
                'pb.unit_cost',
                'pb.status',
            ])
            ->where('pb.organization_id', $tenant['organization_id'])
            ->where('pb.organization_unit_id', $tenant['organization_unit_id'])
            ->whereIn('pb.goods_receipt_item_id', $receiptItemIds)
            ->orderBy('pb.id', 'ASC')
            ->get()
            ->getResultArray();

        $batchesByReceiptItem = [];

        foreach ($batchRows as $batch) {
            $receiptItemId = (int) $batch['goods_receipt_item_id'];

            $batchesByReceiptItem[$receiptItemId][] = $batch;
        }

        foreach ($items as &$item) {
            $itemId = (int) $item['id'];
            $poItemId = (int) $item['purchase_order_item_id'];

            $itemProgress = $progress[$poItemId] ?? [
                'quantity_received_total' => '0',
                'quantity_reserved_total' => '0',
            ];

            $ordered = (float) ($item['ordered_quantity'] ?? 0);
            $received = (float) $itemProgress['quantity_received_total'];
            $reserved = (float) $itemProgress['quantity_reserved_total'];

            $remaining = max(0, $ordered - $received - $reserved);

            $item['quantity_received_total'] =
                $itemProgress['quantity_received_total'];

            $item['quantity_reserved_total'] =
                $itemProgress['quantity_reserved_total'];

            $item['quantity_remaining'] = number_format(
                $remaining,
                4,
                '.',
                ''
            );

            $item['batches'] = $batchesByReceiptItem[$itemId] ?? [];
        }

        unset($item);

        $receipt['items'] = $items;

        return $receipt;
    }


    /**
     * GET /goods-receipts
     * Query: search, status, purchase_order_id, page, per_page
     */
    public function index()
    {
        try {
            $tenant = $this->procurementService->currentTenant();

            $page = max(1, (int) $this->request->getGet('page'));
            $perPage = max(
                1,
                min(100, (int) ($this->request->getGet('per_page') ?? 10))
            );

            $search = trim((string) $this->request->getGet('search'));
            $status = trim((string) $this->request->getGet('status'));
            $purchaseOrderId = (int) $this->request->getGet('purchase_order_id');

            $builder = $this->db->table('goods_receipts gr')
                ->select([
                    'gr.*',
                    'po.order_number',
                    's.name AS supplier_name',
                ])
                ->join(
                    'purchase_orders po',
                    'po.id = gr.purchase_order_id
                 AND po.organization_id = gr.organization_id
                 AND po.organization_unit_id = gr.organization_unit_id',
                    'inner'
                )
                ->join(
                    'suppliers s',
                    's.id = po.supplier_id
                 AND s.organization_id = po.organization_id',
                    'left'
                )
                ->where('gr.organization_id', $tenant['organization_id'])
                ->where('gr.organization_unit_id', $tenant['organization_unit_id'])
                ->where('gr.deleted_at', null);

            if ($search !== '') {
                $builder->groupStart()
                    ->like('gr.receipt_number', $search)
                    ->orLike('po.order_number', $search)
                    ->orLike('s.name', $search)
                    ->groupEnd();
            }

            if ($status !== '') {
                $builder->where('gr.status', $status);
            }

            if ($purchaseOrderId > 0) {
                $builder->where('gr.purchase_order_id', $purchaseOrderId);
            }

            $total = (clone $builder)->countAllResults();

            $totalPages = (int) ceil($total / $perPage);

            $receipts = $builder
                ->orderBy('gr.id', 'DESC')
                ->limit($perPage, ($page - 1) * $perPage)
                ->get()
                ->getResultArray();

            return $this->apiOk([
                'items' => $receipts,
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => $totalPages,
                    'has_next' => $page < $totalPages,
                    'has_prev' => $page > 1,
                ],
            ], 'Daftar penerimaan barang berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->handleException(
                $e,
                'Gagal mengambil daftar Goods Receipt.'
            );
        }
    }

    /**
     * GET /goods-receipts/{id}
     */
    public function show($id = null)
    {
        $id = $this->validId($id);

        if ($id === null) {
            return $this->respondError('ID Goods Receipt tidak valid.', 400);
        }

        try {
            $receipt = $this->loadReceiptDetail($id, $this->procurementService->currentTenant());

            if ($receipt === null) {
                return $this->respondError('Goods Receipt tidak ditemukan.', 404);
            }

            return $this->apiOk($receipt, 'Detail Goods Receipt berhasil diambil.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal mengambil detail Goods Receipt.');
        }
    }

    /**
     * POST /goods-receipts
     *
     * Payload:
     * {
     *   "receipt_number": "GR-001",
     *   "purchase_order_id": 1,
     *   "received_date": "2026-11-05",
     *   "supplier_delivery_number": "SJ-001",
     *   "notes": "Penerimaan barang",
     *   "items": [
     *     { "purchase_order_item_id": 1, "quantity_received": 100, "notes": null }
     *   ]
     * }
     *
     * unit_cost dari client diabaikan: harga selalu mengikuti item PO.
     */
    public function createGoodsReceipt()
    {
        $data = $this->getRequestData();

        if ($data === null) {
            return $this->apiFail('Payload JSON tidak valid.', 400);
        }

        try {
            $userId = $this->procurementService->currentUserId();

            $receiptId = $this->procurementService->createGoodsReceipt(
                $data,
                $userId
            );

            $tenant = $this->procurementService->currentTenant();

            $receipt = $this->db->table('goods_receipts')
                ->where('id', $receiptId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('deleted_at', null)
                ->get()
                ->getRowArray();

            if (!$receipt) {
                throw new RuntimeException(
                    'Goods Receipt berhasil disimpan tetapi gagal dimuat kembali.'
                );
            }

            $receipt['items'] = $this->db->table('goods_receipt_items')
                ->where('goods_receipt_id', $receiptId)
                ->orderBy('id', 'ASC')
                ->get()
                ->getResultArray();

            return $this->apiOk(
                $receipt,
                'Goods Receipt berhasil dibuat sebagai draft.',
                201
            );
        } catch (Throwable $e) {
            log_message(
                'error',
                '[GoodsReceiptApiController::createGoodsReceipt] ' . $e->getMessage()
            );

            return $this->handleException(
                $e,
                'Terjadi kesalahan saat membuat Goods Receipt.'
            );
        }
    }

    /**
     * POST /goods-receipts/{id}/post
     *
     * Payload:
     * {
     *   "batch_breakdown": {
     *     "<id item goods receipt>": [
     *       { "batch_number": "BATCH-001", "expired_at": "2027-12-31", "quantity": 60 },
     *       { "batch_number": "BATCH-002", "expired_at": "2028-06-30", "quantity": 40 }
     *     ]
     *   }
     * }
     *
     * quantity batch memakai satuan Goods Receipt; total per item harus sama dengan
     * quantity_received. expired_at wajib dan harus setelah tanggal penerimaan.
     */
    public function postGoodsReceipt($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->respondError('ID Goods Receipt tidak valid.', 400);
        }

        try {
            $data = $this->getRequestData();
            if ($data === null) {
                return $this->respondError('Payload JSON tidak valid.', 400);
            }

            $batchBreakdown = $data['batch_breakdown'] ?? null;
            if (!is_array($batchBreakdown) || $batchBreakdown === []) {
                return $this->respondError('Rincian batch wajib diisi.', 422);
            }

            $result = $this->inventoryService->postGoodsReceipt(
                $id,
                $batchBreakdown,
                $this->requireUserId()
            );

            return $this->apiOk(
                $result,
                'Goods Receipt berhasil diposting. Stok dan batch berhasil dicatat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Terjadi kesalahan saat mem-posting Goods Receipt.');
        }
    }

    /**
     * DELETE /goods-receipts/{id}   (tambahkan route ini di Routes.php)
     * Soft delete. Hanya GR draft; GR posted ditolak 409.
     */
    public function deleteGoodsReceipt($id = null)
    {
        $id = $this->validId($id);
        if ($id === null) {
            return $this->respondError('ID Goods Receipt tidak valid.', 400);
        }

        try {
            $this->procurementService->deleteGoodsReceipt($id);

            return $this->apiOk(null, 'Goods Receipt berhasil dihapus.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Terjadi kesalahan saat menghapus Goods Receipt.');
        }
    }

    public function numberPreview()
    {
        try {
            return $this->apiOk(
                [
                    'receipt_number' => $this->procurementService
                        ->previewGoodsReceiptNumber(),
                ],
                'Preview nomor Goods Receipt berhasil dibuat.'
            );
        } catch (\Throwable $e) {
            return $this->handleException(
                $e,
                'Gagal membuat preview nomor Goods Receipt.'
            );
        }
    }
}
