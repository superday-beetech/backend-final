<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Items;

use CodeIgniter\Database\BaseConnection;

/**
 * Satu query untuk seluruh item: [ "productId:unitId" => ['conversion_factor' => ...] ].
 *
 * Body identik dengan SalesService::loadSaleUnits().
 */
final class SaleUnitLoader
{
    private BaseConnection $db;

    public function __construct(BaseConnection $db)
    {
        $this->db = $db;
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<string, array{product_id:int|string, unit_id:int|string, conversion_factor:float|string}>
     */
    public function load(array $items): array
    {
        $productIds = [];
        $unitIds = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue; // ditolak oleh validasi per item di SaleItemPreparer
            }

            $p = $item['product_id'] ?? null;
            $u = $item['unit_id'] ?? null;

            if (is_scalar($p) && ctype_digit((string) $p) && (int) $p > 0) {
                $productIds[(int) $p] = true;
            }

            if (is_scalar($u) && ctype_digit((string) $u) && (int) $u > 0) {
                $unitIds[(int) $u] = true;
            }
        }

        if ($productIds === [] || $unitIds === []) {
            return [];
        }

        $rows = $this->db->table('product_units pu')
            ->select('pu.product_id, pu.unit_id, pu.conversion_factor')
            ->join('products p', 'p.id = pu.product_id')
            ->whereIn('pu.product_id', array_keys($productIds))
            ->whereIn('pu.unit_id', array_keys($unitIds))
            ->where('pu.is_active', 1)
            ->where('pu.is_sale_unit', 1)
            ->where('p.is_active', 1)
            ->where('p.deleted_at', null)
            ->get()
            ->getResultArray();

        $map = [];

        foreach ($rows as $row) {
            $map[$row['product_id'] . ':' . $row['unit_id']] = $row;
        }

        return $map;
    }
}
