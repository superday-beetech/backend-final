<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Repairs the customer payment allocation target guard for installations
 * that already ran the original Sales Invoice allocation migration.
 *
 * Exactly one of sale_id, distribution_order_id, or sales_invoice_id
 * must be populated on every allocation row.
 */
final class FixCustomerPaymentAllocationTargetValidation extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        $apps->query('DROP TRIGGER IF EXISTS trg_cpa_validate_before_insert');
        $apps->query('DROP TRIGGER IF EXISTS trg_cpa_validate_before_update');

        foreach (['INSERT', 'UPDATE'] as $operation) {
            $trigger = $operation === 'INSERT'
                ? 'trg_cpa_validate_before_insert'
                : 'trg_cpa_validate_before_update';

            $apps->query("CREATE TRIGGER {$trigger} BEFORE {$operation} ON customer_payment_allocations
                FOR EACH ROW
                BEGIN
                    IF (
                        (NEW.sale_id IS NOT NULL)
                        + (NEW.distribution_order_id IS NOT NULL)
                        + (NEW.sales_invoice_id IS NOT NULL)
                    ) <> 1 THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Allocation must reference exactly one target';
                    END IF;

                    IF NEW.allocated_amount <= 0 THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Allocated amount must be greater than zero';
                    END IF;
                END");
        }
    }

    /**
     * Keep the corrected database invariant on rollback. Reverting to the
     * previous trigger would make Sales Invoice allocations invalid again.
     */
    public function down(): void
    {
        // Intentionally retain the corrected triggers.
    }
}
