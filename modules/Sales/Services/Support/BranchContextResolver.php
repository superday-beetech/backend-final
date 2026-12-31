<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Support;

use Modules\Core\Exceptions\BusinessRuleException;

/**
 * Resolusi konteks organisasi/unit/cabang aktif milik pengguna.
 *
 * Cache internal per userId dipertahankan agar tidak query berulang
 * dalam satu request. Instance HARUS di-share (satu instance per request),
 * bukan dibuat baru per method — kalau tidak, cache tidak efektif.
 *
 * Body identik dengan SalesService::resolveBranchContext() lama.
 */
final class BranchContextResolver
{
    /**
     * @var array<int, array{
     *     organization_id:int,
     *     unit_id:int,
     *     unit_code:string,
     *     visible_unit_ids:int[]
     * }>
     */
    private array $cache = [];

    /**
     * Organisasi, unit, dan kode unit aktif milik pengguna, diverifikasi ulang
     * ke database oleh OrganizationContextService. Tidak pernah dari body request.
     *
     * @return array{organization_id:int,unit_id:int,unit_code:string,visible_unit_ids:int[]}
     */
    public function resolve(int $userId): array
    {
        if (isset($this->cache[$userId])) {
            return $this->cache[$userId];
        }

        $context = service('organizationAccessPolicy')->requireCurrentContext(true, $userId);

        if (!is_array($context)) {
            throw new BusinessRuleException(
                'Pilih organisasi aktif sebelum bertransaksi.'
            );
        }

        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);
        $unitCode = strtoupper(trim((string) ($context['unit']['code'] ?? '')));

        if ($organizationId < 1) {
            throw new BusinessRuleException(
                'Pilih organisasi aktif sebelum bertransaksi.'
            );
        }

        if ($unitId < 1 || $unitCode === '') {
            throw new BusinessRuleException(
                'Pilih unit atau cabang aktif sebelum bertransaksi.'
            );
        }

        $visible = [];

        foreach ($context['available_units'] ?? [] as $unit) {
            $visible[] = (int) $unit['id'];
        }

        if (!in_array($unitId, $visible, true)) {
            $visible[] = $unitId;
        }

        return $this->cache[$userId] = [
            'organization_id'  => $organizationId,
            'unit_id'          => $unitId,
            'unit_code'        => $unitCode,
            'visible_unit_ids' => $visible,
        ];
    }

    /**
     * Untuk keperluan test / request panjang yang perlu reset cache.
     */
    public function clear(?int $userId = null): void
    {
        if ($userId === null) {
            $this->cache = [];

            return;
        }

        unset($this->cache[$userId]);
    }
}
