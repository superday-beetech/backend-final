<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddCashTransferIdempotency extends Migration
{
    public function up(): void
    {
        $db = Database::connect();

        if (!$db->fieldExists('idempotency_key', 'cash_transfers')) {
            $db->query(
                'ALTER TABLE cash_transfers ADD COLUMN idempotency_key CHAR(36) NULL AFTER transfer_number'
            );
        }

        $index = $db->query(
            'SELECT 1 FROM information_schema.statistics
             WHERE table_schema = DATABASE()
               AND table_name = ?
               AND index_name = ?
             LIMIT 1',
            ['cash_transfers', 'uq_cash_transfers_tenant_idempotency']
        )->getRowArray();

        if (!$index) {
            $db->query(
                'ALTER TABLE cash_transfers
                 ADD UNIQUE KEY uq_cash_transfers_tenant_idempotency
                 (organization_id, organization_unit_id, idempotency_key)'
            );
        }
    }

    public function down(): void
    {
        $db = Database::connect();
        $index = $db->query(
            'SELECT 1 FROM information_schema.statistics
             WHERE table_schema = DATABASE()
               AND table_name = ?
               AND index_name = ?
             LIMIT 1',
            ['cash_transfers', 'uq_cash_transfers_tenant_idempotency']
        )->getRowArray();

        if ($index) {
            $db->query('ALTER TABLE cash_transfers DROP INDEX uq_cash_transfers_tenant_idempotency');
        }

        if ($db->fieldExists('idempotency_key', 'cash_transfers')) {
            $db->query('ALTER TABLE cash_transfers DROP COLUMN idempotency_key');
        }
    }
}
