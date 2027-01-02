<?php

declare(strict_types=1);

namespace Modules\Logistic\Services;

use Config\Database;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Services\OrganizationContextService;
use RuntimeException;
use Throwable;

/**
 * Shipping execution for Sales Order fulfillment.
 * This service deliberately does not touch inventory or accounting: those
 * effects were posted exactly once by SalesFulfillmentService.
 */
final class SalesFulfillmentDeliveryService
{
    private $db;

    public function __construct()
    {
        $config = config(DatabaseConnect::class);
        $this->db = Database::connect($config->con);
    }

    private function tenant(): array
    {
        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
        if ($userId < 1) throw new RuntimeException('Autentikasi diperlukan.');
        $ctx = service('organizationAccessPolicy')->requireCurrentContext(true, $userId);
        $org = (int) ($ctx['organization']['id'] ?? 0);
        $unit = (int) ($ctx['unit']['id'] ?? 0);
        if ($org < 1 || $unit < 1) throw new RuntimeException('Organisasi dan unit aktif wajib dipilih.');
        return ['organization_id' => $org, 'organization_unit_id' => $unit, 'user_id' => $userId];
    }

    public function list(array $filters = []): array
    {
        $t = $this->tenant();
        $builder = $this->db->table('deliveries d')
            ->select('d.*, so.order_number, so.customer_id, sf.fulfillment_number')
            ->join('sales_fulfillments sf', 'sf.id=d.sales_fulfillment_id AND sf.organization_id=d.organization_id AND sf.organization_unit_id=d.organization_unit_id', 'inner')
            ->join('sales_orders so', 'so.id=sf.sales_order_id AND so.organization_id=sf.organization_id AND so.organization_unit_id=sf.organization_unit_id', 'inner')
            ->where('d.organization_id', $t['organization_id'])
            ->where('d.organization_unit_id', $t['organization_unit_id']);
        if (!empty($filters['status'])) $builder->where('d.status', $filters['status']);
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));
        $total = (clone $builder)->countAllResults();
        $items = $builder->orderBy('d.id', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        return ['items' => $items, 'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => (int) ceil($total / $perPage)]];
    }

    public function create(int $fulfillmentId, array $data): int
    {
        $t = $this->tenant();
        $date = (string) ($data['delivery_date'] ?? date('Y-m-d'));
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            throw new \InvalidArgumentException('Tanggal pengiriman tidak valid.');
        }

        $recipientName = trim((string) ($data['recipient_name'] ?? ''));
        $shippingAddress = trim((string) ($data['shipping_address'] ?? ''));
        if ($recipientName === '' || $shippingAddress === '') {
            throw new \InvalidArgumentException('Nama penerima dan alamat pengiriman wajib diisi.');
        }

        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 128) {
            throw new \InvalidArgumentException('Kunci idempotensi pengiriman wajib diisi (maksimal 128 karakter).');
        }

        $requested = $data['items'] ?? null;
        if ($requested !== null && !is_array($requested)) {
            throw new \InvalidArgumentException('Daftar item pengiriman tidak valid.');
        }
        $normalizedRequested = null;
        if ($requested !== null) {
            $normalizedRequested = [];
            foreach ($requested as $row) {
                if (!is_array($row)) throw new \InvalidArgumentException('Item pengiriman tidak valid.');
                $itemId = filter_var($row['sales_fulfillment_item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $quantity = filter_var($row['quantity'] ?? null, FILTER_VALIDATE_FLOAT);
                if ($itemId === false || $quantity === false || !is_finite((float) $quantity) || (float) $quantity <= 0) {
                    throw new \InvalidArgumentException('Setiap item pengiriman harus memiliki ID item fulfillment dan kuantitas positif.');
                }
                $itemId = (int) $itemId;
                if (isset($normalizedRequested[$itemId])) {
                    throw new \InvalidArgumentException('Item fulfillment tidak boleh dikirim dua kali dalam satu dokumen.');
                }
                $roundedQuantity = round((float) $quantity, 3);
                if ($roundedQuantity <= 0) {
                    throw new \InvalidArgumentException('Kuantitas pengiriman harus minimal 0,001.');
                }
                $normalizedRequested[$itemId] = $roundedQuantity;
            }
            ksort($normalizedRequested);
            if ($normalizedRequested === []) throw new \InvalidArgumentException('Minimal satu item pengiriman wajib diisi.');
        }
        $requestHash = hash('sha256', json_encode([
            'fulfillment_id' => $fulfillmentId,
            'delivery_date' => $date,
            'recipient_name' => $recipientName,
            'recipient_phone' => trim((string) ($data['recipient_phone'] ?? '')),
            'shipping_address' => $shippingAddress,
            'carrier_name' => trim((string) ($data['carrier_name'] ?? '')),
            'tracking_number' => trim((string) ($data['tracking_number'] ?? '')),
            'notes' => (string) ($data['notes'] ?? ''),
            'items' => $normalizedRequested,
        ], JSON_THROW_ON_ERROR));

        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi pengiriman Sales Order.');
        }

        try {
            $fulfillment = $this->db->query(
                'SELECT sf.*, so.location_id, so.customer_id, so.status AS order_status
                   FROM sales_fulfillments sf
                   INNER JOIN sales_orders so ON so.id=sf.sales_order_id
                    AND so.organization_id=sf.organization_id AND so.organization_unit_id=sf.organization_unit_id
                  WHERE sf.id=? AND sf.organization_id=? AND sf.organization_unit_id=? AND sf.status=?
                  FOR UPDATE',
                [$fulfillmentId, $t['organization_id'], $t['organization_unit_id'], 'posted']
            )->getRowArray();

            if (!$fulfillment) {
                throw new RuntimeException('Fulfillment tidak ditemukan atau belum diposting.');
            }

            $replayed = $this->db->table('deliveries')
                ->where('organization_id', $t['organization_id'])
                ->where('organization_unit_id', $t['organization_unit_id'])
                ->where('idempotency_key', $idempotencyKey)
                ->get()->getRowArray();
            if ($replayed) {
                if ((int) $replayed['sales_fulfillment_id'] !== $fulfillmentId
                    || !hash_equals((string) ($replayed['request_hash'] ?? ''), $requestHash)) {
                    throw new RuntimeException('Kunci idempotensi sudah digunakan untuk payload pengiriman yang berbeda.');
                }
                if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                    throw new RuntimeException('Gagal menyelesaikan replay dokumen pengiriman.');
                }
                return (int) $replayed['id'];
            }

            $sourceItems = $this->db->table('sales_fulfillment_items')
                ->where('sales_fulfillment_id', $fulfillmentId)
                ->where('organization_id', $t['organization_id'])
                ->where('organization_unit_id', $t['organization_unit_id'])
                ->orderBy('id', 'ASC')->get()->getResultArray();

            if ($sourceItems === []) {
                throw new RuntimeException('Fulfillment tidak memiliki item untuk dikirim.');
            }

            $sourceById = [];
            foreach ($sourceItems as $item) {
                $sourceById[(int) $item['id']] = $item;
            }

            $alreadyAllocatedRows = $this->db->query(
                "SELECT di.sales_fulfillment_item_id, COALESCE(SUM(di.quantity_dispatched), 0) AS quantity
                   FROM delivery_items di
                   INNER JOIN deliveries d ON d.id=di.delivery_id
                    AND d.organization_id=di.organization_id
                    AND d.organization_unit_id=di.organization_unit_id
                  WHERE d.sales_fulfillment_id=?
                    AND d.organization_id=? AND d.organization_unit_id=?
                    AND d.status <> 'cancelled'
                  GROUP BY di.sales_fulfillment_item_id",
                [$fulfillmentId, $t['organization_id'], $t['organization_unit_id']]
            )->getResultArray();

            $allocated = [];
            foreach ($alreadyAllocatedRows as $row) {
                $allocated[(int) $row['sales_fulfillment_item_id']] = (float) $row['quantity'];
            }

            // Legacy callers without an item list send the remaining quantity.
            // New callers can submit a subset for partial/multiple deliveries.
            $quantities = [];
            if ($requested === null) {
                foreach ($sourceById as $itemId => $item) {
                    $remaining = round((float) $item['quantity'] - ($allocated[$itemId] ?? 0), 3);
                    if ($remaining > 0.000001) $quantities[$itemId] = $remaining;
                }
            } else {
                foreach ($normalizedRequested as $itemId => $quantity) {
                    if (!isset($sourceById[$itemId])) {
                        throw new RuntimeException('Item pengiriman bukan bagian dari fulfillment ini.');
                    }
                    $remaining = round((float) $sourceById[$itemId]['quantity'] - ($allocated[$itemId] ?? 0), 3);
                    if ($quantity - $remaining > 0.000001) {
                        throw new RuntimeException('Kuantitas pengiriman melebihi sisa item fulfillment.');
                    }
                    $quantities[$itemId] = $quantity;
                }
            }

            if ($quantities === []) {
                throw new RuntimeException('Tidak ada kuantitas tersisa untuk dikirim.');
            }

            $now = date('Y-m-d H:i:s');
            $this->db->table('deliveries')->insert([
                'organization_id' => $t['organization_id'],
                'organization_unit_id' => $t['organization_unit_id'],
                'delivery_number' => 'TMP-SOD-' . bin2hex(random_bytes(10)),
                'distribution_order_id' => null,
                'sales_fulfillment_id' => $fulfillmentId,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'delivery_date' => $date,
                'status' => 'draft',
                'location_id' => (int) $fulfillment['location_id'],
                'recipient_name' => $recipientName,
                'recipient_phone' => $data['recipient_phone'] ?? null,
                'shipping_address' => $shippingAddress,
                'carrier_name' => $data['carrier_name'] ?? null,
                'tracking_number' => $data['tracking_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $t['user_id'],
                'updated_by' => $t['user_id'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $deliveryId = (int) $this->db->insertID();
            if ($deliveryId < 1) {
                throw new RuntimeException('Gagal membuat dokumen pengiriman.');
            }

            $deliveryNumber = sprintf('DLV-SO-%s-%06d', date('Ymd'), $deliveryId);
            $this->db->table('deliveries')->where('id', $deliveryId)->update([
                'delivery_number' => $deliveryNumber,
                'updated_at' => $now,
            ]);

            foreach ($quantities as $itemId => $quantity) {
                $item = $sourceById[$itemId];
                $this->db->table('delivery_items')->insert([
                    'delivery_id' => $deliveryId,
                    'organization_id' => $t['organization_id'],
                    'organization_unit_id' => $t['organization_unit_id'],
                    'distribution_item_id' => null,
                    'sales_fulfillment_item_id' => $itemId,
                    'batch_id' => $item['batch_id'],
                    'quantity_dispatched' => $quantity,
                    'unit_price' => $item['unit_price'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->db->table('delivery_events')->insert([
                'organization_id' => $t['organization_id'],
                'organization_unit_id' => $t['organization_unit_id'],
                'delivery_id' => $deliveryId,
                'action' => 'created',
                'from_status' => null,
                'to_status' => 'draft',
                'actor_id' => $t['user_id'],
                'notes' => $data['notes'] ?? null,
                'metadata' => json_encode([
                    'sales_fulfillment_id' => $fulfillmentId,
                    'items' => $quantities,
                ], JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ]);

            if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan dokumen pengiriman.');
            }
            return $deliveryId;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function detail(int $deliveryId): array
    {
        $t = $this->tenant();
        if ($deliveryId < 1) throw new \InvalidArgumentException('ID pengiriman tidak valid.');

        $delivery = $this->db->table('deliveries d')
            ->select('d.*, sf.fulfillment_number, so.order_number, so.customer_id')
            ->join('sales_fulfillments sf', 'sf.id=d.sales_fulfillment_id AND sf.organization_id=d.organization_id AND sf.organization_unit_id=d.organization_unit_id', 'inner')
            ->join('sales_orders so', 'so.id=sf.sales_order_id AND so.organization_id=sf.organization_id AND so.organization_unit_id=sf.organization_unit_id', 'inner')
            ->where('d.id', $deliveryId)
            ->where('d.organization_id', $t['organization_id'])
            ->where('d.organization_unit_id', $t['organization_unit_id'])
            ->get()->getRowArray();

        if (!$delivery) throw new RuntimeException('Dokumen Sales Delivery tidak ditemukan.');

        $items = $this->db->table('delivery_items di')
            ->select('di.id, di.sales_fulfillment_item_id, di.batch_id, di.quantity_dispatched, di.unit_price, sfi.product_id, p.name AS product_name, p.sku')
            ->join('sales_fulfillment_items sfi', 'sfi.id=di.sales_fulfillment_item_id AND sfi.organization_id=di.organization_id AND sfi.organization_unit_id=di.organization_unit_id', 'inner')
            ->join('products p', 'p.id=sfi.product_id', 'left')
            ->where('di.delivery_id', $deliveryId)
            ->where('di.organization_id', $t['organization_id'])
            ->where('di.organization_unit_id', $t['organization_unit_id'])
            ->orderBy('di.id', 'ASC')->get()->getResultArray();

        $events = $this->db->table('delivery_events')
            ->where('delivery_id', $deliveryId)
            ->where('organization_id', $t['organization_id'])
            ->where('organization_unit_id', $t['organization_unit_id'])
            ->orderBy('id', 'ASC')->get()->getResultArray();

        return ['delivery' => $delivery, 'items' => $items, 'events' => $events];
    }

    public function updateStatus(int $deliveryId, string $action, array $data = []): array
    {
        $t = $this->tenant();
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi pengiriman Sales Order.');
        }
        try {
            $delivery = $this->db->query(
                'SELECT * FROM deliveries WHERE id=? AND organization_id=? AND organization_unit_id=? AND sales_fulfillment_id IS NOT NULL FOR UPDATE',
                [$deliveryId, $t['organization_id'], $t['organization_unit_id']]
            )->getRowArray();
            if (!$delivery) throw new RuntimeException('Dokumen pengiriman Sales Order tidak ditemukan.');
            $now = date('Y-m-d H:i:s');
            $changes = ['updated_by' => $t['user_id'], 'updated_at' => $now];
            if ($action === 'ship') {
                if ($delivery['status'] !== 'draft') throw new RuntimeException('Hanya pengiriman draft yang dapat diberangkatkan.');
                if (trim((string) ($data['carrier_name'] ?? $delivery['carrier_name'] ?? '')) === '') throw new \InvalidArgumentException('Nama ekspedisi/kurir wajib diisi.');
                $changes += [
                    'status' => 'in_transit',
                    'carrier_name' => trim((string) ($data['carrier_name'] ?? $delivery['carrier_name'])),
                    'tracking_number' => trim((string) ($data['tracking_number'] ?? $delivery['tracking_number'] ?? '')),
                    'shipped_at' => $now,
                ];
            } elseif ($action === 'deliver') {
                if ($delivery['status'] !== 'in_transit') throw new RuntimeException('Hanya pengiriman dalam perjalanan yang dapat diterima.');
                $receivedBy = trim((string) ($data['received_by'] ?? ''));
                if ($receivedBy === '') throw new \InvalidArgumentException('Nama penerima barang wajib diisi.');
                $changes += [
                    'status' => 'delivered',
                    'received_by' => $receivedBy,
                    'proof_of_delivery' => $data['proof_of_delivery'] ?? null,
                    'delivered_at' => $now,
                ];
            } elseif ($action === 'cancel') {
                if ($delivery['status'] !== 'draft') throw new RuntimeException('Pengiriman hanya dapat dibatalkan sebelum diberangkatkan.');
                $changes['status'] = 'cancelled';
            } else {
                throw new \InvalidArgumentException('Aksi pengiriman tidak dikenal.');
            }
            $this->db->table('deliveries')->where('id', $deliveryId)->update($changes);
            $this->db->table('delivery_events')->insert([
                'organization_id' => $t['organization_id'],
                'organization_unit_id' => $t['organization_unit_id'],
                'delivery_id' => $deliveryId,
                'action' => $action,
                'from_status' => $delivery['status'],
                'to_status' => $changes['status'],
                'actor_id' => $t['user_id'],
                'notes' => $action === 'deliver' ? ($data['proof_of_delivery'] ?? null) : ($data['notes'] ?? null),
                'metadata' => json_encode([
                    'carrier_name' => $changes['carrier_name'] ?? $delivery['carrier_name'] ?? null,
                    'tracking_number' => $changes['tracking_number'] ?? $delivery['tracking_number'] ?? null,
                    'received_by' => $changes['received_by'] ?? null,
                ], JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ]);
            if ($this->db->transStatus() === false) throw new RuntimeException('Gagal memperbarui status pengiriman.');
            if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan perubahan status pengiriman.');
            }
            return $this->db->table('deliveries')->where('id', $deliveryId)->get()->getRowArray() ?? [];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}
