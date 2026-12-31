<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Authorization\PermissionMatcher;
use Config\Rbac;
use Config\Database;
use RuntimeException;

class AccessControlService
{
    /**
     * Environment yang boleh melonggarkan pengecekan `active` flag.
     *
     * Harus konsisten dengan DynamicRouterBase::RELAXABLE_ENVIRONMENTS.
     * Di production, `active` SELALU dicek.
     *
     * @var list<string>
     */
    private const RELAXABLE_ENVIRONMENTS = ['development', 'testing'];

    protected BaseConnection $db;

    /**
     * Cache hanya selama instance service hidup.
     */
    private array $activeUserCache = [];
    private array $superadminCache = [];
    private array $effectivePermissionsCache = [];
    private array $directPermissionsCache = [];
    private array $permissionNameCache = [];
    private Rbac $rbac;

    public function __construct(
        ?BaseConnection $db = null,
        ?Rbac $rbac = null
    ) {
        $this->db = $db ?? Database::connect();
        $this->rbac = $rbac ?? config(Rbac::class);
    }

    /**
     * Memastikan pengguna ada dan belum dihapus.
     *
     * Aturan:
     * - User harus ada di tabel `users` dan `deleted_at IS NULL`.
     * - `status` tidak boleh 'banned' (semua environment).
     * - `active` harus 1, KECUALI di environment relaxable
     *   (development/testing) di mana flag ini diabaikan
     *   agar test tidak perlu set `active = 1` secara eksplisit.
     *
     * Di production, `active` SELALU dicek (fail-closed).
     */
    public function isActiveUser(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        if (array_key_exists($userId, $this->activeUserCache)) {
            return $this->activeUserCache[$userId];
        }

        $row = $this->db->table('users')
            ->select('id, status, active')
            ->where('id', $userId)
            ->where('deleted_at', null)
            ->get()
            ->getRowArray();

        if ($row === null) {
            return $this->activeUserCache[$userId] = false;
        }

        // `status` selalu dicek, semua environment.
        if (($row['status'] ?? null) === 'banned') {
            return $this->activeUserCache[$userId] = false;
        }

        // `active` dicek di production, diabaikan di development/testing.
        if (! $this->isRelaxableEnvironment()) {
            if ((int) ($row['active'] ?? 0) !== 1) {
                return $this->activeUserCache[$userId] = false;
            }
        }

        return $this->activeUserCache[$userId] = true;
    }

    /**
     * Apakah environment saat ini relaxable untuk pengecekan `active`.
     */
    private function isRelaxableEnvironment(): bool
    {
        return in_array(ENVIRONMENT, self::RELAXABLE_ENVIRONMENTS, true);
    }

    /**
     * Memeriksa keanggotaan grup superadmin.
     */
    public function isSuperadmin(int $userId): bool
    {
        if ($userId <= 0 || ! $this->isActiveUser($userId)) {
            return false;
        }

        if (array_key_exists($userId, $this->superadminCache)) {
            return $this->superadminCache[$userId];
        }

        $groups = array_values(array_filter(
            $this->rbac->bypassGroups,
            static fn ($group): bool => is_string($group) && trim($group) !== ''
        ));

        if ($groups === []) {
            return $this->superadminCache[$userId] = false;
        }

        return $this->superadminCache[$userId] =
            $this->db->table('auth_groups_users')
            ->where('user_id', $userId)
            ->whereIn('group', $groups)
            ->countAllResults() > 0;
    }

