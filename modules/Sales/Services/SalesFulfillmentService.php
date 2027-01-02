<?php

declare(strict_types=1);

namespace Modules\Sales\Services;

use Config\Database;
use Modules\Core\Config\DatabaseConnect;
use Modules\Accounting\Services\AccountingService;
use RuntimeException;
use Throwable;

/**
 * Posts reserved Sales Order quantities into fulfillment and a matching invoice.
 * Stock, source documents and accounting journal share one DB transaction.
 */
final class SalesFulfillmentService
{
    private $db;

    public function __construct()
    {
        $config = config(DatabaseConnect::class);
        $this->db = Database::connect($config->con);
    }

    private function context(): array
    {
        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
        if ($userId < 1) {
            throw new RuntimeException('Autentikasi diperlukan.');
        }
        $ctx = service('organizationAccessPolicy')->requireCurrentContext(true, $userId);
        $org = (int) ($ctx['organization']['id'] ?? 0);
        $unit = (int) ($ctx['unit']['id'] ?? 0);
        if ($org < 1 || $unit < 1) {
            throw new RuntimeException('Organisasi dan unit aktif wajib dipilih.');
        }
        return [
            'organization_id' => $org,
            'organization_unit_id' => $unit,
            'user_id' => $userId,
            'unit_code' => strtoupper((string) ($ctx['unit']['code'] ?? 'UNIT')),
        ];
    }

