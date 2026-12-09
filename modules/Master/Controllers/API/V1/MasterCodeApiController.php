<?php

declare(strict_types=1);

namespace Modules\Master\Controllers\API\V1;

use App\Core\ApiController;
use Modules\Core\Services\OrganizationContextService;
use Modules\Master\Services\MasterCodeGeneratorService;
use RuntimeException;
use Throwable;

final class MasterCodeApiController extends ApiController
{
    private MasterCodeGeneratorService $generator;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->generator = new MasterCodeGeneratorService();
    }

    /**
     * GET /master-code-api/next/{entity}
     *
     * This endpoint previews the next code without consuming the Master counter. It is not a
     * document-number reservation and does not use document-number tables.
     */
    public function next($entity = null)
    {
        $entity = strtolower(trim((string) $entity));

        if (!in_array($entity, ['supplier', 'customer'], true)) {
            return $this->apiFail('Jenis kode master tidak didukung.', 400);
        }

        try {
            $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
            if ($userId < 1) {
                throw new RuntimeException('User tidak terautentikasi.');
            }

            $context = (new OrganizationContextService())->getCurrentContext($userId);
            $organizationId = (int) ($context['organization']['id'] ?? 0);
            $organizationCode = (string) ($context['organization']['code'] ?? '');

            if ($organizationId < 1 || $organizationCode === '') {
                throw new RuntimeException('Konteks organisasi aktif tidak ditemukan.');
            }

            $code = $this->generator->previewCode(
                $entity,
                $organizationId,
                $organizationCode
            );

            return $this->apiOk(
                ['code' => $code],
                'Preview kode master berhasil diambil.'
            );
        } catch (Throwable $e) {
            log_message(
                'error',
                '[MasterCodeApiController::next] ' . $e->getMessage()
            );

            return $this->apiFail('Gagal mengambil preview kode master.', 500);
        }
    }
}