    /**
     * Mengambil gabungan permission langsung dan permission grup.
     *
     * Permission dikembalikan sebagai nama agar kompatibel
     * dengan PermissionMatcher.
     *
     * User tanpa permission mengembalikan array kosong,
     * bukan exception.
     *
     * @return list<string>
     */
    public function getEffectivePermissions(int $userId): array
    {
        if ($userId <= 0 || ! $this->isActiveUser($userId)) {
            return [];
        }

        $organizationContext = null;
        $organizationId = 0;
        $membershipId = 0;

        try {
            $organizationContext = service('organizationContext')->getCurrentContext($userId);
            $organizationId = (int) ($organizationContext['organization']['id'] ?? 0);
            $membershipId = (int) ($organizationContext['membership']['id'] ?? 0);
        } catch (\Throwable $e) {
            // Global Shield permission resolution remains available when a user
            // has no active organization. Organization grants fail closed.
            log_message('warning', 'Organization permission context unavailable for user {userId}: {message}', [
                'userId' => $userId,
                'message' => $e->getMessage(),
            ]);
        }

        $cacheKey = $userId . ':' . $organizationId . ':' . $membershipId;
        if (array_key_exists($cacheKey, $this->effectivePermissionsCache)) {
            return $this->effectivePermissionsCache[$cacheKey];
        }

        // Permission yang diberikan langsung kepada user.
        $directRows = $this->db->table('auth_permissions_users')
            ->select('permission')
            ->where('user_id', $userId)
            ->get()
            ->getResultArray();

        // Permission yang diperoleh melalui grup.
        $groupRows = $this->db->table('auth_groups_users AS agu')
            ->select('ap.name AS permission')
            ->distinct()
            ->join('auth_groups AS ag', 'ag.name = agu.group', 'inner')
            ->join('auth_groups_permissions AS agp', 'agp.group_id = ag.id', 'inner')
            ->join('auth_permissions AS ap', 'ap.id = agp.permission_id', 'inner')
            ->where('agu.user_id', $userId)
            ->get()
            ->getResultArray();

        $permissions = [];

        foreach (array_merge($directRows, $groupRows) as $row) {
            $name = trim((string) ($row['permission'] ?? ''));

            if ($name !== '') {
                $permissions[$name] = $name;
            }
        }

        // Add organization-owned grants only for the validated active membership.
        // Global Shield grants are retained for backward compatibility; they are
        // not copied into organization role assignments.
        if ($organizationId > 0 && $membershipId > 0) {
            try {
                $organizationRows = $this->db->table('core_organization_memberships m')
                    ->select('ap.name AS permission')
                    ->distinct()
                    ->join('core_organization_membership_roles mr', 'mr.organization_id = m.organization_id AND mr.membership_id = m.id', 'inner')
                    ->join('core_organization_roles r', "r.organization_id = mr.organization_id AND r.id = mr.role_id AND r.status = 'active'", 'inner')
                    ->join('core_organization_role_permissions rp', 'rp.organization_id = r.organization_id AND rp.role_id = r.id', 'inner')
                    ->join('auth_permissions ap', 'ap.id = rp.permission_id', 'inner')
                    ->where('m.id', $membershipId)
                    ->where('m.user_id', $userId)
                    ->where('m.organization_id', $organizationId)
                    ->where('m.status', 'active')
                    ->get()->getResultArray();

                foreach ($organizationRows as $row) {
                    $name = trim((string) ($row['permission'] ?? ''));
                    if ($name !== '') {
                        $permissions[$name] = $name;
                    }
                }
            } catch (\Throwable $e) {
                log_message('error', 'Organization permission lookup failed closed for user {userId}, organization {organizationId}: {message}', [
                    'userId' => $userId,
                    'organizationId' => $organizationId,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $result = array_values($permissions);

        if ($result === []) {
            log_message(
                'debug',
                'User ID {userId} tidak memiliki permission langsung maupun dari grup.',
                ['userId' => $userId]
            );
        }

        return $this->effectivePermissionsCache[$cacheKey] = $result;
    }

    /**
     * Semua permission yang diwajibkan harus terpenuhi.
     */
    public function hasAllPermissions(int $userId, array $requiredPermissions): bool
    {
        if ($userId <= 0 || $requiredPermissions === []) {
            return false;
        }

        // Validasi permission input dulu (murah).
        foreach ($requiredPermissions as $permission) {
            if (! is_string($permission) || trim($permission) === '') {
                return false;
            }
        }

        // isSuperadmin internal sudah cek isActiveUser.
        if ($this->isSuperadmin($userId)) {
            return true;
        }

        // getEffectivePermissions internal sudah cek isActiveUser.
        $effectivePermissions = $this->getEffectivePermissions($userId);

        if ($effectivePermissions === []) {
            return false;
        }

        foreach ($requiredPermissions as $permission) {
            if (! PermissionMatcher::matches(trim($permission), $effectivePermissions)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Memeriksa permission pengguna, termasuk pola wildcard.
     */
    public function hasPermission(int $userId, string $permission): bool
    {
        $permission = trim($permission);

        if ($permission === '') {
            return false;
        }

        return $this->hasAllPermissions($userId, [$permission]);
    }

    /**
     * Memeriksa permission berdasarkan auth_permissions.id.
     */
    public function hasPermissionId(int $userId, int $permissionId): bool
    {
        if ($userId <= 0 || $permissionId <= 0 || ! $this->isActiveUser($userId)) {
            return false;
        }

        if (! isset($this->permissionNameCache[$permissionId])) {
            $row = $this->db->table('auth_permissions')
                ->select('name')
                ->where('id', $permissionId)
                ->get()
                ->getRowArray();

            $this->permissionNameCache[$permissionId] = $row ? (string) $row['name'] : null;
        }

        $name = $this->permissionNameCache[$permissionId];

        return $name !== null && $this->hasPermission($userId, $name);
    }

    /**
     * Mengharuskan pengguna memiliki permission tertentu.
     *
     * @throws RuntimeException
     */
    public function requirePermission(
        int $userId,
        string $permission
    ): void {
        if (! $this->hasPermission($userId, $permission)) {
            throw new RuntimeException(
                'Anda tidak memiliki izin untuk melakukan tindakan ini.',
                403
            );
        }
    }

    /**
     * Mengharuskan pengguna merupakan superadmin.
     *
     * @throws RuntimeException
     */
    public function requireSuperadmin(int $userId): void
    {
        if (! $this->isSuperadmin($userId)) {
            throw new RuntimeException(
                'Tindakan ini hanya dapat dilakukan oleh superadmin.',
                403
            );
        }
    }

    /**
     * Memeriksa permission yang diberikan langsung kepada pengguna,
     * tidak termasuk permission yang berasal dari grup.
     */
    public function hasDirectPermission(int $userId, string $permission): bool
    {
        $permission = trim($permission);
        if ($userId <= 0 || $permission === '' || ! $this->isActiveUser($userId)) {
            return false;
        }
        $direct = $this->getDirectPermissions($userId);
        return $direct !== [] && PermissionMatcher::matches($permission, $direct);
    }

    private function getDirectPermissions(int $userId): array
    {
        if (! isset($this->directPermissionsCache[$userId])) {
            $rows = $this->db->table('auth_permissions_users')
                ->select('permission')
                ->where('user_id', $userId)
                ->get()
                ->getResultArray();

            $names = [];
            foreach ($rows as $row) {
                $name = trim((string) ($row['permission'] ?? ''));
                if ($name !== '') {
                    $names[$name] = $name;
                }
            }

            $this->directPermissionsCache[$userId] = array_values($names);
        }

        return $this->directPermissionsCache[$userId];
    }

    public function clearCache(?int $userId = null): void
    {
        if ($userId === null) {
            $this->activeUserCache = [];
            $this->superadminCache = [];
            $this->effectivePermissionsCache = [];
            $this->directPermissionsCache = [];
            $this->permissionNameCache = [];

            return;
        }

        unset(
            $this->activeUserCache[$userId],
            $this->superadminCache[$userId],
            $this->directPermissionsCache[$userId]
        );

        $prefix = $userId . ':';
        foreach (array_keys($this->effectivePermissionsCache) as $cacheKey) {
            if (str_starts_with((string) $cacheKey, $prefix)) {
                unset($this->effectivePermissionsCache[$cacheKey]);
            }
        }
    }
}
