<?php

declare(strict_types=1);

namespace Modules\Backend\Services;

use Config\Database;
use InvalidArgumentException;
use Modules\Backend\Models\NavigationModel;
use RuntimeException;
use Throwable;

/**
 * Use-case layer for navigation administration.
 *
 * HTTP parsing and response formatting stay in NavigationApiController.
 * Existing NavigationModel methods remain the persistence boundary for
 * hierarchy and route-registry synchronization.
 */
final class NavigationManagementService
{
    private const POSITIONS = [
        'sidebar',
        'topbar',
        'down',
        'quick_links',
        'apps',
    ];

    private const SECTIONS = ['backend', 'frontend'];

    public function __construct(
        private ?NavigationModel $menus = null
    ) {
        $this->menus ??= new NavigationModel();
    }

    public function getIndexData(string $position, string $section): array
    {
        $this->assertScope($position, $section);

        $roles = array_values(array_filter(
            array_map(
                static fn (array $group): string => trim((string) ($group['name'] ?? '')),
                $this->menus->getAllGroups()
            ),
            static fn (string $name): bool => $name !== ''
        ));

        return [
            'title'    => 'Manajemen Menu (' . ucfirst($section) . ' - ' . ucfirst($position) . ')',
            'position' => $position,
            'section'  => $section,
            'menus'    => $this->menus->getMenusWithGroups($position, $section),
            'roles'    => $roles,
            'business_types' => $this->getAvailableBusinessTypes(),
        ];
    }

