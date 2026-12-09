<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Config\Database;
use Modules\Core\Models\OrganizationUnitTypeModel;
use RuntimeException;

final class OrganizationUnitTypeService
{
    private $db;
    private OrganizationUnitTypeModel $model;
    private OrganizationService $organizations;

    public function __construct(
        ?OrganizationUnitTypeModel $model = null,
        ?OrganizationService $organizations = null
    ) {
        $this->db = Database::connect();
        $this->model = $model ?? new OrganizationUnitTypeModel($this->db);
        $this->organizations = $organizations ?? new OrganizationService();
    }

    public function listForOrganization(int $userId, int $organizationId, bool $includeInactive = false): array
    {
        if (! $this->organizations->userCanAccess($userId, $organizationId)) {
            throw new RuntimeException('Akses organisasi tidak tersedia.');
        }

        $builder = $this->db->table('core_organization_unit_types')
            ->where('deleted_at', null)
            ->groupStart()
                ->where('organization_id', null)
                ->orWhere('organization_id', $organizationId)
            ->groupEnd();

        if (! $includeInactive) {
            $builder->where('status', 'active');
        }

        return $builder->orderBy('sort_order', 'ASC')
            ->orderBy('name', 'ASC')
            ->get()->getResultArray();
    }

    public function create(int $userId, int $organizationId, array $input): array
    {
        $this->assertCanManage($userId, $organizationId);
        $data = $this->normalize($input, true);

        $exists = $this->db->table('core_organization_unit_types')
            ->where('code', $data['code'])
            ->where('deleted_at', null)
            ->groupStart()
                ->where('organization_id', null)
                ->orWhere('organization_id', $organizationId)
            ->groupEnd()->countAllResults();

        if ($exists > 0) {
            throw new RuntimeException('Kode jenis unit sudah digunakan pada katalog sistem atau organisasi ini.');
        }

        $id = $this->model->insert([
            'organization_id' => $organizationId,
            ...$data,
            'is_system' => 0,
            'status' => 'active',
        ], true);

        if ($id === false) {
            throw new RuntimeException('Gagal membuat jenis unit.');
        }

        return $this->findCustom($organizationId, (int) $id)
            ?? throw new RuntimeException('Jenis unit gagal dibaca setelah dibuat.');
    }

    public function update(int $userId, int $organizationId, int $id, array $input): array
    {
        $this->assertCanManage($userId, $organizationId);
        $current = $this->findCustom($organizationId, $id);

        if ($current === null) {
            throw new RuntimeException('Jenis unit organisasi tidak ditemukan.');
        }

        $data = $this->normalize($input, false);
        if (isset($data['code']) && $data['code'] !== $current['code']) {
            $used = $this->db->table('core_organization_units')
                ->where('organization_id', $organizationId)
                ->where('unit_type', $current['code'])
                ->where('deleted_at', null)->countAllResults();

            if ($used > 0) {
                throw new RuntimeException('Kode tidak dapat diubah karena masih digunakan oleh unit organisasi.');
            }

            $duplicate = $this->db->table('core_organization_unit_types')
                ->where('code', $data['code'])
                ->where('deleted_at', null)
                ->groupStart()
                    ->where('organization_id', null)
                    ->orWhere('organization_id', $organizationId)
                ->groupEnd()->countAllResults();

            if ($duplicate > 0) {
                throw new RuntimeException('Kode jenis unit sudah digunakan.');
            }
        }

        if ($this->model->update($id, $data) === false) {
            throw new RuntimeException('Gagal memperbarui jenis unit.');
        }

        return $this->findCustom($organizationId, $id)
            ?? throw new RuntimeException('Jenis unit tidak ditemukan setelah diperbarui.');
    }

    public function deactivate(int $userId, int $organizationId, int $id): bool
    {
        $this->assertCanManage($userId, $organizationId);
        $current = $this->findCustom($organizationId, $id);

        if ($current === null) {
            throw new RuntimeException('Jenis unit organisasi tidak ditemukan.');
        }

        $used = $this->db->table('core_organization_units')
            ->where('organization_id', $organizationId)
            ->where('unit_type', $current['code'])
            ->where('deleted_at', null)->countAllResults();

        if ($used > 0) {
            throw new RuntimeException('Jenis unit masih digunakan. Pindahkan unit terkait ke jenis lain sebelum menonaktifkannya.');
        }

        return $this->model->update($id, ['status' => 'inactive']) !== false;
    }

    public function activate(int $userId, int $organizationId, int $id): bool
    {
        $this->assertCanManage($userId, $organizationId);
        $current = $this->findCustom($organizationId, $id);

        if ($current === null) {
            throw new RuntimeException('Jenis unit organisasi tidak ditemukan.');
        }

        return $this->model->update($id, ['status' => 'active']) !== false;
    }

    public function findCustom(int $organizationId, int $id): ?array
    {
        return $this->model->where('id', $id)
            ->where('organization_id', $organizationId)
            ->where('is_system', 0)
            ->first();
    }

    public function isAvailable(int $organizationId, string $code): bool
    {
        return $this->db->table('core_organization_unit_types')
            ->where('code', $code)
            ->where('status', 'active')
            ->where('deleted_at', null)
            ->groupStart()
                ->where('organization_id', null)
                ->orWhere('organization_id', $organizationId)
            ->groupEnd()->countAllResults() > 0;
    }

    private function assertCanManage(int $userId, int $organizationId): void
    {
        if (! $this->organizations->userCanManage($userId, $organizationId)) {
            throw new RuntimeException('Tidak memiliki kewenangan mengelola jenis unit organisasi.');
        }
    }

    private function normalize(array $input, bool $creating): array
    {
        $allowed = ['code', 'name', 'description', 'sort_order'];
        $data = array_intersect_key($input, array_flip($allowed));

        foreach (['code', 'name', 'description'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null) {
                if (! is_string($data[$field])) {
                    throw new RuntimeException("Format {$field} tidak valid.");
                }
                $data[$field] = trim($data[$field]);
            }
        }

        if ($creating || array_key_exists('code', $data)) {
            $code = strtolower((string) ($data['code'] ?? ''));
            if ($code === '' || strlen($code) > 50 || ! preg_match('/^[a-z][a-z0-9_]*$/', $code)) {
                throw new RuntimeException('Kode harus diawali huruf kecil dan hanya berisi huruf kecil, angka, atau underscore.');
            }
            $data['code'] = $code;
        }

        if ($creating || array_key_exists('name', $data)) {
            if (($data['name'] ?? '') === '' || strlen($data['name']) > 100) {
                throw new RuntimeException('Nama jenis unit wajib diisi, maksimal 100 karakter.');
            }
        }

        if (isset($data['description']) && strlen($data['description']) > 255) {
            throw new RuntimeException('Deskripsi maksimal 255 karakter.');
        }

        if (array_key_exists('sort_order', $data)) {
            if (filter_var($data['sort_order'], FILTER_VALIDATE_INT) === false || (int) $data['sort_order'] < 0 || (int) $data['sort_order'] > 65535) {
                throw new RuntimeException('Urutan jenis unit tidak valid.');
            }
            $data['sort_order'] = (int) $data['sort_order'];
        }

        if ($data === []) {
            throw new RuntimeException('Tidak ada data jenis unit yang diperbarui.');
        }

        return $data;
    }
}
