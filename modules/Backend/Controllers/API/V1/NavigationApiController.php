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
            if (! is_array($node)) {
                return false;
            }

            if (
                ! isset($node['id'])
                || ! is_numeric($node['id'])
                || (int) $node['id'] <= 0
            ) {
                return false;
            }

            // parent_id is informational: null is valid for root nodes.
            // NavigationModel derives the authoritative parent from the nested tree.
            if (
                (array_key_exists('parent_id', $node)
                    && $node['parent_id'] !== null
                    && (! is_numeric($node['parent_id']) || (int) $node['parent_id'] < 0))
                || ! isset($node['sequence'])
                || ! is_numeric($node['sequence'])
                || (int) $node['sequence'] <= 0
            ) {
                return false;
            }

            if (
                isset($node['children'])
                && (
                    ! is_array($node['children'])
                    || ! array_is_list($node['children'])
                    || ! $this->validateTree($node['children'])
                )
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
                'data'   => $this->navigation->getSyncPreview(),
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

            $items = $payload['items'] ?? [];
            $section = $payload['section'] ?? 'backend';

            if (! is_array($items) || ! array_is_list($items)) {
                throw new InvalidArgumentException('Format data menu tidak valid.');
            }

            if (! is_string($section)) {
                throw new InvalidArgumentException('Section menu tidak valid.');
            }

            $result = $this->navigation->syncMenu($items, $section);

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
                    is_array($groups) ? $groups : []
                )],
                'Navigasi berhasil dimuat.'
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Gagal memuat navigasi pengguna.');
        }
    }
}
