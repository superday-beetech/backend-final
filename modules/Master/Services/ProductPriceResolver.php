<?php

declare(strict_types=1);

namespace Modules\Master\Services;

use Modules\Master\Repositories\ProductPriceRepository;

/**
 * Menentukan harga jual yang berlaku di sisi server.
 *
 * Aturan pemilihan (berurutan):
 * 1. is_active = 1 dan valid_from <= waktu < valid_to (atau valid_to NULL).
 * 2. min_qty <= jumlah (dalam satuan jual yang sama dengan harga).
 * 3. Jenis pelanggan: harga khusus jenis pelanggan menang atas harga umum.
 *    Bila tidak ada harga khusus yang memenuhi syarat, jatuh ke harga umum.
 * 4. Di antara kandidat sejenis: min_qty terbesar, lalu valid_from terbaru.
 */
class ProductPriceResolver
{
    public function __construct(
        private ProductPriceRepository $prices = new ProductPriceRepository()
    ) {
    }

    /**
     * @param string      $quantity     jumlah dalam satuan jual, mis. "2.000"
     * @param string|null $at           Y-m-d H:i:s; default sekarang
     *
     * @return array|null baris product_prices yang menang, atau null bila
     *                    tidak ada harga yang berlaku.
     */
    public function resolve(
        int $productId,
        int $unitId,
        string $quantity,
        ?string $customerType,
        ?string $at = null
    ): ?array {
        return $this->prices->findEffective(
            $productId,
            $unitId,
            $quantity,
            $customerType,
            $at ?? date('Y-m-d H:i:s')
        );
    }
}
