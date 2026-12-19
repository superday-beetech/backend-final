<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Draft;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use InvalidArgumentException;
use Modules\Core\Exceptions\BusinessRuleException;
use Modules\Core\Exceptions\ConflictException;
use Modules\Inventory\Services\InventoryBalanceService;
use Modules\Sales\Config\SalesPolicy;
use Modules\Sales\Services\Charges\AdditionalChargeService;
use Modules\Sales\Services\Customer\CustomerResolver;
use Modules\Sales\Services\Items\SaleItemPersister;
use Modules\Sales\Services\Items\SaleItemPreparer;
use Modules\Sales\Services\Pricing\DiscountPolicy;
use Modules\Sales\Services\Pricing\TaxResolver;
use Modules\Sales\Services\SaleNumberService;
use Modules\Sales\Services\Support\BranchContextResolver;
use Modules\Sales\Services\Support\DateNormalizer;
use Modules\Sales\Services\Support\SaleClock;
use Modules\Sales\Services\Support\SaleValidator;
use RuntimeException;

/**
 * Pembuatan draft penjualan (header + item + biaya tambahan).
 *
 * Body identik dengan SalesService::createDraftInternal().
 *
 * Tidak membuka transaksi. Dipanggil dari dalam transaksi yang dibuka
 * SalesService (facade) via TransactionManager.
 */
final class DraftCreator
{
    private const MAX_ITEMS = 200;

    private BaseConnection $db;
    private SaleClock $clock;
    private BranchContextResolver $branchResolver;
    private CustomerResolver $customerResolver;
    private SaleItemPreparer $itemPreparer;
    private SaleItemPersister $itemPersister;
    private AdditionalChargeService $chargeService;
    private TaxResolver $taxResolver;
    private DiscountPolicy $discountPolicy;
    private DateNormalizer $dateNormalizer;
    private SaleNumberService $saleNumberService;
    private InventoryBalanceService $inventoryBalances;
    private SaleValidator $validator;
    private SalesPolicy $policy;

    public function __construct(
        BaseConnection $db,
        SaleClock $clock,
        BranchContextResolver $branchResolver,
        CustomerResolver $customerResolver,
        SaleItemPreparer $itemPreparer,
        SaleItemPersister $itemPersister,
        AdditionalChargeService $chargeService,
        TaxResolver $taxResolver,
        DiscountPolicy $discountPolicy,
        DateNormalizer $dateNormalizer,
        SaleNumberService $saleNumberService,
        InventoryBalanceService $inventoryBalances,
        SaleValidator $validator,
        SalesPolicy $policy
    ) {
        $this->db = $db;
        $this->clock = $clock;
        $this->branchResolver = $branchResolver;
        $this->customerResolver = $customerResolver;
        $this->itemPreparer = $itemPreparer;
        $this->itemPersister = $itemPersister;
        $this->chargeService = $chargeService;
        $this->taxResolver = $taxResolver;
        $this->discountPolicy = $discountPolicy;
        $this->dateNormalizer = $dateNormalizer;
        $this->saleNumberService = $saleNumberService;
        $this->inventoryBalances = $inventoryBalances;
        $this->validator = $validator;
        $this->policy = $policy;
    }

    public function create(array $data, int $userId): int
    {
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

        $branch = $this->branchResolver->resolve($userId);

        $requestedLocationId = $data['location_id'] ?? null;
        if ($requestedLocationId !== null && $requestedLocationId !== '') {
            $parsedLocationId = filter_var($requestedLocationId, FILTER_VALIDATE_INT);
            if ($parsedLocationId === false || $parsedLocationId < 1) {
                throw new InvalidArgumentException('Lokasi transaksi tidak valid.');
            }
            $locationId = $this->inventoryBalances->resolveLocationId(
                $branch['organization_id'],
                $branch['unit_id'],
                (int) $parsedLocationId
            );
        } else {
            $locationId = $this->inventoryBalances->resolveDefaultLocationId(
                $branch['organization_id'],
                $branch['unit_id']
            );
        }

        $now = $this->clock->nowString();

        $customerId = $this->customerResolver->resolveId(
            $data,
            $branch['organization_id']
        );
        $saleDate = $this->dateNormalizer->saleDate($data['sale_date'] ?? null);

        [$subtotal, $preparedItems] = $this->itemPreparer->prepare(
            $items,
            $this->customerResolver->priceType($customerId)
        );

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

        $taxAmount = $this->taxResolver->resolve($data, $subtotal, $headerDiscount);

        $charges = $this->chargeService->prepare(
            $data['additional_charges'] ?? []
        );

        $chargesTotal = round(
            array_sum(array_column($charges, 'amount')),
            2
        );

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

        $reservationKey = trim(
            (string) ($data['reservation_key'] ?? '')
        );

        $saleNumber = trim(
            (string) ($data['sale_number'] ?? '')
        );

        if ($reservationKey === '' || $saleNumber === '') {
            throw new BusinessRuleException(
                'Reservasi dan nomor transaksi wajib tersedia.'
            );
        }

        $this->saleNumberService->assertReservation(
            $reservationKey,
            $saleNumber,
            $userId,
            $branch['organization_id'],
            $branch['unit_id']
        );

        try {
            $inserted = $this->db->table('sales')->insert([
                'sale_number'          => $saleNumber,
                'organization_id'      => $branch['organization_id'],
                'organization_unit_id' => $branch['unit_id'],
                'location_id'          => $locationId,
                'customer_id'          => $customerId,
                'sale_date'            => $saleDate,
                'status'               => 'draft',
                'subtotal'             => $subtotal,
                'discount_amount'      => $headerDiscount,
                'tax_amount'           => $taxAmount,
                'total_amount'         => $totalAmount,
                'paid_amount'          => 0,
                'amount_received'      => 0,
                'change_amount'        => 0,
                'settlement_mode'      => 'paid',
                'payment_status'       => 'unpaid',
                'payment_method'       => null,
                'reference_number'     => null,
                'due_date'             => null,
                'notes'                => $this->validator->nullableString(
                    $data['notes'] ?? null
                ),
                'created_by'           => $userId,
                'updated_by'           => null,
                'created_at'           => $now,
                'updated_at'           => $now,
            ]);

            if (!$inserted) {
                throw new RuntimeException(
                    'Gagal membuat transaksi penjualan.'
                );
            }
        } catch (DatabaseException $e) {
            if (
                (int) $e->getCode() === 1062
                || str_contains(strtolower($e->getMessage()), 'duplicate')
            ) {
                throw new ConflictException(
                    'Nomor penjualan sudah digunakan. Silakan reservasi ulang.',
                    0,
                    $e
                );
            }

            throw $e;
        }

        $saleId = (int) $this->db->insertID();

        if ($saleId < 1) {
            throw new RuntimeException(
                'ID transaksi penjualan tidak berhasil dibuat.'
            );
        }

        $this->saleNumberService->consume(
            $reservationKey,
            $saleId,
            $branch['organization_id'],
            $branch['unit_id']
        );

        $this->chargeService->insert($saleId, $charges, $now);

        $this->itemPersister->insert(
            $saleId,
            (int) $branch['organization_id'],
            (int) $branch['unit_id'],
            $preparedItems,
            $now
        );

        return $saleId;
    }
}
