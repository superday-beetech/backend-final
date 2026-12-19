<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Items;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Penyimpanan batch item penjualan.
 *
 * Body identik dengan SalesService::insertSaleItems().
 *
 * Tidak membuka transaksi. Dipanggil dari dalam transaksi yang dibuka
 * SalesService (via DraftCreator).
 */
final class SaleItemPersister
{
    private BaseConnection $db;

    public function __construct(BaseConnection $db)
    {
        $this->db = $db;
    }

    /**
     * @param array<int, array<string, mixed>> $preparedItems
     */
    public function insert(
        int $saleId,
        int $organizationId,
        int $organizationUnitId,
        array $preparedItems,
        string $now
    ): void {
        if ($organizationId < 1 || $organizationUnitId < 1) {
            throw new RuntimeException(
                'Konteks organisasi tidak valid untuk item penjualan.'
            );
        }

        if ($preparedItems === []) {
            throw new RuntimeException(
                'Tidak ada item yang dapat disimpan.'
            );
        }

        $rows = [];

        foreach ($preparedItems as $item) {
            $item['organization_id'] = $organizationId;
            $item['organization_unit_id'] = $organizationUnitId;
            $item['sale_id'] = $saleId;
            $item['created_at'] = $now;
            $item['updated_at'] = $now;

            $rows[] = $item;
        }

        $inserted = $this->db->table('sale_items')->insertBatch($rows);

        if ($inserted === false || (int) $inserted !== count($rows)) {
            throw new RuntimeException(
                'Gagal menyimpan seluruh item transaksi penjualan.'
            );
        }
    }
}