    public function list(array $filters = []): array
    {
        $t = $this->context();
        $builder = $this->db->table('sales_fulfillments')
            ->where('organization_id', $t['organization_id'])
            ->where('organization_unit_id', $t['organization_unit_id']);
        if (!empty($filters['sales_order_id'])) {
            $builder->where('sales_order_id', (int) $filters['sales_order_id']);
        }
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));
        $total = (clone $builder)->countAllResults();
        $items = $builder->orderBy('id', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        if ($items !== []) {
            $fulfillmentIds = array_map(static fn (array $row): int => (int) $row['id'], $items);
            $lineRows = $this->db->table('sales_fulfillment_items sfi')
                ->select('sfi.id, sfi.sales_fulfillment_id, sfi.product_id, sfi.batch_id, sfi.quantity, sfi.unit_price, p.name AS product_name, p.sku')
                ->join('products p', 'p.id=sfi.product_id', 'left')
                ->whereIn('sfi.sales_fulfillment_id', $fulfillmentIds)
                ->where('sfi.organization_id', $t['organization_id'])
                ->where('sfi.organization_unit_id', $t['organization_unit_id'])
                ->orderBy('sfi.id', 'ASC')->get()->getResultArray();
            $deliveredRows = $this->db->query(
                "SELECT di.sales_fulfillment_item_id, SUM(di.quantity_dispatched) AS quantity
                   FROM delivery_items di
                   INNER JOIN deliveries d ON d.id=di.delivery_id
                    AND d.organization_id=di.organization_id
                    AND d.organization_unit_id=di.organization_unit_id
                  WHERE d.sales_fulfillment_id IN (" . implode(',', array_fill(0, count($fulfillmentIds), '?')) . ")
                    AND d.organization_id=? AND d.organization_unit_id=? AND d.status <> 'cancelled'
                  GROUP BY di.sales_fulfillment_item_id",
                array_merge($fulfillmentIds, [$t['organization_id'], $t['organization_unit_id']])
            )->getResultArray();
            $delivered = [];
            foreach ($deliveredRows as $row) {
                $delivered[(int) $row['sales_fulfillment_item_id']] = (float) $row['quantity'];
            }
            $byFulfillment = [];
            foreach ($lineRows as $line) {
                $lineId = (int) $line['id'];
                $line['quantity'] = (float) $line['quantity'];
                $line['dispatched_quantity'] = $delivered[$lineId] ?? 0.0;
                $line['remaining_quantity'] = max(0, round($line['quantity'] - $line['dispatched_quantity'], 3));
                $byFulfillment[(int) $line['sales_fulfillment_id']][] = $line;
            }
            foreach ($items as &$fulfillment) {
                $fulfillment['items'] = $byFulfillment[(int) $fulfillment['id']] ?? [];
                $fulfillment['remaining_delivery'] = array_sum(array_column($fulfillment['items'], 'remaining_quantity')) > 0;
            }
            unset($fulfillment);
        }
        return ['items' => $items, 'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => (int) ceil($total / $perPage)]];
    }

    public function create(int $orderId, array $data): array
    {
        $t = $this->context();
        $key = trim((string) ($data['idempotency_key'] ?? ''));
        if ($key === '' || strlen($key) > 128) {
            throw new \InvalidArgumentException('Kunci idempotensi fulfillment wajib diisi (maksimal 128 karakter).');
        }
        $requested = $data['items'] ?? [];
        if (!is_array($requested)) {
            throw new \InvalidArgumentException('Daftar item fulfillment tidak valid.');
        }
        $quantities = [];
        foreach ($requested as $row) {
            if (!is_array($row)) throw new \InvalidArgumentException('Item fulfillment tidak valid.');
            $itemId = filter_var($row['sales_order_item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $qty = filter_var($row['quantity'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($itemId === false || $qty === false || !is_finite((float) $qty) || (float) $qty <= 0) {
                throw new \InvalidArgumentException('Item fulfillment harus memiliki item pesanan dan kuantitas positif.');
            }
            $normalizedQuantity = round((float) $qty, 3);
            if ($normalizedQuantity <= 0) {
                throw new \InvalidArgumentException('Kuantitas fulfillment minimal 0,001.');
            }
            if (isset($quantities[(int) $itemId])) throw new \InvalidArgumentException('Item pesanan tidak boleh diduplikasi.');
            $quantities[(int) $itemId] = $normalizedQuantity;
        }
        if ($quantities === []) throw new \InvalidArgumentException('Minimal satu item fulfillment wajib diisi.');

        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi fulfillment.');
        }
        try {
            // Lock the parent order before idempotency lookup. Concurrent fulfillment
            // requests for one order then observe the first committed key and replay it.
            $order = $this->db->query(
                'SELECT * FROM sales_orders WHERE id=? AND organization_id=? AND organization_unit_id=? FOR UPDATE',
                [$orderId, $t['organization_id'], $t['organization_unit_id']]
            )->getRowArray();

            $existing = $this->db->table('sales_fulfillments')
                ->where('organization_id', $t['organization_id'])
                ->where('organization_unit_id', $t['organization_unit_id'])
                ->where('idempotency_key', $key)->get()->getRowArray();
            if ($existing) {
                if ((int) $existing['sales_order_id'] !== $orderId) {
                    throw new RuntimeException('Kunci idempotensi sudah digunakan untuk Sales Order lain.');
                }
                $savedRows = $this->db->table('sales_fulfillment_items')
                    ->select('sales_order_item_id, SUM(quantity) AS quantity')
                    ->where('sales_fulfillment_id', (int) $existing['id'])
                    ->where('organization_id', $t['organization_id'])
                    ->where('organization_unit_id', $t['organization_unit_id'])
                    ->groupBy('sales_order_item_id')->get()->getResultArray();
                $saved = [];
                foreach ($savedRows as $savedRow) $saved[(int) $savedRow['sales_order_item_id']] = round((float) $savedRow['quantity'], 3);
                ksort($saved);
                ksort($quantities);
                if (count($saved) !== count($quantities)) {
                    throw new RuntimeException('Kunci idempotensi sudah digunakan untuk payload fulfillment yang berbeda.');
                }
                foreach ($quantities as $itemId => $quantity) {
                    if (!isset($saved[$itemId]) || abs($saved[$itemId] - $quantity) > 0.000001) {
                        throw new RuntimeException('Kunci idempotensi sudah digunakan untuk payload fulfillment yang berbeda.');
                    }
                }
                $invoice = $this->db->table('sales_invoices')->where('sales_fulfillment_id', $existing['id'])
                    ->where('organization_id', $t['organization_id'])->where('organization_unit_id', $t['organization_unit_id'])->get()->getRowArray();
                $requestedDueDate = isset($data['due_date']) && $data['due_date'] !== '' ? (string) $data['due_date'] : null;
                if ((string) ($existing['notes'] ?? '') !== (string) ($data['notes'] ?? '')
                    || (string) ($invoice['due_date'] ?? '') !== (string) ($requestedDueDate ?? '')) {
                    throw new RuntimeException('Kunci idempotensi sudah digunakan untuk data fulfillment/invoice yang berbeda.');
                }
                if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                    throw new RuntimeException('Gagal menyelesaikan replay fulfillment.');
                }
                return ['fulfillment_id' => (int) $existing['id'], 'fulfillment_number' => (string) $existing['fulfillment_number'], 'invoice_id' => (int) ($invoice['id'] ?? 0), 'invoice_number' => (string) ($invoice['invoice_number'] ?? ''), 'replayed' => true];
            }

            if (!$order || !in_array($order['status'], ['approved', 'partially_fulfilled'], true)) {
                throw new RuntimeException('Sales Order tidak ditemukan atau belum disetujui.');
            }

            $now = date('Y-m-d H:i:s');
            $fulfillmentNumber = 'TMP-SOF-' . bin2hex(random_bytes(10));
            $this->db->table('sales_fulfillments')->insert([
                'organization_id' => $t['organization_id'], 'organization_unit_id' => $t['organization_unit_id'],
                'sales_order_id' => $orderId, 'fulfillment_number' => $fulfillmentNumber,
                'status' => 'posted', 'fulfilled_at' => $now, 'notes' => $data['notes'] ?? null,
                'idempotency_key' => $key, 'created_by' => $t['user_id'], 'created_at' => $now, 'updated_at' => $now,
            ]);
            $fulfillmentId = (int) $this->db->insertID();
            if ($fulfillmentId < 1) throw new RuntimeException('Gagal membuat dokumen fulfillment.');
            $fulfillmentNumber = sprintf('SOF-%s-%s-%06d', $t['unit_code'], date('Ymd'), $fulfillmentId);
            $this->db->table('sales_fulfillments')->where('id', $fulfillmentId)->update(['fulfillment_number' => $fulfillmentNumber]);

            $orderItems = $this->db->query(
                'SELECT * FROM sales_order_items WHERE sales_order_id=? AND organization_id=? AND organization_unit_id=? ORDER BY product_id ASC, id ASC FOR UPDATE',
                [$orderId, $t['organization_id'], $t['organization_unit_id']]
            )->getResultArray();
            $byId = [];
            foreach ($orderItems as $item) $byId[(int) $item['id']] = $item;
            uksort($quantities, static function (int $leftId, int $rightId) use ($byId): int {
                $leftProduct = (int) ($byId[$leftId]['product_id'] ?? 0);
                $rightProduct = (int) ($byId[$rightId]['product_id'] ?? 0);
                return [$leftProduct, $leftId] <=> [$rightProduct, $rightId];
            });
            $cogsPrecise = '0.000000';
            $grossLines = '0.00';
            $itemDiscountTotal = '0.00';
            $fulfilledAny = false;

            foreach ($quantities as $itemId => $qty) {
                $item = $byId[$itemId] ?? null;
                if (!$item) throw new RuntimeException('Item fulfillment bukan bagian dari Sales Order ini.');
                $remaining = round((float) $item['quantity'] - (float) $item['fulfilled_quantity'], 3);
                if ($qty - $remaining > 0.000001) throw new RuntimeException('Kuantitas fulfillment melebihi sisa pesanan.');
                $priorDiscountRow = $this->db->query(
                    'SELECT COALESCE(SUM(discount_amount), 0) AS allocated
                       FROM sales_fulfillment_items
                      WHERE sales_order_item_id=? AND organization_id=? AND organization_unit_id=?',
                    [$itemId, $t['organization_id'], $t['organization_unit_id']]
                )->getRowArray();
                $itemDiscountRemaining = bcsub((string) $item['discount_amount'], (string) ($priorDiscountRow['allocated'] ?? '0.00'), 2);
                if (bccomp($itemDiscountRemaining, '0.00', 2) < 0) $itemDiscountRemaining = '0.00';
                $itemDiscountForThis = $qty >= $remaining - 0.000001
                    ? $itemDiscountRemaining
                    : bcdiv(bcmul((string) $item['discount_amount'], number_format($qty, 3, '.', ''), 4), (string) $item['quantity'], 2);
                if (bccomp($itemDiscountForThis, $itemDiscountRemaining, 2) > 0) $itemDiscountForThis = $itemDiscountRemaining;
                $discountAllocated = '0.00';
                $policy = $this->db->table('product_inventory_settings')
                    ->where('product_id', $item['product_id'])->get()->getRowArray() ?? [];
                if ((int) ($policy['stock_managed'] ?? 1) === 1
                    && strtolower((string) ($policy['tracking_method'] ?? 'none')) === 'serial') {
                    throw new RuntimeException('Produk berseri tidak dapat dipenuhi tanpa alokasi serial yang tervalidasi.');
                }
                if ((int) ($policy['stock_managed'] ?? 1) !== 1) {
                    $this->db->table('sales_fulfillment_items')->insert([
                        'organization_id' => $t['organization_id'], 'organization_unit_id' => $t['organization_unit_id'],
                        'sales_fulfillment_id' => $fulfillmentId, 'sales_order_item_id' => $itemId,
                        'product_id' => $item['product_id'], 'batch_id' => null,
                        'quantity' => $qty, 'unit_price' => $item['unit_price'],
                        'discount_amount' => $itemDiscountForThis, 'created_at' => $now,
                    ]);
                    $this->db->table('sales_order_items')->where('id', $itemId)->update([
                        'fulfilled_quantity' => (float) $item['fulfilled_quantity'] + $qty, 'updated_at' => $now,
                    ]);
                    $grossLines = bcadd($grossLines, number_format($qty * (float) $item['unit_price'], 2, '.', ''), 2);
                    $itemDiscountTotal = bcadd($itemDiscountTotal, $itemDiscountForThis, 2);
                    $fulfilledAny = true;
                    continue;
                }
                $reservations = $this->db->query(
                    "SELECT r.*, b.quantity_on_hand, b.quantity_reserved, b.quantity_available, b.unit_cost
                     FROM sales_order_reservations r
                     INNER JOIN inventory_balances b ON b.id=r.inventory_balance_id
                     WHERE r.sales_order_id=? AND r.sales_order_item_id=? AND r.organization_id=? AND r.organization_unit_id=?
                       AND r.status='active' AND (r.reserved_quantity-r.fulfilled_quantity-r.released_quantity)>0
                     ORDER BY r.id FOR UPDATE",
                    [$orderId, $itemId, $t['organization_id'], $t['organization_unit_id']]
                )->getResultArray();
                $left = $qty;
                foreach ($reservations as $reservation) {
                    if ($left <= 0.000001) break;
                    $availableReserved = (float) $reservation['reserved_quantity'] - (float) $reservation['fulfilled_quantity'] - (float) $reservation['released_quantity'];
                    $take = min($left, $availableReserved);
                    if ($take <= 0) continue;

                    $costMethod = strtolower((string) ($policy['costing_method'] ?? 'fifo'));
                    $issue = strtolower((string) ($policy['issue_strategy'] ?? 'fifo'));
                    if (!in_array($costMethod, ['fifo', 'weighted_average'], true)) $costMethod = 'fifo';
                    if ($issue === 'manual') {
                        throw new RuntimeException('Produk menggunakan strategi batch manual; fulfillment otomatis tidak diizinkan.');
                    }
                    if (!in_array($issue, ['fifo', 'fefo'], true)) $issue = 'fifo';

                    $layerOrder = $issue === 'fefo'
                        ? '(expired_at IS NULL) ASC, expired_at ASC, received_at ASC, id ASC'
                        : 'received_at ASC, id ASC';
                    $layers = $this->db->query(
                        "SELECT id, quantity_on_hand, unit_cost, expired_at FROM inventory_layers
                         WHERE organization_id=? AND organization_unit_id=? AND location_id=? AND product_id=?
                           AND batch_id <=> ? AND quantity_on_hand>0 AND (expired_at IS NULL OR expired_at>=?)
                         ORDER BY {$layerOrder} FOR UPDATE",
                        [$t['organization_id'], $t['organization_unit_id'], $reservation['location_id'], $item['product_id'], $reservation['batch_id'], date('Y-m-d')]
                    )->getResultArray();
                    $layerLeft = $take;
                    $balanceCost = (float) $reservation['unit_cost'];
                    $reservationCost = '0.000000';
                    $layerConsumptions = [];
                    foreach ($layers as $layer) {
                        if ($layerLeft <= 0.000001) break;
                        $layerTake = min($layerLeft, (float) $layer['quantity_on_hand']);
                        $unitCost = $costMethod === 'weighted_average' ? $balanceCost : (float) $layer['unit_cost'];
                        $layerCostAmount = number_format($layerTake * $unitCost, 6, '.', '');
                        $reservationCost = bcadd($reservationCost, $layerCostAmount, 6);
                        $cogsPrecise = bcadd($cogsPrecise, $layerCostAmount, 6);
                        $layerConsumptions[] = [
                            'layer_id' => (int) $layer['id'],
                            'quantity' => $layerTake,
                            'unit_cost' => $unitCost,
                        ];
                        $this->db->table('inventory_layers')->where('id', $layer['id'])->update([
                            'quantity_on_hand' => max(0, round((float) $layer['quantity_on_hand'] - $layerTake, 3)),
                            'updated_at' => $now,
                        ]);
                        $layerLeft -= $layerTake;
                    }
                    if ($layerLeft > 0.000001) throw new RuntimeException('Lapisan valuasi stok tidak mencukupi untuk fulfillment. Proses dibatalkan.');

                    $updated = $this->db->query(
                        'UPDATE inventory_balances SET quantity_on_hand=quantity_on_hand-?, quantity_reserved=quantity_reserved-?, updated_at=?
                         WHERE id=? AND quantity_on_hand>=? AND quantity_reserved>=?',
                        [$take, $take, $now, $reservation['inventory_balance_id'], $take, $take]
                    );
                    if ($updated === false || $this->db->affectedRows() !== 1) throw new RuntimeException('Saldo stok reservasi berubah. Silakan ulangi fulfillment.');

                    $newFulfilled = (float) $reservation['fulfilled_quantity'] + $take;
                    $newStatus = ($newFulfilled + (float) $reservation['released_quantity'] >= (float) $reservation['reserved_quantity'] - 0.000001) ? 'fulfilled' : 'active';
                    $this->db->table('sales_order_reservations')->where('id', $reservation['id'])->update([
                        'fulfilled_quantity' => $newFulfilled, 'status' => $newStatus, 'updated_at' => $now,
                    ]);
                    $this->db->table('stock_movements')->insert([
                        'product_id' => $item['product_id'], 'batch_id' => $reservation['batch_id'],
                        'movement_date' => $now, 'movement_type' => 'out', 'reference_type' => 'sales_fulfillment',
                        'reference_id' => $fulfillmentId, 'quantity_in' => 0, 'quantity_out' => $take,
                        'unit_cost' => bcdiv($reservationCost, number_format($take, 3, '.', ''), 6), 'notes' => 'Fulfillment ' . $fulfillmentNumber,
                        'created_by' => $t['user_id'], 'created_at' => $now,
                        'organization_id' => $t['organization_id'], 'organization_unit_id' => $t['organization_unit_id'],
                        'location_id' => $reservation['location_id'],
                    ]);
                    $movementId = (int) $this->db->insertID();
                    if ($movementId < 1) throw new RuntimeException('Gagal mencatat pergerakan stok fulfillment.');
                    foreach ($layerConsumptions as $consumption) {
                        $this->db->table('inventory_layer_consumptions')->insert([
                            'layer_id' => $consumption['layer_id'],
                            'stock_movement_id' => $movementId,
                            'quantity' => $consumption['quantity'],
                            'unit_cost' => $consumption['unit_cost'],
                            'created_at' => $now,
                        ]);
                    }
                    $takeDiscount = ($left - $take <= 0.000001)
                        ? bcsub($itemDiscountForThis, $discountAllocated, 2)
                        : bcdiv(bcmul($itemDiscountForThis, number_format($take, 3, '.', ''), 4), number_format($qty, 3, '.', ''), 2);
                    if (bccomp($takeDiscount, '0.00', 2) < 0) $takeDiscount = '0.00';
                    $discountAllocated = bcadd($discountAllocated, $takeDiscount, 2);
                    $this->db->table('sales_fulfillment_items')->insert([
                        'organization_id' => $t['organization_id'], 'organization_unit_id' => $t['organization_unit_id'],
                        'sales_fulfillment_id' => $fulfillmentId, 'sales_order_item_id' => $itemId,
                        'product_id' => $item['product_id'], 'batch_id' => $reservation['batch_id'],
                        'quantity' => $take, 'unit_price' => $item['unit_price'],
                        'discount_amount' => $takeDiscount, 'created_at' => $now,
                    ]);
                    $left -= $take;
                }
                if ($left > 0.000001) throw new RuntimeException('Reservasi stok tidak mencukupi untuk kuantitas fulfillment.');
                $this->db->table('sales_order_items')->where('id', $itemId)->update([
                    'fulfilled_quantity' => (float) $item['fulfilled_quantity'] + $qty, 'updated_at' => $now,
                ]);
                $grossLines = bcadd($grossLines, number_format($qty * (float) $item['unit_price'], 2, '.', ''), 2);
                $itemDiscountTotal = bcadd($itemDiscountTotal, $itemDiscountForThis, 2);
                $fulfilledAny = true;
            }

            if (!$fulfilledAny) throw new RuntimeException('Tidak ada barang yang dipenuhi.');
            $cogs = number_format(round((float) $cogsPrecise, 2), 2, '.', '');
            $remainingCount = $this->db->query(
                'SELECT COUNT(*) AS total FROM sales_order_items WHERE sales_order_id=? AND fulfilled_quantity<quantity',
                [$orderId]
            )->getRowArray();
            $this->db->table('sales_orders')->where('id', $orderId)->update([
                'status' => ((int) $remainingCount['total'] === 0) ? 'fulfilled' : 'partially_fulfilled',
                'fulfilled_amount' => (float) $order['fulfilled_amount'] + (float) $grossLines,
                'updated_by' => $t['user_id'], 'updated_at' => $now,
            ]);

            // Invoice amounts are derived only from this fulfillment's actual quantities.
            // Sales Order subtotal already excludes item-level discounts.
            // Apply the header discount only after those line discounts, then
            // allocate output tax against the final taxable base.
            $orderNetBase = max(0, (float) $order['subtotal']);
            $headerDiscountRatio = $orderNetBase > 0
                ? (float) $order['discount_amount'] / $orderNetBase
                : 0;
            $fulfilledNetBeforeHeaderDiscount = max(0, (float) bcsub($grossLines, $itemDiscountTotal, 2));
            $previousInvoiceTotals = $this->db->query(
                'SELECT COALESCE(SUM(si.discount_amount), 0) AS total_discount,
                        COALESCE(SUM(si.tax_amount), 0) AS total_tax,
                        COALESCE((
                            SELECT SUM(sii.discount_amount)
                              FROM sales_invoice_items sii
                              INNER JOIN sales_invoices si2 ON si2.id=sii.sales_invoice_id
                               AND si2.organization_id=sii.organization_id
                               AND si2.organization_unit_id=sii.organization_unit_id
                             WHERE si2.sales_order_id=?
                               AND sii.organization_id=? AND sii.organization_unit_id=?
                        ), 0) AS line_discount
                   FROM sales_invoices si
                  WHERE si.sales_order_id=? AND si.organization_id=? AND si.organization_unit_id=?',
                [$orderId, $t['organization_id'], $t['organization_unit_id'], $orderId, $t['organization_id'], $t['organization_unit_id']]
            )->getRowArray();
            $previousHeaderDiscount = max(0, (float) $previousInvoiceTotals['total_discount'] - (float) $previousInvoiceTotals['line_discount']);
            $remainingHeaderDiscount = max(0, (float) $order['discount_amount'] - $previousHeaderDiscount);
            $isFinalFulfillment = (int) $remainingCount['total'] === 0;
            $headerDiscount = $isFinalFulfillment
                ? round($remainingHeaderDiscount, 2)
                : min($remainingHeaderDiscount, round($fulfilledNetBeforeHeaderDiscount * $headerDiscountRatio, 2));
            $discount = round((float) bcadd($itemDiscountTotal, number_format($headerDiscount, 2, '.', ''), 2), 2);
            $taxableBase = max(0, $fulfilledNetBeforeHeaderDiscount - $headerDiscount);
            $orderTaxableBase = max(0, (float) $order['subtotal'] - (float) $order['discount_amount']);
            $taxRatio = $orderTaxableBase > 0 ? (float) $order['tax_amount'] / $orderTaxableBase : 0;
            $remainingTax = max(0, (float) $order['tax_amount'] - (float) $previousInvoiceTotals['total_tax']);
            $tax = $isFinalFulfillment
                ? round($remainingTax, 2)
                : min($remainingTax, round($taxableBase * $taxRatio, 2));
            $net = round($taxableBase, 2);
            $total = round($net + $tax, 2);
            $invoiceNumber = 'TMP-SI-' . bin2hex(random_bytes(10));
            $dueDate = isset($data['due_date']) && $data['due_date'] !== '' ? (string) $data['due_date'] : null;
            if ($dueDate !== null) {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $dueDate);
                if (!$date || $date->format('Y-m-d') !== $dueDate) throw new \InvalidArgumentException('Tanggal jatuh tempo tidak valid.');
            }
            $this->db->table('sales_invoices')->insert([
                'organization_id' => $t['organization_id'], 'organization_unit_id' => $t['organization_unit_id'],
                'sales_order_id' => $orderId, 'sales_fulfillment_id' => $fulfillmentId,
                'invoice_number' => $invoiceNumber, 'customer_id' => $order['customer_id'],
                'invoice_date' => date('Y-m-d'), 'due_date' => $dueDate, 'status' => 'unpaid',
                'subtotal' => $grossLines, 'discount_amount' => $discount, 'tax_amount' => $tax,
                'total_amount' => $total, 'paid_amount' => '0.00',
                'created_by' => $t['user_id'], 'created_at' => $now, 'updated_at' => $now,
            ]);
            $invoiceId = (int) $this->db->insertID();
            if ($invoiceId < 1) throw new RuntimeException('Gagal membuat Sales Invoice.');
            $invoiceNumber = sprintf('SI-%s-%s-%06d', $t['unit_code'], date('Ymd'), $invoiceId);
            $this->db->table('sales_invoices')->where('id', $invoiceId)->update(['invoice_number' => $invoiceNumber]);

            $invoiceItems = $this->db->table('sales_fulfillment_items')->where('sales_fulfillment_id', $fulfillmentId)
                ->where('organization_id', $t['organization_id'])->where('organization_unit_id', $t['organization_unit_id'])->get()->getResultArray();
            foreach ($invoiceItems as $invoiceItem) {
                $lineAmount = round((float) $invoiceItem['quantity'] * (float) $invoiceItem['unit_price'], 2);
                $this->db->table('sales_invoice_items')->insert([
                    'organization_id' => $t['organization_id'], 'organization_unit_id' => $t['organization_unit_id'],
                    'sales_invoice_id' => $invoiceId, 'sales_fulfillment_item_id' => $invoiceItem['id'],
                    'sales_order_item_id' => $invoiceItem['sales_order_item_id'], 'product_id' => $invoiceItem['product_id'],
                    'quantity' => $invoiceItem['quantity'], 'unit_price' => $invoiceItem['unit_price'],
                    'discount_amount' => $invoiceItem['discount_amount'],
                    'subtotal' => $lineAmount, 'created_at' => $now,
                ]);
            }
            (new AccountingService($this->db))->postSalesInvoice(
                $invoiceId, $invoiceNumber, date('Y-m-d'), (int) $order['customer_id'],
                number_format($net, 2, '.', ''), number_format($tax, 2, '.', ''),
                $cogs, $t['user_id'], $t
            );

            if ($this->db->transStatus() === false) throw new RuntimeException('Transaksi fulfillment dan invoice gagal disimpan.');
            if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan posting fulfillment.');
            }
            return ['fulfillment_id' => $fulfillmentId, 'fulfillment_number' => $fulfillmentNumber, 'invoice_id' => $invoiceId, 'invoice_number' => $invoiceNumber, 'total_amount' => number_format($total, 2, '.', ''), 'cogs_amount' => $cogs, 'replayed' => false];
        } catch (Throwable $e) {
            $this->db->transRollback();

            // Recover the committed winner when two identical requests race
            // on the tenant-scoped unique idempotency key.
            $winner = $this->db->table('sales_fulfillments')
                ->where('organization_id', $t['organization_id'])
                ->where('organization_unit_id', $t['organization_unit_id'])
                ->where('idempotency_key', $key)->get()->getRowArray();
            if ($winner !== null && (int) $winner['sales_order_id'] === $orderId) {
                $savedRows = $this->db->table('sales_fulfillment_items')
                    ->select('sales_order_item_id, SUM(quantity) AS quantity')
                    ->where('sales_fulfillment_id', (int) $winner['id'])
                    ->where('organization_id', $t['organization_id'])
                    ->where('organization_unit_id', $t['organization_unit_id'])
                    ->groupBy('sales_order_item_id')->get()->getResultArray();
                $saved = [];
                foreach ($savedRows as $savedRow) $saved[(int) $savedRow['sales_order_item_id']] = round((float) $savedRow['quantity'], 3);
                ksort($saved);
                ksort($quantities);
                $same = count($saved) === count($quantities);
                foreach ($quantities as $itemId => $quantity) {
                    if (!isset($saved[$itemId]) || abs($saved[$itemId] - $quantity) > 0.000001) $same = false;
                }
                if ($same) {
                    $invoice = $this->db->table('sales_invoices')->where('sales_fulfillment_id', $winner['id'])
                        ->where('organization_id', $t['organization_id'])
                        ->where('organization_unit_id', $t['organization_unit_id'])->get()->getRowArray();
                    $requestedDueDate = isset($data['due_date']) && $data['due_date'] !== '' ? (string) $data['due_date'] : null;
                    if ((string) ($winner['notes'] ?? '') !== (string) ($data['notes'] ?? '')
                        || (string) ($invoice['due_date'] ?? '') !== (string) ($requestedDueDate ?? '')) {
                        throw $e;
                    }
                    return [
                        'fulfillment_id' => (int) $winner['id'],
                        'fulfillment_number' => (string) $winner['fulfillment_number'],
                        'invoice_id' => (int) ($invoice['id'] ?? 0),
                        'invoice_number' => (string) ($invoice['invoice_number'] ?? ''),
                        'replayed' => true,
                    ];
                }
            }

            throw $e;
        }
    }
}
