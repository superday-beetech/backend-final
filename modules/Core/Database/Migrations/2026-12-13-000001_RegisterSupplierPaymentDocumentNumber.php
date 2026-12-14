<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;

final class RegisterSupplierPaymentDocumentNumber extends Migration
{
    public function up(): void
    {
        $now = date('Y-m-d H:i:s');

        // purchase_invoice / PI is intentionally untouched.
        $this->db->query(
            'INSERT IGNORE INTO document_number_types
                (document_type, prefix, is_active, created_at, updated_at)
             VALUES (?, ?, 1, ?, ?)',
            ['supplier_payment', 'SP', $now, $now]
        );
    }

    public function down(): void
    {
        // Keep historical numbering configuration and counters intact.
    }
}
