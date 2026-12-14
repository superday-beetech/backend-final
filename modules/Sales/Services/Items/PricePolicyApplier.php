<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Items;

use InvalidArgumentException;
use Modules\Master\Services\ProductPriceResolver;
use Modules\Sales\Config\SalesPolicy;
use Modules\Sales\Services\Support\SaleLogger;

/**
 * Menentukan harga satuan final sesuai SalesPolicy::$priceMode.
 *
 * - off     : percaya unit_price klien.
 * - warn    : bandingkan dengan harga server, catat selisih, tetap
 *             pakai harga klien (masa uji saja).
 * - enforce : harga ditentukan server; harga klien yang berbeda
 *             ditolak, produk tanpa harga ditolak.
 *
 * Body identik dengan SalesService::applyPricePolicy().
 */
final class PricePolicyApplier
{
    private SalesPolicy $policy;
    private ProductPriceResolver $priceResolver;
    private SaleLogger $logger;

    public function __construct(
        SalesPolicy $policy,
        ProductPriceResolver $priceResolver,
        SaleLogger $logger
    ) {
        $this->policy = $policy;
        $this->priceResolver = $priceResolver;
        $this->logger = $logger;
    }

    public function apply(
        int $productId,
        int $unitId,
        float $quantity,
        ?string $customerType,
        ?float $clientPrice
    ): float {
        $mode = $this->policy->priceMode;

        if ($mode === 'off') {
            if ($clientPrice === null) {
                throw new InvalidArgumentException(
                    'Harga produk wajib diisi.'
                );
            }

            return $clientPrice;
        }

        $enforce = $mode === 'enforce';

        $resolved = $this->priceResolver->resolve(
            $productId,
            $unitId,
            sprintf('%.3F', $quantity),
            $customerType
        );

        if ($resolved === null) {
            if ($enforce || $clientPrice === null) {
                throw new InvalidArgumentException(
                    "Harga belum tersedia untuk produk ID {$productId} pada satuan yang dipilih."
                );
            }

            $this->logger->event('price.server_missing', [
                'product_id'   => $productId,
                'unit_id'      => $unitId,
                'client_price' => $clientPrice,
            ], 'warning');

            return $clientPrice;
        }

        $serverPrice = round((float) $resolved['price'], 2);

        if (
            $clientPrice !== null
            && abs($clientPrice - $serverPrice) > $this->policy->priceTolerance
        ) {
            $this->logger->event('price.mismatch', [
                'product_id'   => $productId,
                'unit_id'      => $unitId,
                'client_price' => $clientPrice,
                'server_price' => $serverPrice,
                'mode'         => $mode,
            ], 'warning');

            if ($enforce) {
                throw new InvalidArgumentException(
                    "Harga produk ID {$productId} sudah berubah. Muat ulang harga lalu coba lagi."
                );
            }

            return $clientPrice;
        }

        return $serverPrice;
    }
}
