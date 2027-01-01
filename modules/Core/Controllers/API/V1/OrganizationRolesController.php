<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\API\V1;

use App\Core\ApiController;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Core\Exceptions\DomainException;
use Throwable;

final class OrganizationRolesController extends ApiController
{
    public function index(): ResponseInterface
    {
        $context = $this->currentContext();
        if ($context instanceof ResponseInterface) return $context;

        try {
            return $this->apiOk(service('organizationRoleService')->listRoles((int) $context['organization']['id']));
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat role organisasi.');
        }
    }

    public function permissions(): ResponseInterface
    {
        $context = $this->currentContext();
        if ($context instanceof ResponseInterface) return $context;

        try {
            $rows = db_connect()->table('auth_permissions')
                ->select('id, name, description')
                ->orderBy('name', 'ASC')->get()->getResultArray();
            return $this->apiOk($rows, 'Daftar permission berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat daftar permission.');
        }
    }

    public function create(): ResponseInterface
    {
        $context = $this->currentContext();
        if ($context instanceof ResponseInterface) return $context;
        $data = $this->getRequestData();
        if (!is_array($data)) return $this->apiFail('BAD_REQUEST', 'Body request tidak valid.', 400);

        try {
            $id = service('organizationRoleService')->createRole(
                (int) $context['organization']['id'],
                (string) ($data['code'] ?? ''),
                (string) ($data['name'] ?? ''),
                isset($data['description']) ? (string) $data['description'] : null
            );
            return $this->apiOk(['id' => $id], 'Role organisasi berhasil dibuat.', 201);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal membuat role organisasi.');
        }
    }

    public function updatePermissions($id = null): ResponseInterface
    {
        $context = $this->currentContext();
        if ($context instanceof ResponseInterface) return $context;
        $roleId = $this->positiveId($id);
        $data = $this->getRequestData();
        if ($roleId === null || !is_array($data) || !is_array($data['permission_ids'] ?? null)) {
            return $this->apiFail('VALIDATION_ERROR', 'Role ID dan permission_ids wajib valid.', 422);
        }

        try {
            service('organizationRoleService')->replaceRolePermissions(
                (int) $context['organization']['id'],
                $roleId,
                $data['permission_ids']
            );
            return $this->apiOk(['id' => $roleId], 'Permission role berhasil diperbarui.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memperbarui permission role.');
        }
    }

    public function assignMembership($id = null): ResponseInterface
    {
        $context = $this->currentContext();
        if ($context instanceof ResponseInterface) return $context;
        $membershipId = $this->positiveId($id);
        $data = $this->getRequestData();
        if ($membershipId === null || !is_array($data) || !is_array($data['role_ids'] ?? null)) {
            return $this->apiFail('VALIDATION_ERROR', 'Membership ID dan role_ids wajib valid.', 422);
        }

        try {
            service('organizationRoleService')->replaceMembershipRoles(
                (int) $context['organization']['id'],
                $membershipId,
                $data['role_ids']
            );
            return $this->apiOk(['membership_id' => $membershipId], 'Role membership berhasil diperbarui.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memperbarui role membership.');
        }
    }

    public function memberships(): ResponseInterface
    {
        $context = $this->currentContext();
        if ($context instanceof ResponseInterface) return $context;

        try {
            $rows = db_connect()->table('core_organization_memberships m')
                ->select('m.id, m.user_id, m.membership_role, m.status, u.username')
                ->join('users u', 'u.id = m.user_id', 'left')
                ->where('m.organization_id', (int) $context['organization']['id'])
                ->where('m.status', 'active')
                ->orderBy('u.username', 'ASC')
                ->get()->getResultArray();

            return $this->apiOk($rows, 'Daftar membership aktif berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat membership organisasi.');
        }
    }

    public function membershipRoles($id = null): ResponseInterface
    {
        $context = $this->currentContext();
        if ($context instanceof ResponseInterface) return $context;
        $membershipId = $this->positiveId($id);
        if ($membershipId === null) {
            return $this->apiFail('VALIDATION_ERROR', 'Membership ID tidak valid.', 422);
        }

        try {
            $membership = db_connect()->table('core_organization_memberships')
                ->select('id')
                ->where('id', $membershipId)
                ->where('organization_id', (int) $context['organization']['id'])
                ->where('status', 'active')
                ->get()->getRowArray();
            if (!$membership) {
                return $this->apiFail('NOT_FOUND', 'Membership aktif tidak ditemukan pada organisasi ini.', 404);
            }

            $roleIds = service('organizationRoleService')->getMembershipRoleIds(
                (int) $context['organization']['id'],
                $membershipId
            );
            return $this->apiOk(['membership_id' => $membershipId, 'role_ids' => $roleIds]);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat role membership.');
        }
    }

    private function currentContext(): array|ResponseInterface
    {
        $user = service('authResolver')->getAuthenticatedUser();
        if ($user === null) return $this->apiFail('UNAUTHENTICATED', 'Silakan login kembali.', 401);

        try {
            $context = service('organizationAccessPolicy')->requireCurrentContext(false, (int) $user->id);
            $membershipRole = strtolower(trim((string) ($context['membership']['role'] ?? '')));
            $isPlatformSuperadmin = service('accessControl')->isSuperadmin((int) $user->id);

            if (!$isPlatformSuperadmin && !in_array($membershipRole, ['owner'], true)) {
                return $this->apiFail('FORBIDDEN', 'Hanya owner organisasi yang dapat mengelola role dan permission.', 403);
            }

            return $context;
        } catch (Throwable $e) {
            return $this->apiFail('ORGANIZATION_CONTEXT_REQUIRED', 'Pilih organisasi aktif terlebih dahulu.', 409);
        }
    }

    private function positiveId(mixed $value): ?int
    {
        if ((!is_int($value) && !(is_string($value) && ctype_digit($value))) || (int) $value < 1) return null;
        return (int) $value;
    }
}
