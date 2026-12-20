<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Posting;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use Modules\Accounting\Services\AccountingService;
use Modules\Core\Exceptions\BusinessRuleException;
use Modules\Core\Exceptions\ConflictException;
use Modules\Inventory\Services\InventoryPolicyService;
use Modules\Sales\Services\Customer\CustomerResolver;
use Modules\Sales\Services\Draft\SaleHeaderLocker;
use Modules\Sales\Services\Stock\StockAllocator;
use Modules\Sales\Services\Support\BranchContextResolver;
use Modules\Sales\Services\Support\SaleClock;
use Modules\Sales\Services\Support\SaleValidator;
use RuntimeException;

/**
 * Posting penjualan: alokasi stok, verifikasi integritas, update header,
 * pencatatan pembayaran, dan posting akuntansi.
 *
 * Body identik dengan SalesService::postSaleInternal().
 *
 * Tidak membuka transaksi. Dipanggil dari dalam transaksi yang dibuka
 * SalesService (facade) via TransactionManager.
 *
 * URUTAN YANG WAJIB DIPERTAHANKAN (jangan diubah):
 *   1. lockHeader → lockItems
 *   2. resolve total, paid, payment method, requested mode
 *   3. ensureCredit (jika perlu)
 *   4. resolveSettlement
 *   5. usort items (product_id, id)  ← deterministik lock order
 *   6. loop allocateStock(item)
 *   7. postingIntegrityChecker->check(saleId, sale)
 *   8. update sales status = 'posted', paid_amount, dst
 *   9. recordPayment (jika paidAmount > 0)
 *  10. hitung COGS, panggil AccountingService::postSale
 */
final class SalePoster
{
    private BaseConnection $db;
    private SaleClock $clock;
    private BranchContextResolver $branchResolver;
    private SaleHeaderLocker $headerLocker;
    private CustomerResolver $customerResolver;
    private SettlementResolver $settlementResolver;
    private PaymentStatusResolver $paymentStatusResolver;
    private PaymentRecorder $paymentRecorder;
    private PostingIntegrityChecker $integrityChecker;
    private StockAllocator $stockAllocator;
    private InventoryPolicyService $inventoryPolicies;
    private SaleValidator $validator;

    public function __construct(
        BaseConnection $db,
        SaleClock $clock,
        BranchContextResolver $branchResolver,
        SaleHeaderLocker $headerLocker,
        CustomerResolver $customerResolver,
        SettlementResolver $settlementResolver,
        PaymentStatusResolver $paymentStatusResolver,
        PaymentRecorder $paymentRecorder,
        PostingIntegrityChecker $integrityChecker,
        StockAllocator $stockAllocator,
        InventoryPolicyService $inventoryPolicies,
        SaleValidator $validator
    ) {
        $this->db = $db;
        $this->clock = $clock;
        $this->branchResolver = $branchResolver;
        $this->headerLocker = $headerLocker;
        $this->customerResolver = $customerResolver;
        $this->settlementResolver = $settlementResolver;
        $this->paymentStatusResolver = $paymentStatusResolver;
        $this->paymentRecorder = $paymentRecorder;
        $this->integrityChecker = $integrityChecker;
        $this->stockAllocator = $stockAllocator;
        $this->inventoryPolicies = $inventoryPolicies;
        $this->validator = $validator;
    }

