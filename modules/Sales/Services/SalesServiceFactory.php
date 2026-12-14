<?php

declare(strict_types=1);

namespace Modules\Sales\Services;

use Closure;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Services\DocumentNumberService;
use Modules\Inventory\Services\InventoryBalanceService;
use Modules\Inventory\Services\InventoryPolicyService;
use Modules\Master\Services\ProductPriceResolver;
use Modules\Sales\Config\SalesPolicy;
use Modules\Sales\Services\Charges\AdditionalChargeService;
use Modules\Sales\Services\Customer\CustomerResolver;
use Modules\Sales\Services\Draft\DraftCreator;
use Modules\Sales\Services\Draft\DraftUpdater;
use Modules\Sales\Services\Draft\SaleHeaderLocker;
use Modules\Sales\Services\Items\PricePolicyApplier;
use Modules\Sales\Services\Items\SaleItemPersister;
use Modules\Sales\Services\Items\SaleItemPreparer;
use Modules\Sales\Services\Items\SaleUnitLoader;
use Modules\Sales\Services\Lifecycle\SaleStatusTransitioner;
use Modules\Sales\Services\Maintenance\SaleMaintenanceService;
use Modules\Sales\Services\Posting\PaymentRecorder;
use Modules\Sales\Services\Posting\PaymentStatusResolver;
use Modules\Sales\Services\Posting\PostingIntegrityChecker;
use Modules\Sales\Services\Posting\SalePoster;
use Modules\Sales\Services\Posting\SettlementResolver;
use Modules\Sales\Services\Pricing\DiscountPolicy;
use Modules\Sales\Services\Pricing\TaxResolver;
use Modules\Sales\Services\Query\SaleDetailQuery;
use Modules\Sales\Services\Query\SaleListQuery;
use Modules\Sales\Services\Stock\StockAllocator;
use Modules\Sales\Services\Support\BranchContextResolver;
use Modules\Sales\Services\Support\DateNormalizer;
use Modules\Sales\Services\Support\IdempotencyService;
use Modules\Sales\Services\Support\NumberGenerator;
use Modules\Sales\Services\Support\SaleClock;
use Modules\Sales\Services\Support\SaleHashNormalizer;
use Modules\Sales\Services\Support\SaleLogger;
use Modules\Sales\Services\Support\SaleValidator;
use Modules\Sales\Services\Support\TransactionManager;
use RuntimeException;

/**
 * Perakit semua collaborator SalesService.
 *
 * PENTING:
 * - Satu instance BranchContextResolver di-share ke semua service
 *   agar cache internal efektif (satu query per request per userId).
 * - Satu instance TransactionManager di-share, hanya dipakai SalesService.
 * - Konstruktor SalesService lama dipertahankan (nullable params) untuk
 *   backward compatibility; factory ini menjadi jalur rekomendasi.
 */
