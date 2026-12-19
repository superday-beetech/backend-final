<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Draft;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use Modules\Core\Exceptions\ConflictException;
use Modules\Sales\Config\SalesPolicy;
use Modules\Sales\Services\Charges\AdditionalChargeService;
use Modules\Sales\Services\Customer\CustomerResolver;
use Modules\Sales\Services\Items\SaleItemPersister;
use Modules\Sales\Services\Items\SaleItemPreparer;
use Modules\Sales\Services\Pricing\DiscountPolicy;
use Modules\Sales\Services\Pricing\TaxResolver;
use Modules\Sales\Services\Support\BranchContextResolver;
use Modules\Sales\Services\Support\DateNormalizer;
use Modules\Sales\Services\Support\SaleClock;
use Modules\Sales\Services\Support\SaleValidator;
use RuntimeException;

/**
 * Pembaruan draft penjualan (header + item + biaya tambahan).
 *
 * Body identik dengan SalesService::updateDraftInternal().
 *
 * Tidak membuka transaksi. Dipanggil dari dalam transaksi yang dibuka
 * SalesService (facade) via TransactionManager.
 */
final class DraftUpdater
{
    private const MAX_ITEMS = 200;

    private BaseConnection $db;
    private SaleClock $clock;
    private BranchContextResolver $branchResolver;
    private SaleHeaderLocker $headerLocker;
    private CustomerResolver $customerResolver;
    private SaleItemPreparer $itemPreparer;
    private SaleItemPersister $itemPersister;
    private AdditionalChargeService $chargeService;
    private TaxResolver $taxResolver;
    private DiscountPolicy $discountPolicy;
    private DateNormalizer $dateNormalizer;
    private SaleValidator $validator;
    private SalesPolicy $policy;

    public function __construct(
        BaseConnection $db,
        SaleClock $clock,
        BranchContextResolver $branchResolver,
        SaleHeaderLocker $headerLocker,
        CustomerResolver $customerResolver,
        SaleItemPreparer $itemPreparer,
        SaleItemPersister $itemPersister,
        AdditionalChargeService $chargeService,
        TaxResolver $taxResolver,
        DiscountPolicy $discountPolicy,
        DateNormalizer $dateNormalizer,
        SaleValidator $validator,
        SalesPolicy $policy
    ) {
        $this->db = $db;
        $this->clock = $clock;
        $this->branchResolver = $branchResolver;
        $this->headerLocker = $headerLocker;
        $this->customerResolver = $customerResolver;
        $this->itemPreparer = $itemPreparer;
        $this->itemPersister = $itemPersister;
        $this->chargeService = $chargeService;
        $this->taxResolver = $taxResolver;
        $this->discountPolicy = $discountPolicy;
        $this->dateNormalizer = $dateNormalizer;
        $this->validator = $validator;
        $this->policy = $policy;
    }

    public function update(
        int $saleId,
        array $data,
        int $userId
    ): int {
        // Lock header dan validasi hak akses organisasi/unit.
        $sale = $this->headerLocker->lockHeader($saleId, $userId);

        // Hanya draft yang boleh diedit.
        // Transaksi held harus di-resume terlebih dahulu.
        if (($sale['status'] ?? null) !== 'draft') {
            throw new ConflictException(
                'Hanya transaksi draft yang dapat diperbarui.'
            );
        }

        $branch = $this->branchResolver->resolve($userId);

        // Validasi item wajib tersedia.
        $items = $data['items'] ?? null;

        if (!is_array($items) || $items === []) {
            throw new InvalidArgumentException(
                'Item penjualan belum diisi.'
            );
        }

        if (count($items) > self::MAX_ITEMS) {
            throw new InvalidArgumentException(
                'Jumlah item melebihi batas ' . self::MAX_ITEMS . '.'
            );
        }

        // Jika customer_id tidak dikirim, pertahankan pelanggan sebelumnya.
        if (!array_key_exists('customer_id', $data)) {
            $data['customer_id'] = $sale['customer_id'] ?? null;
        }

        $customerId = $this->customerResolver->resolveId(
            $data,
            $branch['organization_id']
        );

        $customerType = $this->customerResolver->priceType($customerId);

        [$subtotal, $preparedItems] = $this->itemPreparer->prepare(
            $items,
            $customerType
        );

        // Validasi diskon transaksi.
        $headerDiscount = round(
            $this->validator->numericValue(
                $data['discount_amount'] ?? 0,
                'Diskon transaksi'
            ),
            2
        );

        $this->validator->assertNonNegative($headerDiscount, 'Diskon transaksi');

        if ($headerDiscount > $subtotal) {
            throw new InvalidArgumentException(
                'Diskon transaksi melebihi subtotal.'
            );
        }

        $this->discountPolicy->assertWithin(
            $headerDiscount,
            $subtotal,
            $this->policy->maxHeaderDiscountPercent,
            'Diskon transaksi'
        );

        // Pajak.
        $taxAmount = $this->taxResolver->resolve($data, $subtotal, $headerDiscount);

        // Validasi biaya tambahan.
        $charges = $this->chargeService->prepare(
            $data['additional_charges'] ?? []
        );

        $chargesTotal = round(
            array_sum(array_column($charges, 'amount')),
            2
        );

        // Hitung ulang total di server.
        $totalAmount = round(
            $subtotal
            - $headerDiscount
            + $taxAmount
            + $chargesTotal,
            2
        );

        if (!is_finite($totalAmount) || $totalAmount <= 0) {
            throw new InvalidArgumentException(
                'Total penjualan harus lebih besar dari nol.'
            );
        }

        $now = $this->clock->nowString();

        // Tanggal tetap menggunakan tanggal lama jika tidak dikirim.
        $saleDate = array_key_exists('sale_date', $data)
            ? $this->dateNormalizer->saleDate($data['sale_date'])
            : (string) $sale['sale_date'];

        $notes = array_key_exists('notes', $data)
            ? $this->validator->nullableString($data['notes'])
            : ($sale['notes'] ?? null);

        // Update header.
        $updated = $this->db->table('sales')
            ->where('id', $saleId)
            ->where('organization_id', $branch['organization_id'])
            ->where('organization_unit_id', $branch['unit_id'])
            ->where('status', 'draft')
            ->update([
                'customer_id'     => $customerId,
                'sale_date'       => $saleDate,
                'subtotal'        => $subtotal,
                'discount_amount' => $headerDiscount,
                'tax_amount'      => $taxAmount,
                'total_amount'    => $totalAmount,
                'notes'           => $notes,
                'updated_by'      => $userId,
                'updated_at'      => $now,
            ]);

        if ($updated === false) {
            throw new ConflictException(
                'Draft gagal diperbarui atau sudah berubah.'
            );
        }

        // Hapus item lama. Aman karena status masih draft dan belum diposting.
        $deletedItems = $this->db->table('sale_items')
            ->where('sale_id', $saleId)
            ->delete();

        if ($deletedItems === false) {
            throw new RuntimeException(
                'Gagal menghapus item transaksi sebelumnya.'
            );
        }

        // Hapus biaya tambahan lama.
        $deletedCharges = $this->db->table('sale_additional_charges')
            ->where('sale_id', $saleId)
            ->delete();

        if ($deletedCharges === false) {
            throw new RuntimeException(
                'Gagal menghapus biaya tambahan sebelumnya.'
            );
        }

        // Simpan ulang item dan biaya tambahan.
        $this->itemPersister->insert(
            $saleId,
            (int) $branch['organization_id'],
            (int) $branch['unit_id'],
            $preparedItems,
            $now
        );
        $this->chargeService->insert($saleId, $charges, $now);

        return $saleId;
    }
}
