<?php

declare(strict_types=1);

namespace Modules\Backend\Controllers\API\V1;

use App\Core\ApiController;
use App\Enum\ApiErrorCode;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use Modules\Backend\Services\NavigationManagementService;
use RuntimeException;
use Throwable;

final class NavigationApiController extends ApiController
{
    private NavigationManagementService $navigation;

    public function __construct()
    {
        $this->navigation = new NavigationManagementService();
    }

    /**
     * GET /api/v1/backend/navigation-api?position=sidebar&section=backend
     *
     * Keep the nested data.data shape consumed by the existing frontend API.
     */
    public function index(): ResponseInterface
    {
        try {
            $position = (string) ($this->request->getGet('position') ?? 'sidebar');
            $section  = (string) ($this->request->getGet('section') ?? 'backend');

            return $this->apiOk(
                ['data' => $this->navigation->getIndexData($position, $section)],
                'Navigasi berhasil dimuat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat data navigasi.');
        }
    }

    /**
     * POST /navigation-api/create
     * Accepts multipart/form-data from the existing MenuForm.
     */
    public function create(): ResponseInterface
    {
        try {
            $result = $this->navigation->saveMenu($this->request->getPost());

            return $this->response->setJSON([
                'status'     => 'success',
                'message'    => $result['created']
                    ? 'Menu berhasil ditambahkan.'
                    : 'Menu berhasil diperbarui.',
                'csrf_token' => csrf_hash(),
                'position'   => $result['position'],
                'section'    => $result['section'],
                'id'         => $result['id'],
            ]);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Menu gagal disimpan.');
        }
    }

    /**
     * POST /navigation-api/update-order
     * Receives the raw tree submitted by NavigationView.
     */
    public function updateOrder(): ResponseInterface
    {
        try {
            $raw = file_get_contents('php://input');
            $tree = json_decode($raw, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return $this->apiFail(
                    ApiErrorCode::VALIDATION_ERROR,
                    'Payload JSON tidak valid.',
                    422
                );
            }

            if (! is_array($tree) || $tree === [] || ! array_is_list($tree)) {
                return $this->apiFail(
                    ApiErrorCode::VALIDATION_ERROR,
                    'Format struktur menu tidak valid.',
                    422
                );
            }

            if (! $this->validateTree($tree)) {
                return $this->apiFail(
                    ApiErrorCode::VALIDATION_ERROR,
                    'Struktur menu mengandung data tidak valid.',
                    422
                );
            }

            $this->navigation->saveHierarchy($tree);

            return $this->apiOk(
                [
                    'message'    => 'Struktur menu berhasil diperbarui.',
                    'csrf_token' => csrf_hash(),
                ],
                'Struktur menu berhasil diperbarui.'
            );
        } catch (Throwable $e) {
            return $this->handleException(
                $e,
                'Struktur menu gagal diperbarui.'
            );
        }
    }


    private function validateTree(array $nodes): bool
    {
        foreach ($nodes as $node) {
            if (! is_array($node) || ! isset($node['id'])) {
                return false;
            }

            // The nested array is the source of truth for both parent and order.
            // NavigationModel derives parent_id and sequence from each list index;
            // requiring duplicate parent_id/sequence fields here made the API
            // reject otherwise valid hierarchy payloads from older clients.
            $id = filter_var($node['id'], FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                return false;
            }

            $children = $node['children'] ?? [];
            if (
                ! is_array($children)
                || ! array_is_list($children)
                || ! $this->validateTree($children)
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * DELETE /navigation-api/destroy/{id}
     */
    public function destroy($id = null): ResponseInterface
    {
        try {
            $menuId = $this->validId($id);

            if ($menuId === null) {
                throw new InvalidArgumentException('ID menu tidak valid.');
            }

            $deleted = $this->navigation->deleteMenu($menuId);

            if ($deleted === null) {
                return $this->apiFail('NOT_FOUND', 'Menu tidak ditemukan.', 404);
            }

            if ($deleted === false) {
                return $this->apiFail(
                    'CONFLICT',
                    'Menu masih memiliki submenu. Pindahkan atau hapus submenu terlebih dahulu.',
                    409
                );
            }

            return $this->response->setJSON([
                'status'     => 'success',
                'message'    => 'Menu berhasil dihapus.',
                'csrf_token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Menu gagal dihapus.');
        }
    }

    /**
     * POST /navigation-api/sync-menu-preview
     * Raw response shape is retained for the existing apiPost() consumer.
     */
    public function syncMenuPreview(): ResponseInterface
    {
        try {
            return $this->response->setJSON([
                'status' => 'success',
                'data'   => $this->navigation->getSyncPreview() + [
                    'registry' => $this->navigation->getRouteRegistryRecords(),
                ],
            ]);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat data sinkronisasi menu.');
        }
    }

    /**
     * POST /navigation-api/sync-menu-save
     */
    public function syncMenuSave(): ResponseInterface
    {
        try {
            $payload = $this->request->getJSON(true);

            if (! is_array($payload)) {
                throw new InvalidArgumentException('Body permintaan tidak valid.');
            }

            $action = (string) ($payload['action'] ?? 'sync_menus');

            if ($action === 'scan_registry') {
                $result = $this->navigation->syncRouteRegistry();
            } elseif ($action === 'update_registry') {
                $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                if ($id === false || $id < 1) {
                    throw new InvalidArgumentException('ID Route Registry tidak valid.');
                }
                $this->navigation->updateRouteRegistry($id, $payload);
                $result = ['updated' => $id];
            } elseif ($action === 'delete_registry') {
                $id = $this->validId($payload['id'] ?? null);
                if ($id === null) {
                    throw new InvalidArgumentException('ID Route Registry tidak valid.');
                }
                $this->navigation->deleteRouteRegistry($id);
                $result = ['deleted' => $id];
            } elseif ($action === 'sync_menus') {
                $items = $payload['items'] ?? [];
                $section = $payload['section'] ?? 'backend';

                if (! is_array($items) || ! array_is_list($items)) {
                    throw new InvalidArgumentException('Format data menu tidak valid.');
                }
                if (! is_string($section)) {
                    throw new InvalidArgumentException('Section menu tidak valid.');
                }
                $result = $this->navigation->syncMenu($items, $section);
            } else {
                throw new InvalidArgumentException('Aksi Route Registry tidak dikenal.');
            }

            return $this->response->setJSON([
                'status'  => 'success',
                'message' => 'Sinkronisasi menu selesai.',
                'data'    => $result,
            ]);
        } catch (Throwable $e) {
            return $this->handleException(
                $e,
                'Sinkronisasi gagal. Tidak ada perubahan yang disimpan.'
            );
        }
    }

    /**
     * GET /api/v1/navigation/sidebar
     * Runtime navigation is filtered by the authenticated user's groups.
     */
    public function sidebar(): ResponseInterface
    {
        try {
            $user = auth()->user();

            if (! $user) {
                return $this->apiFail('UNAUTHENTICATED', 'Sesi pengguna tidak ditemukan.', 401);
            }

            $groups = method_exists($user, 'getGroups')
                ? $user->getGroups()
                : [];

            return $this->apiOk(
                ['menus' => $this->navigation->getRuntimeNavigation(
                    is_array($groups) ? $groups : [],
                    (int) ($user->id ?? 0)
                )],
                'Navigasi berhasil dimuat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat navigasi pengguna.');
        }
    }
}
