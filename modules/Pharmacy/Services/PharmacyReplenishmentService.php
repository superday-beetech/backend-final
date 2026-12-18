<?php

declare(strict_types=1);

namespace Modules\Pharmacy\Services;

use Config\Database;
use DateTimeImmutable;
use InvalidArgumentException;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Services\OrganizationContextService;
use RuntimeException;

class PharmacyReplenishmentService
{
    private $db;
    private ?array $tenantContext = null;

    public function __construct()
    {
        $this->db = Database::connect(config(DatabaseConnect::class)->con);
    }

    private function currentTenant(): array
    {
        if ($this->tenantContext !== null) {
            return $this->tenantContext;
        }

        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
        if ($userId < 1) {
            throw new RuntimeException('User tidak terautentikasi.');
        }

        $context = (new OrganizationContextService())->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);

        if ($organizationId < 1 || $unitId < 1) {
            throw new RuntimeException('Konteks organisasi dan unit aktif wajib dipilih.');
        }

        return $this->tenantContext = [
            'organization_id' => $organizationId,
            'organization_unit_id' => $unitId,
        ];
    }

    /**
     * Calculate replenishment needs from posted stock issues and open purchase orders.
     * Sale and delivery issues are counted once from the stock ledger; transfers,
     * opname and other non-demand movements are intentionally excluded.
     */
    public function getRecommendations(array $filters = []): array
    {
        $tenant = $this->currentTenant();
        $historyDays = max(7, min(365, (int) ($filters['history_days'] ?? 90)));
        $defaultLeadTime = max(0, min(180, (int) ($filters['lead_time_days'] ?? 7)));
        $defaultCoverDays = max(1, min(365, (int) ($filters['target_cover_days'] ?? 30)));
        $keyword = trim((string) ($filters['search'] ?? ''));
        $fromDate = (new DateTimeImmutable('today'))
            ->modify('-' . $historyDays . ' days')
            ->format('Y-m-d 00:00:00');

        $builder = $this->db->table('products p')
            ->select([
                'p.id AS product_id',
                'p.unit_id AS unit_id',
                'p.sku',
                'p.barcode',
                'p.name AS product_name',
                'u.abbreviation AS unit_abbreviation',
                "COALESCE(SUM(CASE\n                    WHEN ib.batch_id IS NULL\n                      OR (pb.status = 'available'\n                          AND (pb.expired_at IS NULL OR pb.expired_at >= CURDATE()))\n                    THEN ib.quantity_available\n                    ELSE 0\n                END), 0) AS available_stock",
                'COALESCE(prs.minimum_stock, 0) AS minimum_stock',
                'COALESCE(prs.safety_stock, 0) AS safety_stock',
                'COALESCE(prs.lead_time_days, ' . $defaultLeadTime . ') AS lead_time_days',
                'COALESCE(prs.target_cover_days, ' . $defaultCoverDays . ') AS target_cover_days',
                'prs.preferred_supplier_id',
                's.name AS preferred_supplier_name',
                'p.purchase_price',
            ])
            ->join(
                'inventory_balances ib',
                'ib.product_id = p.id'
                    . ' AND ib.organization_id = ' . (int) $tenant['organization_id']
                    . ' AND ib.organization_unit_id = ' . (int) $tenant['organization_unit_id'],
                'left',
                false
            )
            ->join(
                'product_batches pb',
                'pb.id = ib.batch_id'
                    . ' AND pb.organization_id = ib.organization_id'
                    . ' AND (pb.organization_unit_id IS NULL OR pb.organization_unit_id = ib.organization_unit_id)',
                'left',
                false
            )
            ->join('product_inventory_settings pis', 'pis.product_id = p.id', 'left')
            ->join(
                'pharmacy_replenishment_settings prs',
                'prs.product_id = p.id'
                    . ' AND prs.organization_id = ' . (int) $tenant['organization_id']
                    . ' AND prs.organization_unit_id = ' . (int) $tenant['organization_unit_id']
                    . ' AND prs.is_active = 1',
                'left',
                false
            )
            ->join('units u', 'u.id = p.unit_id', 'left')
            ->join(
                'suppliers s',
                's.id = prs.preferred_supplier_id AND s.organization_id = prs.organization_id',
                'left',
                false
            )
            ->groupStart()
                ->where('p.organization_id', $tenant['organization_id'])
                ->orWhere('p.organization_id IS NULL', null, false)
            ->groupEnd()
            ->where('p.deleted_at', null)
            ->where('p.is_active', 1)
            ->where('COALESCE(pis.stock_managed, 1) = 1', null, false);

        if ($keyword !== '') {
            $builder->groupStart()
                ->like('p.name', $keyword)
                ->orLike('p.sku', $keyword)
                ->orLike('p.barcode', $keyword)
            ->groupEnd();
        }

        $products = $builder
            ->groupBy('p.id')
            ->orderBy('p.name', 'ASC')
            ->get()
            ->getResultArray();

        $demandRows = $this->db->table('stock_movements')
            ->select('product_id, COALESCE(SUM(quantity_out), 0) AS demand_quantity', false)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('movement_type', 'out')
            ->whereIn('reference_type', ['sale', 'delivery'])
            ->where('movement_date >=', $fromDate)
            ->where('movement_date <=', date('Y-m-d H:i:s'))
            ->groupBy('product_id')
            ->get()
            ->getResultArray();

        $demandByProduct = [];
        foreach ($demandRows as $row) {
            $demandByProduct[(int) $row['product_id']] = (float) $row['demand_quantity'];
        }

        $incomingRows = $this->db->query(
            'SELECT
                poi.product_id,
                COALESCE(SUM(
                    GREATEST(
                        poi.quantity_base - COALESCE(received.received_quantity, 0),
                        0
                    )
                ), 0) AS incoming_quantity
             FROM purchase_order_items poi
             INNER JOIN purchase_orders po
                ON po.id = poi.purchase_order_id
               AND po.organization_id = ?
               AND po.organization_unit_id = ?
               AND po.deleted_at IS NULL
               AND po.status IN (\'approved\', \'ordered\', \'partial\')
             LEFT JOIN (
                SELECT
                    gri.purchase_order_item_id,
                    SUM(gri.quantity_base) AS received_quantity
                FROM goods_receipt_items gri
                INNER JOIN goods_receipts gr
                    ON gr.id = gri.goods_receipt_id
                   AND gr.organization_id = ?
                   AND gr.organization_unit_id = ?
                   AND gr.deleted_at IS NULL
                   AND gr.status IN (\'draft\', \'posted\')
                WHERE gri.purchase_order_item_id IS NOT NULL
                GROUP BY gri.purchase_order_item_id
             ) received ON received.purchase_order_item_id = poi.id
             GROUP BY poi.product_id',
            [
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
            ]
        )->getResultArray();

        $incomingByProduct = [];
        foreach ($incomingRows as $row) {
            $incomingByProduct[(int) $row['product_id']] = (float) $row['incoming_quantity'];
        }

        $items = [];
        $summary = [
            'product_count' => count($products),
            'needs_reorder' => 0,
            'out_of_stock' => 0,
            'estimated_order_value' => 0.0,
        ];

        foreach ($products as $product) {
            $productId = (int) $product['product_id'];
            $demand = $demandByProduct[$productId] ?? 0.0;
            $available = (float) $product['available_stock'];
            $incoming = $incomingByProduct[$productId] ?? 0.0;
            $minimum = (float) $product['minimum_stock'];
            $safety = (float) $product['safety_stock'];
            $leadTime = (int) $product['lead_time_days'];
            $coverDays = (int) $product['target_cover_days'];
            $averageDaily = $demand / $historyDays;
            $reorderPoint = max($minimum, ($averageDaily * $leadTime) + $safety);
            $targetStock = max($minimum, ($averageDaily * ($leadTime + $coverDays)) + $safety);
            $projectedStock = $available + $incoming;
            $suggested = max(0.0, $targetStock - $projectedStock);
            $daysCover = $averageDaily > 0 ? $available / $averageDaily : null;
            $unitCost = (float) $product['purchase_price'];
            $estimatedValue = $suggested * $unitCost;

            $needsReorder = $projectedStock <= $reorderPoint && $suggested > 0;
            if (!$needsReorder) {
                continue;
            }

            $summary['needs_reorder']++;
            if ($available <= 0) {
                $summary['out_of_stock']++;
            }
            $summary['estimated_order_value'] += $estimatedValue;

            $items[] = [
                'product_id' => $productId,
                'unit_id' => (int) $product['unit_id'],
                'sku' => $product['sku'],
                'barcode' => $product['barcode'],
                'product_name' => $product['product_name'],
                'unit_abbreviation' => $product['unit_abbreviation'],
                'available_stock' => $available,
                'incoming_quantity' => $incoming,
                'projected_stock' => $projectedStock,
                'demand_quantity' => $demand,
                'average_daily_demand' => round($averageDaily, 4),
                'days_of_cover' => $daysCover === null ? null : round($daysCover, 1),
                'minimum_stock' => $minimum,
                'safety_stock' => $safety,
                'lead_time_days' => $leadTime,
                'target_cover_days' => $coverDays,
                'reorder_point' => round($reorderPoint, 3),
                'suggested_order_quantity' => round($suggested, 3),
                'purchase_price' => $unitCost,
                'estimated_order_value' => round($estimatedValue, 2),
                'preferred_supplier_id' => $product['preferred_supplier_id'] === null
                    ? null
                    : (int) $product['preferred_supplier_id'],
                'preferred_supplier_name' => $product['preferred_supplier_name'],
                'urgency' => $available <= 0 ? 'out_of_stock'
                    : ($daysCover !== null && $daysCover <= $leadTime ? 'critical' : 'reorder'),
            ];
        }

        usort($items, static function (array $a, array $b): int {
            $rank = ['out_of_stock' => 0, 'critical' => 1, 'reorder' => 2];
            return ($rank[$a['urgency']] <=> $rank[$b['urgency']])
                ?: ($a['days_of_cover'] ?? PHP_FLOAT_MAX) <=> ($b['days_of_cover'] ?? PHP_FLOAT_MAX);
        });

        return [
            'parameters' => [
                'history_days' => $historyDays,
                'default_lead_time_days' => $defaultLeadTime,
                'default_target_cover_days' => $defaultCoverDays,
                'demand_sources' => ['sale', 'delivery'],
            ],
            'summary' => $summary,
            'items' => $items,
        ];
    }

    /**
     * Save pharmacy replenishment parameters for one product in the active unit.
     */
    public function saveProductSettings(int $productId, array $data): array
    {
        if ($productId < 1) {
            throw new InvalidArgumentException('Produk tidak valid.');
        }

        $tenant = $this->currentTenant();
        $product = $this->db->table('products')
            ->select('id')
            ->where('id', $productId)
            ->groupStart()
                ->where('organization_id', $tenant['organization_id'])
                ->orWhere('organization_id IS NULL', null, false)
            ->groupEnd()
            ->where('deleted_at', null)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        if ($product === null) {
            throw new InvalidArgumentException('Produk tidak ditemukan atau tidak aktif.');
        }

        $minimum = $this->quantityValue($data['minimum_stock'] ?? 0, 'Stok minimum');
        $safety = $this->quantityValue($data['safety_stock'] ?? 0, 'Stok pengaman');
        $leadTime = filter_var($data['lead_time_days'] ?? 7, FILTER_VALIDATE_INT);
        $coverDays = filter_var($data['target_cover_days'] ?? 30, FILTER_VALIDATE_INT);
        $supplierId = isset($data['preferred_supplier_id']) && $data['preferred_supplier_id'] !== ''
            ? (int) $data['preferred_supplier_id']
            : null;

        if ($leadTime === false || $leadTime < 0 || $leadTime > 180) {
            throw new InvalidArgumentException('Waktu tunggu pemasok harus 0 sampai 180 hari.');
        }
        if ($coverDays === false || $coverDays < 1 || $coverDays > 365) {
            throw new InvalidArgumentException('Target cakupan stok harus 1 sampai 365 hari.');
        }

        if ($supplierId !== null) {
            $supplier = $this->db->table('suppliers')
                ->select('id')
                ->where('id', $supplierId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('is_active', 1)
                ->get()
                ->getRowArray();

            if ($supplier === null) {
                throw new InvalidArgumentException('Supplier pilihan tidak ditemukan atau tidak aktif.');
            }
        }

        $now = date('Y-m-d H:i:s');
        $this->db->query(
            'INSERT INTO pharmacy_replenishment_settings
                (organization_id, organization_unit_id, product_id, minimum_stock,
                 safety_stock, lead_time_days, target_cover_days, preferred_supplier_id,
                 is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)
             ON DUPLICATE KEY UPDATE
                minimum_stock = VALUES(minimum_stock),
                safety_stock = VALUES(safety_stock),
                lead_time_days = VALUES(lead_time_days),
                target_cover_days = VALUES(target_cover_days),
                preferred_supplier_id = VALUES(preferred_supplier_id),
                is_active = 1,
                updated_at = VALUES(updated_at)',
            [
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                $productId,
                $minimum,
                $safety,
                $leadTime,
                $coverDays,
                $supplierId,
                $now,
                $now,
            ]
        );

        return [
            'product_id' => $productId,
            'minimum_stock' => $minimum,
            'safety_stock' => $safety,
            'lead_time_days' => $leadTime,
            'target_cover_days' => $coverDays,
            'preferred_supplier_id' => $supplierId,
        ];
    }

    private function quantityValue(mixed $value, string $label): string
    {
        if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0) {
            throw new InvalidArgumentException($label . ' harus berupa angka nol atau lebih.');
        }

        return number_format((float) $value, 3, '.', '');
    }

}
