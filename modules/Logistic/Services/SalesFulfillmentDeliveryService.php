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
        $ctx = (new OrganizationContextService())->getCurrentContext($userId);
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
        if (!$parsed || $parsed->format('Y-m-d') !== $date) throw new \InvalidArgumentException('Tanggal pengiriman tidak valid.');
        $recipientName = trim((string) ($data['recipient_name'] ?? ''));
        $shippingAddress = trim((string) ($data['shipping_address'] ?? ''));
        if ($recipientName === '' || $shippingAddress === '') {
            throw new \InvalidArgumentException('Nama penerima dan alamat pengiriman wajib diisi.');
        }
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
            if (!$fulfillment) throw new RuntimeException('Fulfillment tidak ditemukan atau belum diposting.');
            $existing = $this->db->table('deliveries')->where('sales_fulfillment_id', $fulfillmentId)
                ->where('organization_id', $t['organization_id'])->where('organization_unit_id', $t['organization_unit_id'])
                ->get()->getRowArray();
            if ($existing) {
                if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                    throw new RuntimeException('Gagal menyelesaikan replay dokumen pengiriman.');
                }
                return (int) $existing['id'];
            }
            $items = $this->db->table('sales_fulfillment_items')
                ->where('sales_fulfillment_id', $fulfillmentId)
                ->where('organization_id', $t['organization_id'])
                ->where('organization_unit_id', $t['organization_unit_id'])->get()->getResultArray();
            if ($items === []) throw new RuntimeException('Fulfillment tidak memiliki item untuk dikirim.');
            $now = date('Y-m-d H:i:s');
            $this->db->table('deliveries')->insert([
                'organization_id' => $t['organization_id'],
                'organization_unit_id' => $t['organization_unit_id'],
                'delivery_number' => 'TMP-SOD-' . bin2hex(random_bytes(10)),
                'distribution_order_id' => null,
                'sales_fulfillment_id' => $fulfillmentId,
                'delivery_date' => $date,
                'status' => 'draft',
                'location_id' => (int) $fulfillment['location_id'],
                'recipient_name' => $recipientName,
                'recipient_phone' => $data['recipient_phone'] ?? null,
                'shipping_address' => $shippingAddress,
                'carrier_name' => $data['carrier_name'] ?? null,
                'tracking_number' => $data['tracking_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $t['user_id'], 'updated_by' => $t['user_id'],
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $deliveryId = (int) $this->db->insertID();
            if ($deliveryId < 1) throw new RuntimeException('Gagal membuat dokumen pengiriman.');
            $deliveryNumber = sprintf('DLV-SO-%s-%06d', date('Ymd'), $deliveryId);
            $this->db->table('deliveries')->where('id', $deliveryId)->update([
                'delivery_number' => $deliveryNumber, 'updated_at' => $now,
            ]);
            foreach ($items as $item) {
                $this->db->table('delivery_items')->insert([
                    'delivery_id' => $deliveryId,
                    'organization_id' => $t['organization_id'],
                    'organization_unit_id' => $t['organization_unit_id'],
                    'distribution_item_id' => null,
                    'sales_fulfillment_item_id' => $item['id'],
                    'batch_id' => $item['batch_id'],
                    'quantity_dispatched' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'created_at' => $now, 'updated_at' => $now,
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
                'metadata' => json_encode(['sales_fulfillment_id' => $fulfillmentId], JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ]);
            if ($this->db->transStatus() === false) throw new RuntimeException('Gagal menyimpan detail pengiriman.');
            if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan dokumen pengiriman.');
            }
            return $deliveryId;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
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
