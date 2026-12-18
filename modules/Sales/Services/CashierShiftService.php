<?php

declare(strict_types=1);

namespace Modules\Sales\Services;

use Config\Database;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Services\OrganizationContextService;
use RuntimeException;
use Throwable;

final class CashierShiftService
{
    private $db;

    public function __construct()
    {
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
        $this->db->transBegin();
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
            $this->db->transCommit();
            return $this->get($id, $userId);
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function close(array $data, int $userId): array
    {
        $tenant = $this->tenant($userId);
        $shiftId = (int) ($data['shift_id'] ?? 0);
        if ($shiftId < 1) {
            throw new RuntimeException('Shift yang akan ditutup tidak valid.');
        }
        $countedCash = $this->money($data['closing_cash'] ?? null, 'Kas aktual', true);
        $this->db->transBegin();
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
            $this->db->transCommit();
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
        $dailySales = $this->db->query(
            "SELECT DATE(sale_date) AS report_date, COUNT(*) AS transaction_count,
                    COALESCE(SUM(total_amount), 0) AS sales_total,
                    COALESCE(SUM(paid_amount), 0) AS paid_total,
                    COALESCE(SUM(total_amount - paid_amount), 0) AS receivable_total
             FROM sales
             WHERE organization_id = ? AND organization_unit_id = ?
               AND cashier_shift_id IS NOT NULL AND status = 'posted'
               AND sale_date >= ? AND sale_date <= ?
             GROUP BY DATE(sale_date) ORDER BY report_date",
            [$tenant['organization_id'], $tenant['organization_unit_id'], $from . ' 00:00:00', $to . ' 23:59:59']
        )->getResultArray();
        $dailyStock = $this->db->query(
            "SELECT DATE(movement_date) AS report_date,
                    COALESCE(SUM(quantity_in), 0) AS quantity_in,
                    COALESCE(SUM(quantity_out), 0) AS quantity_out,
                    COALESCE(SUM(quantity_in - quantity_out), 0) AS net_quantity
             FROM stock_movements
             WHERE organization_id = ? AND organization_unit_id = ?
               AND movement_date >= ? AND movement_date <= ?
             GROUP BY DATE(movement_date) ORDER BY report_date",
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

    public function movement(array $data, int $userId): array
    {
        $tenant = $this->tenant($userId);
        $this->db->transBegin();
        try {
            $shift = $this->requireActive($userId, (int) ($data['shift_id'] ?? 0));
            $type = (string) ($data['transaction_type'] ?? '');
            $method = (string) ($data['payment_method'] ?? '');
            if (!in_array($type, ['in', 'out'], true) || !in_array($method, ['cash', 'transfer', 'qris', 'debit', 'credit', 'other'], true)) {
                throw new RuntimeException('Jenis atau metode pergerakan kas tidak valid.');
            }
            $amount = $this->money($data['amount'] ?? null, 'Nominal', false);
            $description = trim((string) ($data['description'] ?? ''));
            if ($description === '') {
                throw new RuntimeException('Keterangan wajib diisi.');
            }
            $now = date('Y-m-d H:i:s');
            $number = 'CSM-' . date('YmdHis') . '-' . random_int(100, 999);
            $this->db->table('cash_transactions')->insert([
                'transaction_number' => $number, 'transaction_date' => $now,
                'transaction_type' => $type, 'reference_type' => 'cashier_shift_movement',
                'reference_id' => (int) $shift['id'], 'organization_id' => $tenant['organization_id'],
                'organization_unit_id' => $tenant['organization_unit_id'], 'cashier_shift_id' => (int) $shift['id'],
                'description' => $description, 'amount' => $amount, 'payment_method' => $method,
                'created_by' => $userId, 'created_at' => $now,
            ]);
            $this->db->transCommit();
            return $this->get((int) $shift['id'], $userId);
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function details(int $shiftId): array
    {
        $sales = $this->db->table('sales')
            ->select('COUNT(*) AS transaction_count, COALESCE(SUM(total_amount), 0) AS sales_total, COALESCE(SUM(paid_amount), 0) AS paid_total', false)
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
                'paid_total' => (float) ($sales['paid_total'] ?? 0),
                'receivable_total' => round((float) ($sales['sales_total'] ?? 0) - (float) ($sales['paid_total'] ?? 0), 2),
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
