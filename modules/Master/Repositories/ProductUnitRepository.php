<?php

declare(strict_types=1);

namespace Modules\Master\Repositories;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\Database;
use Modules\Core\Config\DatabaseConnect;
use RuntimeException;

class ProductUnitRepository
{
    private BaseConnection $db;

    /**
     * Kolom yang boleh ditulis melalui repository.
     *
     * Identitas produk dan satuan selalu dikendalikan
     * oleh parameter method, bukan payload.
     */
    private const WRITABLE_FIELDS = [
        'conversion_factor',
        'barcode',
        'is_base',
        'is_purchase_unit',
        'is_sale_unit',
        'is_active',
        'sort_order',
    ];

    public function __construct()
    {
        // Koneksi sama dengan ProductPriceRepository/ProductCatalogService
        // agar berada di transaksi yang sama.
        $this->db = Database::connect(config(DatabaseConnect::class)->con);
    }

    /**
     * Mencari relasi produk dan satuan, termasuk yang nonaktif.
     */
    public function findByProductAndUnit(
        int $productId,
        int $unitId
    ): ?array {
        $this->assertValidIds($productId, $unitId);

        $row = $this->db->table('product_units')
            ->where('product_id', $productId)
            ->where('unit_id', $unitId)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * Mencari relasi produk dan satuan yang aktif.
     */
    public function findActiveByProductAndUnit(
        int $productId,
        int $unitId
    ): ?array {
        $this->assertValidIds($productId, $unitId);

        $row = $this->db->table('product_units')
            ->where('product_id', $productId)
            ->where('unit_id', $unitId)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * Mereset flag satuan dasar untuk satu produk.
     *
     * Pemanggil wajib menjalankan proses ini dalam
     * transaksi ketika diikuti perubahan satuan dasar.
     */
    public function resetBaseFlag(int $productId): void
    {
        $this->assertValidIds($productId);

        $success = $this->db->table('product_units')
            ->where('product_id', $productId)
            ->where('is_base', 1)
            ->update([
                'is_base'    => 0,
                'updated_at' => $this->now(),
            ]);

        if (!$success) {
            throw new RuntimeException(
                'Gagal mereset satuan dasar produk.'
            );
        }
    }

    /**
     * Insert atau update relasi produk dan satuan.
     *
     * Unique key (product_id, unit_id) menjadi
     * perlindungan integritas di database.
     *
     * Jika terjadi race condition saat insert dan database
     * mengembalikan duplicate key, repository akan mencari
     * ulang identitas relasi tersebut sebelum melakukan update.
     *
     * Duplicate key dari constraint lain, misalnya barcode,
     * tetap dianggap error dan tidak dialihkan menjadi update.
     */
    public function upsert(
        int $productId,
        int $unitId,
        array $payload
    ): void {
        $this->assertValidIds($productId, $unitId);

        $data = $this->normalizePayload($payload);

        $existing = $this->findByProductAndUnit(
            $productId,
            $unitId
        );

        if ($existing !== null) {
            $this->updateExisting(
                $productId,
                $unitId,
                (int) $existing['id'],
                $data
            );

            return;
        }

        $now = $this->now();

        $insertData = $data;
        $insertData['product_id'] = $productId;
        $insertData['unit_id'] = $unitId;
        $insertData['created_at'] = $now;
        $insertData['updated_at'] = $now;

        $success = false;
        $exceptionMessage = null;

        try {
            $success = $this->db->table('product_units')
                ->insert($insertData);
        } catch (DatabaseException $exception) {
            $exceptionMessage = $exception->getMessage();
        }

        if ($success) {
            return;
        }

        $error = $this->db->error();
        $errorCode = (int) ($error['code'] ?? 0);

        if ($errorCode === 1062) {
            $existing = $this->findByProductAndUnit(
                $productId,
                $unitId
            );

            if ($existing !== null) {
                $this->updateExisting(
                    $productId,
                    $unitId,
                    (int) $existing['id'],
                    $data
                );

                return;
            }
        }

        throw new RuntimeException(
            'Gagal menambahkan satuan produk. ' .
            (string) (
                $error['message']
                ?? $exceptionMessage
                ?? ''
            )
        );
    }

    /**
     * Menonaktifkan satuan non-dasar yang tidak ada
     * dalam daftar satuan terbaru.
     *
     * Satuan dasar dilindungi melalui dua kondisi:
     * - is_base = 0
     * - unit_id bukan satuan dasar pada tabel products
     *
     * Array kosong berarti seluruh satuan non-dasar aktif
     * akan dinonaktifkan.
     *
     * Pemanggil bertanggung jawab memvalidasi ketergantungan
     * transaksi sebelum melakukan sinkronisasi.
     */
    public function deactivateExcept(
        int $productId,
        array $keepUnitIds = []
    ): bool {
        $this->assertValidIds($productId);

        $keepUnitIds = $this->normalizeUnitIds($keepUnitIds);

        $product = $this->db->table('products')
            ->select('unit_id')
            ->where('id', $productId)
            ->where('deleted_at', null)
            ->get()
            ->getRowArray();

        if ($product === null) {
            throw new RuntimeException(
                'Produk tidak ditemukan atau sudah dihapus.'
            );
        }

        $baseUnitId = (int) $product['unit_id'];

        if ($baseUnitId <= 0) {
            throw new RuntimeException(
                'Satuan dasar produk tidak valid.'
            );
        }

        $builder = $this->db->table('product_units')
            ->where('product_id', $productId)
            ->where('is_base', 0)
            ->where('unit_id !=', $baseUnitId)
            ->where('is_active', 1);

        if ($keepUnitIds !== []) {
            $builder->whereNotIn('unit_id', $keepUnitIds);
        }

        $success = $builder->update([
            'is_active'  => 0,
            'updated_at' => $this->now(),
        ]);

        if (!$success) {
            throw new RuntimeException(
                'Gagal menonaktifkan satuan produk.'
            );
        }

        return true;
    }

    /**
     * Mengambil seluruh satuan produk.
     *
     * Termasuk satuan nonaktif untuk kebutuhan
     * histori dan pengelolaan katalog.
     */
    public function getByProductId(int $productId): array
    {
        $this->assertValidIds($productId);

        return $this->db->table('product_units pu')
            ->select(
                'pu.*, ' .
                'u.name AS unit_name, ' .
                'u.abbreviation AS unit_abbreviation'
            )
            ->join('units u', 'u.id = pu.unit_id', 'left')
            ->where('pu.product_id', $productId)
            ->orderBy('pu.is_base', 'DESC')
            ->orderBy('pu.sort_order', 'ASC')
            ->orderBy('pu.id', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * Mengambil satuan penjualan aktif untuk banyak produk dalam satu query.
     * Harga yang dikembalikan adalah harga umum efektif untuk qty awal 1.
     *
     * @param array<int, int|string> $productIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function getActiveSaleUnitsForProducts(
        array $productIds,
        string $at
    ): array {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $productIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $productUnitsTable = $this->db->prefixTable('product_units');
        $unitsTable = $this->db->prefixTable('units');
        $productPricesTable = $this->db->prefixTable('product_prices');

        $sql = "
            SELECT
                pu.product_id,
                pu.unit_id,
                pu.conversion_factor,
                pu.barcode,
                u.name AS unit_name,
                u.abbreviation AS unit_abbreviation,
                (
                    SELECT pp.price
                    FROM {$productPricesTable} pp
                    WHERE pp.product_id = pu.product_id
                      AND pp.unit_id = pu.unit_id
                      AND pp.customer_key = ?
                      AND pp.is_active = 1
                      AND pp.valid_from <= ?
                      AND (pp.valid_to IS NULL OR pp.valid_to > ?)
                      AND pp.min_qty <= 1
                    ORDER BY pp.min_qty DESC, pp.valid_from DESC, pp.id DESC
                    LIMIT 1
                ) AS selling_price
            FROM {$productUnitsTable} pu
            INNER JOIN {$unitsTable} u ON u.id = pu.unit_id
            WHERE pu.product_id IN ({$placeholders})
              AND pu.is_active = 1
              AND pu.is_sale_unit = 1
            ORDER BY pu.product_id ASC, pu.is_base DESC, pu.sort_order ASC, pu.id ASC
        ";

        $rows = $this->db->query(
            $sql,
            array_merge(
                [ProductPriceRepository::GENERAL_KEY, $at, $at],
                $ids
            )
        )->getResultArray();

        $grouped = [];

        foreach ($rows as $row) {
            $productId = (int) $row['product_id'];
            $grouped[$productId][] = [
                'unit_id' => (int) $row['unit_id'],
                'unit_name' => (string) $row['unit_name'],
                'abbreviation' => (string) ($row['unit_abbreviation'] ?? ''),
                'conversion_factor' => (float) $row['conversion_factor'],
                'selling_price' => $row['selling_price'] !== null
                    ? (float) $row['selling_price']
                    : null,
                'barcode' => $row['barcode'] ?? null,
            ];
        }

        return $grouped;
    }

    /**
     * Mengambil satuan pembelian yang aktif.
     */
    public function getPurchaseUnits(int $productId): array
    {
        $this->assertValidIds($productId);

        return $this->db->table('product_units pu')
            ->select(
                'pu.*, ' .
                'u.name AS unit_name, ' .
                'u.abbreviation AS unit_abbreviation'
            )
            ->join('units u', 'u.id = pu.unit_id', 'left')
            ->where('pu.product_id', $productId)
            ->where('pu.is_purchase_unit', 1)
            ->where('pu.is_active', 1)
            ->orderBy('pu.is_base', 'DESC')
            ->orderBy('pu.sort_order', 'ASC')
            ->orderBy('pu.id', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * Memperbarui baris yang sudah ditemukan.
     */
    private function updateExisting(
        int $productId,
        int $unitId,
        int $rowId,
        array $payload
    ): void {
        $payload['updated_at'] = $this->now();

        $success = $this->db->table('product_units')
            ->where('id', $rowId)
            ->where('product_id', $productId)
            ->where('unit_id', $unitId)
            ->update($payload);

        if (!$success) {
            throw new RuntimeException(
                'Gagal memperbarui satuan produk.'
            );
        }
    }

    /**
     * Memastikan payload hanya berisi kolom yang diizinkan
     * dan nilai sesuai struktur tabel product_units.
     */

    private function normalizePayload(array $payload): array
    {
        // Kolom identitas dan timestamp dikendalikan repository.
        // Tetap menerima field ini dari pemanggil lama, tetapi tidak
        // pernah menggunakannya sebagai sumber nilai.
        $ignoredFields = [
            'id',
            'product_id',
            'unit_id',
            'created_at',
            'updated_at',
        ];

        foreach ($ignoredFields as $field) {
            unset($payload[$field]);
        }

        $unknownFields = array_diff(
            array_keys($payload),
            self::WRITABLE_FIELDS
        );

        if ($unknownFields !== []) {
            throw new RuntimeException(
                'Payload satuan mengandung kolom tidak diizinkan: ' .
                implode(', ', $unknownFields)
            );
        }

        $data = [];

        if (array_key_exists('conversion_factor', $payload)) {
            $factor = $payload['conversion_factor'];

            if (
                !is_numeric($factor) ||
                !is_finite((float) $factor) ||
                (float) $factor <= 0
            ) {
                throw new RuntimeException(
                    'Conversion factor harus berupa angka lebih besar dari nol.'
                );
            }

            $data['conversion_factor'] = $factor;
        }

        if (array_key_exists('barcode', $payload)) {
            $barcode = $payload['barcode'];

            if ($barcode !== null && !is_string($barcode)) {
                throw new RuntimeException(
                    'Barcode satuan harus berupa teks atau NULL.'
                );
            }

            $barcode = $barcode !== null ? trim($barcode) : null;

            if ($barcode === '') {
                $barcode = null;
            }

            if ($barcode !== null && strlen($barcode) > 100) {
                throw new RuntimeException(
                    'Barcode satuan maksimal 100 karakter.'
                );
            }

            $data['barcode'] = $barcode;
        }

        foreach (
            ['is_base', 'is_purchase_unit', 'is_sale_unit', 'is_active'] as $field
        ) {
            if (array_key_exists($field, $payload)) {
                $data[$field] = $this->normalizeFlag(
                    $field,
                    $payload[$field]
                );
            }
        }

        if (
            ($data['is_base'] ?? null) === 1 &&
            array_key_exists('conversion_factor', $data) &&
            (float) $data['conversion_factor'] !== 1.0
        ) {
            throw new RuntimeException(
                'Conversion factor satuan dasar wajib bernilai 1.'
            );
        }

        if (array_key_exists('sort_order', $payload)) {
            $sortOrder = $payload['sort_order'];

            if (filter_var($sortOrder, FILTER_VALIDATE_INT) === false) {
                throw new RuntimeException(
                    'Sort order harus berupa bilangan bulat.'
                );
            }

            $sortOrder = (int) $sortOrder;

            if ($sortOrder < 0 || $sortOrder > 65535) {
                throw new RuntimeException(
                    'Sort order harus berada antara 0 sampai 65535.'
                );
            }

            $data['sort_order'] = $sortOrder;
        }

        return $data;
    }


    /**
     * Normalisasi flag boolean database.
     */
    private function normalizeFlag(
        string $field,
        mixed $value
    ): int {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        if (
            $value === 0 ||
            $value === 1 ||
            $value === '0' ||
            $value === '1'
        ) {
            return (int) $value;
        }

        throw new RuntimeException(
            sprintf('%s hanya boleh bernilai 0 atau 1.', $field)
        );
    }

    /**
     * Validasi dan normalisasi daftar unit ID.
     */
    private function normalizeUnitIds(array $unitIds): array
    {
        $normalized = [];

        foreach ($unitIds as $unitId) {
            if (
                !is_int($unitId) &&
                !(
                    is_string($unitId) &&
                    preg_match('/^[1-9][0-9]*$/', $unitId) === 1
                )
            ) {
                throw new RuntimeException(
                    'Daftar ID satuan mengandung nilai tidak valid.'
                );
            }

            $unitId = (int) $unitId;

            if ($unitId <= 0) {
                throw new RuntimeException(
                    'ID satuan harus lebih besar dari nol.'
                );
            }

            $normalized[$unitId] = $unitId;
        }

        return array_values($normalized);
    }

    private function assertValidIds(
        int $productId,
        ?int $unitId = null
    ): void {
        if ($productId <= 0) {
            throw new RuntimeException(
                'ID produk tidak valid.'
            );
        }

        if ($unitId !== null && $unitId <= 0) {
            throw new RuntimeException(
                'ID satuan tidak valid.'
            );
        }
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
