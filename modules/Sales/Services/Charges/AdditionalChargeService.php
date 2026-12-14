<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Charges;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use Modules\Sales\Services\Support\SaleValidator;
use RuntimeException;

/**
 * Persiapan & penyimpanan biaya tambahan transaksi.
 *
 * Body identik dengan:
 * - SalesService::prepareAdditionalCharges()
 * - SalesService::insertAdditionalCharges()
 *
 * Tidak membuka transaksi. insert() dipanggil dari dalam transaksi
 * yang dibuka SalesService.
 */
final class AdditionalChargeService
{
    private const MAX_CHARGES = 20;

    private const ALLOWED_TYPES = [
        'donation',
        'shipping',
        'packaging',
        'service',
        'other',
    ];

    private BaseConnection $db;
    private SaleValidator $validator;

    public function __construct(
        BaseConnection $db,
        SaleValidator $validator
    ) {
        $this->db = $db;
        $this->validator = $validator;
    }

    /**
     * @return array<int, array{
     *     type:string,
     *     label:string,
     *     description:?string,
     *     amount:float
     * }>
     */
    public function prepare(mixed $charges): array
    {
        if (!is_array($charges)) {
            throw new InvalidArgumentException(
                'Format biaya tambahan tidak valid.'
            );
        }

        if (count($charges) > self::MAX_CHARGES) {
            throw new InvalidArgumentException(
                'Jumlah biaya tambahan melebihi batas ' . self::MAX_CHARGES . '.'
            );
        }

        $prepared = [];

        foreach ($charges as $charge) {
            if (!is_array($charge)) {
                throw new InvalidArgumentException(
                    'Data biaya tambahan tidak valid.'
                );
            }

            $type = trim((string) ($charge['type'] ?? ''));
            $label = $this->validator->nullableString($charge['label'] ?? null);
            $description = $this->validator->nullableString(
                $charge['description'] ?? null
            );

            $amount = round(
                $this->validator->numericValue(
                    $charge['amount'] ?? null,
                    'Nominal biaya tambahan'
                ),
                2
            );

            if (!in_array($type, self::ALLOWED_TYPES, true)) {
                throw new InvalidArgumentException(
                    'Jenis biaya tambahan tidak valid.'
                );
            }

            if ($label === null || mb_strlen($label) > 100) {
                throw new InvalidArgumentException(
                    'Label biaya tambahan wajib diisi dan maksimal 100 karakter.'
                );
            }

            if ($description !== null && mb_strlen($description) > 255) {
                throw new InvalidArgumentException(
                    'Deskripsi biaya tambahan maksimal 255 karakter.'
                );
            }

            if ($amount <= 0) {
                throw new InvalidArgumentException(
                    'Nominal biaya tambahan harus lebih besar dari nol.'
                );
            }

            $prepared[] = [
                'type'        => $type,
                'label'       => $label,
                'description' => $description,
                'amount'      => $amount,
            ];
        }

        return $prepared;
    }

    public function insert(
        int $saleId,
        array $charges,
        string $now
    ): void {
        if ($charges === []) {
            return;
        }

        $rows = [];

        foreach ($charges as $charge) {
            $rows[] = [
                'sale_id'     => $saleId,
                'type'        => $charge['type'],
                'label'       => $charge['label'],
                'description' => $charge['description'],
                'amount'      => $charge['amount'],
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }

        $inserted = $this->db
            ->table('sale_additional_charges')
            ->insertBatch($rows);

        if ($inserted === false || (int) $inserted !== count($rows)) {
            throw new RuntimeException(
                'Gagal menyimpan biaya tambahan transaksi.'
            );
        }
    }
}