    /**
     * @param array<string, mixed> $input FormData fields from MenuForm.
     * @return array{id:int, created:bool, position:string, section:string}
     */
    public function saveMenu(array $input): array
    {
        $id = $this->optionalPositiveId($input['id'] ?? null, 'ID menu');
        $title = trim($this->stringValue($input['title'] ?? '', 'Judul menu'));
        $url = trim($this->stringValue($input['url'] ?? '', 'URL menu'));
        $icon = trim($this->stringValue($input['icon'] ?? '', 'Ikon menu'));

        $parentId = $this->nonNegativeId($input['parent_id'] ?? 0, 'Parent menu');
        $position = $this->stringValue($input['position'] ?? 'sidebar', 'Posisi menu');
        $section = $this->stringValue($input['section'] ?? 'backend', 'Section menu');
        $active = $input['is_active'] ?? null;
        $dividerProvided = array_key_exists('is_divider', $input);
        $divider = $dividerProvided ? $input['is_divider'] : null;
        $groups = $this->normalizeGroups($input['groups'] ?? []);
        $businessTypesProvided = array_key_exists('business_types_present', $input)
            || array_key_exists('business_types', $input);
        $businessTypes = $businessTypesProvided
            ? $this->normalizeBusinessTypes($input['business_types'] ?? [])
            : [];

        $this->assertScope($position, $section);

        if ($title === '' || mb_strlen($title) > 100) {
            throw new InvalidArgumentException('Judul menu wajib diisi dan maksimal 100 karakter.');
        }

        // Keep validation aligned with the actual menus table column sizes.
        if (mb_strlen($url) > 255 || mb_strlen($icon) > 50) {
            throw new InvalidArgumentException('URL maksimal 255 karakter dan ikon maksimal 50 karakter.');
        }

        $this->assertGroupsExist($groups);
        if ($groups === []) {
            throw new InvalidArgumentException('Pilih minimal satu grup akses untuk menu.');
        }
        if ($businessTypesProvided) {
            $this->assertBusinessTypesExist($businessTypes);
        }

        $db = Database::connect();
        $db->transBegin();

        try {
            // Validate inside the transaction so the read is as close as
            // possible to the write. Database-level constraints are still
            // recommended for deployments with concurrent menu editors.
            $this->validateParent($parentId, $id, $position, $section);

            $data = [
                'title'     => $title,
                'url'       => $url,
                'icon'      => $icon,
                'parent_id' => $parentId,
                'position'  => $position,
                'section'   => $section,
                'is_active' => in_array((string) $active, ['1', 'true', 'on'], true) ? 1 : 0,
            ];

            if ($dividerProvided) {
                $isDivider = in_array(strtolower((string) $divider), ['1', 'true', 'on'], true);

                if ($isDivider) {
                    // Canonical representation shared by legacy MenuRenderer and the API.
                    $url = 'divider';
                    $data['url'] = $url;
                } elseif ($url === 'divider') {
                    throw new InvalidArgumentException('URL "divider" adalah nilai khusus. Nonaktifkan divider dengan mengosongkan URL tersebut.');
                }

                $data['is_divider'] = $isDivider ? 1 : 0;
            } elseif ($url === 'divider') {
                // Backward compatibility for older clients that only sent the URL sentinel.
                $data['is_divider'] = 1;
            }

            $isDivider = (int) ($data['is_divider'] ?? 0) === 1;
            if (!$isDivider) {
                $this->assertMenuUrl($url);
            }

            if ($id !== null) {
                $existing = $this->menus->find($id);

                if (! $existing) {
                    throw new InvalidArgumentException('Menu tidak ditemukan.');
                }

                $scopeChanged = $existing['position'] !== $position
                    || $existing['section'] !== $section;

                if (
                    $scopeChanged
                    && $db->table('menus')->where('parent_id', $id)->countAllResults() > 0
                ) {
                    throw new InvalidArgumentException(
                        'Posisi atau section menu induk tidak dapat diubah selama masih memiliki submenu.'
                    );
                }

                if ($scopeChanged) {
                    $data['sequence'] = $this->nextSequence($position, $section);
                }

                if (! $this->menus->update($id, $data)) {
                    throw new RuntimeException(
                        'Menu gagal diperbarui: ' . implode(', ', $this->menus->errors())
                    );
                }

                $menuId = $id;
                $created = false;
            } else {
                $data['is_divider'] ??= 0;
                $data['sequence'] = $this->nextSequence($position, $section);
                $insertedId = $this->menus->insert($data, true);

                if ($insertedId === false || $insertedId === null) {
                    throw new RuntimeException(
                        'Menu gagal ditambahkan: ' . implode(', ', $this->menus->errors())
                    );
                }

                $menuId = (int) $insertedId;
                $created = true;
            }

            $this->menus->syncGroups($menuId, $groups);
            if ($businessTypesProvided) {
                $this->menus->syncBusinessTypes($menuId, $businessTypes);
            }

            $this->commitOrFail($db, 'Transaksi penyimpanan menu gagal.');

            return [
                'id'       => $menuId,
                'created'  => $created,
                'position' => $position,
                'section'  => $section,
            ];
        } catch (Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * Returns true when deleted, false when children prevent deletion,
     * and null when the requested menu does not exist.
     */
    public function deleteMenu(int $menuId): ?bool
    {
        if ($menuId < 1) {
            throw new InvalidArgumentException('ID menu tidak valid.');
        }

        $db = Database::connect();
        $db->transBegin();

        try {
            $menu = $db->query(
                'SELECT id FROM menus WHERE id = ? FOR UPDATE',
                [$menuId]
            )->getRowArray();

            if (! $menu) {
                $db->transRollback();
                return null;
            }

            $hasChildren = $db->table('menus')
                ->where('parent_id', $menuId)
                ->countAllResults();

            if ($hasChildren > 0) {
                $db->transRollback();
                return false;
            }

            if ($db->table('menu_groups')->where('menu_id', $menuId)->delete() === false) {
                throw new RuntimeException('Relasi group menu gagal dihapus.');
            }
            if ($db->table('menu_business_types')->where('menu_id', $menuId)->delete() === false) {
                throw new RuntimeException('Relasi jenis usaha menu gagal dihapus.');
            }

            if (! $this->menus->delete($menuId) || $db->transStatus() === false) {
                throw new RuntimeException('Menu gagal dihapus.');
            }

            $this->commitOrFail($db, 'Transaksi penghapusan menu gagal.');
            return true;
        } catch (Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    public function saveHierarchy(array $tree): void
    {
        $this->menus->saveHierarchy($tree);
    }

    public function getSyncPreview(): array
    {
        return $this->menus->getSyncMenuPreview();
    }

    public function getRouteRegistryRecords(): array
    {
        return $this->menus->getRouteRegistryRecords();
    }

    public function syncRouteRegistry(): array
    {
        $createdOrRestored = \\App\\Libraries\\DynamicRouter\\RouteRegistrySynchronizer::syncRouteRegistry();
        $this->clearRouteRegistryCache();
        return [
            'created_or_restored' => $createdOrRestored,
            'records' => $this->menus->getRouteRegistryRecords(),
        ];
    }

    public function updateRouteRegistry(int $id, array $input): void
    {
        $routable = filter_var($input['is_routable'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $allowed = filter_var($input['is_allowed'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($routable === null || $allowed === null) {
            throw new InvalidArgumentException('Status routable dan allowed wajib berupa boolean.');
        }
        $this->menus->updateRouteRegistryPolicy($id, $routable, $allowed);
        $this->clearRouteRegistryCache();
    }

    public function deleteRouteRegistry(int $id): void
    {
        $this->menus->deleteRouteRegistryRecord($id);
        $this->clearRouteRegistryCache();
    }

    private function clearRouteRegistryCache(): void
    {
        service('routeRegistryAccess')->clearCache();
    }

    public function syncMenu(array $items, string $section): array
    {
        if (! in_array($section, self::SECTIONS, true)) {
            throw new InvalidArgumentException('Section menu tidak valid.');
        }

        return $this->menus->syncMenu($items, $section);
    }

    public function getRuntimeNavigation(array $groups, int $userId): array
    {
        $businessTypes = [];
        $context = service('organizationContextResolver')->resolve($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);

        if ($organizationId > 0) {
            $rows = Database::connect()->table('core_organization_business_types')
                ->select('business_type')
                ->where('organization_id', $organizationId)
                ->get()
                ->getResultArray();
            $businessTypes = array_values(array_unique(array_filter(
                array_map(static fn (array $row): string => strtolower(trim((string) ($row['business_type'] ?? ''))), $rows),
                static fn (string $type): bool => $type !== ''
            )));
        }

        return $this->menus->getNavigationForGroups($groups, 'frontend', $businessTypes);
    }

    private function assertScope(string $position, string $section): void
    {
        if (! in_array($position, self::POSITIONS, true)
            || ! in_array($section, self::SECTIONS, true)
        ) {
            throw new InvalidArgumentException('Posisi atau section navigasi tidak valid.');
        }
    }

    private function stringValue(mixed $value, string $field): string
    {
        if (! is_string($value) && ! is_int($value)) {
            throw new InvalidArgumentException($field . ' tidak valid.');
        }

        return (string) $value;
    }

    private function optionalPositiveId(mixed $value, string $field): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT);

        if ($id === false || $id < 1) {
            throw new InvalidArgumentException($field . ' tidak valid.');
        }

        return (int) $id;
    }

    private function nonNegativeId(mixed $value, string $field): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT);

        if ($id === false || $id < 0) {
            throw new InvalidArgumentException($field . ' tidak valid.');
        }

        return (int) $id;
    }

    private function normalizeGroups(mixed $groups): array
    {
        if (! is_array($groups) || ! array_is_list($groups)) {
            throw new InvalidArgumentException('Format hak akses group tidak valid.');
        }

        $normalized = [];

        foreach ($groups as $group) {
            if (! is_string($group)) {
                throw new InvalidArgumentException('Nama group akses tidak valid.');
            }

            $group = trim($group);
            if ($group !== '') {
                $normalized[$group] = $group;
            }
        }

        return array_values($normalized);
    }

    private function assertGroupsExist(array $groups): void
    {
        $validGroups = array_column($this->menus->getAllGroups(), 'name');

        foreach ($groups as $group) {
            if (! in_array($group, $validGroups, true)) {
                throw new InvalidArgumentException('Terdapat group akses yang tidak terdaftar.');
            }
        }
    }

    private function normalizeBusinessTypes(mixed $businessTypes): array
    {
        if (!is_array($businessTypes) || !array_is_list($businessTypes)) {
            throw new InvalidArgumentException('Format jenis usaha menu tidak valid.');
        }

        $normalized = [];
        foreach ($businessTypes as $type) {
            if (!is_string($type)) {
                throw new InvalidArgumentException('Jenis usaha menu tidak valid.');
            }
            $type = strtolower(trim($type));
            if ($type !== '') {
                $normalized[$type] = $type;
            }
        }

        return array_values($normalized);
    }

    private function getAvailableBusinessTypes(): array
    {
        $db = Database::connect();
        $rows = $db->query(
            'SELECT business_type FROM core_organization_business_types
             UNION
             SELECT business_type FROM menu_business_types
             ORDER BY business_type'
        )->getResultArray();

        return array_values(array_filter(array_map(
            static fn (array $row): string => strtolower(trim((string) ($row['business_type'] ?? ''))),
            $rows
        )));
    }

    private function assertBusinessTypesExist(array $businessTypes): void
    {
        $known = $this->getAvailableBusinessTypes();
        foreach ($businessTypes as $type) {
            if (!in_array($type, $known, true)) {
                throw new InvalidArgumentException('Terdapat jenis usaha yang belum terdaftar.');
            }
        }
    }

    private function assertMenuUrl(string $url): void
    {
        if ($url === '' || preg_match('/[\x00-\x20\x7F]/', $url) === 1 || str_contains($url, '\\')) {
            throw new InvalidArgumentException('URL menu wajib diisi dan tidak boleh mengandung spasi, backslash, atau karakter kontrol.');
        }

        if ($url === '#') {
            return;
        }

        if (preg_match('/^(javascript|data|vbscript):/i', $url) === 1) {
            throw new InvalidArgumentException('Skema URL tersebut tidak diizinkan.');
        }

        if (preg_match('/^https?:\/\//i', $url) === 1) {
            $parts = parse_url($url);
            if (!is_array($parts) || empty($parts['host'])) {
                throw new InvalidArgumentException('URL eksternal tidak valid.');
            }
            return;
        }

        if (str_starts_with($url, '//') || preg_match('/^[a-z][a-z0-9+.-]*:/i', $url) === 1) {
            throw new InvalidArgumentException('Hanya URL internal atau HTTP(S) yang diizinkan.');
        }
    }

    private function validateParent(
        int $parentId,
        ?int $menuId,
        string $position,
        string $section
    ): void {
        if ($parentId === 0) {
            return;
        }

        $visited = [];
        $currentId = $parentId;

        while ($currentId > 0) {
            if ($menuId !== null && $currentId === $menuId) {
                throw new InvalidArgumentException(
                    'Menu tidak dapat menjadi parent bagi dirinya sendiri atau turunannya.'
                );
            }

            if (isset($visited[$currentId])) {
                throw new InvalidArgumentException('Struktur parent menu terdeteksi memiliki siklus.');
            }

            $visited[$currentId] = true;

            // Lock each ancestor while validating the new parent chain.
            // deleteMenu() locks the same row before checking children, so
            // adding a child and deleting its parent cannot pass concurrently.
            $parent = Database::connect()->query(
                'SELECT * FROM menus WHERE id = ? FOR UPDATE',
                [$currentId]
            )->getRowArray();

            if (! $parent) {
                throw new InvalidArgumentException('Parent menu tidak ditemukan.');
            }

            if ($parent['position'] !== $position || $parent['section'] !== $section) {
                throw new InvalidArgumentException(
                    'Parent harus berada pada posisi dan section yang sama.'
                );
            }

            $currentId = (int) ($parent['parent_id'] ?? 0);
        }
    }

    private function nextSequence(string $position, string $section): int
    {
        $db = Database::connect();
        $db->query('SELECT id FROM menus WHERE position = ? AND section = ? FOR UPDATE', [$position, $section]);
        $row = $db->table('menus')
            ->selectMax('sequence', 'max_sequence')
            ->where('position', $position)
            ->where('section', $section)
            ->get()
            ->getRowArray();

        return (int) ($row['max_sequence'] ?? 0) + 1;
    }

    private function commitOrFail($db, string $message): void
    {
        if ($db->transStatus() === false || $db->transCommit() === false) {
            throw new RuntimeException($message);
        }
    }
}
