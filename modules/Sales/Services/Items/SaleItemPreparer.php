<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Items;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use Modules\Sales\Config\SalesPolicy;
use Modules\Sales\Services\Pricing\DiscountPolicy;
use Modules\Sales\Services\Support\SaleValidator;
use RuntimeException;

/**
 * Validasi & persiapan item penjualan sebelum disimpan.
 *
 * Body identik dengan SalesService::prepareItems() + throwInvalidItemReference().
 *
 * Tidak membuka transaksi. Hasil prepare() dipakai oleh DraftCreator
 * untuk insertSaleItems (via SaleItemPersister).
 */
final class SaleItemPreparer
{
    private const MAX_QUANTITY = 999999.999;

    private BaseConnection $db;
    private SaleUnitLoader $unitLoader;
    private PricePolicyApplier $priceApplier;
    private DiscountPolicy $discountPolicy;
    private SaleValidator $validator;
    private SalesPolicy $policy;

    public function __construct(
        BaseConnection $db,
        SaleUnitLoader $unitLoader,
        PricePolicyApplier $priceApplier,
        DiscountPolicy $discountPolicy,
        SaleValidator $validator,
        SalesPolicy $policy
    ) {
        $this->db = $db;
        $this->unitLoader = $unitLoader;
        $this->priceApplier = $priceApplier;
        $this->discountPolicy = $discountPolicy;
        $this->validator = $validator;
        $this->policy = $policy;
    }

    /**
     * @return array{0: float, 1: array<int, array<string, mixed>>}
     */
    public function prepare(
        array $items,
        ?string $customerType = null
    ): array {
        if ($items === []) {
            throw new InvalidArgumentException(
                'Item penjualan belum diisi.'
            );
        }

        $subtotal = 0.00;
        $prepared = [];
        $unitMap = $this->unitLoader->load($items);

        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException(
                    'Format item penjualan tidak valid.'
                );
            }

            $productId = $this->validator->positiveInteger(
                $item['product_id'] ?? null,
                'Produk'
            );

            $unitId = $this->validator->positiveInteger(
                $item['unit_id'] ?? null,
                'Satuan'
            );

            $quantity = round(
                $this->validator->numericValue(
                    $item['quantity'] ?? null,
                    'Jumlah produk'
                ),
                3
            );

            $rawPrice = $item['unit_price'] ?? null;

            $clientPrice = ($rawPrice === null || $rawPrice === '')
                ? null
                : round(
                    $this->validator->numericValue($rawPrice, 'Harga produk'),
                    2
                );

            $discount = round(
                $this->validator->numericValue(
                    $item['discount_amount'] ?? 0,
                    'Diskon item'
                ),
                2
            );

            if ($quantity <= 0) {
                throw new InvalidArgumentException(
                    'Jumlah produk harus lebih besar dari nol.'
                );
            }

            if ($quantity > self::MAX_QUANTITY) {
                throw new InvalidArgumentException(
                    'Jumlah produk terlalu besar.'
                );
            }

            if (($clientPrice !== null && $clientPrice < 0) || $discount < 0) {
                throw new InvalidArgumentException(
                    'Harga atau diskon tidak valid.'
                );
            }

            // Satu query: produk aktif sekaligus satuan jualnya.
            $productUnit = $unitMap[$productId . ':' . $unitId] ?? null;

            if (!$productUnit) {
                $this->throwInvalidItemReference($productId);
            }

            $conversionFactor = (float) $productUnit['conversion_factor'];

            if (!is_finite($conversionFactor) || $conversionFactor <= 0) {
                throw new RuntimeException(
                    "Faktor konversi produk ID {$productId} tidak valid."
                );
            }

            $quantityBase = round(
                $quantity * $conversionFactor,
                3
            );

            if (!is_finite($quantityBase) || $quantityBase <= 0) {
                throw new InvalidArgumentException(
                    'Kuantitas dalam satuan dasar tidak valid.'
                );
            }

            $unitPrice = $this->priceApplier->apply(
                $productId,
                $unitId,
                $quantity,
                $customerType,
                $clientPrice
            );

            $gross = round($quantity * $unitPrice, 2);

            if ($discount > $gross) {
                throw new InvalidArgumentException(
                    'Diskon item melebihi nilai penjualan.'
                );
            }

            $this->discountPolicy->assertWithin(
                $discount,
                $gross,
                $this->policy->maxItemDiscountPercent,
                'Diskon item'
            );

            $lineSubtotal = round($gross - $discount, 2);
            $subtotal += $lineSubtotal;

            $prepared[] = [
                'product_id'        => $productId,
                'unit_id'           => $unitId,
                'conversion_factor' => $conversionFactor,
                'quantity'          => $quantity,
                // quantity_base adalah generated column di sale_items
                // (round(quantity * conversion_factor, 3)); jangan diisi manual.
                'unit_price'        => $unitPrice,
                'discount_amount'   => $discount,
                'subtotal'          => $lineSubtotal,
                'unit_cost'         => 0,
                'batch_id'          => null,
                'notes'             => $this->validator->nullableString(
                    $item['notes'] ?? null
                ),
            ];
        }

        return [
            round($subtotal, 2),
            $prepared,
        ];
    }

    /**
     * Body identik dengan SalesService::throwInvalidItemReference().
     */
    private function throwInvalidItemReference(int $productId): never
    {
        $product = $this->db->table('products')
            ->select('id')
            ->where('id', $productId)
            ->where('is_active', 1)
            ->where('deleted_at', null)
            ->get()
            ->getRowArray();

        throw new InvalidArgumentException(
            $product
                ? "Satuan penjualan tidak valid untuk produk ID {$productId}."
                : "Produk ID {$productId} tidak ditemukan atau tidak aktif."
        );
    }
}
