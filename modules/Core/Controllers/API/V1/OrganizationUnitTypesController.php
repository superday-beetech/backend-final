<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\API\V1;

use App\Core\ApiController;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Core\Services\OrganizationContextService;
use Modules\Core\Services\OrganizationUnitTypeService;
use RuntimeException;
use Throwable;

final class OrganizationUnitTypesController extends ApiController
{
    private OrganizationUnitTypeService $service;
    private OrganizationContextService $context;

    public function __construct()
    {
        $this->service = new OrganizationUnitTypeService();
        $this->context = new OrganizationContextService();
    }

    public function index(): ResponseInterface
    {
        $userId = $this->getUserId();
        if ($userId instanceof ResponseInterface) return $userId;

        $organizationId = $this->validId($this->request->getGet('organization_id'));
        if ($organizationId === null) {
            return $this->apiFail('VALIDATION_ERROR', 'Organization ID wajib diisi.', 422);
        }
        if (! $this->hasPermission('core.organization_units.view')) {
            return $this->apiFail('FORBIDDEN', 'Tidak memiliki izin melihat jenis unit.', 403);
        }
        if ($error = $this->requireActiveOrganization($userId, $organizationId)) return $error;

        try {
            return $this->apiOk(
                $this->service->listForOrganization(
                    $userId,
                    $organizationId,
                    $this->request->getGet('include_inactive') === '1'
                ),
                'Daftar jenis unit berhasil diambil.'
            );
        } catch (Throwable $e) {
            return $this->handleTypeException($e, 'Gagal mengambil jenis unit.');
        }
    }

    public function create(): ResponseInterface
    {
        $userId = $this->getUserId();
        if ($userId instanceof ResponseInterface) return $userId;

        $input = $this->getRequestData();
        if (! is_array($input) || $input === []) {
            return $this->apiFail('INVALID_PAYLOAD', 'Body request harus berupa objek JSON.', 400);
        }
        $organizationId = $this->validId($input['organization_id'] ?? null);
        if ($organizationId === null) {
            return $this->apiFail('VALIDATION_ERROR', 'Organization ID wajib diisi.', 422);
        }
        if (! $this->hasPermission('core.organization_units.create')) {
            return $this->apiFail('FORBIDDEN', 'Tidak memiliki izin membuat jenis unit.', 403);
        }
        if ($error = $this->requireActiveOrganization($userId, $organizationId)) return $error;

        try {
            return $this->apiOk(
                $this->service->create($userId, $organizationId, $input),
                'Jenis unit berhasil dibuat.',
                201
            );
        } catch (Throwable $e) {
            return $this->handleTypeException($e, 'Gagal membuat jenis unit.');
        }
    }

    public function update(int $id): ResponseInterface
    {
        $userId = $this->getUserId();
        if ($userId instanceof ResponseInterface) return $userId;

        $input = $this->getRequestData();
        if (! is_array($input) || $input === []) {
            return $this->apiFail('INVALID_PAYLOAD', 'Body request harus berupa objek JSON.', 400);
        }
        $organizationId = $this->validId($input['organization_id'] ?? null);
        if ($organizationId === null || $id <= 0) {
            return $this->apiFail('VALIDATION_ERROR', 'Organization ID atau jenis unit tidak valid.', 422);
        }
        if (! $this->hasPermission('core.organization_units.update')) {
            return $this->apiFail('FORBIDDEN', 'Tidak memiliki izin mengubah jenis unit.', 403);
        }
        if ($error = $this->requireActiveOrganization($userId, $organizationId)) return $error;

        try {
            return $this->apiOk(
                $this->service->update($userId, $organizationId, $id, $input),
                'Jenis unit berhasil diperbarui.'
            );
        } catch (Throwable $e) {
            return $this->handleTypeException($e, 'Gagal memperbarui jenis unit.');
        }
    }

    public function deactivate(int $id): ResponseInterface
    {
        $userId = $this->getUserId();
        if ($userId instanceof ResponseInterface) return $userId;

        $input = $this->getRequestData();
        $organizationId = $this->validId($input['organization_id'] ?? null);
        if ($organizationId === null || $id <= 0) {
            return $this->apiFail('VALIDATION_ERROR', 'Organization ID atau jenis unit tidak valid.', 422);
        }
        if (! $this->hasPermission('core.organization_units.delete')) {
            return $this->apiFail('FORBIDDEN', 'Tidak memiliki izin menonaktifkan jenis unit.', 403);
        }
        if ($error = $this->requireActiveOrganization($userId, $organizationId)) return $error;

        try {
            $this->service->deactivate($userId, $organizationId, $id);
            return $this->apiOk(['id' => $id, 'status' => 'inactive'], 'Jenis unit berhasil dinonaktifkan.');
        } catch (Throwable $e) {
            return $this->handleTypeException($e, 'Gagal menonaktifkan jenis unit.');
        }
    }

    public function activate(int $id): ResponseInterface
    {
        $userId = $this->getUserId();
        if ($userId instanceof ResponseInterface) return $userId;

        $input = $this->getRequestData();
        $organizationId = $this->validId($input['organization_id'] ?? null);
        if ($organizationId === null || $id <= 0) {
            return $this->apiFail('VALIDATION_ERROR', 'Organization ID atau jenis unit tidak valid.', 422);
        }
        if (! $this->hasPermission('core.organization_units.update')) {
            return $this->apiFail('FORBIDDEN', 'Tidak memiliki izin mengaktifkan jenis unit.', 403);
        }
        if ($error = $this->requireActiveOrganization($userId, $organizationId)) return $error;

        try {
            $this->service->activate($userId, $organizationId, $id);
            return $this->apiOk(['id' => $id, 'status' => 'active'], 'Jenis unit berhasil diaktifkan.');
        } catch (Throwable $e) {
            return $this->handleTypeException($e, 'Gagal mengaktifkan jenis unit.');
        }
    }

    private function requireActiveOrganization(int $userId, int $organizationId): ?ResponseInterface
    {
        try {
            $context = $this->context->getCurrentContext($userId);
            if ($context === null || (int) ($context['organization']['id'] ?? 0) !== $organizationId) {
                return $this->apiFail('ORGANIZATION_CONTEXT_MISMATCH', 'Organisasi request tidak sesuai dengan organisasi aktif.', 409);
            }
            return null;
        } catch (Throwable $e) {
            log_message('error', '[OrganizationUnitTypesController] Context error: {message}', ['message' => $e->getMessage()]);
            return $this->apiFail('ORGANIZATION_CONTEXT_UNAVAILABLE', 'Konteks organisasi tidak dapat divalidasi.', 503);
        }
    }

    private function hasPermission(string $permission): bool
    {
        return service('accessControl')->hasPermission($this->getUserId(), $permission);
    }

    private function handleTypeException(Throwable $e, string $fallback): ResponseInterface
    {
        if ($e instanceof RuntimeException) {
            $message = strtolower($e->getMessage());
            $status = str_contains($message, 'tidak ditemukan') ? 404
                : ((str_contains($message, 'tidak memiliki kewenangan') || str_contains($message, 'akses organisasi')) ? 403 : 422);
            return $this->apiFail(
                $status === 404 ? 'NOT_FOUND' : ($status === 403 ? 'FORBIDDEN' : 'VALIDATION_ERROR'),
                $e->getMessage(),
                $status
            );
        }

        log_message('error', '[OrganizationUnitTypesController] {message}', ['message' => $e->getMessage()]);
        return $this->handleException($e, $fallback);
    }
}
