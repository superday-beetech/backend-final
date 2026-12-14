<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Customer;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use Modules\Sales\Services\Support\NumberGenerator;
use Modules\Sales\Services\Support\SaleClock;
use Modules\Sales\Services\Support\SaleValidator;
use RuntimeException;

/**
 * Resolusi pelanggan & pembuatan pembeli tempo.
 *
 * Body identik dengan:
 * - SalesService::resolveCustomerId()
 * - SalesService::ensureCreditCustomer()
 * - SalesService::resolveCustomerPriceType()
 *
 * Tidak membuka transaksi. ensureCredit() dipanggil dari dalam transaksi
 * yang dibuka SalesService.
 */
final class CustomerResolver
{
    private BaseConnection $db;
    private SaleClock $clock;
    private SaleValidator $validator;
    private NumberGenerator $numberGenerator;

    public function __construct(
        BaseConnection $db,
        SaleClock $clock,
        SaleValidator $validator,
        NumberGenerator $numberGenerator
    ) {
        $this->db = $db;
        $this->clock = $clock;
        $this->validator = $validator;
        $this->numberGenerator = $numberGenerator;
    }

    /**
     * Validasi customer_id dari payload (aktif, milik organisasi yang sama
     * atau global). Null = tanpa pelanggan.
     */
    public function resolveId(array $data, int $organizationId): ?int
    {
        $rawId = $data['customer_id'] ?? null;

        if ($rawId === null || $rawId === '') {
            return null;
        }

        $customerId = $this->validator->positiveInteger($rawId, 'Pelanggan');

        // organization_id NULL = pelanggan dipakai bersama semua organisasi.
        $customer = $this->db->table('customers')
            ->select('id')
            ->where('id', $customerId)
            ->where('is_active', 1)
            ->groupStart()
                ->where('organization_id', null)
                ->orWhere('organization_id', $organizationId)
            ->groupEnd()
            ->get()
            ->getRowArray();

        if (!$customer) {
            throw new InvalidArgumentException(
                'Pelanggan tidak ditemukan atau tidak aktif.'
            );
        }

        return $customerId;
    }

    /**
     * Jenis pelanggan untuk pemilihan harga (NULL = harga umum).
     */
    public function priceType(?int $customerId): ?string
    {
        if ($customerId === null) {
            return null;
        }

        $row = $this->db->table('customers')
            ->select('customer_type')
            ->where('id', $customerId)
            ->get()
            ->getRowArray();

        $type = trim((string) ($row['customer_type'] ?? ''));

        return $type === '' ? null : $type;
    }

    /**
     * Pastikan transaksi tempo memiliki pelanggan.
     * Jika belum ada customer_id, buat pembeli tempo (credit_walkin)
     * dari data payment.buyer_name / buyer_phone / collateral_note.
     *
     * @param array $sale Sale header (akan diubah: customer_id, collateral_note)
     */
    public function ensureCredit(
        array $sale,
        array $payment,
        int $userId
    ): array {
        if (!empty($sale['customer_id'])) {
            return $sale;
        }

        $name = $this->validator->nullableString(
            $payment['buyer_name'] ?? null
        );

        $phone = $this->validator->nullableString(
            $payment['buyer_phone'] ?? null
        );

        $collateral = $this->validator->nullableString(
            $payment['collateral_note'] ?? null
        );

        if ($name === null || $collateral === null) {
            throw new InvalidArgumentException(
                'Pembeli tempo non-terdaftar wajib diisi nama dan jaminan.'
            );
        }

        $now = $this->clock->nowString();
        $code = $this->numberGenerator->customerCode();

        $inserted = $this->db->table('customers')->insert([
            'code'            => $code,
            'name'            => $name,
            'organization_id' => (int) $sale['organization_id'],
            'customer_type'   => 'credit_walkin',
            'phone'           => $phone,
            'is_active'       => 1,
            'created_by'      => $userId,
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);

        if (!$inserted) {
            throw new RuntimeException(
                'Gagal membuat data pembeli tempo.'
            );
        }

        $sale['customer_id'] = (int) $this->db->insertID();
        $sale['collateral_note'] = $collateral;

        if ($sale['customer_id'] < 1) {
            throw new RuntimeException(
                'ID pembeli tempo gagal dibuat.'
            );
        }

        return $sale;
    }
}
