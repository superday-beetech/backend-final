<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\API\V1;

use App\Core\ApiController;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use Modules\Core\Exceptions\ConflictException;
use Throwable;

final class DeviceManagementController extends ApiController
{
    private function scope(): array|ResponseInterface
    {
        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
        if ($userId < 1) {
            return $this->apiFail('User tidak terautentikasi.', 401);
        }

        try {
            return service('managedDeviceService')->resolveScope($userId);
        } catch (InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 422);
        }
    }

    public function register(): ResponseInterface
    {
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) {
                return $scope;
            }

            $data = $this->getRequestData();
            if (!is_array($data)) {
                throw new InvalidArgumentException('Payload perangkat tidak valid.');
            }

            $allowed = ['device_key', 'device_name', 'device_type', 'platform', 'browser', 'capabilities', 'network'];
            if (array_diff(array_keys($data), $allowed) !== []) {
                throw new InvalidArgumentException('Payload memuat field yang tidak diizinkan.');
            }

            $registered = service('managedDeviceService')->register(
                $scope,
                $data,
                $this->clientIp()
            );

            return $this->apiOk(
                service('managedDeviceService')->present($registered['device']) + ['device_token' => $registered['device_token']],
                'Perangkat terdaftar. Persetujuan admin tetap diperlukan sebelum POS dapat digunakan.'
            );
        } catch (InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[DeviceManagementController::register] ' . $e->getMessage());
            return $this->apiFail('Pendaftaran perangkat gagal.', 500);
        }
    }

    public function heartbeat(): ResponseInterface
    {
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) return $scope;

            $data = $this->getRequestData();
            if (!is_array($data)) throw new InvalidArgumentException('Payload heartbeat tidak valid.');
            $token = $data['device_token'] ?? null;
            if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/i', $token) !== 1) {
                return $this->apiFail('Token perangkat tidak tersedia. Daftarkan ulang terminal.', 401);
            }

            $result = service('managedDeviceService')->heartbeat($scope, $data, $this->clientIp());
            return $this->apiOk($result, 'Heartbeat perangkat diterima.');
        } catch (InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[DeviceManagementController::heartbeat] ' . $e->getMessage());
            return $this->apiFail('Heartbeat perangkat gagal.', 500);
        }
    }

    public function current(): ResponseInterface
    {
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) return $scope;

            $device = service('managedDeviceService')->current($scope, $this->request->getGet('device_key'));
            return $this->apiOk($device, $device ? 'Status perangkat dimuat.' : 'Perangkat belum terdaftar.');
        } catch (InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[DeviceManagementController::current] ' . $e->getMessage());
            return $this->apiFail('Gagal memuat status perangkat.', 500);
        }
    }

    public function index(): ResponseInterface
    {
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) return $scope;

            return $this->apiOk(
                ['items' => service('managedDeviceService')->listDevices($scope)],
                'Daftar perangkat berhasil dimuat.'
            );
        } catch (Throwable $e) {
            log_message('error', '[DeviceManagementController::index] ' . $e->getMessage());
            return $this->apiFail('Gagal memuat daftar perangkat.', 500);
        }
    }

    public function events(int $id): ResponseInterface
    {
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) return $scope;

            return $this->apiOk(
                ['items' => service('managedDeviceService')->events($scope, $id)],
                'Aktivitas perangkat berhasil dimuat.'
            );
        } catch (Throwable $e) {
            log_message('error', '[DeviceManagementController::events] ' . $e->getMessage());
            return $this->apiFail('Gagal memuat aktivitas perangkat.', 500);
        }
    }

    public function changeStatus(int $id): ResponseInterface
    {
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) return $scope;

            $data = $this->getRequestData();
            if (!is_array($data) || array_diff(array_keys($data), ['status', 'reason']) !== []) {
                throw new InvalidArgumentException('Payload status tidak valid.');
            }

            $result = service('managedDeviceService')->changeStatus(
                $scope,
                $id,
                $data['status'] ?? null,
                $data['reason'] ?? ''
            );
            if ($result === null) return $this->apiFail('Perangkat tidak ditemukan.', 404);

            return $this->apiOk($result, 'Status perangkat berhasil diperbarui.');
        } catch (InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[DeviceManagementController::changeStatus] ' . $e->getMessage());
            return $this->apiFail('Gagal mengubah status perangkat.', 500);
        }
    }

    public function updateDeviceIdentity(int $id): ResponseInterface
    {
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) return $scope;

            $data = $this->getRequestData();
            if (!is_array($data) || array_diff(array_keys($data), ['device_name']) !== []) {
                throw new InvalidArgumentException('Payload identitas perangkat tidak valid.');
            }

            $result = service('managedDeviceService')->renameDevice($scope, $id, $data['device_name'] ?? '');
            if ($result === null) return $this->apiFail('Perangkat tidak ditemukan.', 404);

            return $this->apiOk($result, 'Nama perangkat berhasil diperbarui.');
        } catch (InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[DeviceManagementController::updateDeviceIdentity] ' . $e->getMessage());
            return $this->apiFail('Gagal memperbarui nama perangkat.', 500);
        }
    }

    public function updateNetworkAssignment(int $id): ResponseInterface
    {
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) return $scope;

            $data = $this->getRequestData();
            if (!is_array($data) || array_diff(array_keys($data), ['assigned_ip']) !== []) {
                throw new InvalidArgumentException('Payload pemetaan IP tidak valid.');
            }

            $result = service('managedDeviceService')->assignIp($scope, $id, $data['assigned_ip'] ?? null);
            if ($result === null) return $this->apiFail('Perangkat tidak ditemukan.', 404);

            return $this->apiOk($result, 'Pemetaan IP berhasil diperbarui.');
        } catch (InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (ConflictException $e) {
            return $this->apiFail($e->getMessage(), 409);
        } catch (Throwable $e) {
            log_message('error', '[DeviceManagementController::updateNetworkAssignment] ' . $e->getMessage());
            return $this->apiFail('Gagal memperbarui pemetaan IP.', 500);
        }
    }

    private function clientIp(): ?string
    {
        $ip = trim((string) $this->request->getIPAddress());
        return $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null;
    }


}
