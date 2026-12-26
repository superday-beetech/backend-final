<?php

declare(strict_types=1);

namespace Modules\Inventory\Services\Adjustment;

use Config\Database;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use Modules\Accounting\Services\AccountingService;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Services\Notifications\NotificationService;
use Modules\Inventory\Models\StockMovementModel;
use Modules\Inventory\Services\InventoryBalanceService;
use Modules\Inventory\Services\InventoryPolicyService;
use Modules\Inventory\Services\Support\InventoryIssueStrategyResolver;
use Modules\Inventory\Services\Support\InventoryTenantContext;

final class InventoryAdjustmentService
{
    private $db;
    private InventoryBalanceService $balances;
    private InventoryPolicyService $policies;
    private InventoryTenantContext $tenant;
    private StockMovementModel $movements;

    public function __construct()
    {
        $this->db = Database::connect(config(DatabaseConnect::class)->con);
        $this->balances = new InventoryBalanceService($this->db);
        $this->policies = new InventoryPolicyService($this->db);
        $this->tenant = new InventoryTenantContext();
        $this->movements = new StockMovementModel();
    }

    public function getAdjustments(array $filters = []): array
    {
        $tenant = $this->tenant->current();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 10)));
        $builder = $this->db->table('stock_adjustments a')
            ->select('a.*, l.location_code, l.location_name')
            ->join('inventory_locations l', 'l.id = a.location_id AND l.organization_id = a.organization_id AND l.organization_unit_id = a.organization_unit_id', 'left', false)
            ->where('a.organization_id', $tenant['organization_id'])
            ->where('a.organization_unit_id', $tenant['organization_unit_id']);

        if (!empty($filters['location_id'])) {
            $locationId = $this->balances->resolveLocationId(
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                (int) $filters['location_id']
            );
            $builder->where('a.location_id', $locationId);
        }
        if (!empty($filters['status'])) {
            $builder->where('a.status', trim((string) $filters['status']));
        }
        if (!empty($filters['date_from'])) {
            $builder->where('a.adjustment_date >=', $filters['date_from']);
        }
        if (!empty($filters['date_to'])) {
            $builder->where('a.adjustment_date <=', $filters['date_to']);
        }
        if (!empty($filters['search'])) {
            $builder->groupStart()
                ->like('a.adjustment_number', trim((string) $filters['search']))
                ->orLike('a.reason', trim((string) $filters['search']))
                ->groupEnd();
        }

        $count = clone $builder;
        $total = $count->countAllResults();
        $items = $builder->orderBy('a.adjustment_date', 'DESC')
            ->orderBy('a.id', 'DESC')
            ->get($perPage, ($page - 1) * $perPage)
            ->getResultArray();

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => (int) ceil($total / $perPage),
                'has_next' => $page * $perPage < $total,
                'has_prev' => $page > 1,
            ],
        ];
    }

    public function getAdjustmentDetail(int $id): array
    {
        $tenant = $this->tenant->current();
        $header = $this->db->table('stock_adjustments a')
            ->select('a.*, l.location_code, l.location_name')
            ->join('inventory_locations l', 'l.id = a.location_id AND l.organization_id = a.organization_id AND l.organization_unit_id = a.organization_unit_id', 'left', false)
            ->where('a.id', $id)
            ->where('a.organization_id', $tenant['organization_id'])
            ->where('a.organization_unit_id', $tenant['organization_unit_id'])
            ->get()->getRowArray();

        if ($header === null) {
            throw new RuntimeException('Dokumen stock adjustment tidak ditemukan.');
        }

        $items = $this->db->table('stock_adjustment_items i')
            ->select('i.*, p.sku, p.name AS product_name, pb.batch_number, pb.lot_code, pb.expired_at, pb.serial_number')
            ->join('products p', 'p.id = i.product_id')
            ->join(
                'product_batches pb',
                'pb.id = i.batch_id AND pb.organization_id = ' . (int) $tenant['organization_id']
                    . ' AND (pb.organization_unit_id IS NULL OR pb.organization_unit_id = ' . (int) $tenant['organization_unit_id'] . ')',
                'left',
                false
            )
            ->where('i.stock_adjustment_id', $id)
            ->orderBy('i.id', 'ASC')
            ->get()->getResultArray();

        return ['adjustment' => $header, 'items' => $items];
    }

    public function createAdjustment(array $data, int $userId): int
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('User tidak valid.');
        }

        $date = trim((string) ($data['adjustment_date'] ?? ''));
        $dateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($dateObject === false || $dateObject->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('Tanggal stock adjustment tidak valid.');
        }

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '' || mb_strlen($reason) > 120) {
            throw new InvalidArgumentException('Alasan penyesuaian wajib diisi maksimal 120 karakter.');
        }
        $notes = trim((string) ($data['notes'] ?? ''));
        $number = trim((string) ($data['adjustment_number'] ?? ''));
        if ($number === '' || mb_strlen($number) > 40) {
            throw new InvalidArgumentException('Nomor stock adjustment wajib diisi maksimal 40 karakter.');
        }

        $items = $data['items'] ?? null;
        if (!is_array($items) || count($items) < 1 || count($items) > 200) {
            throw new InvalidArgumentException('Stock adjustment harus memiliki 1 sampai 200 item.');
        }

        $tenant = $this->tenant->current();
        $locationId = $this->balances->resolveLocationId(
            $tenant['organization_id'],
            $tenant['organization_unit_id'],
            (int) ($data['location_id'] ?? 0)
        );

        $normalized = [];
        $identities = [];
        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException('Format item penyesuaian tidak valid.');
            }
            $productId = (int) ($item['product_id'] ?? 0);
            $direction = strtolower(trim((string) ($item['direction'] ?? '')));
            $quantity = (float) ($item['quantity'] ?? 0);
            $tracking = strtolower(trim((string) ($item['tracking_method'] ?? '')));
            $batchId = isset($item['batch_id']) && $item['batch_id'] !== '' ? (int) $item['batch_id'] : null;
            $serialNumber = trim((string) ($item['serial_number'] ?? ''));
            $unitCost = isset($item['unit_cost']) && $item['unit_cost'] !== '' ? (float) $item['unit_cost'] : null;

            if ($productId < 1 || !in_array($direction, ['in', 'out'], true)
                || !is_finite($quantity) || $quantity <= 0
                || !in_array($tracking, ['none', 'lot', 'serial'], true)
                || ($unitCost !== null && (!is_finite($unitCost) || $unitCost < 0))) {
                throw new InvalidArgumentException('Data item ke-' . ($index + 1) . ' tidak valid.');
            }

            $policy = $this->policies->resolve($tenant['organization_id'], $tenant['organization_unit_id'], $productId);
            if (!$policy['stock_managed']) {
                throw new InvalidArgumentException('Produk #' . $productId . ' tidak menggunakan pengelolaan stok.');
            }
            if ($policy['tracking_method'] !== $tracking) {
                throw new InvalidArgumentException('Metode tracking item produk #' . $productId . ' tidak sesuai kebijakan inventory.');
            }

            if ($tracking === 'none' && ($batchId !== null || $serialNumber !== '')) {
                throw new InvalidArgumentException('Produk tanpa tracking tidak boleh mengirim batch atau serial.');
            }
            if ($tracking === 'lot' && ($batchId === null || $batchId < 1 || $serialNumber !== '')) {
                throw new InvalidArgumentException('Produk lot wajib memilih batch yang valid.');
            }
            if ($tracking === 'serial' && ($serialNumber === '' || abs($quantity - 1.0) > 0.000001)) {
                throw new InvalidArgumentException('Produk serial wajib memilih satu serial number dengan kuantitas tepat 1.');
            }

            if ($tracking === 'serial') {
                $batch = $this->db->table('product_batches')
                    ->where('organization_id', $tenant['organization_id'])
                    ->groupStart()
                        ->where('organization_unit_id', $tenant['organization_unit_id'])
                        ->orWhere('organization_unit_id IS NULL', null, false)
                    ->groupEnd()
                    ->where('product_id', $productId)
                    ->where('serial_number', $serialNumber)
                    ->get()->getRowArray();
                if ($batch === null) {
                    throw new InvalidArgumentException('Serial number ' . $serialNumber . ' tidak ditemukan pada master batch produk.');
                }
                $batchId = (int) $batch['id'];
            } elseif ($batchId !== null) {
                $batch = $this->db->table('product_batches')
                    ->where('id', $batchId)
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('product_id', $productId)
                    ->groupStart()
                        ->where('organization_unit_id', $tenant['organization_unit_id'])
                        ->orWhere('organization_unit_id IS NULL', null, false)
                    ->groupEnd()
                    ->get()->getRowArray();
                if ($batch === null) {
                    throw new InvalidArgumentException('Batch item ke-' . ($index + 1) . ' tidak ditemukan atau bukan milik tenant aktif.');
                }
            }

            $identity = $productId . ':' . ($batchId ?? 'null');
            if (isset($identities[$identity])) {
                throw new InvalidArgumentException('Produk/batch yang sama tidak boleh diinput lebih dari sekali dalam satu dokumen.');
            }
            $normalizedQuantity = round($quantity, 3);
            if ($normalizedQuantity <= 0) {
                throw new InvalidArgumentException('Kuantitas penyesuaian minimal 0,001.');
            }
            $identities[$identity] = true;

            $normalized[] = [
                'product_id' => $productId,
                'batch_id' => $batchId,
                'serial_number' => $tracking === 'serial' ? $serialNumber : null,
                'tracking_method' => $tracking,
                'direction' => $direction,
                'quantity' => $normalizedQuantity,
                'unit_cost' => $unitCost,
                'notes' => trim((string) ($item['notes'] ?? '')) ?: null,
            ];
        }

        $now = date('Y-m-d H:i:s');
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi inventory.');
        }
        try {
            $duplicate = $this->db->table('stock_adjustments')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('adjustment_number', $number)
                ->countAllResults();
            if ($duplicate > 0) {
                throw new InvalidArgumentException('Nomor stock adjustment sudah digunakan.');
            }

            $this->db->table('stock_adjustments')->insert([
                'organization_id' => $tenant['organization_id'],
                'organization_unit_id' => $tenant['organization_unit_id'],
                'location_id' => $locationId,
                'adjustment_number' => $number,
                'adjustment_date' => $date,
                'status' => 'draft',
                'reason' => $reason,
                'notes' => $notes !== '' ? $notes : null,
                'created_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $id = (int) $this->db->insertID();
            if ($id < 1) {
                throw new RuntimeException('Gagal membuat dokumen stock adjustment.');
            }

            foreach ($normalized as $item) {
                $this->db->table('stock_adjustment_items')->insert([
                    'stock_adjustment_id' => $id,
                    ...$item,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan draft stock adjustment.');
            }
            return $id;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function cancelAdjustment(int $adjustmentId, int $userId): array
    {
        if ($adjustmentId < 1 || $userId < 1) {
            throw new InvalidArgumentException('ID stock adjustment atau user tidak valid.');
        }
        $tenant = $this->tenant->current();
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi inventory.');
        }
        try {
            $header = $this->db->query(
                'SELECT id, adjustment_number, status FROM stock_adjustments
                 WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
                 FOR UPDATE',
                [$adjustmentId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();
            if ($header === null) {
                throw new RuntimeException('Dokumen stock adjustment tidak ditemukan.');
            }
            if ($header['status'] !== 'draft') {
                throw new RuntimeException('Hanya draft stock adjustment yang dapat dibatalkan. Dokumen posted harus dikoreksi melalui dokumen reversal.');
            }
            $updated = $this->db->table('stock_adjustments')
                ->where('id', $adjustmentId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('status', 'draft')
                ->update([
                    'status' => 'cancelled',
                    'cancelled_by' => $userId,
                    'cancelled_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            if (!$updated || $this->db->transStatus() === false || !$this->db->transCommit()) {
                throw new RuntimeException('Gagal membatalkan draft stock adjustment.');
            }
            return [
                'adjustment_id' => $adjustmentId,
                'adjustment_number' => $header['adjustment_number'],
                'status' => 'cancelled',
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function postAdjustment(int $adjustmentId, int $userId): array
    {
        if ($adjustmentId < 1 || $userId < 1) {
            throw new InvalidArgumentException('ID stock adjustment atau user tidak valid.');
        }
        $tenant = $this->tenant->current();
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi inventory.');
        }
        try {
            $header = $this->db->query(
                'SELECT * FROM stock_adjustments
                 WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
                 FOR UPDATE',
                [$adjustmentId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();
            if ($header === null) {
                throw new RuntimeException('Dokumen stock adjustment tidak ditemukan.');
            }
            if ($header['status'] !== 'draft') {
                throw new RuntimeException('Hanya draft stock adjustment yang dapat diposting.');
            }

            $items = $this->db->query(
                'SELECT * FROM stock_adjustment_items
                 WHERE stock_adjustment_id = ? ORDER BY product_id ASC, batch_id ASC, id ASC
                 FOR UPDATE',
                [$adjustmentId]
            )->getResultArray();
            if ($items === []) {
                throw new RuntimeException('Dokumen stock adjustment tidak memiliki item.');
            }

            $gain = 0.0;
            $loss = 0.0;
            foreach ($items as $item) {
                $productId = (int) $item['product_id'];
                $batchId = $item['batch_id'] !== null ? (int) $item['batch_id'] : null;
                $quantity = (float) $item['quantity'];
                $locationId = $this->balances->resolveLocationId(
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    (int) $header['location_id']
                );
                $policy = $this->policies->resolve($tenant['organization_id'], $tenant['organization_unit_id'], $productId);
                if (!$policy['stock_managed'] || $policy['tracking_method'] !== $item['tracking_method']) {
                    throw new RuntimeException('Kebijakan tracking/stock management berubah setelah draft dibuat. Periksa ulang dokumen.');
                }

                // Lock the batch identity before its location balance. This
                // matches the stock-opname/receipt lock order and reduces deadlocks.
                $batch = null;
                if ($batchId !== null) {
                    $batch = $this->db->query(
                        'SELECT * FROM product_batches
                         WHERE id = ? AND organization_id = ?
                           AND (organization_unit_id IS NULL OR organization_unit_id = ?)
                         FOR UPDATE',
                        [$batchId, $tenant['organization_id'], $tenant['organization_unit_id']]
                    )->getRowArray();
                    if ($batch === null || (int) $batch['product_id'] !== $productId) {
                        throw new RuntimeException('Batch tidak valid saat posting adjustment.');
                    }
                }

                $balance = $this->db->query(
                    'SELECT * FROM inventory_balances
                     WHERE organization_id = ? AND organization_unit_id = ?
                       AND location_id = ? AND product_id = ? AND batch_id <=> ?
                     FOR UPDATE',
                    [$tenant['organization_id'], $tenant['organization_unit_id'], $locationId, $productId, $batchId]
                )->getRowArray();

                if ($item['direction'] === 'in') {
                    $unitCost = $item['unit_cost'] !== null
                        ? (float) $item['unit_cost']
                        : (float) ($batch['unit_cost'] ?? $balance['unit_cost'] ?? 0);
                    if ($unitCost <= 0 || !is_finite($unitCost)) {
                        throw new RuntimeException('Biaya masuk stock adjustment harus lebih besar dari nol.');
                    }
                    $this->balances->receiveInventory(
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                        $locationId, $productId, $batchId, $quantity, $unitCost,
                        $header['adjustment_date'] . ' 00:00:00', $batch['expired_at'] ?? null
                    );
                    if ($batch !== null) {
                        $this->db->query(
                            'UPDATE product_batches SET quantity_remaining = quantity_remaining + ?, updated_at = NOW() WHERE id = ?',
                            [$quantity, $batchId]
                        );
                        if ($this->db->affectedRows() !== 1) {
                            throw new RuntimeException('Gagal memperbarui agregat kuantitas batch setelah adjustment masuk.');
                        }
                    }
                    $movementCost = $unitCost;
                    $gain += $quantity * $unitCost;
                    $costAmount = $quantity * $unitCost;
                    $movementType = 'adjustment_in';
                    $quantityIn = $quantity;
                    $quantityOut = 0.0;
                } else {
                    if ($balance === null || (float) $balance['quantity_available'] + 0.000001 < $quantity) {
                        throw new RuntimeException('Stok tersedia tidak mencukupi untuk stock adjustment keluar.');
                    }
                    if ((float) $balance['quantity_reserved'] > (float) $balance['quantity_on_hand'] - $quantity + 0.000001) {
                        throw new RuntimeException('Kuantitas adjustment akan mengurangi stok yang sedang direservasi.');
                    }
                    $strategy = InventoryIssueStrategyResolver::resolve($policy['issue_strategy']);
                    $consumed = $this->balances->consumeInventory(
                        $tenant['organization_id'], $tenant['organization_unit_id'],
                        $locationId, $productId, $batchId, $quantity,
                        $strategy, $policy['costing_method']
                    );
                    $costAmount = array_sum(array_map(static fn (array $layer): float => (float) $layer['total_cost'], $consumed));
                    $movementCost = $quantity > 0 ? $costAmount / $quantity : 0.0;
                    if ($batch !== null) {
                        $this->db->query(
                            'UPDATE product_batches SET quantity_remaining = quantity_remaining - ?, updated_at = NOW() WHERE id = ? AND quantity_remaining >= ?',
                            [$quantity, $batchId, $quantity]
                        );
                        if ($this->db->affectedRows() !== 1) {
                            throw new RuntimeException('Agregat kuantitas batch tidak mencukupi atau gagal diperbarui.');
                        }
                    }
                    $loss += $costAmount;
                    $movementType = 'adjustment_out';
                    $quantityIn = 0.0;
                    $quantityOut = $quantity;
                }

                $movementId = $this->movements->insert([
                    'product_id' => $productId,
                    'organization_id' => $tenant['organization_id'],
                    'organization_unit_id' => $tenant['organization_unit_id'],
                    'location_id' => $locationId,
                    'batch_id' => $batchId,
                    'movement_date' => $header['adjustment_date'] . ' 00:00:00',
                    'movement_type' => $movementType,
                    'reference_type' => 'inventory_adjustment',
                    'reference_id' => $adjustmentId,
                    'quantity_in' => $quantityIn,
                    'quantity_out' => $quantityOut,
                    'unit_cost' => $movementCost,
                    'notes' => 'Stock adjustment ' . $header['adjustment_number'] . ': ' . $header['reason'],
                    'created_by' => $userId,
                ]);
                if (!$movementId) {
                    throw new RuntimeException('Gagal mencatat pergerakan stock adjustment.');
                }
                $itemUpdated = $this->db->table('stock_adjustment_items')->where('id', (int) $item['id'])->update([
                    'unit_cost' => $movementCost,
                    'cost_amount' => round($costAmount, 2),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                if (!$itemUpdated) {
                    throw new RuntimeException('Gagal menyimpan nilai biaya item stock adjustment.');
                }
            }

            (new AccountingService($this->db))->postInventoryAdjustment(
                $adjustmentId,
                (string) $header['adjustment_number'],
                (string) $header['adjustment_date'],
                number_format($gain, 2, '.', ''),
                number_format($loss, 2, '.', ''),
                $userId,
                $tenant
            );

            $headerUpdated = $this->db->table('stock_adjustments')->where('id', $adjustmentId)->update([
                'status' => 'posted',
                'total_gain_value' => round($gain, 2),
                'total_loss_value' => round($loss, 2),
                'posted_by' => $userId,
                'posted_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            if (!$headerUpdated) {
                throw new RuntimeException('Gagal memperbarui status dokumen stock adjustment.');
            }

            if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                throw new RuntimeException('Transaksi posting stock adjustment gagal.');
            }

            $creatorId = (int) ($header['created_by'] ?? 0);
            if ($creatorId > 0) {
                try {
                    (new NotificationService())->createForUser([
                        'organization_id' => $tenant['organization_id'],
                        'organization_unit_id' => $tenant['organization_unit_id'],
                        'recipient_user_id' => $creatorId,
                        'created_by' => $userId,
                        'category' => 'inventory',
                        'severity' => 'success',
                        'title' => 'Penyesuaian stok diposting',
                        'message' => 'Stock Adjustment ' . (string) $header['adjustment_number'] . ' telah diposting.',
                        'source_module' => 'Inventory',
                        'entity_type' => 'stock_adjustment',
                        'entity_id' => $adjustmentId,
                        'dedupe_key' => 'stock-adjustment-posted:' . $adjustmentId,
                    ]);
                } catch (Throwable $notificationError) {
                    log_message('error', '[InventoryAdjustmentService] Notification failed: ' . $notificationError->getMessage());
                }
            }

            return [
                'adjustment_id' => $adjustmentId,
                'adjustment_number' => $header['adjustment_number'],
                'status' => 'posted',
                'total_items' => count($items),
                'total_gain_value' => round($gain, 2),
                'total_loss_value' => round($loss, 2),
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }


}