    public function post(
        int $saleId,
        array $payment,
        int $userId
    ): bool {
        $branch = $this->branchResolver->resolve($userId);
        $sale = $this->headerLocker->lockHeader($saleId, $userId);
        // POS tidak boleh memposting penjualan di luar shift aktif kasir.
        $cashierShift = (new \Modules\Sales\Services\CashierShiftService($this->db))->requireActive($userId);
        $sale['cashier_shift_id'] = (int) $cashierShift['id'];

        if (($sale['status'] ?? null) !== 'draft') {
            throw new ConflictException(
                'Hanya transaksi draft yang dapat diposting.'
            );
        }

        $items = $this->headerLocker->lockItems($saleId);

        if ($items === []) {
            throw new BusinessRuleException(
                'Transaksi tidak memiliki item.'
            );
        }

        $totalAmount = round(
            $this->validator->numericValue(
                $sale['total_amount'] ?? null,
                'Total transaksi'
            ),
            2
        );

        if ($totalAmount <= 0) {
            throw new InvalidArgumentException(
                'Total transaksi harus lebih besar dari nol.'
            );
        }

        // Pembulatan terhadap total server yang sudah tersimpan.
        $payment = $this->settlementResolver->applyPaidRounding($payment, $totalAmount);

        $paidAmount = $this->settlementResolver->resolvePaidAmount(
            $payment,
            $totalAmount
        );

        $paymentMethod = $this->settlementResolver->resolvePaymentMethod(
            $payment,
            $paidAmount
        );

        $requestedMode = $this->settlementResolver->resolveRequestedMode(
            $payment
        );

        if ($requestedMode !== 'paid') {
            $sale = $this->customerResolver->ensureCredit(
                $sale,
                $payment,
                $userId
            );
        }

        $settlement = $this->settlementResolver->resolve(
            $sale,
            $totalAmount,
            $paidAmount,
            $paymentMethod,
            $payment,
            $requestedMode
        );

        // Urutan lock deterministik (product_id, lalu id) mencegah deadlock
        // antar keranjang yang berisi produk sama dengan urutan berbeda.
        // Hanya urutan pemrosesan; urutan baris tersimpan tidak berubah.
        usort(
            $items,
            static fn (array $a, array $b): int => [
                (int) $a['product_id'],
                (int) $a['id'],
            ] <=> [
                (int) $b['product_id'],
                (int) $b['id'],
            ]
        );

        foreach ($items as $item) {
            $this->stockAllocator->allocate($sale, $item, $userId);
        }

        $this->integrityChecker->check($saleId, $sale);

        $now = $this->clock->nowString();

        $updated = $this->db->table('sales')
            ->where('id', $saleId)
            ->where('organization_id', (int) $sale['organization_id'])
            ->where('organization_unit_id', (int) $sale['organization_unit_id'])
            ->where('status', 'draft')
            ->update([
                'status'           => 'posted',
                'cashier_shift_id' => (int) $cashierShift['id'],
                'paid_amount'      => $paidAmount,
                'amount_received'  => $settlement['amount_received'],
                'change_amount'    => $settlement['change_amount'],
                'payment_status'   => $this->paymentStatusResolver->resolve(
                    $totalAmount,
                    $paidAmount
                ),
                'settlement_mode'  => $settlement['settlement_mode'],
                'payment_method'   => $paymentMethod,
                'reference_number' => $this->validator->nullableString(
                    $payment['reference_number'] ?? null
                ),
                'due_date'         => $settlement['due_date'],
                'customer_id'      => !empty($sale['customer_id'])
                    ? (int) $sale['customer_id']
                    : null,
                'collateral_note'  => $sale['collateral_note'] ?? null,
                'updated_by'       => $userId,
                'updated_at'       => $now,
            ]);

        if (!$updated || $this->db->affectedRows() !== 1) {
            throw new RuntimeException(
                'Status transaksi gagal diperbarui.'
            );
        }

        // Permanent business audit record, committed atomically with sale posting.
        $auditInserted = $this->db->table('sales_audit_logs')->insert([
            'sale_id' => $saleId,
            'action' => 'posted',
            'old_status' => 'draft',
            'new_status' => 'posted',
            'user_id' => $userId,
            'payload' => json_encode([
                'paid_amount' => $paidAmount,
                'payment_method' => $paymentMethod,
                'cashier_shift_id' => (int) $cashierShift['id'],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => $now,
        ]);
        if (!$auditInserted) {
            throw new RuntimeException('Gagal mencatat audit posting penjualan.');
        }

        if ($paidAmount > 0) {
            $this->paymentRecorder->record(
                $sale,
                $paidAmount,
                $paymentMethod,
                $this->validator->nullableString($payment['reference_number'] ?? null),
                $userId,
                $branch
            );
        }

        $costRows = $this->db->query(
            'SELECT product_id, COALESCE(SUM(quantity * unit_cost), 0) AS cogs_amount
             FROM sale_items
             WHERE sale_id = ?
             GROUP BY product_id',
            [$saleId]
        )->getResultArray();
        $cogsTotal = 0.0;
        foreach ($costRows as $costRow) {
            $costPolicy = $this->inventoryPolicies->resolve(
                (int) $sale['organization_id'],
                (int) $sale['organization_unit_id'],
                (int) $costRow['product_id']
            );
            if ($costPolicy['stock_managed']) {
                $cogsTotal += (float) $costRow['cogs_amount'];
            }
        }
        $cogsAmount = number_format($cogsTotal, 2, '.', '');

        (new AccountingService($this->db))->postSale(
            $saleId,
            (string) $sale['sale_number'],
            (string) $sale['sale_date'],
            !empty($sale['customer_id']) ? (int) $sale['customer_id'] : null,
            number_format($totalAmount, 2, '.', ''),
            number_format((float) ($sale['tax_amount'] ?? 0), 2, '.', ''),
            number_format($paidAmount, 2, '.', ''),
            $cogsAmount,
            $paymentMethod,
            $userId,
            [
                'organization_id'      => (int) $sale['organization_id'],
                'organization_unit_id' => (int) $sale['organization_unit_id'],
            ]
        );

        return true;
    }
}
