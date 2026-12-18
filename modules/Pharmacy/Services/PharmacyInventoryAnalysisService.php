<?php

declare(strict_types=1);

namespace Modules\Pharmacy\Services;

use Config\Database;
use DateTimeImmutable;
use InvalidArgumentException;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Services\OrganizationContextService;
use RuntimeException;

class PharmacyInventoryAnalysisService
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
            'user_id' => $userId,
        ];
    }

    public function getAbcVenAnalysis(array $filters = []): array
    {
        $tenant = $this->currentTenant();
        $dateFrom = $this->validDate($filters['date_from'] ?? date('Y-m-d', strtotime('-365 days')), 'Tanggal mulai');
        $dateTo = $this->validDate($filters['date_to'] ?? date('Y-m-d'), 'Tanggal akhir');

        if ($dateFrom > $dateTo) {
            throw new InvalidArgumentException('Tanggal mulai tidak boleh melebihi tanggal akhir.');
        }

        $keyword = trim((string) ($filters['keyword'] ?? ''));
        $abcFilter = strtoupper(trim((string) ($filters['abc_class'] ?? '')));
        $venFilter = strtoupper(trim((string) ($filters['ven_class'] ?? '')));

        if ($abcFilter !== '' && !in_array($abcFilter, ['A', 'B', 'C'], true)) {
            throw new InvalidArgumentException('Filter ABC tidak valid.');
        }
        if ($venFilter !== '' && !in_array($venFilter, ['V', 'E', 'N', 'UNCLASSIFIED'], true)) {
            throw new InvalidArgumentException('Filter VEN tidak valid.');
        }

        $from = $dateFrom . ' 00:00:00';
        $to = $dateTo . ' 23:59:59';

        // Net consumption: posted sale/delivery issues minus customer returns.
        $consumptionRows = $this->db->table('stock_movements')
            ->select(
                "product_id,
                 GREATEST(SUM(CASE
                    WHEN movement_type = 'out' AND reference_type IN ('sale', 'delivery')
                    THEN quantity_out ELSE 0 END)
                    - SUM(CASE
                    WHEN movement_type = 'in' AND reference_type = 'sales_return'
                    THEN quantity_in ELSE 0 END), 0) AS consumed_quantity,
                 GREATEST(SUM(CASE
                    WHEN movement_type = 'out' AND reference_type IN ('sale', 'delivery')
                    THEN quantity_out * unit_cost ELSE 0 END)
                    - SUM(CASE
                    WHEN movement_type = 'in' AND reference_type = 'sales_return'
                    THEN quantity_in * unit_cost ELSE 0 END), 0) AS consumption_value",
                false
            )
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('movement_date >=', $from)
            ->where('movement_date <=', $to)
            ->groupBy('product_id')
            ->get()
            ->getResultArray();

        $consumptionByProduct = [];
        foreach ($consumptionRows as $row) {
            $consumptionByProduct[(int) $row['product_id']] = [
                'quantity' => (float) $row['consumed_quantity'],
                'value' => (float) $row['consumption_value'],
            ];
        }

        $builder = $this->db->table('products p')
            ->select([
                'p.id AS product_id',
                'p.sku',
                'p.barcode',
                'p.name AS product_name',
                'c.name AS category_name',
                'u.abbreviation AS unit_abbreviation',
                'p.purchase_price',
                'pvc.ven_class',
                'pvc.notes AS ven_notes',
                'pvc.reviewed_at AS ven_reviewed_at',
            ])
            ->join('categories c', 'c.id = p.category_id', 'left')
            ->join('units u', 'u.id = p.unit_id', 'left')
            ->join(
                'pharmacy_ven_classifications pvc',
                'pvc.product_id = p.id'
                    . ' AND pvc.organization_id = ' . (int) $tenant['organization_id']
                    . ' AND pvc.organization_unit_id = ' . (int) $tenant['organization_unit_id']
                    . ' AND pvc.is_active = 1',
                'left',
                false
            )
            ->join('product_inventory_settings pis', 'pis.product_id = p.id', 'left')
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

        $products = $builder->orderBy('p.name', 'ASC')->get()->getResultArray();
        $items = [];
        $totalValue = 0.0;
        foreach ($products as $product) {
            $consumption = $consumptionByProduct[(int) $product['product_id']] ?? [
                'quantity' => 0.0,
                'value' => 0.0,
            ];
            $product['consumed_quantity'] = $consumption['quantity'];
            $product['consumption_value'] = $consumption['value'];
            $totalValue += $consumption['value'];
            $items[] = $product;
        }

        usort($items, static function (array $a, array $b): int {
            return ($b['consumption_value'] <=> $a['consumption_value'])
                ?: strcasecmp((string) $a['product_name'], (string) $b['product_name']);
        });

        $cumulativeValue = 0.0;
        $summary = [
            'product_count' => count($items),
            'total_consumption_value' => round($totalValue, 2),
            'abc' => [
                'A' => ['count' => 0, 'value' => 0.0],
                'B' => ['count' => 0, 'value' => 0.0],
                'C' => ['count' => 0, 'value' => 0.0],
            ],
            'ven' => [
                'V' => 0,
                'E' => 0,
                'N' => 0,
                'unclassified' => 0,
            ],
            'matrix' => [],
        ];

        foreach ($items as &$item) {
            $value = max(0.0, (float) $item['consumption_value']);
            $priorShare = $totalValue > 0 ? ($cumulativeValue / $totalValue) * 100 : 100;
            $abcClass = $totalValue <= 0
                ? 'C'
                : ($priorShare < 70 ? 'A' : ($priorShare < 90 ? 'B' : 'C'));

            $itemShare = $totalValue > 0 ? ($value / $totalValue) * 100 : 0.0;
            $cumulativeValue += $value;
            $venClass = in_array($item['ven_class'], ['V', 'E', 'N'], true)
                ? $item['ven_class']
                : null;
            $matrixCode = $venClass === null ? null : $abcClass . $venClass;

            $item['abc_class'] = $abcClass;
            $item['consumption_share_pct'] = round($itemShare, 2);
            $item['cumulative_share_pct'] = $totalValue > 0
                ? round(($cumulativeValue / $totalValue) * 100, 2)
                : 0.0;
            $item['ven_class'] = $venClass;
            $item['matrix_code'] = $matrixCode;

            $summary['abc'][$abcClass]['count']++;
            $summary['abc'][$abcClass]['value'] += $value;
            $summary['ven'][$venClass ?? 'unclassified']++;
            if ($matrixCode !== null) {
                $summary['matrix'][$matrixCode] = ($summary['matrix'][$matrixCode] ?? 0) + 1;
            }
        }
        unset($item);

        if ($abcFilter !== '') {
            $items = array_values(array_filter($items, static fn (array $item): bool => $item['abc_class'] === $abcFilter));
        }
        if ($venFilter !== '') {
            $items = array_values(array_filter($items, static fn (array $item): bool =>
                $venFilter === 'UNCLASSIFIED' ? $item['ven_class'] === null : $item['ven_class'] === $venFilter
            ));
        }

        foreach ($summary['abc'] as &$abcSummary) {
            $abcSummary['value'] = round($abcSummary['value'], 2);
        }
        unset($abcSummary);

        return [
            'period' => ['date_from' => $dateFrom, 'date_to' => $dateTo],
            'thresholds' => ['A' => 70, 'B' => 90, 'C' => 100],
            'summary' => $summary,
            'items' => $items,
        ];
    }

    public function getSlowMovingStock(array $filters = []): array
    {
        $tenant = $this->currentTenant();
        $staleDays = max(30, min(730, (int) ($filters['stale_days'] ?? 90)));
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        $statusFilter = strtolower(trim((string) ($filters['status'] ?? 'all')));

        if (!in_array($statusFilter, ['all', 'dead', 'slow', 'new', 'moving'], true)) {
            throw new InvalidArgumentException('Filter pergerakan stok tidak valid.');
        }

        $balanceRows = $this->db->table('inventory_balances ib')
            ->select(
                "ib.product_id,
                 COALESCE(SUM(CASE
                    WHEN ib.batch_id IS NULL
                      OR (pb.status = 'available'
                          AND (pb.expired_at IS NULL OR pb.expired_at >= CURDATE()))
                    THEN ib.quantity_available ELSE 0 END), 0) AS available_stock,
                 COALESCE(SUM(CASE
                    WHEN ib.batch_id IS NULL
                      OR (pb.status = 'available'
                          AND (pb.expired_at IS NULL OR pb.expired_at >= CURDATE()))
                    THEN ib.quantity_available * ib.unit_cost ELSE 0 END), 0) AS estimated_stock_value,
                 MIN(CASE
                    WHEN ib.quantity_available > 0
                      AND pb.status = 'available'
                      AND pb.expired_at IS NOT NULL
                      AND pb.expired_at >= CURDATE()
                    THEN pb.expired_at ELSE NULL END) AS nearest_expiry",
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
            ->where('ib.organization_id', $tenant['organization_id'])
            ->where('ib.organization_unit_id', $tenant['organization_unit_id'])
            ->groupBy('ib.product_id')
            ->get()
            ->getResultArray();

        $balances = [];
        foreach ($balanceRows as $row) {
            $balances[(int) $row['product_id']] = [
                'available_stock' => (float) $row['available_stock'],
                'estimated_stock_value' => (float) $row['estimated_stock_value'],
                'nearest_expiry' => $row['nearest_expiry'],
            ];
        }

        $issueRows = $this->db->table('stock_movements')
            ->select('product_id, MAX(movement_date) AS last_issue_date', false)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('movement_type', 'out')
            ->whereIn('reference_type', ['sale', 'delivery'])
            ->groupBy('product_id')
            ->get()
            ->getResultArray();

        $lastIssueByProduct = [];
        foreach ($issueRows as $row) {
            $lastIssueByProduct[(int) $row['product_id']] = $row['last_issue_date'];
        }

        $receiptRows = $this->db->table('stock_movements')
            ->select('product_id, MAX(movement_date) AS last_receipt_date', false)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('movement_type', 'in')
            ->where('reference_type', 'goods_receipt')
            ->groupBy('product_id')
            ->get()
            ->getResultArray();

        $lastReceiptByProduct = [];
        foreach ($receiptRows as $row) {
            $lastReceiptByProduct[(int) $row['product_id']] = $row['last_receipt_date'];
        }

        $builder = $this->db->table('products p')
            ->select([
                'p.id AS product_id',
                'p.sku',
                'p.barcode',
                'p.name AS product_name',
                'c.name AS category_name',
                'u.abbreviation AS unit_abbreviation',
            ])
            ->join('categories c', 'c.id = p.category_id', 'left')
            ->join('units u', 'u.id = p.unit_id', 'left')
            ->join('product_inventory_settings pis', 'pis.product_id = p.id', 'left')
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

        $products = $builder->orderBy('p.name', 'ASC')->get()->getResultArray();
        $today = new DateTimeImmutable('today');
        $items = [];
        $summary = [
            'product_count' => 0,
            'dead_count' => 0,
            'slow_count' => 0,
            'new_count' => 0,
            'moving_count' => 0,
            'total_available_stock' => 0.0,
            'estimated_stock_value' => 0.0,
        ];

        foreach ($products as $product) {
            $productId = (int) $product['product_id'];
            $balance = $balances[$productId] ?? null;
            if ($balance === null || $balance['available_stock'] <= 0) {
                continue;
            }

            $lastIssueDate = $lastIssueByProduct[$productId] ?? null;
            $lastReceiptDate = $lastReceiptByProduct[$productId] ?? null;
            $daysSinceIssue = $lastIssueDate !== null
                ? (int) (new DateTimeImmutable(substr((string) $lastIssueDate, 0, 10)))->diff($today)->format('%r%a')
                : null;
            $daysSinceReceipt = $lastReceiptDate !== null
                ? (int) (new DateTimeImmutable(substr((string) $lastReceiptDate, 0, 10)))->diff($today)->format('%r%a')
                : null;

            if ($daysSinceIssue !== null) {
                $movementStatus = $daysSinceIssue >= $staleDays
                    ? 'dead'
                    : ($daysSinceIssue >= max(15, (int) floor($staleDays / 2)) ? 'slow' : 'moving');
            } else {
                $movementStatus = $daysSinceReceipt !== null && $daysSinceReceipt < $staleDays
                    ? 'new'
                    : 'dead';
            }

            $nearestExpiry = $balance['nearest_expiry'];
            $daysUntilExpiry = $nearestExpiry !== null
                ? (int) $today->diff(new DateTimeImmutable((string) $nearestExpiry))->format('%r%a')
                : null;

            $item = [
                'product_id' => $productId,
                'sku' => $product['sku'],
                'barcode' => $product['barcode'],
                'product_name' => $product['product_name'],
                'category_name' => $product['category_name'],
                'unit_abbreviation' => $product['unit_abbreviation'],
                'available_stock' => round($balance['available_stock'], 3),
                'estimated_stock_value' => round($balance['estimated_stock_value'], 2),
                'last_issue_date' => $lastIssueDate,
                'days_since_last_issue' => $daysSinceIssue,
                'last_receipt_date' => $lastReceiptDate,
                'days_since_last_receipt' => $daysSinceReceipt,
                'nearest_expiry' => $nearestExpiry,
                'days_until_expiry' => $daysUntilExpiry,
                'movement_status' => $movementStatus,
            ];

            $summary['product_count']++;
            $summary[$movementStatus . '_count']++;
            $summary['total_available_stock'] += $balance['available_stock'];
            $summary['estimated_stock_value'] += $balance['estimated_stock_value'];

            if ($statusFilter === 'all' || $statusFilter === $movementStatus) {
                $items[] = $item;
            }
        }

        usort($items, static function (array $a, array $b): int {
            $rank = ['dead' => 0, 'slow' => 1, 'new' => 2, 'moving' => 3];
            return ($rank[$a['movement_status']] <=> $rank[$b['movement_status']])
                ?: (($b['days_since_last_issue'] ?? PHP_INT_MAX) <=> ($a['days_since_last_issue'] ?? PHP_INT_MAX))
                ?: ($b['estimated_stock_value'] <=> $a['estimated_stock_value']);
        });

        $summary['total_available_stock'] = round($summary['total_available_stock'], 3);
        $summary['estimated_stock_value'] = round($summary['estimated_stock_value'], 2);

        return [
            'filters' => [
                'stale_days' => $staleDays,
                'status' => $statusFilter,
            ],
            'summary' => $summary,
            'items' => $items,
        ];
    }

    public function saveVenClassification(array $data): array
    {
        $tenant = $this->currentTenant();
        $productId = filter_var($data['product_id'] ?? null, FILTER_VALIDATE_INT);
        $venClass = strtoupper(trim((string) ($data['ven_class'] ?? '')));
        $notes = trim((string) ($data['notes'] ?? ''));

        if ($productId === false || $productId < 1) {
            throw new InvalidArgumentException('Produk tidak valid.');
        }
        if (!in_array($venClass, ['V', 'E', 'N'], true)) {
            throw new InvalidArgumentException('Klasifikasi VEN harus V, E, atau N.');
        }
        if (mb_strlen($notes) > 2000) {
            throw new InvalidArgumentException('Catatan VEN maksimal 2.000 karakter.');
        }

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

        $now = date('Y-m-d H:i:s');
        $this->db->query(
            'INSERT INTO pharmacy_ven_classifications
                (organization_id, organization_unit_id, product_id, ven_class, notes,
                 reviewed_by, reviewed_at, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)
             ON DUPLICATE KEY UPDATE
                ven_class = VALUES(ven_class),
                notes = VALUES(notes),
                reviewed_by = VALUES(reviewed_by),
                reviewed_at = VALUES(reviewed_at),
                is_active = 1,
                updated_at = VALUES(updated_at)',
            [
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                $productId,
                $venClass,
                $notes !== '' ? $notes : null,
                $tenant['user_id'],
                $now,
                $now,
                $now,
            ]
        );

        return [
            'product_id' => $productId,
            'ven_class' => $venClass,
            'notes' => $notes !== '' ? $notes : null,
            'reviewed_at' => $now,
        ];
    }

    private function validDate(mixed $value, string $label): string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new InvalidArgumentException($label . ' harus berformat YYYY-MM-DD.');
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($label . ' tidak valid.');
        }

        return $value;
    }
}
