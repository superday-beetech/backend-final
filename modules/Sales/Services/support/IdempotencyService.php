<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Support;

use CodeIgniter\Database\BaseConnection;
use Modules\Core\Exceptions\ConflictException;
use RuntimeException;

/**
 * Idempotency key storage & mutation runner.
 *
 * POLA OPSI A (WAJIB DIPATUHI):
 * - Class ini TIDAK membuka transaksi sendiri.
 * - Method run() menerima $callback yang SUDAH berjalan di dalam
 *   transaksi yang dibuka oleh SalesService (facade) via TransactionManager.
 * - Guard nested transaction di TransactionManager tetap berlaku.
 *
 * Body identik dengan:
 * - SalesService::resolveIdempotencyStorageKey()
 * - SalesService::runIdempotentSaleMutation()
 * - SalesService::createCheckoutPayloadHash()
 * - helper normalizeHashValue()/canonicalDecimal() (via SaleHashNormalizer)
 *
 * Perubahan satu-satunya: hash computation dipanggil lewat SaleHashNormalizer,
 * dan body tidak lagi memanggil $this->transactional(...).
 */
final class IdempotencyService
{
    /** Field volatil dari klien yang tidak ikut hash idempotensi. */
    private const HASH_IGNORED_SALE_KEYS = ['sale_date'];

    private BaseConnection $db;
    private SaleClock $clock;
    private SaleHashNormalizer $hasher;
    private BranchContextResolver $branchResolver;

    public function __construct(
        BaseConnection $db,
        SaleClock $clock,
        SaleHashNormalizer $hasher,
        BranchContextResolver $branchResolver
    ) {
        $this->db = $db;
        $this->clock = $clock;
        $this->hasher = $hasher;
        $this->branchResolver = $branchResolver;
    }

    /**
     * Idempotency khusus checkout: saleId dihasilkan DI DALAM callback,
     * bukan diterima sebagai parameter. Tidak melakukan update
     * sale_sync_requests.sale_id sebelum callback selesai.
     *
     * Body identik dengan logika inline SalesService::checkout() lama.
     */
    public function runCheckout(
        array $data,
        array $payment,
        int $userId,
        string $idempotencyKey,
        string $payloadHash,
        array $branch,
        callable $callback
    ): int {
        $now = $this->clock->nowString();
        $storageKey = $this->resolveStorageKey($idempotencyKey, $branch, $userId);

        $result = $this->db->query(
            'INSERT INTO sale_sync_requests
            (user_id, idempotency_key, payload_hash, organization_id,
            organization_unit_id, sale_id, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, NULL, ?, ?)
        ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)',
            [
                $userId,
                $storageKey,
                $payloadHash,
                $branch['organization_id'],
                $branch['unit_id'],
                $now,
                $now,
            ]
        );
        if ($result === false) {
            throw new RuntimeException(
                'Gagal menyimpan kunci idempotensi checkout.'
            );
        }

        $request = $this->db->query(
            'SELECT id, payload_hash, sale_id
             FROM sale_sync_requests
             WHERE user_id = ?
               AND idempotency_key = ?
               AND organization_id = ?
               AND organization_unit_id = ?
             FOR UPDATE',
            [$userId, $storageKey, $branch['organization_id'], $branch['unit_id']]
        )->getRowArray();

        if (!$request) {
            throw new RuntimeException(
                'Data idempotensi checkout tidak ditemukan.'
            );
        }

        if (!hash_equals(
            (string) $request['payload_hash'],
            $payloadHash
        )) {
            throw new ConflictException(
                'Idempotency-Key sudah digunakan untuk payload berbeda.'
            );
        }

        if ($request['sale_id'] !== null) {
            return (int) $request['sale_id'];
        }

        $saleId = (int) $callback();

        $updated = $this->db->table('sale_sync_requests')
            ->where('id', (int) $request['id'])
            ->where('organization_id', $branch['organization_id'])
            ->where('organization_unit_id', $branch['unit_id'])
            ->where('sale_id', null)
            ->update([
                'sale_id'    => $saleId,
                'updated_at' => $this->clock->nowString(),
            ]);

        if (!$updated || $this->db->affectedRows() !== 1) {
            throw new RuntimeException(
                'Gagal mengunci hasil checkout pada kunci idempotensi.'
            );
        }

