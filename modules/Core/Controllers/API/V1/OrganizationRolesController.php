<?php

declare(strict_types=1);

namespace Modules\\Core\\Controllers\\API\\V1;

use App\\Core\\ApiController;
use CodeIgniter\\HTTP\\ResponseInterface;
use Modules\\Core\\Exceptions\\DomainException;
use Throwable;

final class OrganizationRolesController extends ApiController
{
    public function index(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPermission('core.organization-memberships.view')) return $denied;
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
        if ($denied = $this->denyUnlessPermission('core.organization-memberships.view')) return $denied;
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
        if ($denied = $this->denyUnlessPermission('core.organization-memberships.create')) return $denied;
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
        if ($denied = $this->denyUnlessPermission('core.organization-memberships.update')) return $denied;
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
        if ($denied = $this->denyUnlessPermission('core.organization-memberships.update')) return $denied;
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

    private function currentContext(): array|ResponseInterface
    {
        $user = service('authResolver')->getAuthenticatedUser();
        if ($user === null) return $this->apiFail('UNAUTHENTICATED', 'Silakan login kembali.', 401);

        try {
            return service('organizationAccessPolicy')->requireCurrentContext(false, (int) $user->id);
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