final class SalesServiceFactory
{
    /**
     * Bangun instance SalesService lengkap.
     *
     * Parameter nullable dipertahankan agar kompatibel dengan konstruktor lama.
     */
    public static function build(
        ?BaseConnection $db = null,
        ?SaleNumberService $saleNumberService = null,
        ?ProductPriceResolver $priceResolver = null,
        ?SalesPolicy $policy = null,
        ?Closure $clock = null,
        ?DocumentNumberService $documentNumbers = null
    ): SalesService {
        $policy = $policy ?? new SalesPolicy();

        if (!in_array($policy->priceMode, ['off', 'warn', 'enforce'], true)) {
            throw new RuntimeException('Konfigurasi priceMode tidak valid.');
        }

        if (!in_array($policy->saleAccessPolicy, ['any', 'creator'], true)) {
            throw new RuntimeException('Konfigurasi saleAccessPolicy tidak valid.');
        }

        if (!in_array($policy->readScope, ['unit', 'memberships'], true)) {
            throw new RuntimeException('Konfigurasi readScope tidak valid.');
        }

        if (!in_array($policy->isolationLevel, [null, 'READ COMMITTED', 'REPEATABLE READ'], true)) {
            throw new RuntimeException(
                'Konfigurasi isolationLevel tidak valid (null, READ COMMITTED, atau REPEATABLE READ).'
            );
        }

        if (!in_array($policy->taxMode, ['client', 'server'], true)) {
            throw new RuntimeException('Konfigurasi taxMode tidak valid.');
        }

        foreach ([
            'maxItemDiscountPercent'   => $policy->maxItemDiscountPercent,
            'maxHeaderDiscountPercent' => $policy->maxHeaderDiscountPercent,
            'taxRatePercent'           => $policy->taxRatePercent,
        ] as $name => $value) {
            if (!is_finite($value) || $value < 0 || $value > 100) {
                throw new RuntimeException("Konfigurasi {$name} harus antara 0 dan 100.");
            }
        }

        if ($policy->saleDateMaxAgeHours < 0 || $policy->saleDateMaxAgeHours > 168) {
            throw new RuntimeException('Konfigurasi saleDateMaxAgeHours harus antara 0 dan 168.');
        }

        if ($db === null) {
            $dbGroup = config(DatabaseConnect::class);
            $db = Database::connect($dbGroup->con);
        }

        // ---- Support ----
        $saleClock        = new SaleClock($clock);
        $logger           = new SaleLogger();
        $hasher           = new SaleHashNormalizer();
        $validator        = new SaleValidator();
        $branchResolver   = new BranchContextResolver();
        $dateNormalizer   = new DateNormalizer($saleClock, $policy);
        $transaction      = new TransactionManager($db, $policy, $logger);

        // ---- Inventory ----
        $inventoryBalances = new InventoryBalanceService($db);
        $inventoryPolicies = new InventoryPolicyService($db);

        // ---- Number ----
        $numberGenerator = new NumberGenerator($db, $saleClock, $branchResolver);
        $resolvedSaleNumberService = $saleNumberService
            ?? new SaleNumberService(
                $db,
                $policy->isolationLevel,
                $policy->maxActiveReservations,
                $clock
            );
        $documentNumbers = $documentNumbers ?? new DocumentNumberService($db, $clock);

        // ---- Customer ----
        $customerResolver = new CustomerResolver(
            $db,
            $saleClock,
            $validator,
            $numberGenerator
        );

        // ---- Pricing ----
        $discountPolicy = new DiscountPolicy();
        $taxResolver    = new TaxResolver($policy, $validator);

        // ---- Items ----
        $unitLoader   = new SaleUnitLoader($db);
        $priceApplier = new PricePolicyApplier(
            $policy,
            $priceResolver ?? new ProductPriceResolver(),
            $logger
        );
        $itemPreparer = new SaleItemPreparer(
            $db,
            $unitLoader,
            $priceApplier,
            $discountPolicy,
            $validator,
            $policy
        );
        $itemPersister = new SaleItemPersister($db);

        // ---- Charges ----
        $chargeService = new AdditionalChargeService($db, $validator);

        // ---- Draft ----
        $headerLocker = new SaleHeaderLocker($db, $branchResolver, $policy);

        $draftCreator = new DraftCreator(
            $db,
            $saleClock,
            $branchResolver,
            $customerResolver,
            $itemPreparer,
            $itemPersister,
            $chargeService,
            $taxResolver,
            $discountPolicy,
            $dateNormalizer,
            $resolvedSaleNumberService,
            $inventoryBalances,
            $validator,
            $policy
        );

        $draftUpdater = new DraftUpdater(
            $db,
            $saleClock,
            $branchResolver,
            $headerLocker,
            $customerResolver,
            $itemPreparer,
            $itemPersister,
            $chargeService,
            $taxResolver,
            $discountPolicy,
            $dateNormalizer,
            $validator,
            $policy
        );

        // ---- Lifecycle ----
        $statusTransitioner = new SaleStatusTransitioner(
            $db,
            $branchResolver,
            $headerLocker,
            $saleClock,
            $validator
        );

        // ---- Posting ----
        $settlementResolver    = new SettlementResolver($validator, $dateNormalizer);
        $paymentStatusResolver = new PaymentStatusResolver();
        $paymentRecorder       = new PaymentRecorder(
            $db,
            $documentNumbers,
            $saleClock,
            $validator
        );
        $integrityChecker      = new PostingIntegrityChecker(
            $db,
            $inventoryPolicies,
            $logger
        );

        $stockAllocator = new StockAllocator(
            $db,
            $inventoryBalances,
            $inventoryPolicies,
            $saleClock,
            $logger,
            $validator
        );

        $salePoster = new SalePoster(
            $db,
            $saleClock,
            $branchResolver,
            $headerLocker,
            $customerResolver,
            $settlementResolver,
            $paymentStatusResolver,
            $paymentRecorder,
            $integrityChecker,
            $stockAllocator,
            $inventoryPolicies,
            $validator
        );

        // ---- Query ----
        $listQuery   = new SaleListQuery($db, $branchResolver, $policy, $validator);
        $detailQuery = new SaleDetailQuery(
            $db,
            $branchResolver,
            $policy,
            $headerLocker,
            $validator
        );

        // ---- Maintenance ----
        $maintenance = new SaleMaintenanceService(
            $db,
            $resolvedSaleNumberService,
            $policy,
            $saleClock
        );

        // ---- Idempotency ----
        $idempotency = new IdempotencyService(
            $db,
            $saleClock,
            $hasher,
            $branchResolver
        );

        return new SalesService(
            $resolvedSaleNumberService,
            $branchResolver,
            $transaction,
            $idempotency,
            $numberGenerator,
            $draftCreator,
            $draftUpdater,
            $salePoster,
            $statusTransitioner,
            $listQuery,
            $detailQuery,
            $maintenance
        );
    }
}
