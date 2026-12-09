<?php

declare(strict_types=1);

namespace Modules\Master\Controllers\API\V1;

use App\Core\ApiController;
use Modules\Core\Services\OrganizationContextService;
use RuntimeException;
use Throwable;

final class CustomerTypeApiController extends ApiController
{
    private $db;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->db = db_connect('apps');
    }

    private function tenant(): array
    {
        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
        if ($userId < 1) {
            throw new RuntimeException('User tidak terautentikasi.');
        }
        $context = (new OrganizationContextService())->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        if ($organizationId < 1) {
            throw new RuntimeException('Konteks organisasi aktif wajib dipilih.');
        }
        return ['organization_id' => $organizationId, 'user_id' => $userId];
    }

    private function assertManager(): void
    {
        $user = auth()->user();
        if (!$user || !$user->inGroup('superadmin', 'admin')) {
            throw new RuntimeException('Hanya admin yang dapat mengelola jenis customer.');
        }
    }

    public function index()
    {
        try {
            $tenant = $this->tenant();
            $includeInactive = (string) ($this->request->getGet('include_inactive') ?? '0') === '1';
            $builder = $this->db->table('customer_types')
                ->groupStart()
                    ->where('organization_id', null)
                    ->orWhere('organization_id', $tenant['organization_id'])
                ->groupEnd();

            if (!$includeInactive) {
                $builder->where('is_active', 1);
            }

            $items = $builder->orderBy('is_system', 'DESC')
                ->orderBy('name', 'ASC')->get()->getResultArray();
            $canManage = (bool) (auth()->user()?->inGroup('superadmin', 'admin') ?? false);
            foreach ($items as &$item) {
                $item['can_manage'] = $canManage;
            }
            unset($item);

            return $this->apiOk($items, 'Daftar jenis customer berhasil diambil.');
        } catch (Throwable $e) {
            log_message('error', '[CustomerTypeApiController::index] ' . $e->getMessage());
            return $this->apiFail('Gagal mengambil jenis customer.', 500);
        }
    }

    public function create()
    {
        try {
            $tenant = $this->tenant();
            $this->assertManager();
            $data = $this->getRequestData();
            $name = trim((string) ($data['name'] ?? ''));
            $code = strtoupper(trim((string) ($data['code'] ?? '')));

            if ($name === '' || mb_strlen($name) > 100) {
                return $this->apiFail('Nama jenis customer wajib diisi (maksimal 100 karakter).', 422);
            }
            if ($code === '') {
                $code = strtoupper(trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $name), '_'));
            }
            if ($code === '' || strlen($code) > 40 || preg_match('/^[A-Z0-9_]+$/', $code) !== 1) {
                return $this->apiFail('Kode jenis customer tidak valid.', 422);
            }

            $duplicateBuilder = $this->db->table('customer_types')
                ->groupStart()
                    ->where('organization_id', null)
                    ->orWhere('organization_id', $tenant['organization_id'])
                ->groupEnd()
                ->groupStart()->where('code', $code)->orWhere('name', $name)->groupEnd();
            $duplicate = $duplicateBuilder->countAllResults();
            if ($duplicate > 0) {
                return $this->apiFail('Kode atau nama jenis customer sudah digunakan.', 409);
            }

            $this->db->table('customer_types')->insert([
                'organization_id' => $tenant['organization_id'],
                'code' => $code,
                'name' => $name,
                'description' => trim((string) ($data['description'] ?? '')) ?: null,
                'is_system' => 0,
                'is_active' => 1,
                'created_by' => $tenant['user_id'],
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            return $this->apiOk(
                $this->db->table('customer_types')->where('id', $this->db->insertID())->get()->getRowArray(),
                'Jenis customer berhasil ditambahkan.',
                201
            );
        } catch (Throwable $e) {
            log_message('error', '[CustomerTypeApiController::create] ' . $e->getMessage());
            return $this->apiFail($e->getMessage(), str_contains($e->getMessage(), 'Hanya admin') ? 403 : 500);
        }
    }

    public function update($id = null)
    {
        try {
            $tenant = $this->tenant();
            $this->assertManager();
            $id = (int) $id;
            $type = $this->db->table('customer_types')
                ->where('id', $id)->where('organization_id', $tenant['organization_id'])
                ->get()->getRowArray();
            if (!$type) {
                return $this->apiFail('Jenis customer tidak ditemukan atau bukan milik organisasi ini.', 404);
            }

            $data = $this->getRequestData();
            $update = [];
            if (array_key_exists('name', $data)) {
                $name = trim((string) $data['name']);
                if ($name === '' || mb_strlen($name) > 100) {
                    return $this->apiFail('Nama jenis customer tidak valid.', 422);
                }
                $update['name'] = $name;
            }
            if (array_key_exists('description', $data)) {
                $update['description'] = trim((string) $data['description']) ?: null;
            }
            if (array_key_exists('is_active', $data)) {
                if (!in_array((string) $data['is_active'], ['0', '1'], true)) {
                    return $this->apiFail('Status aktif tidak valid.', 422);
                }
                $update['is_active'] = (int) $data['is_active'];
            }
            if ($update === []) {
                return $this->apiFail('Tidak ada data yang diperbarui.', 400);
            }
            if (isset($update['name'])) {
                $duplicate = $this->db->table('customer_types')
                    ->groupStart()
                        ->where('organization_id', null)
                        ->orWhere('organization_id', $tenant['organization_id'])
                    ->groupEnd()
                    ->where('name', $update['name'])
                    ->where('id !=', $id)
                    ->countAllResults();
                if ($duplicate > 0) {
                    return $this->apiFail('Nama jenis customer sudah digunakan.', 409);
                }
            }

            $update['updated_by'] = $tenant['user_id'];
            $update['updated_at'] = date('Y-m-d H:i:s');
            $this->db->table('customer_types')->where('id', $id)->update($update);

            return $this->apiOk(
                $this->db->table('customer_types')->where('id', $id)->get()->getRowArray(),
                'Jenis customer berhasil diperbarui.'
            );
        } catch (Throwable $e) {
            log_message('error', '[CustomerTypeApiController::update] ' . $e->getMessage());
            return $this->apiFail($e->getMessage(), str_contains($e->getMessage(), 'Hanya admin') ? 403 : 500);
        }
    }

    public function delete($id = null)
    {
        try {
            $tenant = $this->tenant();
            $this->assertManager();
            $id = (int) $id;
            $type = $this->db->table('customer_types')
                ->where('id', $id)->where('organization_id', $tenant['organization_id'])
                ->get()->getRowArray();
            if (!$type) {
                return $this->apiFail('Jenis customer tidak ditemukan atau bukan milik organisasi ini.', 404);
            }
            $used = $this->db->table('customers')->where('customer_type_id', $id)->countAllResults();
            if ($used > 0) {
                return $this->apiFail('Jenis customer sudah digunakan. Nonaktifkan, jangan hapus.', 409);
            }
            $this->db->table('customer_types')->where('id', $id)->delete();
            return $this->apiOk(['id' => $id], 'Jenis customer berhasil dihapus.');
        } catch (Throwable $e) {
            log_message('error', '[CustomerTypeApiController::delete] ' . $e->getMessage());
            return $this->apiFail($e->getMessage(), 500);
        }
    }
}
