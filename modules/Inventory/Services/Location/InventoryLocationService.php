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
        $builder = $this->db->table('inventory_locations l')
            ->select('l.*, parent.location_code AS parent_location_code, parent.location_name AS parent_location_name')
            ->join(
                'inventory_locations parent',
                'parent.id = l.parent_location_id'
                    . ' AND parent.organization_id = l.organization_id'
                    . ' AND parent.organization_unit_id = l.organization_unit_id',
                'left',
                false
            )
            ->where('l.organization_id', $tenant['organization_id'])
            ->where('l.organization_unit_id', $tenant['organization_unit_id']);

        if (array_key_exists('is_active', $filters)) {
            $builder->where('l.is_active', (int) (bool) $filters['is_active']);
        }

        return $builder->orderBy('l.is_default', 'DESC')
            ->orderBy('l.parent_location_id', 'ASC')
            ->orderBy('l.location_name', 'ASC')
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
        if (!in_array($type, ['warehouse', 'zone', 'aisle', 'rack', 'bin', 'store', 'transit', 'other'], true)) {
            throw new InvalidArgumentException('Jenis lokasi inventory tidak valid.');
        }
        if ($isDefault && !$isActive) {
            throw new InvalidArgumentException('Lokasi default harus dalam keadaan aktif.');
        }

        $parentLocationId = isset($data['parent_location_id']) && $data['parent_location_id'] !== ''
            ? (int) $data['parent_location_id']
            : null;
        if ($parentLocationId !== null && $parentLocationId < 1) {
            throw new InvalidArgumentException('Induk lokasi tidak valid.');
        }
        $rootTypes = ['warehouse', 'store', 'transit'];
        $parentTypes = [
            'zone' => ['warehouse'],
            'aisle' => ['zone'],
            'rack' => ['warehouse', 'zone', 'aisle'],
            'bin' => ['rack'],
            'other' => ['warehouse', 'store', 'zone', 'aisle', 'rack', 'bin'],
        ];
        if (in_array($type, ['zone', 'aisle', 'rack', 'bin'], true) && $parentLocationId === null) {
            throw new InvalidArgumentException('Zona, lorong, rak, dan bin wajib memiliki lokasi induk.');
        }
        if (in_array($type, $rootTypes, true) && $parentLocationId !== null) {
            throw new InvalidArgumentException('Gudang, toko, dan lokasi transit harus menjadi lokasi tingkat atas.');
        }

        $tenant = $this->tenant->current();
        if ($parentLocationId !== null) {
            $parent = $this->db->table('inventory_locations')
                ->select('id, location_type')
                ->where('id', $parentLocationId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('is_active', 1)
                ->get()->getRowArray();
            if ($parent === null || !in_array($parent['location_type'], $parentTypes[$type] ?? [], true)) {
                throw new InvalidArgumentException('Jenis lokasi induk tidak sesuai atau bukan milik tenant aktif.');
            }
        }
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
                'parent_location_id' => $parentLocationId,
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
