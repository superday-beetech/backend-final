<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\API\V1;

use App\Core\ApiController;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Core\Services\Notifications\NotificationService;
use Modules\Core\Services\OrganizationContextService;
use RuntimeException;
use Throwable;

final class NotificationsController extends ApiController
{
    private function scope(): array|ResponseInterface
    {
        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
        if ($userId < 1) {
            return $this->apiFail('User tidak terautentikasi.', 401);
        }

        $context = (new OrganizationContextService())->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);
        if ($organizationId < 1 || $unitId < 1) {
            return $this->apiFail('Konteks organisasi dan unit aktif wajib dipilih.', 422);
        }

        return [
            'user_id' => $userId,
            'organization_id' => $organizationId,
            'unit_id' => $unitId,
        ];
    }

    public function index(): ResponseInterface
    {
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) {
                return $scope;
            }

            $page = max(1, (int) $this->request->getGet('page'));
            $perPage = min(50, max(1, (int) ($this->request->getGet('per_page') ?: 10)));
            $unreadOnly = filter_var($this->request->getGet('unread_only'), FILTER_VALIDATE_BOOLEAN);

            $data = (new NotificationService())->inbox(
                $scope['user_id'],
                $scope['organization_id'],
                $scope['unit_id'],
                $page,
                $perPage,
                $unreadOnly
            );

            return $this->apiOk($data, 'Notifikasi berhasil diambil.');
        } catch (Throwable $e) {
            log_message('error', '[NotificationsController::index] ' . $e->getMessage());
            return $this->apiFail('Gagal mengambil notifikasi.', 500);
        }
    }

    public function unreadCount(): ResponseInterface
    {
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) {
                return $scope;
            }

            $count = (new NotificationService())->unreadCount(
                $scope['user_id'],
                $scope['organization_id'],
                $scope['unit_id']
            );

            return $this->apiOk(['count' => $count], 'Jumlah notifikasi belum dibaca berhasil diambil.');
        } catch (Throwable $e) {
            log_message('error', '[NotificationsController::unreadCount] ' . $e->getMessage());
            return $this->apiFail('Gagal mengambil jumlah notifikasi.', 500);
        }
    }

    public function markRead(int $id): ResponseInterface
    {
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) {
                return $scope;
            }

            $updated = (new NotificationService())->markRead(
                $id,
                $scope['user_id'],
                $scope['organization_id'],
                $scope['unit_id']
            );

            return $this->apiOk(['updated' => $updated], 'Status notifikasi diperbarui.');
        } catch (Throwable $e) {
            log_message('error', '[NotificationsController::markRead] ' . $e->getMessage());
            return $this->apiFail('Gagal memperbarui notifikasi.', 500);
        }
    }

    public function markAllRead(): ResponseInterface
    {
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) {
                return $scope;
            }

            $updated = (new NotificationService())->markAllRead(
                $scope['user_id'],
                $scope['organization_id'],
                $scope['unit_id']
            );

            return $this->apiOk(['updated' => $updated], 'Semua notifikasi ditandai dibaca.');
        } catch (Throwable $e) {
            log_message('error', '[NotificationsController::markAllRead] ' . $e->getMessage());
            return $this->apiFail('Gagal memperbarui notifikasi.', 500);
        }
    }
}
