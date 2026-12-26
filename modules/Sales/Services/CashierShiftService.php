<?php

declare(strict_types=1);

namespace Modules\Sales\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Exceptions\Exceptions\ConflictException;
use Modules\Core\Services\OrganizationContextService;
use RuntimeException;
use Throwable;

final class CashierShiftService
{
    private $db;

    public function __construct(?BaseConnection $connection = null)
    {
        if ($connection !== null) {
            $this->db = $connection;
            return;
        }

        $config = config(DatabaseConnect::class);
        $this->db = Database::connect($config->con);
    }

    private function tenant(int $userId): array
    {
        if ($userId < 1) {
            throw new RuntimeException('Pengguna tidak terautentikasi.');
        }
        $context = (new OrganizationContextService())->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);
        if ($organizationId < 1 || $unitId < 1) {
            throw new RuntimeException('Konteks organisasi dan unit aktif wajib dipilih.');
        }
        return ['organization_id' => $organizationId, 'organization_unit_id' => $unitId,
            'unit_code' => strtoupper((string) ($context['unit']['code'] ?? 'UNIT'))];
    }

    public function current(int $userId): ?array
    {
        $tenant = $this->tenant($userId);
        return $this->db->table('cashier_shifts')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('cashier_user_id', $userId)
            ->where('status', 'open')
            ->get()->getRowArray() ?: null;
    }

    public function requireActive(int $userId, ?int $shiftId = null): array
    {
        $tenant = $this->tenant($userId);
        $shift = $this->db->query(
            'SELECT * FROM cashier_shifts WHERE organization_id = ? AND organization_unit_id = ? AND cashier_user_id = ? AND status = ?'
                . (($shiftId !== null && $shiftId > 0) ? ' AND id = ?' : '')
                . ' FOR UPDATE',
            ($shiftId !== null && $shiftId > 0)
                ? [$tenant['organization_id'], $tenant['organization_unit_id'], $userId, 'open', $shiftId]
                : [$tenant['organization_id'], $tenant['organization_unit_id'], $userId, 'open']
        )->getRowArray();
        if (!$shift) {
            throw new RuntimeException('Kasir belum membuka shift aktif atau shift tidak sesuai. Buka shift terlebih dahulu.');
        }
        return $shift;
    }

    public function open(array $data, int $userId): array
    {
        $tenant = $this->tenant($userId);
        $openingCash = $this->money($data['opening_cash'] ?? null, 'Saldo awal kas', true);
        $now = date('Y-m-d H:i:s');
        $shiftNumber = sprintf('SH-%s-%s-%05d', $tenant['unit_code'], date('Ymd'), random_int(1, 99999));
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi pembukaan shift.');
        }
        try {
            if ($this->current($userId)) {
                throw new RuntimeException('Kasir masih memiliki shift yang terbuka.');
            }
            $this->db->table('cashier_shifts')->insert([
                'organization_id' => $tenant['organization_id'],
                'organization_unit_id' => $tenant['organization_unit_id'],
                'cashier_user_id' => $userId,
                'shift_number' => $shiftNumber,
                'status' => 'open',
                'opened_at' => $now,
                'opening_cash' => $openingCash,
                'opening_note' => $this->nullableText($data['opening_note'] ?? null),
                'opened_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $id = (int) $this->db->insertID();
            if ($id < 1) {
                throw new RuntimeException('Shift gagal dibuat.');
            }
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Transaksi pembukaan shift mengalami kegagalan.');
            }
            if (!$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan pembukaan shift.');
            }
            return $this->get($id, $userId);
        } catch (Throwable $e) {
            $this->db->transRollback();
            if ($this->isDuplicateKeyError($e)) {
                throw new ConflictException(
                    'Shift aktif sudah dibuka pada kasir ini atau nomor shift bertabrakan. Muat ulang status shift sebelum mencoba kembali.',
                    0,
                    $e
                );
            }
            throw $e;
        }
    }

    private function isDuplicateKeyError(Throwable $error): bool
    {
        for ($current = $error; $current !== null; $current = $current->getPrevious()) {
            if ((int) $current->getCode() === 1062) {
                return true;
            }

            $message = strtolower($current->getMessage());
            if (
                str_contains($message, 'duplicate entry')
                || str_contains($message, 'duplicate key')
                || str_contains($message, 'uq_cashier_active_shift')
                || str_contains($message, 'uq_cashier_shift_number')
            ) {
                return true;
            }
        }

        return false;
    }

    public function close(array $data, int $userId): array
    {
        $tenant = $this->tenant($userId);
        $shiftId = (int) ($data['shift_id'] ?? 0);
        if ($shiftId < 1) {
            throw new RuntimeException('Shift yang akan ditutup tidak valid.');
        }
        $countedCash = $this->money($data['closing_cash'] ?? null, 'Kas aktual', true);
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi penutupan shift.');
        }
        try {
            $shift = $this->db->query(
                'SELECT * FROM cashier_shifts WHERE id = ? AND organization_id = ? AND organization_unit_id = ? AND cashier_user_id = ? AND status = ? FOR UPDATE',
                [$shiftId, $tenant['organization_id'], $tenant['organization_unit_id'], $userId, 'open']
            )->getRowArray();
            if (!$shift) {
                throw new RuntimeException('Shift aktif tidak ditemukan atau sudah ditutup.');
            }
            $totals = $this->totals($shiftId);
            $expectedCash = round((float) $shift['opening_cash'] + $totals['cash_in'] - $totals['cash_out'], 2);
            $difference = round($countedCash - $expectedCash, 2);
            $now = date('Y-m-d H:i:s');
            $updated = $this->db->table('cashier_shifts')->where('id', $shiftId)->where('status', 'open')->update([
                'status' => 'closed',
                'closed_at' => $now,
                'closing_cash' => $countedCash,
                'expected_cash' => $expectedCash,
                'cash_difference' => $difference,
                'total_cash_in' => $totals['cash_in'],
                'total_cash_out' => $totals['cash_out'],
                'total_non_cash_in' => $totals['non_cash_in'],
                'total_non_cash_out' => $totals['non_cash_out'],
                'closing_note' => $this->nullableText($data['closing_note'] ?? null),
                'closed_by' => $userId,
                'updated_at' => $now,
            ]);
            if (!$updated || $this->db->affectedRows() !== 1) {
                throw new RuntimeException('Shift gagal ditutup.');
            }
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Transaksi penutupan shift mengalami kegagalan.');
            }
            if (!$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan penutupan shift.');
            }
            return $this->get($shiftId, $userId);
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function get(int $shiftId, int $userId): array
    {
        $tenant = $this->tenant($userId);
        $shift = $this->db->table('cashier_shifts')
            ->where('id', $shiftId)->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('cashier_user_id', $userId)->get()->getRowArray();
        if (!$shift) {
            throw new RuntimeException('Shift tidak ditemukan.');
        }
        $shift['totals'] = $this->totals($shiftId);
        $shift = array_merge($shift, $this->details($shiftId));
        $shift['expected_cash_live'] = round((float) $shift['opening_cash'] + $shift['totals']['cash_in'] - $shift['totals']['cash_out'], 2);
        return $shift;
    }

    public function report(array $filters, int $userId): array
    {
        $tenant = $this->tenant($userId);
        $from = trim((string) ($filters['date_from'] ?? date('Y-m-d')));
        $to = trim((string) ($filters['date_to'] ?? date('Y-m-d')));
        foreach ([$from, $to] as $date) {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                throw new RuntimeException('Rentang tanggal laporan harus YYYY-MM-DD.');
            }
        }
        if ($from > $to) {
            throw new RuntimeException('Tanggal awal tidak boleh melebihi tanggal akhir.');
        }
        $rows = $this->db->table('cashier_shifts')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('opened_at >=', $from . ' 00:00:00')
            ->where('opened_at <=', $to . ' 23:59:59')
            ->orderBy('opened_at', 'DESC')->get()->getResultArray();
        foreach ($rows as &$row) {
            $row['totals'] = $this->totals((int) $row['id']);
            $row = array_merge($row, $this->details((int) $row['id']));
            $row['expected_cash_live'] = round((float) $row['opening_cash'] + $row['totals']['cash_in'] - $row['totals']['cash_out'], 2);
        }
        unset($row);
        $salesByDate = $this->db->query(
            "SELECT DATE(sale_date) AS report_date, COUNT(*) AS transaction_count,
                    COALESCE(SUM(total_amount), 0) AS sales_total,
                    COALESCE(SUM(GREATEST(total_amount - paid_amount, 0)), 0) AS receivable_total
             FROM sales
             WHERE organization_id = ? AND organization_unit_id = ?
               AND cashier_shift_id IS NOT NULL AND status = 'posted'
               AND sale_date >= ? AND sale_date <= ?
             GROUP BY DATE(sale_date) ORDER BY report_date",
            [$tenant['organization_id'], $tenant['organization_unit_id'], $from . ' 00:00:00', $to . ' 23:59:59']
        )->getResultArray();
        $cashInByDate = $this->db->query(
            "SELECT DATE(transaction_date) AS report_date,
                    COALESCE(SUM(CASE WHEN payment_method = 'cash' THEN amount ELSE 0 END), 0) AS cash_in_total,
                    COALESCE(SUM(CASE WHEN payment_method <> 'cash' THEN amount ELSE 0 END), 0) AS non_cash_in_total
             FROM cash_transactions
             WHERE organization_id = ? AND organization_unit_id = ?
               AND cashier_shift_id IS NOT NULL AND transaction_type = 'in'
               AND transaction_date >= ? AND transaction_date <= ?
             GROUP BY DATE(transaction_date) ORDER BY report_date",
            [$tenant['organization_id'], $tenant['organization_unit_id'], $from . ' 00:00:00', $to . ' 23:59:59']
        )->getResultArray();
        $dailySalesMap = [];
        foreach ($salesByDate as $row) {
            $date = (string) $row['report_date'];
            $dailySalesMap[$date] = [
                'report_date' => $date,
                'transaction_count' => (int) $row['transaction_count'],
                'sales_total' => (float) $row['sales_total'],
                'cash_in_total' => 0.0,
                'non_cash_in_total' => 0.0,
                'receivable_total' => (float) $row['receivable_total'],
            ];
        }
        foreach ($cashInByDate as $row) {
            $date = (string) $row['report_date'];
            if (!isset($dailySalesMap[$date])) {
                $dailySalesMap[$date] = [
                    'report_date' => $date,
                    'transaction_count' => 0,
                    'sales_total' => 0.0,
                    'cash_in_total' => 0.0,
                    'non_cash_in_total' => 0.0,
                    'receivable_total' => 0.0,
                ];
            }
            $dailySalesMap[$date]['cash_in_total'] = (float) $row['cash_in_total'];
            $dailySalesMap[$date]['non_cash_in_total'] = (float) $row['non_cash_in_total'];
        }
        ksort($dailySalesMap);
        $dailySales = array_values($dailySalesMap);
        $dailyStock = $this->db->query(
            "SELECT DATE(sm.movement_date) AS report_date,
                    sm.product_id, p.sku, p.name AS product_name,
                    u.abbreviation AS unit,
                    COALESCE(SUM(sm.quantity_in), 0) AS quantity_in,
                    COALESCE(SUM(sm.quantity_out), 0) AS quantity_out,
                    COALESCE(SUM(sm.quantity_in - sm.quantity_out), 0) AS net_quantity
             FROM stock_movements sm
             INNER JOIN products p ON p.id = sm.product_id
             LEFT JOIN units u ON u.id = p.unit_id
             WHERE sm.organization_id = ? AND sm.organization_unit_id = ?
               AND sm.movement_date >= ? AND sm.movement_date <= ?
             GROUP BY DATE(sm.movement_date), sm.product_id, p.sku, p.name, u.abbreviation
             ORDER BY report_date, p.name",
            [$tenant['organization_id'], $tenant['organization_unit_id'], $from . ' 00:00:00', $to . ' 23:59:59']
        )->getResultArray();
        return [
            'items' => $rows,
            'daily_sales' => $dailySales,
            'daily_stock_movements' => $dailyStock,
            'date_from' => $from,
            'date_to' => $to,
            'total' => count($rows),
        ];
    }

    private function details(int $shiftId): array
    {
        $sales = $this->db->table('sales')
            ->select('COUNT(*) AS transaction_count, COALESCE(SUM(total_amount), 0) AS sales_total', false)
            ->where('cashier_shift_id', $shiftId)
            ->where('status', 'posted')
            ->get()->getRowArray() ?: [];
        $expenses = $this->db->table('expenses')
            ->where('cashier_shift_id', $shiftId)
            ->orderBy('expense_date', 'DESC')
            ->orderBy('id', 'DESC')
            ->get()->getResultArray();

        return [
            'sales_summary' => [
                'transaction_count' => (int) ($sales['transaction_count'] ?? 0),
                'sales_total' => (float) ($sales['sales_total'] ?? 0),
            ],
            'expenses' => $expenses,
        ];
    }

    private function totals(int $shiftId): array
    {
        $rows = $this->db->table('cash_transactions')
            ->select('transaction_type, payment_method, SUM(amount) AS total', false)
            ->where('cashier_shift_id', $shiftId)->groupBy(['transaction_type', 'payment_method'])
            ->get()->getResultArray();
        $totals = ['cash_in' => 0.0, 'cash_out' => 0.0, 'non_cash_in' => 0.0, 'non_cash_out' => 0.0];
        foreach ($rows as $row) {
            $key = $row['payment_method'] === 'cash'
                ? ($row['transaction_type'] === 'in' ? 'cash_in' : 'cash_out')
                : ($row['transaction_type'] === 'in' ? 'non_cash_in' : 'non_cash_out');
            $totals[$key] += (float) $row['total'];
        }
        foreach ($totals as &$value) $value = round($value, 2);
        unset($value);
        return $totals;
    }

    private function money(mixed $value, string $label, bool $allowZero): float
    {
        if (!is_scalar($value) || is_bool($value) || !is_numeric((string) $value)) {
            throw new RuntimeException($label . ' tidak valid.');
        }
        $amount = round((float) $value, 2);
        if (!is_finite($amount) || ($allowZero ? $amount < 0 : $amount <= 0)) {
            throw new RuntimeException($label . ' tidak valid.');
        }
        return $amount;
    }

    private function nullableText(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));
        return $text === '' ? null : mb_substr($text, 0, 500);
    }
}
