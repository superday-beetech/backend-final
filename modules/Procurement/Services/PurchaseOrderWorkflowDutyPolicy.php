<?php

declare(strict_types=1);

namespace Modules\Procurement\Services;

use Modules\Core\Exceptions\DomainException;

/**
 * Pure policy for actor separation in explicitly configured PO workflows.
 *
 * Default legacy approvals remain compatible. Configured workflows require
 * the requester and each successive approval-stage actor to be distinct.
 */
final class PurchaseOrderWorkflowDutyPolicy
{
    /**
     * @param array<int,int> $previousActorIds Actors who approved earlier steps
     *        in the same workflow round.
     */
    public static function assertCanAct(
        array $order,
        array $currentStep,
        int $userId,
        array $previousActorIds = []
    ): void {
        if ($userId < 1) {
            throw DomainException::forbidden('Pengguna aktif tidak valid untuk memproses persetujuan Purchase Order.');
        }

        if ((int) ($currentStep['workflow_config_id'] ?? 0) < 1) {
            return;
        }

        if ((int) ($order['created_by'] ?? 0) === $userId) {
            throw DomainException::forbidden(
                'Pemisahan tugas aktif: pembuat Purchase Order tidak boleh memproses tahap persetujuan PO yang dibuatnya sendiri.'
            );
        }

        if (in_array($userId, $previousActorIds, true)) {
            throw DomainException::forbidden(
                'Pemisahan tugas aktif: setiap tahap persetujuan Purchase Order harus diproses oleh petugas yang berbeda.'
            );
        }
    }
}
