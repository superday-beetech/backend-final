<?php

declare(strict_types=1);

namespace Modules\Core\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

/**
 * Restores the routine referenced by legacy inventory batch-scope triggers.
 * The routine permits NULL batch identities and rejects cross-tenant batches.
 */
final class EnsureInventoryBatchScopeProcedure extends Migration
{
    public function up(): void
    {
        $apps = Database::connect('apps');

        if (!$apps->tableExists('product_batches')) {
            throw new RuntimeException('Required table cakra_apps.product_batches was not found.');
        }

        $exists = $apps->query(
            'SELECT COUNT(*) AS total
             FROM information_schema.ROUTINES
             WHERE ROUTINE_SCHEMA = DATABASE()
               AND ROUTINE_NAME = ?
               AND ROUTINE_TYPE = ?',
            ['sp_assert_batch_scope', 'PROCEDURE']
        )->getRowArray();

        if ((int) ($exists['total'] ?? 0) > 0) {
            return;
        }

        $apps->query(<<<'SQL'
CREATE PROCEDURE sp_assert_batch_scope(
    IN p_batch_id BIGINT UNSIGNED,
    IN p_organization_id BIGINT UNSIGNED,
    IN p_organization_unit_id BIGINT UNSIGNED
)
BEGIN
    DECLARE v_matches BIGINT DEFAULT 0;

    IF p_batch_id IS NOT NULL THEN
        SELECT COUNT(*) INTO v_matches
        FROM product_batches
        WHERE id = p_batch_id
          AND organization_id = p_organization_id
          AND organization_unit_id = p_organization_unit_id;

        IF v_matches <> 1 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Inventory batch does not belong to the active organization and unit';
        END IF;
    END IF;
END
SQL);
    }

    public function down(): void
    {
        // Existing inventory triggers depend on this routine. Preserve it.
    }
}
