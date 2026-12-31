<?php

declare(strict_types=1);

namespace Modules\Sales\Services;

use Config\Database;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Services\OrganizationContextService;
use Modules\Sales\Config\SalesPolicy;
use Modules\Sales\Services\Pricing\DiscountPolicy;
use Modules\Master\Services\ProductPriceResolver;
use RuntimeException;
use Throwable;

/**
 * Sales Order workflow. POS remains independent and continues using SalesService.
 * All mutations are tenant-scoped and serialized by row locks.
 */
final class SalesOrderService
{
    private $db;
    private ?array $tenant = null;

    public function __construct()
    {
        $config = config(DatabaseConnect::class);
        $this->db = Database::connect($config->con);
    }

    private function tenant(): array
    {
        if ($this->tenant !== null) {
            return $this->tenant;
        }

        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
        if ($userId < 1) {
            throw new RuntimeException('Autentikasi diperlukan.');
        }

        $context = (new OrganizationContextService())->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);
        if ($organizationId < 1 || $unitId < 1) {
            throw new RuntimeException('Organisasi dan unit aktif wajib dipilih.');
        }

        return $this->tenant = [
            'organization_id' => $organizationId,
            'organization_unit_id' => $unitId,
            'unit_code' => strtoupper((string) ($context['unit']['code'] ?? 'UNIT')),
            'user_id' => $userId,
        ];
    }

    public function list(array $filters = []): array
    {
        $t = $this->tenant();
        $builder = $this->db->table('sales_orders so')
            ->select('so.*, c.name AS customer_name, il.location_name AS location_name')
            ->join('customers c', 'c.id=so.customer_id AND (c.organization_id IS NULL OR c.organization_id=so.organization_id)', 'left')
            ->join('inventory_locations il', 'il.id=so.location_id AND il.organization_id=so.organization_id AND il.organization_unit_id=so.organization_unit_id', 'left')
            ->where('so.organization_id', $t['organization_id'])
            ->where('so.organization_unit_id', $t['organization_unit_id']);
        if (!empty($filters['status'])) {
            $builder->where('so.status', $filters['status']);
        }
        if (!empty($filters['search'])) {
            $builder->groupStart()
                ->like('so.order_number', $filters['search'])
                ->orLike('so.notes', $filters['search'])
                ->orLike('c.name', $filters['search'])
                ->groupEnd();
        }
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));
        $total = (clone $builder)->countAllResults();
        $rows = $builder->orderBy('so.id', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        return ['items' => $rows, 'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => (int) ceil($total / $perPage)]];
    }

    public function detail(int $id): ?array
    {
        $t = $this->tenant();
        $order = $this->db->table('sales_orders so')
            ->select('so.*, c.name AS customer_name, il.location_name AS location_name')
            ->join('customers c', 'c.id=so.customer_id AND (c.organization_id IS NULL OR c.organization_id=so.organization_id)', 'left')
            ->join('inventory_locations il', 'il.id=so.location_id AND il.organization_id=so.organization_id AND il.organization_unit_id=so.organization_unit_id', 'left')
            ->where('so.id', $id)->where('so.organization_id', $t['organization_id'])
            ->where('so.organization_unit_id', $t['organization_unit_id'])->get()->getRowArray();
        if (!$order) return null;
        $order['items'] = $this->db->table('sales_order_items soi')
            ->select('soi.*, p.name AS product_name, p.sku AS sku')
            ->join('products p', 'p.id=soi.product_id', 'left')
            ->where('soi.sales_order_id', $id)->where('soi.organization_id', $t['organization_id'])
            ->where('soi.organization_unit_id', $t['organization_unit_id'])->get()->getResultArray();
        $order['approvals'] = $this->db->table('sales_order_approvals')
            ->where('sales_order_id', $id)->where('organization_id', $t['organization_id'])
            ->where('organization_unit_id', $t['organization_unit_id'])->orderBy('id', 'ASC')->get()->getResultArray();
        return $order;
    }

    public function create(array $data): int
    {
        $t = $this->tenant();
        $items = $data['items'] ?? [];
        $number = ''; // Nomor resmi selalu dibuat server-side di dalam transaksi.
        $customerId = (int) ($data['customer_id'] ?? 0);
        $locationId = (int) ($data['location_id'] ?? 0);
        if ($customerId < 1 || $locationId < 1 || !is_array($items) || count($items) < 1 || count($items) > 500) {
            throw new \InvalidArgumentException('Pelanggan, lokasi, dan 1–500 item wajib diisi.');
        }
        $customer = $this->db->table('customers')->where('id', $customerId)->where('is_active', 1)
            ->groupStart()->where('organization_id', null)->orWhere('organization_id', $t['organization_id'])->groupEnd()
            ->get()->getRowArray();
        if (!$customer) throw new \InvalidArgumentException('Pelanggan tidak ditemukan, tidak aktif, atau bukan milik organisasi aktif.');
        $customerType = null;
        if ((int) ($customer['customer_type_id'] ?? 0) > 0) {
            $customerOwnerId = (int) ($customer['organization_id'] ?? 0);
            $customerTypeQuery = $this->db->table('customer_types')
                ->where('id', (int) $customer['customer_type_id'])
                ->where('is_active', 1)
                ->groupStart()
                    ->where('organization_id', null);
            if ($customerOwnerId > 0) {
                $customerTypeQuery->orWhere('organization_id', $customerOwnerId);
            }
            $customerTypeRow = $customerTypeQuery->groupEnd()
                ->get()->getRowArray();
            if (!$customerTypeRow) {
                throw new \InvalidArgumentException('Jenis pelanggan tidak aktif atau bukan milik organisasi aktif.');
            }
            // Product prices historically store customer_type labels, not IDs/codes.
            $customerType = trim((string) ($customer['customer_type'] ?? $customerTypeRow['name'] ?? ''));
        } elseif (trim((string) ($customer['customer_type'] ?? '')) !== '') {
            $customerType = trim((string) $customer['customer_type']);
        }
        if ($customerType === '') $customerType = null;
        $location = $this->db->table('inventory_locations')
            ->where('id', $locationId)->where('organization_id', $t['organization_id'])
            ->where('organization_unit_id', $t['organization_unit_id'])->where('is_active', 1)->get()->getRowArray();
        if (!$location) throw new \InvalidArgumentException('Lokasi stok tidak aktif atau bukan milik unit aktif.');

        $orderDate = (string) ($data['order_date'] ?? date('Y-m-d'));
        $deliveryDate = isset($data['requested_delivery_date']) && $data['requested_delivery_date'] !== ''
            ? (string) $data['requested_delivery_date']
            : null;
        $validDate = static function (string $value): bool {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            return $date !== false && $date->format('Y-m-d') === $value;
        };
        if (!$validDate($orderDate) || ($deliveryDate !== null && (!$validDate($deliveryDate) || $deliveryDate < $orderDate))) {
            throw new \InvalidArgumentException('Tanggal pesanan atau tanggal pengiriman tidak valid.');
        }

        $now = date('Y-m-d H:i:s');
        $salesPolicy = (new SalesPolicyConfigurationService($this->db))->resolveCurrent(config(SalesPolicy::class));
        $discountPolicy = new DiscountPolicy();
        $priceResolver = new ProductPriceResolver();
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi Sales Order.');
        }
        try {
            $duplicate = $this->db->table('sales_orders')->where('organization_id', $t['organization_id'])
                ->where('organization_unit_id', $t['organization_unit_id'])->where('order_number', $number)->countAllResults();
            if ($duplicate) throw new \InvalidArgumentException('Nomor Sales Order sudah digunakan.');
            $subtotal = 0.0;
            $normalized = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    throw new \InvalidArgumentException('Format item Sales Order tidak valid.');
                }
                $productId = (int) ($item['product_id'] ?? 0);
                $unitId = (int) ($item['unit_id'] ?? 0);
                $rawQuantity = $item['quantity'] ?? null;
                $rawPrice = $item['unit_price'] ?? null;
                $rawDiscount = $item['discount_amount'] ?? 0;
                if (!is_numeric($rawQuantity) || !is_numeric($rawPrice) || !is_numeric($rawDiscount)) {
                    throw new \InvalidArgumentException('Kuantitas, harga, dan diskon item Sales Order harus berupa angka.');
                }
                $qty = round((float) $rawQuantity, 3);
                $price = round((float) $rawPrice, 2);
                $discount = round((float) $rawDiscount, 2);
                $itemNotes = $item['notes'] ?? null;
                if ($itemNotes !== null && !is_string($itemNotes)) {
                    throw new \InvalidArgumentException('Catatan item Sales Order harus berupa teks.');
                }
                if ($productId < 1 || $unitId < 1 || !is_finite($qty) || $qty <= 0 || !is_finite($price) || $price < 0 || !is_finite($discount) || $discount < 0 || $discount > round($qty * $price, 2)) {
                    throw new \InvalidArgumentException('Item Sales Order tidak valid.');
                }
                $product = $this->db->table('products')->where('id', $productId)->where('is_active', 1)->get()->getRowArray();
                if (!$product) throw new \InvalidArgumentException('Produk tidak ditemukan atau tidak aktif: ' . $productId);
                $priceMode = strtolower(trim((string) $salesPolicy->priceMode));
                if (!in_array($priceMode, ['off', 'warn', 'enforce'], true)) {
                    throw new RuntimeException('Mode validasi harga Sales tidak valid.');
                }
                if ($priceMode !== 'off') {
                    // Sales Order stores a DATE, not a transaction timestamp.
                    // For today's order use the actual creation time so scheduled prices later today are not applied early.
                    // For a backdated/future date, use the end-of-day convention until an explicit order-time field exists.
                    $effectiveAt = $orderDate === date('Y-m-d')
                        ? $now
                        : $orderDate . ' 23:59:59';
                    $referencePrice = $priceResolver->resolve(
                        $productId,
                        $unitId,
                        number_format($qty, 3, '.', ''),
                        $customerType,
                        $effectiveAt
                    );
                    if ($referencePrice === null) {
                        if ($priceMode === 'enforce') {
                            throw new \InvalidArgumentException(
                                'Tidak ditemukan harga jual yang berlaku untuk produk ' . $productId
                                . ' pada tanggal pesanan dan satuan yang dipilih.'
                            );
                        }
                        log_message('warning', '[Sales Order] Tidak ada harga referensi efektif untuk produk {product_id}, unit {unit_id}, tanggal {order_date}.', [
                            'product_id' => $productId,
                            'unit_id' => $unitId,
                            'order_date' => $orderDate,
                        ]);
                    } else {
                        $expectedPrice = round((float) $referencePrice['price'], 2);
                        if (abs($price - $expectedPrice) > (float) $salesPolicy->priceTolerance) {
                            if ($priceMode === 'enforce') {
                                throw new \InvalidArgumentException(
                                    'Harga produk ' . $productId . ' tidak sesuai harga referensi yang berlaku ('
                                    . number_format($expectedPrice, 2, '.', '') . ').'
                                );
                            }
                            log_message('warning', '[Sales Order] Harga klien berbeda dari harga referensi untuk produk {product_id}.', [
                                'product_id' => $productId,
                            ]);
                        }
                    }
                }
                $productUnit = $this->db->table('product_units')->where('product_id', $productId)
                    ->where('unit_id', $unitId)->where('is_active', 1)->where('is_sale_unit', 1)
                    ->get()->getRowArray();
                if (!$productUnit && (int) ($product['unit_id'] ?? 0) !== $unitId) {
                    throw new \InvalidArgumentException('Satuan tidak valid untuk penjualan produk: ' . $productId);
                }
                if ($productUnit !== null && (
                    !is_numeric($productUnit['conversion_factor'] ?? null)
                    || !is_finite((float) $productUnit['conversion_factor'])
                    || (float) $productUnit['conversion_factor'] <= 0
                )) {
                    throw new \InvalidArgumentException('Faktor konversi satuan penjualan tidak valid untuk produk: ' . $productId);
                }
                $discountPolicy->assertWithin(
                    $discount,
                    round($qty * $price, 2),
                    (float) $salesPolicy->maxItemDiscountPercent,
                    'Diskon item produk ' . $productId
                );
                $line = round($qty * $price - $discount, 2);
                $subtotal += $line;
                $normalized[] = ['product_id'=>$productId,'unit_id'=>$unitId,'quantity'=>$qty,'unit_price'=>$price,'discount_amount'=>$discount,'subtotal'=>$line,'notes'=>$itemNotes,'created_at'=>$now,'updated_at'=>$now];
            }
            $rawHeaderDiscount = $data['discount_amount'] ?? 0;
            $rawTax = $data['tax_amount'] ?? 0;
            if (!is_numeric($rawHeaderDiscount) || !is_numeric($rawTax)) {
                throw new \InvalidArgumentException('Diskon dan pajak Sales Order harus berupa angka.');
            }
            $headerDiscount = round((float) $rawHeaderDiscount, 2);
            $tax = round((float) $rawTax, 2);
            if (!is_finite($headerDiscount) || !is_finite($tax) || $headerDiscount < 0 || $tax < 0 || $headerDiscount > $subtotal) throw new \InvalidArgumentException('Diskon atau pajak tidak valid.');
            $discountPolicy->assertWithin(
                $headerDiscount,
                $subtotal,
                (float) $salesPolicy->maxHeaderDiscountPercent,
                'Diskon total Sales Order'
            );
            $headerNotes = $data['notes'] ?? null;
            if ($headerNotes !== null && !is_string($headerNotes)) {
                throw new \InvalidArgumentException('Catatan Sales Order harus berupa teks.');
            }
            $header = [
                'organization_id'=>$t['organization_id'],'organization_unit_id'=>$t['organization_unit_id'],
                'order_number'=>'TMP-SO-' . bin2hex(random_bytes(12)),'customer_id'=>$customerId,'location_id'=>$locationId,
                'order_date'=>$orderDate,'requested_delivery_date'=>$deliveryDate,
                'status'=>'draft','subtotal'=>$subtotal,'discount_amount'=>$headerDiscount,
                'tax_amount'=>$tax,'total_amount'=>$subtotal-$headerDiscount+$tax,'notes'=>$headerNotes,
                'created_by'=>$t['user_id'],'created_at'=>$now,'updated_at'=>$now,
            ];
            $this->db->table('sales_orders')->insert($header);
            $id = (int) $this->db->insertID();
            if ($id < 1) throw new RuntimeException('ID Sales Order tidak valid.');
            $number = sprintf('SO-%s-%s-%06d', $t['unit_code'], date('Ymd'), $id);
            $this->db->table('sales_orders')->where('id', $id)
                ->where('organization_id', $t['organization_id'])
                ->where('organization_unit_id', $t['organization_unit_id'])
                ->update(['order_number' => $number]);
            if ($this->db->transStatus() === false) throw new RuntimeException('Gagal menetapkan nomor Sales Order.');
            foreach ($normalized as &$row) {
                $row['organization_id']=$t['organization_id']; $row['organization_unit_id']=$t['organization_unit_id']; $row['sales_order_id']=$id;
            }
            unset($row);
            $this->db->table('sales_order_items')->insertBatch($normalized);
            if ($this->db->transStatus() === false) throw new RuntimeException('Gagal menyimpan Sales Order.');
            if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan perubahan Sales Order.');
            }
            return $id;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function approve(int $id): void
    {
        $t = $this->tenant();
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi Sales Order.');
        }
        try {
            $order = $this->lockOrder($id, $t);
            if ($order['status'] !== 'draft') {
                throw new \DomainException('Hanya Sales Order draft yang dapat disetujui.');
            }
            $now = date('Y-m-d H:i:s');
            $this->db->table('sales_orders')->where('id', $id)->update([
                'status' => 'approved', 'approved_by' => $t['user_id'],
                'approved_at' => $now, 'updated_by' => $t['user_id'], 'updated_at' => $now,
            ]);
            $this->db->table('sales_order_approvals')->insert([
                'organization_id' => $t['organization_id'], 'organization_unit_id' => $t['organization_unit_id'],
                'sales_order_id' => $id, 'action' => 'approve', 'actor_id' => $t['user_id'],
                'created_at' => $now,
            ]);
            $this->reserveWithinTransaction($id, $order, $t);
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Gagal menyetujui dan mereservasi pesanan.');
            }
            if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan perubahan Sales Order.');
            }
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function reject(int $id, string $reason): void
    {
        if (trim($reason) === '') throw new \InvalidArgumentException('Alasan penolakan wajib diisi.');
        $this->transition($id, 'reject', 'rejected', $reason);
    }

    public function cancel(int $id, string $reason = ''): void
    {
        $t = $this->tenant();
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi Sales Order.');
        }
        try {
            $order = $this->lockOrder($id, $t);
            if (!in_array($order['status'], ['draft', 'pending_approval', 'approved', 'partially_fulfilled'], true)) {
                throw new \DomainException('Pesanan pada status ini tidak dapat dibatalkan.');
            }
            if (in_array($order['status'], ['approved', 'partially_fulfilled'], true)) {
                $this->releaseReservations($id, $t);
            }
            $now = date('Y-m-d H:i:s');
            $this->db->table('sales_orders')->where('id', $id)->update([
                'status' => 'cancelled', 'updated_by' => $t['user_id'], 'updated_at' => $now,
            ]);
            $this->db->table('sales_order_approvals')->insert([
                'organization_id' => $t['organization_id'], 'organization_unit_id' => $t['organization_unit_id'],
                'sales_order_id' => $id, 'action' => 'cancel', 'actor_id' => $t['user_id'],
                'notes' => $reason, 'created_at' => $now,
            ]);
            if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan perubahan Sales Order.');
            }
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function transition(int $id, string $action, string $status, ?string $notes): void
    {
        $t = $this->tenant();
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi Sales Order.');
        }
        try {
            $order = $this->lockOrder($id, $t);
            if ($order['status'] !== 'draft') throw new \DomainException('Hanya Sales Order draft yang dapat diproses persetujuannya.');
            $now = date('Y-m-d H:i:s');
            $changes = ['status' => $status, 'updated_by' => $t['user_id'], 'updated_at' => $now];
            if ($action === 'reject') {
                $changes['rejected_by'] = $t['user_id'];
                $changes['rejected_at'] = $now;
                $changes['rejection_reason'] = $notes;
            }
            $this->db->table('sales_orders')->where('id', $id)->update($changes);
            $this->db->table('sales_order_approvals')->insert([
                'organization_id' => $t['organization_id'], 'organization_unit_id' => $t['organization_unit_id'],
                'sales_order_id' => $id, 'action' => $action, 'actor_id' => $t['user_id'],
                'notes' => $notes, 'created_at' => $now,
            ]);
            if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan perubahan Sales Order.');
            }
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function reserveWithinTransaction(int $id, array $order, array $t): void
    {
        $items = $this->db->table('sales_order_items')
            ->where('sales_order_id', $id)->where('organization_id', $t['organization_id'])
            ->where('organization_unit_id', $t['organization_unit_id'])
            ->orderBy('product_id', 'ASC')->orderBy('id', 'ASC')->get()->getResultArray();
        foreach ($items as $item) {
            $remaining = (float) $item['quantity'];
            $policy = $this->db->table('product_inventory_settings')
                ->where('product_id', $item['product_id'])->get()->getRowArray() ?? [];
            if ((int) ($policy['stock_managed'] ?? 1) !== 1) {
                continue;
            }
            if (strtolower((string) ($policy['tracking_method'] ?? 'none')) === 'serial') {
                throw new \RuntimeException('Produk berseri membutuhkan pemilihan nomor serial pada tahap pesanan; reservasi otomatis Sales Order dihentikan agar identitas serial tidak hilang.');
            }
            $issueStrategy = strtolower((string) ($policy['issue_strategy'] ?? 'fifo'));
            if ($issueStrategy === 'manual') {
                throw new \RuntimeException('Produk ini membutuhkan alokasi batch manual. Pilih strategi FIFO atau FEFO sebelum menyetujui Sales Order.');
            }
            $balanceOrder = $issueStrategy === 'fefo'
                ? '(pb.expired_at IS NULL) ASC, pb.expired_at ASC, b.id ASC'
                : '(SELECT MIN(il.received_at) FROM inventory_layers il
                     WHERE il.organization_id=b.organization_id AND il.organization_unit_id=b.organization_unit_id
                       AND il.location_id=b.location_id AND il.product_id=b.product_id
                       AND il.batch_id <=> b.batch_id AND il.quantity_on_hand>0) ASC, b.id ASC';
            $balances = $this->db->query(
                "SELECT b.id, b.location_id, b.product_id, b.batch_id, b.quantity_reserved, b.quantity_available
                 FROM inventory_balances b
                 LEFT JOIN product_batches pb ON pb.id=b.batch_id
                    AND pb.product_id=b.product_id
                 WHERE b.organization_id = ? AND b.organization_unit_id = ? AND b.location_id = ?
                   AND b.product_id = ? AND b.quantity_available > 0
                 ORDER BY {$balanceOrder} FOR UPDATE",
                [$t['organization_id'], $t['organization_unit_id'], $order['location_id'], $item['product_id']]
            )->getResultArray();
            foreach ($balances as $balance) {
                if ($remaining <= 0.000001) break;
                $take = min($remaining, (float) $balance['quantity_available']);
                if ($take <= 0) continue;
                $newReserved = (float) $balance['quantity_reserved'] + $take;
                $newAvailable = (float) $balance['quantity_available'] - $take;
                $this->db->table('inventory_balances')->where('id', $balance['id'])->update([
                    'quantity_reserved' => $newReserved, 'quantity_available' => $newAvailable,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                $this->db->table('sales_order_reservations')->insert([
                    'organization_id' => $t['organization_id'], 'organization_unit_id' => $t['organization_unit_id'],
                    'sales_order_id' => $id, 'sales_order_item_id' => $item['id'],
                    'inventory_balance_id' => $balance['id'], 'location_id' => $balance['location_id'],
                    'product_id' => $balance['product_id'], 'batch_id' => $balance['batch_id'],
                    'reserved_quantity' => $take, 'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                $remaining -= $take;
            }
            if ($remaining > 0.000001) {
                throw new \RuntimeException('Stok tersedia tidak mencukupi untuk seluruh pesanan. Persetujuan dibatalkan.');
            }
        }
    }

    private function releaseReservations(int $id,array $t): void
    {
        $rows=$this->db->query("SELECT r.*, b.quantity_reserved, b.quantity_on_hand FROM sales_order_reservations r JOIN inventory_balances b ON b.id=r.inventory_balance_id WHERE r.sales_order_id=? AND r.organization_id=? AND r.organization_unit_id=? AND r.status='active' ORDER BY r.id ASC FOR UPDATE",[$id,$t['organization_id'],$t['organization_unit_id']])->getResultArray();
        foreach($rows as $row) {
            $release=(float)$row['reserved_quantity']-(float)$row['fulfilled_quantity'];
            if($release<=0) continue;
            $this->db->table('inventory_balances')->where('id',$row['inventory_balance_id'])->update([
                'quantity_reserved'=>max(0,(float)$row['quantity_reserved']-$release),
                'quantity_available'=>(float)$row['quantity_on_hand']-max(0,(float)$row['quantity_reserved']-$release),
                'updated_at'=>date('Y-m-d H:i:s')
            ]);
            $this->db->table('sales_order_reservations')->where('id',$row['id'])->update(['released_quantity'=>$release,'status'=>'released','updated_at'=>date('Y-m-d H:i:s')]);
        }
    }

    private function lockOrder(int $id,array $t): array
    {
        $row=$this->db->query('SELECT * FROM sales_orders WHERE id=? AND organization_id=? AND organization_unit_id=? FOR UPDATE',[$id,$t['organization_id'],$t['organization_unit_id']])->getRowArray();
        if(!$row) throw new \RuntimeException('Sales Order tidak ditemukan.');
        return $row;
    }
}