        return $saleId;
    }

    /**
     * Hash payload checkout (dari payload mentah klien + unit aktif).
     * Key yang sama dari unit berbeda dianggap payload berbeda.
     */
    public function checkoutPayloadHash(
        array $data,
        array $payment,
        array $branch
    ): string {
        foreach (self::HASH_IGNORED_SALE_KEYS as $key) {
            unset($data[$key]);
        }

        $payload = [
            'branch'  => [$branch['organization_id'], $branch['unit_id']],
            'sale'    => $this->hasher->normalize($data),
            'payment' => $this->hasher->normalize($payment),
        ];

        $json = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        return hash('sha256', $json);
    }

    /**
     * sale_sync_requests has a unique key on (user_id, idempotency_key).
     * Keep new keys tenant-scoped while honoring legacy raw keys already
     * stored for this same tenant.
     */
    public function resolveStorageKey(
        string $key,
        array $branch,
        int $userId
    ): string {
        $legacy = $this->db->table('sale_sync_requests')
            ->select('id')
            ->where('user_id', $userId)
            ->where('idempotency_key', $key)
            ->where('organization_id', $branch['organization_id'])
            ->where('organization_unit_id', $branch['unit_id'])
            ->get()->getRowArray();

        if ($legacy !== null) {
            return $key;
        }

        return 't' . $branch['organization_id'] . '.u' . $branch['unit_id'] . '.'
            . hash('sha256', $key);
    }

    /**
     * Menjalankan mutasi transaksi dengan idempotency key.
     *
     * Satu key hanya boleh digunakan untuk satu operasi dan satu payload.
     * Hasil mutasi disimpan pada sale_sync_requests.sale_id.
     *
     * PENTING: $callback akan dijalankan di dalam transaksi yang sudah
     * dibuka oleh pemanggil (SalesService facade). Method ini TIDAK
     * memanggil TransactionManager::run().
     *
     * @param callable():int $callback
     */
    public function run(
        string $operation,
        int $saleId,
        array $payload,
        int $userId,
        string $idempotencyKey,
        callable $callback
    ): int {
        $idempotencyKey = trim($idempotencyKey);

        if ($idempotencyKey === '' || strlen($idempotencyKey) > 128) {
            throw new \InvalidArgumentException(
                'Idempotency-Key wajib diisi dan maksimal 128 karakter.'
            );
        }

        $branch = $this->branchResolver->resolve($userId);

        $hashPayload = [
            'operation' => $operation,
            'sale_id'   => $saleId,
            'branch'    => [
                $branch['organization_id'],
                $branch['unit_id'],
            ],
            'payload'   => $this->hasher->normalize($payload),
        ];

        $payloadHash = hash(
            'sha256',
            json_encode(
                $hashPayload,
                JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                    | JSON_THROW_ON_ERROR
            )
        );

        $now = $this->clock->nowString();
        $storageKey = $this->resolveStorageKey($idempotencyKey, $branch, $userId);

        $inserted = $this->db->query(
            'INSERT INTO sale_sync_requests
            (
                user_id,
                idempotency_key,
                payload_hash,
                organization_id,
                organization_unit_id,
                sale_id,
                created_at,
                updated_at
            )
         VALUES (?, ?, ?, ?, ?, NULL, ?, ?)
         ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)',
            [
                $userId,
                $storageKey,
                $payloadHash,
                $branch['organization_id'],
                $branch['unit_id'],
                $now,
                $now,
            ]
        );

        if ($inserted === false) {
            throw new RuntimeException(
                "Gagal membuat idempotency record {$operation}."
            );
        }

        $request = $this->db->query(
            'SELECT id, payload_hash, sale_id
             FROM sale_sync_requests
             WHERE user_id = ?
               AND idempotency_key = ?
               AND organization_id = ?
               AND organization_unit_id = ?
             FOR UPDATE',
            [
                $userId,
                $storageKey,
                $branch['organization_id'],
                $branch['unit_id'],
            ]
        )->getRowArray();

        if (!$request) {
            throw new RuntimeException(
                'Idempotency record tidak ditemukan.'
            );
        }

        if (!hash_equals(
            (string) $request['payload_hash'],
            $payloadHash
        )) {
            throw new ConflictException(
                'Idempotency-Key sudah digunakan untuk operasi atau payload berbeda.'
            );
        }

        // Request sebelumnya sudah berhasil.
        if ($request['sale_id'] !== null) {
            $storedSaleId = (int) $request['sale_id'];

            if ($storedSaleId !== $saleId) {
                throw new ConflictException(
                    'Idempotency-Key terikat pada transaksi lain.'
                );
            }

            return $storedSaleId;
        }

        // Seluruh mutasi harus terjadi dalam transaksi yang sama
        // (transaksi dibuka oleh pemanggil, bukan oleh method ini).
        $resultSaleId = (int) $callback();

        if ($resultSaleId !== $saleId) {
            throw new RuntimeException(
                'Hasil mutasi tidak sesuai dengan transaksi yang diminta.'
            );
        }

        $updated = $this->db->table('sale_sync_requests')
            ->where('id', (int) $request['id'])
            ->where('organization_id', $branch['organization_id'])
            ->where('organization_unit_id', $branch['unit_id'])
            ->where('sale_id', null)
            ->update([
                'sale_id'    => $resultSaleId,
                'updated_at' => $this->clock->nowString(),
            ]);

        if (!$updated || $this->db->affectedRows() !== 1) {
            throw new RuntimeException(
                'Gagal menyimpan hasil idempotency.'
            );
        }

        return $resultSaleId;
    }
}
