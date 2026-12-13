<?php

declare(strict_types=1);

namespace Modules\Inventory\Services\Location;

use Config\Database;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use Modules\Core\Config\DatabaseConnect;
use Modules\Inventory\Services\Support\InventoryTenantContext;

class InventoryLocationService
{
    protected $db;

    private InventoryTenantContext $tenant;

    public function __construct()
    {
        $this->db = Database::connect(config(DatabaseConnect::class)->con);
        $this->tenant = new InventoryTenantContext();
    }

    public function getInventoryLocations(array $filters = []): array
    {
        $tenant = $this->tenant->current();
        $builder = $this->db->table('inventory_locations')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id']);

        if (array_key_exists('is_active', $filters)) {
            $builder->where('is_active', (int) (bool) $filters['is_active']);
        }

        return $builder->orderBy('is_default', 'DESC')
            ->orderBy('location_name', 'ASC')
            ->get()->getResultArray();
    }

    public function createInventoryLocation(array $data, int $userId): int
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('User tidak valid.');
        }

        $code = strtoupper(trim((string) ($data['location_code'] ?? '')));
        $name = trim((string) ($data['location_name'] ?? ''));
        $type = strtolower(trim((string) ($data['location_type'] ?? 'warehouse')));
        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;
        $isDefault = (bool) ($data['is_default'] ?? false);
        $rawNotes = $data['notes'] ?? null;
        if ($rawNotes !== null && !is_string($rawNotes)) {
            throw new InvalidArgumentException('Catatan lokasi harus berupa teks.');
        }
        $notes = trim((string) ($rawNotes ?? ''));

        if ($code === '' || strlen($code) > 40 || !preg_match('/^[A-Z0-9][A-Z0-9._-]*$/', $code)) {
            throw new InvalidArgumentException('Kode lokasi wajib diisi dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.');
        }
        if ($name === '' || mb_strlen($name) > 120) {
            throw new InvalidArgumentException('Nama lokasi wajib diisi maksimal 120 karakter.');
        }
        if (!in_array($type, ['warehouse', 'store', 'rack', 'transit', 'other'], true)) {
            throw new InvalidArgumentException('Jenis lokasi inventory tidak valid.');
        }
        if ($isDefault && !$isActive) {
            throw new InvalidArgumentException('Lokasi default harus dalam keadaan aktif.');
        }

        $tenant = $this->tenant->current();
        $this->db->transBegin();

        try {
            /* $existingDefault = $this->db->table('inventory_locations')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('is_default', 1)
                ->where('is_active', 1)
                ->countAllResults();
            if ($existingDefault === 0) {
                if (!$isActive) {
                    throw new InvalidArgumentException(
                        'Lokasi pertama pada unit harus aktif agar dapat menjadi lokasi default.'
                    );
                }
                $isDefault = true;
            } */

            // SESUDAH
            $existingDefaultRows = $this->db->query(
                'SELECT id FROM inventory_locations
                    WHERE organization_id = ?
                    AND organization_unit_id = ?
                    AND is_default = 1
                    AND is_active = 1
                    FOR UPDATE',
                [$tenant['organization_id'], $tenant['organization_unit_id']]
            )->getResultArray();

            if ($existingDefaultRows === []) {
                if (!$isActive) {
                    throw new InvalidArgumentException(
                        'Lokasi pertama pada unit harus aktif agar dapat menjadi lokasi default.'
                    );
                }
                $isDefault = true;
            }

            if ($isDefault) {
                $this->db->table('inventory_locations')
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->where('is_default', 1)
                    ->update(['is_default' => 0]);
            }

            $inserted = $this->db->table('inventory_locations')->insert([
                'organization_id' => $tenant['organization_id'],
                'organization_unit_id' => $tenant['organization_unit_id'],
                'location_code' => $code,
                'location_name' => $name,
                'location_type' => $type,
                'is_default' => $isDefault ? 1 : 0,
                'is_active' => $isActive ? 1 : 0,
                'notes' => $notes !== '' ? $notes : null,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            if (!$inserted) {
                throw new RuntimeException('Gagal membuat lokasi inventory.');
            }

            $id = (int) $this->db->insertID();
            if ($id < 1) {
                throw new RuntimeException('ID lokasi inventory tidak berhasil dibuat.');
            }

            if (!$this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan lokasi inventory.');
            }

            return $id;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}
