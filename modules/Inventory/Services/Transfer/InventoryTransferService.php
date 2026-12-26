<?php

declare(strict_types=1);

namespace Modules\Inventory\Services\Transfer;

use Config\Database;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use Modules\Core\Config\DatabaseConnect;
use Modules\Inventory\Models\StockMovementModel;
use Modules\Inventory\Services\InventoryBalanceService;
use Modules\Inventory\Services\InventoryPolicyService;
use Modules\Inventory\Services\Support\InventoryIssueStrategyResolver;
use Modules\Inventory\Services\InventoryScopeService;
use Modules\Inventory\Services\Support\InventoryTenantContext;
use Modules\Inventory\Services\Support\InventoryValidationHelpers;

class InventoryTransferService
{
    use InventoryValidationHelpers;

    protected $db;

    protected StockMovementModel $stockMovementModel;
    private InventoryBalanceService $inventoryBalances;
    private InventoryPolicyService $inventoryPolicies;
    private InventoryTenantContext $tenant;
    private InventoryScopeService $scope;

    public function __construct()
    {
        $this->db = Database::connect(config(DatabaseConnect::class)->con);
        $this->stockMovementModel = new StockMovementModel();
        $this->inventoryBalances = new InventoryBalanceService($this->db);
        $this->inventoryPolicies = new InventoryPolicyService($this->db);
        $this->tenant = new InventoryTenantContext();
        $this->scope = new InventoryScopeService($this->db);
    }

