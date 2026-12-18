<?php

declare(strict_types=1);

namespace Modules\Finance\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Modules\Core\Services\OrganizationContextService;
use RuntimeException;
use Throwable;

final class CashierShiftService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    private function tenant(int $userId): array
    {
        $context = (new OrganizationContextService())->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);
        if ($userId < 1 || $organizationId < 1 || $unitId < 1) {
            throw new RuntimeException('Pengguna dan unit organisasi aktif wajib tersedia.');
        }
        return ['organization_id' => $organizationId, 'organization_unit_id' => $unitId];
    }

    public function current(int $userId): ?array
    {
        $tenant = $this->tenant($userId);
        $row = $this->db->table('cashier_shifts')
            ->where($tenant)->where('cashier_user_id', $userId)->where('status', 'open')
            ->orderBy('id', 'DESC')->get()->getRowArray();
        if (!$row) return null;
        return $this->summary((int) $row['id'], $tenant);
    }

    public function open(array $data, int $userId): array
    {
        $tenant = $this->tenant($userId);
        $opening = $this->money($data['opening_cash'] ?? null, 'Saldo awal');
        $this->db->transBegin();
        try {
            $active = $this->db->table('cashier_shifts')->where($tenant)
                ->where('cashier_user_id', $userId)->where('status', 'open')
                ->orderBy('id', 'DESC')->get()->getRowArray();
            if ($active) throw new RuntimeException('Anda masih memiliki shift yang aktif.');
            $now = date('Y-m-d H:i:s');
            $number = 'SH-' . date('Ymd-His') . '-' . $userId;
            $this->db->table('cashier_shifts')->insert([
                ...$tenant, 'shift_number' => $number, 'cashier_user_id' => $userId,
                'opened_at' => $now, 'opening_cash' => $opening, 'status' => 'open',
                'opening_notes' => trim((string) ($data['notes'] ?? '')) ?: null,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $id = (int) $this->db->insertID();
            if ($id < 1) throw new RuntimeException('Gagal membuat sesi shift.');
            $this->db->table('cashier_shift_movements')->insert([
                ...$tenant, 'shift_id' => $id, 'movement_type' => 'opening',
                'category' => 'opening_balance', 'description' => 'Saldo awal shift',
                'amount' => $opening, 'payment_method' => 'cash',
                'created_by' => $userId, 'created_at' => $now,
            ]);
            if ($this->db->transStatus() === false) throw new RuntimeException('Gagal menyimpan pembukaan shift.');
            $this->db->transCommit();
            return $this->summary($id, $tenant);
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function movement(array $data, int $userId): array
    {
        $tenant = $this->tenant($userId);
        $type = (string) ($data['movement_type'] ?? '');
        if (!in_array($type, ['in', 'out'], true)) throw new RuntimeException('Jenis pergerakan kas tidak valid.');
        $amount = $this->money($data['amount'] ?? null, 'Nominal');
        if ($amount <= 0) throw new RuntimeException('Nominal harus lebih besar dari nol.');
        $method = (string) ($data['payment_method'] ?? 'cash');
        if ($method !== 'cash') throw new RuntimeException('Kasir hanya dapat mencatat pergerakan uang tunai di laci kas.');
        $shift = $this->db->table('cashier_shifts')->where($tenant)
            ->where('cashier_user_id', $userId)->where('status', 'open')
            ->orderBy('id', 'DESC')->get()->getRowArray();
        if (!$shift) throw new RuntimeException('Tidak ada shift aktif.');
        $now = date('Y-m-d H:i:s');
        $this->db->table('cashier_shift_movements')->insert([
            ...$tenant, 'shift_id' => (int) $shift['id'], 'movement_type' => $type,
            'category' => trim((string) ($data['category'] ?? 'general')) ?: 'general',
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'amount' => $amount, 'payment_method' => 'cash',
            'created_by' => $userId, 'created_at' => $now,
        ]);
        return $this->summary((int) $shift['id'], $tenant);
    }

    public function close(array $data, int $userId): array
    {
        $tenant = $this->tenant($userId);
        $counted = $this->money($data['counted_cash'] ?? null, 'Kas fisik');
        $this->db->transBegin();
        try {
            $shift = $this->db->table('cashier_shifts')->where($tenant)
                ->where('cashier_user_id', $userId)->where('status', 'open')
                ->orderBy('id', 'DESC')->get()->getRowArray();
            if (!$shift) throw new RuntimeException('Tidak ada shift aktif yang dapat ditutup.');
            $summary = $this->summary((int) $shift['id'], $tenant);
            $variance = round($counted - (float) $summary['expected_cash'], 2);
            $now = date('Y-m-d H:i:s');
            $this->db->table('cashier_shifts')->where('id', (int) $shift['id'])->where($tenant)->update([
                'expected_cash' => $summary['expected_cash'], 'counted_cash' => $counted,
                'variance' => $variance, 'status' => 'closed', 'closed_at' => $now,
                'closed_by' => $userId, 'closing_notes' => trim((string) ($data['notes'] ?? '')) ?: null,
                'updated_at' => $now,
            ]);
            if ($this->db->transStatus() === false) throw new RuntimeException('Gagal menutup shift.');
            $this->db->transCommit();
            return $this->summary((int) $shift['id'], $tenant);
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function history(array $filters, int $userId): array
    {
        $tenant = $this->tenant($userId);
        $builder = $this->db->table('cashier_shifts s')
            ->select('s.*, u.username AS cashier_username')
            ->join('users u', 'u.id = s.cashier_user_id', 'left')
            ->where('s.organization_id', $tenant['organization_id'])
            ->where('s.organization_unit_id', $tenant['organization_unit_id']);
        if (!empty($filters['date_from'])) $builder->where('s.opened_at >=', $filters['date_from'] . ' 00:00:00');
        if (!empty($filters['date_to'])) $builder->where('s.opened_at <=', $filters['date_to'] . ' 23:59:59');
        if (!empty($filters['cashier_user_id'])) $builder->where('s.cashier_user_id', (int) $filters['cashier_user_id']);
        $rows = $builder->orderBy('s.opened_at', 'DESC')->limit(200)->get()->getResultArray();
        return array_map(fn(array $row): array => $this->summary((int) $row['id'], $tenant, $row), $rows);
    }

    private function summary(int $shiftId, array $tenant, ?array $base = null): array
    {
        $shift = $base ?? $this->db->table('cashier_shifts')->where('id', $shiftId)->where($tenant)->get()->getRowArray();
        if (!$shift) throw new RuntimeException('Shift tidak ditemukan.');
        $movementRows = $this->db->table('cashier_shift_movements')
            ->select("movement_type, COALESCE(SUM(amount),0) AS total", false)
            ->where('shift_id', $shiftId)->where($tenant)->groupBy('movement_type')->get()->getResultArray();
        $movements = [];
        foreach ($movementRows as $row) $movements[$row['movement_type']] = (float) $row['total'];
        $cashRows = $this->db->table('cash_transactions')
            ->select("transaction_type, COALESCE(SUM(amount),0) AS total", false)
            ->where('cashier_shift_id', $shiftId)->where($tenant)->where('payment_method', 'cash')
            ->groupBy('transaction_type')->get()->getResultArray();
        $cash = ['in' => 0.0, 'out' => 0.0];
        foreach ($cashRows as $row) $cash[$row['transaction_type']] = (float) $row['total'];
        $opening = (float) $shift['opening_cash'];
        $expected = round($opening + $cash['in'] - $cash['out']
            + (float) ($movements['in'] ?? 0) - (float) ($movements['out'] ?? 0), 2);
        return [
            ...$shift,
            'cash_sales_in' => round($cash['in'], 2),
            'cash_expenses_out' => round($cash['out'], 2),
            'manual_cash_in' => round((float) ($movements['in'] ?? 0), 2),
            'manual_cash_out' => round((float) ($movements['out'] ?? 0), 2),
            'expected_cash' => $expected,
            'counted_cash' => isset($shift['counted_cash']) ? (float) $shift['counted_cash'] : null,
            'variance' => isset($shift['variance']) ? (float) $shift['variance'] : null,
        ];
    }

    private function money(mixed $value, string $label): float
    {
        if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0) {
            throw new RuntimeException($label . ' tidak valid.');
        }
        return round((float) $value, 2);
    }
}
