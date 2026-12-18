<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Posting;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use Modules\Core\Services\DocumentNumberService;
use Modules\Sales\Services\Support\SaleClock;
use Modules\Sales\Services\Support\SaleValidator;
use RuntimeException;

/**
 * Pencatatan pembayaran pelanggan, alokasi, & kas masuk.
 *
 * Body identik dengan SalesService::recordPayment().
 *
 * Tidak membuka transaksi. Dipanggil dari dalam transaksi yang dibuka
 * SalesService (via SalePoster).
 */
final class PaymentRecorder
{
    private const PAYMENT_METHODS = [
        'cash',
        'transfer',
        'qris',
        'debit',
        'credit',
        'other',
    ];

    private BaseConnection $db;
    private DocumentNumberService $documentNumbers;
    private SaleClock $clock;
    private SaleValidator $validator;

    public function __construct(
        BaseConnection $db,
        DocumentNumberService $documentNumbers,
        SaleClock $clock,
        SaleValidator $validator
    ) {
        $this->db = $db;
        $this->documentNumbers = $documentNumbers;
        $this->clock = $clock;
        $this->validator = $validator;
    }

    public function record(
        array $sale,
        float $amount,
        string $method,
        ?string $referenceNumber,
        int $userId,
        array $branch
    ): void {
        $amount = round($amount, 2);

        $this->validator->assertPositiveId(
            (int) ($sale['id'] ?? 0),
            'Referensi penjualan'
        );
        $this->validator->assertPositiveId($userId, 'Pengguna');

        if (!is_finite($amount) || $amount <= 0) {
            throw new InvalidArgumentException(
                'Nominal pembayaran harus lebih besar dari nol.'
            );
        }

        if (!in_array($method, self::PAYMENT_METHODS, true)) {
            throw new InvalidArgumentException('Metode pembayaran tidak valid.');
        }

        $now = $this->clock->nowString();
        $organizationId = (int) $sale['organization_id'];
        $unitId = (int) $sale['organization_unit_id'];

        if (!empty($sale['customer_id'])) {
            $paymentNumber = $this->documentNumbers->next(
                'customer_payment',
                $branch['unit_code'],
                $organizationId,
                $unitId
            );

            $paymentInserted = $this->db
                ->table('customer_payments')
                ->insert([
                    'payment_number'        => $paymentNumber,
                    'customer_id'           => (int) $sale['customer_id'],
                    'sale_id'               => (int) $sale['id'],
                    'distribution_order_id' => null,
                    'organization_id'       => $organizationId,
                    'organization_unit_id'  => $unitId,
                    'payment_date'          => $this->clock->today(),
                    'amount'                => $amount,
                    'payment_method'        => $method,
                    'reference_number'      => $referenceNumber,
                    'notes'                 => 'Pembayaran POS ' . $sale['sale_number'],
                    'created_by'            => $userId,
                    'created_at'            => $now,
                ]);

            if (!$paymentInserted) {
                throw new RuntimeException('Gagal mencatat pembayaran pelanggan.');
            }

            $paymentId = (int) $this->db->insertID();
            if ($paymentId < 1) {
                throw new RuntimeException('ID pembayaran pelanggan POS tidak valid.');
            }

            $allocationInserted = $this->db->table('customer_payment_allocations')->insert([
                'customer_payment_id'   => $paymentId,
                'sale_id'               => (int) $sale['id'],
                'distribution_order_id' => null,
                'allocated_amount'      => $amount,
                'allocation_date'       => $this->clock->today(),
                'notes'                 => 'Alokasi pembayaran POS ' . $sale['sale_number'],
                'created_by'            => $userId,
                'organization_id'       => $organizationId,
                'organization_unit_id'  => $unitId,
                'created_at'            => $now,
                'updated_at'            => $now,
            ]);

            if (!$allocationInserted) {
                throw new RuntimeException('Gagal mengalokasikan pembayaran POS ke penjualan.');
            }
        }

        $transactionNumber = $this->documentNumbers->next(
            'cash_transaction',
            $branch['unit_code'],
            $organizationId,
            $unitId
        );

        $cashInserted = $this->db
            ->table('cash_transactions')
            ->insert([
                'transaction_number'   => $transactionNumber,
                'transaction_date'     => $now,
                'transaction_type'     => 'in',
                'reference_type'       => 'sale',
                'reference_id'         => (int) $sale['id'],
                'organization_id'      => $organizationId,
                'organization_unit_id' => $unitId,
                'cashier_shift_id'     => (int) ($sale['cashier_shift_id'] ?? 0),
                'description'          => 'Pembayaran POS ' . $sale['sale_number'],
                'amount'               => $amount,
                'payment_method'       => $method,
                'created_by'           => $userId,
                'created_at'           => $now,
            ]);

        if (!$cashInserted) {
            throw new RuntimeException('Gagal mencatat transaksi kas masuk.');
        }
    }
}
