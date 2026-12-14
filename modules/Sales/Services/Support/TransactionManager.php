<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Support;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Modules\Sales\Config\SalesPolicy;
use RuntimeException;
use Throwable;

/**
 * Manajemen transaksi dengan:
 * - Retry otomatis untuk deadlock (1213) & lock wait timeout (1205)
 * - Guard nested transaction (flag $transactionStarted)
 * - Sanitasi DatabaseException agar tidak bocor ke klien
 * - Isolation level per transaksi (dari SalesPolicy)
 *
 * Body identik dengan transactional()/runInTransaction()/isRetryableDbError()/
 * sanitizeException()/rollbackTransaction() lama — hanya dipindah.
 *
 * ATURAN PEMAKAIAN:
 * Hanya SalesService (facade) yang boleh memanggil run().
 * Service lain (DraftCreator, SalePoster, IdempotencyService, dst.)
 * menerima callback yang SUDAH berada di dalam transaksi.
 */
final class TransactionManager
{
    private const MAX_TRANSACTION_ATTEMPTS = 3;

    private BaseConnection $db;
    private SalesPolicy $policy;
    private SaleLogger $logger;
    private bool $transactionStarted = false;

    public function __construct(
        BaseConnection $db,
        SalesPolicy $policy,
        SaleLogger $logger
    ) {
        $this->db = $db;
        $this->policy = $policy;
        $this->logger = $logger;
    }

    public function run(callable $callback): mixed
    {
        // Cegah nested transaction pada instance service yang sama.
        if ($this->transactionStarted) {
            throw new RuntimeException(
                'Transaksi database sudah aktif pada service ini.'
            );
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->runInTransaction($callback);
            } catch (Throwable $e) {
                if (
                    $attempt >= self::MAX_TRANSACTION_ATTEMPTS
                    || !$this->isRetryableDbError($e)
                ) {
                    throw $this->sanitizeException($e);
                }

                $this->logger->event('tx.retry', [
                    'attempt' => $attempt,
                    'error'   => $e->getMessage(),
                ], 'warning');

                usleep(random_int(20_000, 80_000) * $attempt);
            }
        }
    }

    private function runInTransaction(callable $callback): mixed
    {
        if ($this->policy->isolationLevel !== null) {
            // Berlaku untuk transaksi berikutnya saja.
            $this->db->query(
                'SET TRANSACTION ISOLATION LEVEL ' . $this->policy->isolationLevel
            );
        }

        if (!$this->db->transBegin()) {
            throw new RuntimeException(
                'Gagal memulai transaksi database.'
            );
        }

        $this->transactionStarted = true;

        try {
            $result = $callback();

            if ($this->db->transStatus() === false) {
                throw new RuntimeException(
                    'Transaksi database mengalami kegagalan.'
                );
            }

            if (!$this->db->transCommit()) {
                throw new RuntimeException(
                    'Gagal melakukan commit transaksi database.'
                );
            }

            $this->transactionStarted = false;

            return $result;
        } catch (Throwable $e) {
            $this->rollbackTransaction();

            throw $e;
        }
    }

    /** 1213 deadlock, 1205 lock wait timeout. */
    private function isRetryableDbError(Throwable $e): bool
    {
        for ($x = $e; $x !== null; $x = $x->getPrevious()) {
            if (in_array((int) $x->getCode(), [1213, 1205], true)) {
                return true;
            }

            $message = strtolower($x->getMessage());

            if (
                str_contains($message, 'deadlock found')
                || str_contains($message, 'lock wait timeout exceeded')
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Error DB mentah tidak boleh sampai ke klien; detail masuk log saja.
     */
    private function sanitizeException(Throwable $e): Throwable
    {
        if ($e instanceof DatabaseException) {
            $this->logger->event('db.error', [
                'error' => $e->getMessage(),
            ], 'error');

            return new RuntimeException(
                'Terjadi kesalahan pada database. Silakan coba lagi.',
                0,
                $e
            );
        }

        return $e;
    }

    private function rollbackTransaction(): void
    {
        if (!$this->transactionStarted) {
            return;
        }

        try {
            $this->db->transRollback();
        } finally {
            $this->transactionStarted = false;
        }
    }
}
