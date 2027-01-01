<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Modules\Core\Exceptions\DomainException;
use RuntimeException;
use Throwable;

/**
 * Organization-owned roles. Shield's global assignments remain platform scope.
 */
final class OrganizationRoleService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function listRoles(int $organizationId): array
    {
        $this->assertOrganization($organizationId);

        $roles = $this->db->table('core_organization_roles r')
            ->select('r.id, r.organization_id, r.code, r.name, r.description, r.is_system, r.status, COUNT(DISTINCT mr.membership_id) AS member_count')
            ->join('core_organization_membership_roles mr', 'mr.organization_id = r.organization_id AND mr.role_id = r.id', 'left')
            ->where('r.organization_id', $organizationId)
            ->groupBy('r.id')
            ->orderBy('r.name', 'ASC')
            ->get()->getResultArray();

        foreach ($roles as &$role) {
            $role['permissions'] = $this->listRolePermissions($organizationId, (int) $role['id']);
        }
        unset($role);

        return $roles;
    }

    public function createRole(int $organizationId, string $code, string $name, ?string $description = null): int
    {
        $this->assertOrganization($organizationId);
        $code = strtolower(trim($code));
        $name = trim($name);
        if (preg_match('/^[a-z][a-z0-9._-]{0,79}$/D', $code) !== 1 || $name === '' || mb_strlen($name) > 150 || ($description !== null && mb_strlen(trim($description)) > 500)) {
            throw DomainException::validation('Kode atau nama role tidak valid.');
        }

        $this->db->table('core_organization_roles')->insert([
            'organization_id' => $organizationId,
            'code' => $code,
            'name' => $name,
            'description' => $description !== null ? trim($description) : null,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        if ($this->db->affectedRows() !== 1) {
            throw new RuntimeException('Role organisasi gagal dibuat.');
        }
        return (int) $this->db->insertID();
    }

    public function replaceRolePermissions(int $organizationId, int $roleId, array $permissionIds): void
    {
        $this->assertRole($organizationId, $roleId);
        $ids = $this->normalizePositiveIds($permissionIds, 'permission');
        if ($ids !== []) {
            $count = $this->db->table('auth_permissions')->whereIn('id', $ids)->countAllResults();
            if ($count !== count($ids)) {
                throw DomainException::validation('Satu atau lebih permission tidak ditemukan.');
            }
        }

        $this->db->transBegin();
        try {
            $this->db->table('core_organization_role_permissions')->where('organization_id', $organizationId)->where('role_id', $roleId)->delete();
            foreach ($ids as $permissionId) {
                $this->db->table('core_organization_role_permissions')->insert([
                    'organization_id' => $organizationId,
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Gagal memperbarui permission role.');
            }
            $this->db->transCommit();
            service('accessControl')->clearCache();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function replaceMembershipRoles(int $organizationId, int $membershipId, array $roleIds): void
    {
        $this->assertOrganization($organizationId);
        $membership = $this->db->table('core_organization_memberships')
            ->where('organization_id', $organizationId)->where('id', $membershipId)->get()->getRowArray();
        if (!$membership || ($membership['status'] ?? '') !== 'active') {
            throw DomainException::notFound('Membership aktif tidak ditemukan pada organisasi ini.');
        }
        $ids = $this->normalizePositiveIds($roleIds, 'role');
        if ($ids !== [] && $this->db->table('core_organization_roles')->where('organization_id', $organizationId)->where('status', 'active')->whereIn('id', $ids)->countAllResults() !== count($ids)) {
            throw DomainException::validation('Role tidak ditemukan atau bukan milik organisasi ini.');
        }

        $this->db->transBegin();
        try {
            $this->db->table('core_organization_membership_roles')->where('organization_id', $organizationId)->where('membership_id', $membershipId)->delete();
            foreach ($ids as $roleId) {
                $this->db->table('core_organization_membership_roles')->insert([
                    'organization_id' => $organizationId,
                    'membership_id' => $membershipId,
                    'role_id' => $roleId,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Gagal memperbarui role membership.');
            }
            $this->db->transCommit();
            service('accessControl')->clearCache((int) $membership['user_id']);
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** @return list<string> */
    public function getEffectivePermissions(int $userId, int $organizationId): array
    {
        if ($userId < 1 || $organizationId < 1) {
            return [];
        }
        $rows = $this->db->table('core_organization_memberships m')
            ->select('ap.name')
            ->distinct()
            ->join('core_organization_membership_roles mr', 'mr.organization_id = m.organization_id AND mr.membership_id = m.id', 'inner')
            ->join('core_organization_roles r', "r.organization_id = mr.organization_id AND r.id = mr.role_id AND r.status = 'active'", 'inner')
            ->join('core_organization_role_permissions rp', 'rp.organization_id = r.organization_id AND rp.role_id = r.id', 'inner')
            ->join('auth_permissions ap', 'ap.id = rp.permission_id', 'inner')
            ->where('m.user_id', $userId)
            ->where('m.organization_id', $organizationId)
            ->where('m.status', 'active')
            ->get()->getResultArray();

        $names = [];
        foreach ($rows as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name !== '') $names[$name] = true;
        }
        return array_keys($names);
    }

    /** @return list<int> */
    public function getMembershipRoleIds(int $organizationId, int $membershipId): array
    {
        if ($organizationId < 1 || $membershipId < 1) {
            return [];
        }
        return array_map('intval', array_column(
            $this->db->table('core_organization_membership_roles')
                ->select('role_id')
                ->where('organization_id', $organizationId)
                ->where('membership_id', $membershipId)
                ->get()->getResultArray(),
            'role_id'
        ));
    }

    public function listRolePermissions(int $organizationId, int $roleId): array
    {
        $this->assertRole($organizationId, $roleId);
        return array_map('intval', array_column($this->db->table('core_organization_role_permissions')
            ->select('permission_id')->where('organization_id', $organizationId)->where('role_id', $roleId)->get()->getResultArray(), 'permission_id'));
    }

    /**
     * @param array<int, mixed> $values
     * @return list<int>
     */
    private function normalizePositiveIds(array $values, string $label): array
    {
        $ids = [];
        $seen = [];

        foreach ($values as $value) {
            if (is_int($value)) {
                $id = $value;
            } elseif (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1) {
                $parsed = filter_var($value, FILTER_VALIDATE_INT);
                $id = $parsed === false ? 0 : $parsed;
            } else {
                throw DomainException::validation("Daftar {$label} mengandung ID tidak valid.");
            }

            if ($id < 1 || isset($seen[$id])) {
                throw DomainException::validation("Daftar {$label} mengandung ID tidak valid atau duplikat.");
            }

            $seen[$id] = true;
            $ids[] = $id;
        }

        return $ids;
    }

    private function assertOrganization(int $organizationId): void
    {
        if ($organizationId < 1 || !$this->db->table('core_organizations')->where('id', $organizationId)->where('status', 'active')->where('deleted_at', null)->countAllResults()) {
            throw DomainException::notFound('Organisasi aktif tidak ditemukan.');
        }
    }

    private function assertRole(int $organizationId, int $roleId): void
    {
        $this->assertOrganization($organizationId);
        if ($roleId < 1 || !$this->db->table('core_organization_roles')->where('organization_id', $organizationId)->where('id', $roleId)->countAllResults()) {
            throw DomainException::notFound('Role tidak ditemukan pada organisasi ini.');
        }
    }
}
