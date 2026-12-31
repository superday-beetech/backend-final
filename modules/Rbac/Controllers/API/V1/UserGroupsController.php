<?php

declare(strict_types=1);

namespace Modules\Rbac\Controllers\API\V1;

use App\Core\ApiController;
use DomainException;
use Modules\Rbac\Services\UserGroupService;
use Throwable;

class UserGroupsController extends ApiController
{
    protected UserGroupService $userGroupService;

    public function __construct()
    {
        $this->userGroupService = new UserGroupService();
    }

    /**
     * GET: daftar user, group, dan keanggotaan group user.
     */
    public function getIndex()
    {
        if (! $this->requirePermission('rbac.user-groups.view')) {
            return $this->apiFail(
                'FORBIDDEN',
                'Anda tidak memiliki izin untuk melihat pengelompokan pengguna.',
                403
            );
        }

        try {
            $userId = filter_var(
                $this->request->getGet('user_id'),
                FILTER_VALIDATE_INT
            );

            if ($userId !== false && $userId !== null && $userId < 1) {
                return $this->apiFail(
                    'ID user tidak valid.',
                    400
                );
            }

            return $this->apiOk(
                $this->userGroupService->getOverview(
                    $userId !== false && $userId !== null
                        ? $userId
                        : null
                ),
                'Data group user berhasil dimuat.'
            );
        } catch (Throwable $e) {
            log_message(
                'error',
                '[RBAC UserGroups][index] ' . $e->getMessage()
            );

            return $this->apiFail(
                'Gagal memuat data group user.',
                500
            );
        }
    }

    /**
     * PUT/PATCH: mengganti seluruh group milik user.
     *
     * JSON:
     * {
     *   "groups": ["admin", "developer"]
     * }
     */
    public function update($id = null)
    {
        if (! $this->requirePermission('rbac.user-groups.update')) {
            return $this->apiFail(
                'FORBIDDEN',
                'Anda tidak memiliki izin untuk mengubah group pengguna.',
                403
            );
        }

        $userId = filter_var($id, FILTER_VALIDATE_INT);

        if ($userId === false || $userId === null || $userId < 1) {
            return $this->apiFail(
                'ID user tidak valid.',
                400
            );
        }

        $data = $this->request->getJSON(true);

        if (
            ! is_array($data)
            || ! array_key_exists('groups', $data)
            || ! is_array($data['groups'])
        ) {
            return $this->apiFail(
                'Body JSON harus berisi array groups.',
                400
            );
        }

        try {
            $this->userGroupService->save(
                $userId,
                $data['groups']
            );

            return $this->apiOk(
                $this->userGroupService->getOverview($userId),
                'Group user berhasil diperbarui.'
            );
        } catch (DomainException $e) {
            return $this->apiFail(
                $e->getMessage(),
                422
            );
        } catch (Throwable $e) {
            log_message(
                'error',
                '[RBAC UserGroups][update] ' . $e->getMessage()
            );

            return $this->apiFail(
                'Gagal memperbarui group user.',
                500
            );
        }
    }

    /**
     * Permission berasal dari Shield; group name tidak menjadi bypass.
     */
    private function requirePermission(string $permission): bool
    {
        $user = service('authResolver')->getAuthenticatedUser();

        return $user !== null
            && (
                $user->inGroup('superadmin')
                || $user->can($permission)
            );
    }
}
