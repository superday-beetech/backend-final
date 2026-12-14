<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Support;

use CodeIgniter\Database\BaseConnection;
use Modules\Core\Exceptions\BusinessRuleException;
use RuntimeException;

/**
 * Generator nomor legacy & kode pelanggan.
 *
 * - legacySaleNumber(): pengganti SalesService::generateSaleNumber()
 *   (tetap @deprecated, tetap bypass reservasi, tetap pakai organisasi aktif).
 * - customerCode(): pengganti SalesService::generateCustomerCode().
 *
 * Body identik dengan method aslinya.
 */
final class NumberGenerator
{
    private const MAX_NUMBER_ATTEMPTS = 5;

    private BaseConnection $db;
    private SaleClock $clock;
    private BranchContextResolver $branchResolver;

    public function __construct(
        BaseConnection $db,
        SaleClock $clock,
        BranchContextResolver $branchResolver
    ) {
        $this->db = $db;
        $this->clock = $clock;
        $this->branchResolver = $branchResolver;
    }

    /**
     * @deprecated Mem-bypass sistem reservasi. Gunakan reserveSaleNumber().
     */
    public function legacySaleNumber(): string
    {
        // Legacy endpoint compatibility: tetap wajib memakai organisasi aktif.
        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
        if ($userId < 1) {
            throw new BusinessRuleException('User tidak terautentikasi.');
        }

        $branch = $this->branchResolver->resolve($userId);

        for ($attempt = 0; $attempt < self::MAX_NUMBER_ATTEMPTS; $attempt++) {
            $number = 'POS-'
                . $this->clock->now()->format('Ymd-His')
                . '-'
                . random_int(100000, 999999);

            $exists = $this->db->table('sales')
                ->where('organization_id', $branch['organization_id'])
                ->where('sale_number', $number)
                ->countAllResults() > 0;

            if (!$exists) {
                return $number;
            }
        }

        throw new RuntimeException(
            'Gagal membuat nomor penjualan unik.'
        );
    }

    public function customerCode(): string
    {
        for ($attempt = 0; $attempt < self::MAX_NUMBER_ATTEMPTS; $attempt++) {
            $code = 'TMP'
                . $this->clock->now()->format('ymd')
                . random_int(1000, 9999);

            $exists = $this->db->table('customers')
                ->where('code', $code)
                ->countAllResults() > 0;

            if (!$exists) {
                return $code;
            }
        }

        throw new RuntimeException(
            'Gagal membuat kode pelanggan unik.'
        );
    }
}