    public function getInventoryTransfers(array $filters = []): array
    {
        $tenant = $this->tenant->current();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 10)));

        $builder = $this->db->table('inventory_transfers t')
            ->select('t.*, src.location_code AS from_location_code, src.location_name AS from_location_name, dst.location_code AS to_location_code, dst.location_name AS to_location_name')
            ->join('inventory_locations src', 'src.id = t.from_location_id')
            ->join('inventory_locations dst', 'dst.id = t.to_location_id')
            ->where('t.organization_id', $tenant['organization_id'])
            ->where('t.organization_unit_id', $tenant['organization_unit_id']);

        if (!empty($filters['status'])) {
            $builder->where('t.status', (string) $filters['status']);
        }
        if (!empty($filters['search'])) {
            $builder->like('t.transfer_number', trim((string) $filters['search']));
        }

        $countBuilder = clone $builder;
        $total = $countBuilder->countAllResults();
        $items = $builder->orderBy('t.transfer_date', 'DESC')
            ->orderBy('t.id', 'DESC')
            ->get($perPage, ($page - 1) * $perPage)
            ->getResultArray();

        return [
            'items' => $items,
            'pagination' => $this->paginationData($page, $perPage, $total),
        ];
    }

    public function createInventoryTransfer(array $data, int $userId): int
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('User tidak valid.');
        }

        $tenant = $this->tenant->current();
        $fromId = $this->positiveInteger($data['from_location_id'] ?? null, 'Lokasi asal');
        $toId = $this->positiveInteger($data['to_location_id'] ?? null, 'Lokasi tujuan');
        if ($fromId === $toId) {
            throw new InvalidArgumentException('Lokasi asal dan tujuan harus berbeda.');
        }

        $rawTransferNotes = $data['notes'] ?? null;
        if ($rawTransferNotes !== null && !is_string($rawTransferNotes)) {
            throw new InvalidArgumentException('Catatan transfer harus berupa teks.');
        }

        $items = $data['items'] ?? null;
        if (!is_array($items) || $items === [] || count($items) > 500) {
            throw new InvalidArgumentException('Transfer harus memiliki 1 sampai 500 item.');
        }

        $fromId = $this->inventoryBalances->resolveLocationId(
            $tenant['organization_id'],
            $tenant['organization_unit_id'],
            $fromId
        );
        $toId = $this->inventoryBalances->resolveLocationId(
            $tenant['organization_id'],
            $tenant['organization_unit_id'],
            $toId
        );

        $normalized = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException('Format item transfer tidak valid.');
            }
            $batchId = $this->nullablePositiveInteger($item['batch_id'] ?? null, 'Batch');
            $productId = $batchId !== null
                ? null
                : $this->positiveInteger($item['product_id'] ?? null, 'Produk');
            $quantity = $item['quantity'] ?? null;
            if (!is_numeric($quantity) || !is_finite((float) $quantity) || (float) $quantity <= 0) {
                throw new InvalidArgumentException('Kuantitas transfer harus lebih besar dari nol.');
            }
            $normalizedQuantity = round((float) $quantity, 3);
            if ($normalizedQuantity <= 0) {
                throw new InvalidArgumentException('Kuantitas transfer minimal 0,001.');
            }
            $lineKey = ($productId ?? 0) . ':' . ($batchId === null ? 'none' : (string) $batchId);
            if (isset($normalized[$lineKey])) {
                throw new InvalidArgumentException('Produk/batch yang sama tidak boleh dikirim lebih dari sekali dalam satu transfer.');
            }
            $itemNotes = $item['notes'] ?? null;
            if ($itemNotes !== null && !is_string($itemNotes)) {
                throw new InvalidArgumentException('Catatan item transfer harus berupa teks.');
            }
            $normalized[$lineKey] = [
                'batch_id' => $batchId,
                'product_id' => $productId,
                'quantity' => $normalizedQuantity,
                'notes' => $itemNotes !== null ? trim($itemNotes) : null,
            ];
        }

        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi transfer inventory.');
        }
        try {
            $number = 'TRF-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $inserted = $this->db->table('inventory_transfers')->insert([
                'transfer_number' => $number,
                'organization_id' => $tenant['organization_id'],
                'organization_unit_id' => $tenant['organization_unit_id'],
                'from_location_id' => $fromId,
                'to_location_id' => $toId,
                'to_organization_unit_id' => $tenant['organization_unit_id'],
                'transfer_date' => date('Y-m-d H:i:s'),
                'status' => 'draft',
                'notes' => $rawTransferNotes !== null ? trim($rawTransferNotes) : null,
                'created_by' => $userId,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            if (!$inserted) {
                throw new RuntimeException('Gagal membuat dokumen transfer inventory.');
            }
            $transferId = (int) $this->db->insertID();

            foreach ($normalized as $line) {
                $batchId = $line['batch_id'];
                $batch = null;

                if ($batchId !== null) {
                    $batch = $this->db->query(
                        'SELECT id, product_id, unit_cost, serial_number, quantity_remaining, status
                         FROM product_batches
                         WHERE id = ?
                        AND organization_id = ?
                        AND (organization_unit_id IS NULL OR organization_unit_id = ?)',
                        [$batchId, $tenant['organization_id'], $tenant['organization_unit_id']]
                    )->getRowArray();

                    if ($batch === null || $batch['status'] !== 'available') {
                        throw new RuntimeException('Lot/serial transfer tidak ditemukan atau tidak tersedia pada organisasi/unit aktif.');
                    }
                    $productId = (int) $batch['product_id'];
                } else {
                    $productId = (int) ($line['product_id'] ?? 0);
                }

                $policy = $this->inventoryPolicies->resolve(
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $productId
                );

                if (!$policy['stock_managed']) {
                    throw new RuntimeException('Produk non-persediaan tidak dapat ditransfer.');
                }

                if ($policy['tracking_method'] === 'none') {
                    if ($batchId !== null) {
                        throw new RuntimeException('Produk tanpa tracking tidak boleh memakai referensi lot/serial.');
                    }
                    $balance = $this->db->table('inventory_balances')
                        ->where('organization_id', $tenant['organization_id'])
                        ->where('organization_unit_id', $tenant['organization_unit_id'])
                        ->where('location_id', $fromId)
                        ->where('product_id', $productId)
                        ->where('batch_id', null)
                        ->get()->getRowArray();
                    $unitCost = (float) ($balance['unit_cost'] ?? 0);
                } elseif ($policy['tracking_method'] === 'lot') {
                    if ($batchId === null || !empty($batch['serial_number'])) {
                        throw new RuntimeException('Produk tracking lot harus memakai lot yang valid, bukan serial.');
                    }
                    $unitCost = (float) $batch['unit_cost'];
                } else {
                    if (
                        $batchId === null
                        || empty($batch['serial_number'])
                        || abs((float) $line['quantity'] - 1.0) > 0.0001
                        || (float) $batch['quantity_remaining'] < 1
                    ) {
                        throw new RuntimeException('Setiap transfer produk serial harus memilih satu serial tersedia dengan kuantitas tepat 1.');
                    }
                    $unitCost = (float) $batch['unit_cost'];
                }

                $lineInserted = $this->db->table('inventory_transfer_items')->insert([
                    'transfer_id' => $transferId,
                    'organization_id' => $tenant['organization_id'],
                    'organization_unit_id' => $tenant['organization_unit_id'],
                    'product_id' => $productId,
                    'batch_id' => $batchId,
                    'quantity' => $line['quantity'],
                    'unit_cost' => $unitCost,
                    'notes' => $line['notes'],
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                if (!$lineInserted) {
                    throw new RuntimeException('Gagal menyimpan detail transfer inventory.');
                }
            }

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Transaksi pembuatan transfer inventory gagal.');
            }
            if (!$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan dokumen transfer inventory.');
            }
            return $transferId;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function postInventoryTransfer(int $transferId, int $userId): array
    {
        if ($transferId < 1 || $userId < 1) {
            throw new InvalidArgumentException('ID transfer atau user tidak valid.');
        }

        $tenant = $this->tenant->current();
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi transfer inventory.');
        }

        try {
            $transfer = $this->db->query(
                'SELECT * FROM inventory_transfers
                 WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
                 FOR UPDATE',
                [$transferId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();

            if ($transfer === null) {
                throw new RuntimeException('Dokumen transfer inventory tidak ditemukan.');
            }
            if ($transfer['status'] !== 'draft') {
                throw new RuntimeException('Hanya transfer berstatus draft yang dapat diposting.');
            }

            $fromId = $this->inventoryBalances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $transfer['from_location_id']
            );
            $toId = $this->inventoryBalances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $transfer['to_location_id']
            );

            $items = $this->db->query(
                'SELECT * FROM inventory_transfer_items
                 WHERE transfer_id = ? ORDER BY product_id ASC, batch_id ASC, id ASC FOR UPDATE',
                [$transferId]
            )->getResultArray();
            if ($items === []) {
                throw new RuntimeException('Transfer tidak memiliki item.');
            }

            foreach ($items as $item) {
                $batchId = $item['batch_id'] !== null ? (int) $item['batch_id'] : null;
                $productId = (int) $item['product_id'];
                $quantity = round((float) $item['quantity'], 3);
                $policy = $this->inventoryPolicies->resolve(
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $productId
                );

                if (!$policy['stock_managed']) {
                    throw new RuntimeException('Produk non-persediaan tidak dapat ditransfer.');
                }

                if ($batchId !== null) {
                    $batch = $this->db->query(
                        'SELECT id, serial_number, quantity_remaining, status, expired_at
                         FROM product_batches
                         WHERE id = ? AND product_id = ?
                        AND organization_id = ?
                        AND (organization_unit_id IS NULL OR organization_unit_id = ?)
                        FOR UPDATE',
                        [$batchId, $productId, $tenant['organization_id'], $tenant['organization_unit_id']]
                    )->getRowArray();

                    if ($batch === null || $batch['status'] !== 'available') {
                        throw new RuntimeException('Lot/serial transfer tidak lagi valid pada organisasi/unit aktif.');
                    }

                    if ($policy['tracking_method'] === 'lot' && !empty($batch['serial_number'])) {
                        throw new RuntimeException('Identitas serial tidak dapat diproses sebagai lot biasa.');
                    }

                    // Batch lot yang sudah kedaluwarsa tidak boleh dipindahkan.
                    if (
                        $policy['tracking_method'] === 'lot'
                        && !empty($batch['expired_at'])
                        && $batch['expired_at'] < date('Y-m-d')
                    ) {
                        throw new RuntimeException('Lot transfer sudah kedaluwarsa dan tidak dapat dipindahkan.');
                    }

                    if (
                        $policy['tracking_method'] === 'serial'
                        && (
                            empty($batch['serial_number'])
                            || abs($quantity - 1.0) > 0.0001
                            || (float) $batch['quantity_remaining'] < 1
                        )
                    ) {
                        throw new RuntimeException('Transfer serial harus memindahkan satu serial dengan kuantitas tepat 1.');
                    }

                    if ($policy['tracking_method'] === 'none') {
                        throw new RuntimeException('Produk tanpa tracking tidak boleh memakai referensi lot/serial.');
                    }
                } elseif ($policy['tracking_method'] !== 'none') {
                    throw new RuntimeException('Produk lot/serial harus memiliki referensi lot atau serial.');
                }
                $source = $this->db->query(
                    'SELECT * FROM inventory_balances
                     WHERE organization_id = ?
                       AND organization_unit_id = ?
                       AND location_id = ?
                       AND product_id = ?
                       AND batch_key = ?
                     FOR UPDATE',
                    [
                        $tenant['organization_id'],
                        $tenant['organization_unit_id'],
                        $fromId,
                        $productId,
                        $batchId ?? 0,
                    ]
                )->getRowArray();

                if ($source === null || (float) $source['quantity_available'] + 0.000001 < $quantity) {
                    throw new RuntimeException('Stok pada lokasi asal tidak mencukupi untuk transfer batch ' . $batchId . '.');
                }

                // Pindahkan layer biaya yang benar-benar terpakai agar FIFO/FEFO dan
                // nilai persediaan tetap sama setelah perpindahan lokasi.
                $issueStrategy = InventoryIssueStrategyResolver::resolve($policy['issue_strategy']);
                $consumedLayers = $this->inventoryBalances->consumeInventory(
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $fromId,
                    $productId,
                    $batchId,
                    $quantity,
                    $issueStrategy,
                    $policy['costing_method']
                );

                $isWeightedAverage = $policy['costing_method'] === 'weighted_average';
                $averageCost = (float) $source['unit_cost'];
                $transferredQuantity = 0.0;
                $transferredCost = 0.0;

                foreach ($consumedLayers as $layer) {
                    $layerQuantity = (float) $layer['quantity'];
                    $receiveCost = $isWeightedAverage ? $averageCost : (float) $layer['unit_cost'];

                    $transferredQuantity += $layerQuantity;
                    $transferredCost += $layerQuantity * $receiveCost;

                    $this->inventoryBalances->receiveInventory(
                        $tenant['organization_id'],
                        $tenant['organization_unit_id'],
                        $toId,
                        $productId,
                        $batchId,
                        $layerQuantity,
                        $receiveCost,
                        (string) $layer['received_at'],
                        $layer['expired_at'] !== null ? (string) $layer['expired_at'] : null
                    );

                    // Persist the valuation-layer lineage for this transfer item.
                    // The row is written in the same transaction as balance changes,
                    // so a failed transfer cannot leave an orphan lineage record.
                    $lineageInserted = $this->db->table('inventory_transfer_item_layers')->insert([
                        'transfer_item_id' => (int) $item['id'],
                        'organization_id' => $tenant['organization_id'],
                        'batch_id' => $batchId,
                        'destination_batch_id' => $batchId,
                        'quantity' => round($layerQuantity, 3),
                        'unit_cost' => round($receiveCost, 6),
                        'received_at' => (string) $layer['received_at'],
                        'expired_at' => $layer['expired_at'] !== null ? (string) $layer['expired_at'] : null,
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    if (!$lineageInserted) {
                        throw new RuntimeException('Gagal mencatat lineage layer transfer inventory.');
                    }
                }

                $transferUnitCost = $transferredQuantity > 0
                    ? round($transferredCost / $transferredQuantity, 6)
                    : (float) $item['unit_cost'];

                foreach ([
                    ['location_id' => $fromId, 'movement_type' => 'out', 'quantity_in' => 0, 'quantity_out' => $quantity],
                    ['location_id' => $toId, 'movement_type' => 'in', 'quantity_in' => $quantity, 'quantity_out' => 0],
                ] as $movement) {
                    $ok = $this->stockMovementModel->insert([
                        'product_id' => $productId,
                        'organization_id' => $tenant['organization_id'],
                        'organization_unit_id' => $tenant['organization_unit_id'],
                        'location_id' => $movement['location_id'],
                        'batch_id' => $batchId,
                        'movement_date' => date('Y-m-d H:i:s'),
                        'movement_type' => $movement['movement_type'],
                        'reference_type' => 'inventory_transfer',
                        'reference_id' => $transferId,
                        'quantity_in' => $movement['quantity_in'],
                        'quantity_out' => $movement['quantity_out'],
                        'unit_cost' => $transferUnitCost,
                        'notes' => 'Transfer ' . $transfer['transfer_number'],
                        'created_by' => $userId,
                    ]);
                    if (!$ok) {
                        throw new RuntimeException('Gagal mencatat mutasi transfer inventory.');
                    }
                }
            }

            $this->db->table('inventory_transfers')
                ->where('id', $transferId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('status', 'draft')
                ->update([
                    'status' => 'posted',
                    'posted_by' => $userId,
                    'posted_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

            if ($this->db->affectedRows() !== 1) {
                throw new RuntimeException('Status transfer gagal diperbarui.');
            }

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Transaksi posting transfer inventory gagal.');
            }
            if (!$this->db->transCommit()) {
                throw new RuntimeException('Gagal memposting transfer inventory.');
            }

            return [
                'transfer_id' => $transferId,
                'transfer_number' => $transfer['transfer_number'],
                'status' => 'posted',
                'total_items' => count($items),
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }


}
