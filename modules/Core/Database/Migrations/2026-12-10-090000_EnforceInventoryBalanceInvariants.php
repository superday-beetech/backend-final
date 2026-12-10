<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * Enforces the arithmetic invariant of the per-location inventory projection.
 *
 * product_batches remains the quantity authority. inventory_balances is a
 * projection and must never claim more available stock than physically exists.
 *
 * Run against the apps database:
 *   php spark migrate -n "Modules\\Core"
 */
class EnforceInventoryBalanceInvariants extends Migration
{
    protected $DBGroup = 'apps';

    private const CONSTRAINT = 'chk_inventory_balances_quantity_invariant';

    public function up(): void
    {
        $versionRow = $this->db->query('SELECT VERSION() AS version')->getRowArray();
        $version = (string) ($versionRow['version'] ?? '');

        if (!preg_match('/^(\\d+)\\.(\\d+)\\.(\\d+)/', $version, $matches)) {
            throw new RuntimeException('Tidak dapat memverifikasi versi MySQL untuk CHECK constraint.');
        }

        $versionId = ((int) $matches[1] * 10000)
            + ((int) $matches[2] * 100)
            + (int) $matches[3];

        if ($versionId < 80016) {
            throw new RuntimeException(
                'Migration membutuhkan MySQL 8.0.16+ agar CHECK constraint benar-benar ditegakkan.'
            );
        }

        $violations = $this->db->query(
            'SELECT id
             FROM inventory_balances
             WHERE quantity_on_hand < 0
                OR quantity_reserved < 0
                OR quantity_available < 0
                OR unit_cost < 0
                OR quantity_reserved > quantity_on_hand
                OR quantity_available <> quantity_on_hand - quantity_reserved
             LIMIT 1'
        )->getRowArray();

        if ($violations !== null) {
            throw new RuntimeException(
                'Migration dibatalkan: inventory_balances memiliki data yang melanggar invariant. '
                . 'Periksa row id ' . (int) $violations['id'] . ' sebelum memperbaiki data.'
            );
        }

        $existing = $this->db->query(
            'SELECT cc.CHECK_CLAUSE
             FROM information_schema.TABLE_CONSTRAINTS tc
             INNER JOIN information_schema.CHECK_CONSTRAINTS cc
                ON cc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA
               AND cc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
             WHERE tc.CONSTRAINT_SCHEMA = DATABASE()
               AND tc.TABLE_NAME = ?
               AND tc.CONSTRAINT_NAME = ?
               AND tc.CONSTRAINT_TYPE = "CHECK"',
            ['inventory_balances', self::CONSTRAINT]
        )->getRowArray();

        if ($existing !== null) {
            $actual = $this->normalizeCheckExpression((string) $existing['CHECK_CLAUSE']);
            $expected = $this->normalizeCheckExpression(
                'quantity_on_hand >= 0
                 AND quantity_reserved >= 0
                 AND quantity_available >= 0
                 AND unit_cost >= 0
                 AND quantity_reserved <= quantity_on_hand
                 AND quantity_available = quantity_on_hand - quantity_reserved'
            );

            if ($actual !== $expected) {
                throw new RuntimeException(
                    'Constraint ' . self::CONSTRAINT
                    . ' sudah ada dengan definisi berbeda. Migration dibatalkan; '
                    . 'periksa definisi constraint sebelum melanjutkan.'
                );
            }

            // The same invariant may already have been applied manually.
            // Accept it so CI4 can record this migration without duplicating DDL.
            return;
        }

        $this->db->query(
            'ALTER TABLE inventory_balances
             ADD CONSTRAINT ' . self::CONSTRAINT . '
             CHECK (
                 quantity_on_hand >= 0
                 AND quantity_reserved >= 0
                 AND quantity_available >= 0
                 AND unit_cost >= 0
                 AND quantity_reserved <= quantity_on_hand
                 AND quantity_available = quantity_on_hand - quantity_reserved
             )'
        );
    }

    private function normalizeCheckExpression(string $expression): string
    {
        return (string) preg_replace('/[\\s`()]+/', '', strtolower($expression));
    }

    public function down(): void
    {
        $existing = $this->db->query(
            'SELECT CONSTRAINT_NAME
             FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND CONSTRAINT_NAME = ?
               AND CONSTRAINT_TYPE = "CHECK"',
            ['inventory_balances', self::CONSTRAINT]
        )->getRowArray();

        if ($existing !== null) {
            $this->db->query(
                'ALTER TABLE inventory_balances DROP CHECK ' . self::CONSTRAINT
            );
        }
    }
}
