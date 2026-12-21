<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\API\V1;

use App\Core\ApiController;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use InvalidArgumentException;
use Modules\Core\Services\OrganizationContextService;
use Throwable;

final class PrinterDevicesController extends ApiController
{
    private function scope(): array|ResponseInterface
    {
        $user = service('authResolver')->getAuthenticatedUser();
        $userId = (int) ($user?->id ?? 0);
        if ($userId < 1) {
            return $this->apiFail('User tidak terautentikasi.', 401);
        }

        $context = (new OrganizationContextService())->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);
        if ($organizationId < 1 || $unitId < 1) {
            return $this->apiFail('Pilih organisasi dan unit aktif terlebih dahulu.', 422);
        }

        return [
            'user_id' => $userId,
            'organization_id' => $organizationId,
            'unit_id' => $unitId,
        ];
    }

    public function current(): ResponseInterface
    {
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) {
                return $scope;
            }

            $deviceKey = trim((string) $this->request->getGet('device_key'));
            $this->validateDeviceKey($deviceKey);

            $db = Database::connect('apps');
            $row = $db->table('printer_device_configurations')
                ->where('organization_id', $scope['organization_id'])
                ->where('unit_id', $scope['unit_id'])
                ->where('device_key', $deviceKey)
                ->get()->getRowArray();

            if ($row === null) {
                return $this->apiOk([
                    'device_key' => $deviceKey,
                    'scope' => ['organization_id' => $scope['organization_id'], 'unit_id' => $scope['unit_id']],
                    'device_name' => '',
                    'device_type' => 'cashier',
                    'configuration' => [
                        'profiles' => [],
                        'routes' => [
                            'receipt' => '',
                            'label' => '',
                            'invoice' => '',
                            'report' => '',
                            'document' => '',
                        ],
                    ],
                    'registered' => false,
                    'config_version' => 0,
                ], 'Perangkat belum terdaftar.');
            }

            $configuration = json_decode((string) $row['configuration'], true);
            if (!is_array($configuration)) {
                $configuration = ['profiles' => [], 'routes' => []];
            }

            return $this->apiOk([
                'device_key' => $deviceKey,
                'scope' => ['organization_id' => $scope['organization_id'], 'unit_id' => $scope['unit_id']],
                'device_name' => (string) $row['device_name'],
                'device_type' => (string) $row['device_type'],
                'configuration' => $configuration,
                'registered' => true,
                'config_version' => (int) ($row['config_version'] ?? 0),
                'updated_at' => $row['updated_at'] ?? null,
            ], 'Konfigurasi perangkat berhasil dimuat.');
        } catch (InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', '[PrinterDevicesController::current] ' . $e->getMessage());
            return $this->apiFail('Gagal memuat konfigurasi printer perangkat.', 500);
        }
    }

    public function save(): ResponseInterface
    {
        $db = null;
        $transactionActive = false;
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) {
                return $scope;
            }

            $data = $this->getRequestData();
            if (!is_array($data)) {
                throw new InvalidArgumentException('Payload perangkat tidak valid.');
            }

            $allowed = ['device_key', 'device_name', 'device_type', 'configuration', 'expected_version'];
            $unknown = array_diff(array_keys($data), $allowed);
            if ($unknown !== []) {
                throw new InvalidArgumentException('Field tidak diizinkan: ' . implode(', ', $unknown));
            }

            $deviceKey = trim((string) ($data['device_key'] ?? ''));
            $this->validateDeviceKey($deviceKey);

            $deviceName = trim((string) ($data['device_name'] ?? ''));
            if ($deviceName === '' || mb_strlen($deviceName) > 120) {
                throw new InvalidArgumentException('Nama perangkat wajib diisi (maksimal 120 karakter).');
            }

            $expectedVersion = $data['expected_version'] ?? null;
            if (!is_int($expectedVersion) || $expectedVersion < 0) {
                throw new InvalidArgumentException('Versi konfigurasi wajib dikirim dan harus berupa bilangan bulat non-negatif.');
            }

            $deviceType = (string) ($data['device_type'] ?? 'cashier');
            if (!in_array($deviceType, ['server', 'cashier', 'workstation'], true)) {
                throw new InvalidArgumentException('Jenis perangkat tidak valid.');
            }

            $configuration = $data['configuration'] ?? null;
            if (!is_array($configuration) || !is_array($configuration['profiles'] ?? null) || !is_array($configuration['routes'] ?? null)) {
                throw new InvalidArgumentException('Struktur konfigurasi printer tidak valid.');
            }
            if (count($configuration['profiles']) > 50 || strlen((string) json_encode($configuration)) > 65535) {
                throw new InvalidArgumentException('Konfigurasi printer terlalu besar.');
            }

            if (isset($configuration['pos'])) {
                $pos = $configuration['pos'];
                if (!is_array($pos)
                    || !in_array($pos['paperWidth'] ?? null, ['58', '80'], true)
                    || !(($pos['templateId'] ?? null) === null || (is_int($pos['templateId']) && $pos['templateId'] > 0))
                    || !is_bool($pos['autoPrint'] ?? null)
                    || !is_int($pos['copies'] ?? null)
                    || $pos['copies'] < 1 || $pos['copies'] > 5) {
                    throw new InvalidArgumentException('Pengaturan cetak POS tidak valid.');
                }
            }

            $profileIds = [];
            $profilesById = [];
            foreach ($configuration['profiles'] as $profile) {
                if (!is_array($profile)
                    || !is_string($profile['id'] ?? null) || trim($profile['id']) === '' || strlen($profile['id']) > 64
                    || in_array($profile['id'], $profileIds, true)
                    || !is_string($profile['name'] ?? null) || trim($profile['name']) === '' || mb_strlen($profile['name']) > 120
                    || !is_string($profile['deviceName'] ?? null) || trim($profile['deviceName']) === '' || mb_strlen($profile['deviceName']) > 255
                    || !in_array($profile['adapter'] ?? null, ['browser', 'electron', 'qz'], true)
                    || !in_array($profile['connection'] ?? null, ['system', 'usb', 'bluetooth', 'network'], true)
                    || !in_array($profile['protocol'] ?? null, ['html', 'pdf'], true)
                    || !is_numeric($profile['paperWidthMm'] ?? null) || (float) $profile['paperWidthMm'] < 1 || (float) $profile['paperWidthMm'] > 1000
                    || !is_numeric($profile['paperHeightMm'] ?? null) || (float) $profile['paperHeightMm'] < 0 || (float) $profile['paperHeightMm'] > 2000
                    || !is_numeric($profile['marginMm'] ?? null) || (float) $profile['marginMm'] < 0 || (float) $profile['marginMm'] > 30) {
                    throw new InvalidArgumentException('Salah satu profil printer tidak valid.');
                }
                $profileIds[] = $profile['id'];
                $profilesById[$profile['id']] = $profile;
            }

            foreach (['receipt', 'label', 'invoice', 'report', 'document'] as $purpose) {
                $route = $configuration['routes'][$purpose] ?? '';
                if (!is_string($route) || ($route !== '' && !in_array($route, $profileIds, true))) {
                    throw new InvalidArgumentException('Pemetaan printer ' . $purpose . ' tidak valid.');
                }
                if ($route !== '' && in_array($purpose, ['receipt', 'label'], true)
                    && ($profilesById[$route]['protocol'] ?? null) !== 'html') {
                    throw new InvalidArgumentException('Printer ' . $purpose . ' wajib menggunakan protokol HTML.');
                }
                if ($route !== '' && in_array($purpose, ['report', 'invoice'], true)
                    && ($profilesById[$route]['adapter'] ?? null) !== 'browser'
                    && ($profilesById[$route]['protocol'] ?? null) !== 'pdf') {
                    throw new InvalidArgumentException('Printer ' . $purpose . ' non-Browser wajib menggunakan protokol PDF.');
                }
            }

            $db = Database::connect('apps');
            $now = date('Y-m-d H:i:s');
            $json = json_encode($configuration, JSON_THROW_ON_ERROR);

            if (!$db->transBegin()) {
                throw new \RuntimeException('Transaksi konfigurasi printer tidak dapat dimulai.');
            }
            $transactionActive = true;
            $db->query(
                'INSERT INTO printer_device_configurations
                    (organization_id, unit_id, device_key, device_name, device_type, configuration, config_version, created_by, updated_by, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)',
                [
                    $scope['organization_id'],
                    $scope['unit_id'],
                    $deviceKey,
                    $deviceName,
                    $deviceType,
                    json_encode(['profiles' => [], 'routes' => [
                        'receipt' => '', 'label' => '', 'invoice' => '', 'report' => '', 'document' => '',
                    ]], JSON_THROW_ON_ERROR),
                    $scope['user_id'],
                    $scope['user_id'],
                    $now,
                    $now,
                ]
            );

            $row = $db->query(
                'SELECT id, config_version
                   FROM printer_device_configurations
                  WHERE organization_id = ? AND unit_id = ? AND device_key = ?
                  FOR UPDATE',
                [$scope['organization_id'], $scope['unit_id'], $deviceKey]
            )->getRowArray();

            if ($row === null) {
                $db->transRollback();
                $transactionActive = false;
                return $this->apiFail('Konfigurasi perangkat gagal dikunci. Silakan ulangi.', 503);
            }

            $currentVersion = (int) $row['config_version'];
            if ($currentVersion !== $expectedVersion) {
                $db->transRollback();
                $transactionActive = false;
                return $this->apiFail(
                    'Konfigurasi perangkat telah berubah di tab/perangkat lain. Muat ulang konfigurasi sebelum menyimpan kembali.',
                    409
                );
            }

            $nextVersion = $currentVersion + 1;
            $db->query(
                'UPDATE printer_device_configurations
                    SET device_name = ?, device_type = ?, configuration = ?,
                        config_version = ?, updated_by = ?, updated_at = ?
                  WHERE id = ? AND config_version = ?',
                [
                    $deviceName,
                    $deviceType,
                    $json,
                    $nextVersion,
                    $scope['user_id'],
                    $now,
                    (int) $row['id'],
                    $currentVersion,
                ]
            );

            if ($db->affectedRows() !== 1 || $db->transStatus() === false) {
                $db->transRollback();
                $transactionActive = false;
                return $this->apiFail('Konfigurasi tidak dapat disimpan secara konsisten. Silakan muat ulang.', 409);
            }

            $committed = $db->transCommit();
            $transactionActive = false;
            if ($committed === false || $db->transStatus() === false) {
                return $this->apiFail('Transaksi penyimpanan konfigurasi gagal dikonfirmasi.', 500);
            }

            return $this->apiOk([
                'device_key' => $deviceKey,
                'scope' => ['organization_id' => $scope['organization_id'], 'unit_id' => $scope['unit_id']],
                'device_name' => $deviceName,
                'device_type' => $deviceType,
                'configuration' => $configuration,
                'registered' => true,
                'config_version' => $nextVersion,
            ], 'Konfigurasi printer perangkat berhasil disimpan ke database.');
        } catch (InvalidArgumentException $e) {
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            if ($db !== null && $transactionActive) {
                try {
                    $db->transRollback();
                } catch (Throwable $rollbackError) {
                    log_message('error', '[PrinterDevicesController::save] Rollback gagal: ' . $rollbackError->getMessage());
                }
            }
            log_message('error', '[PrinterDevicesController::save] ' . $e->getMessage());
            return $this->apiFail('Gagal menyimpan konfigurasi printer perangkat.', 500);
        }
    }

    private function validateDeviceKey(string $deviceKey): void
    {
        if (preg_match('/^[a-f0-9-]{32,64}$/i', $deviceKey) !== 1) {
            throw new InvalidArgumentException('Identitas perangkat tidak valid. Muat ulang halaman untuk membuat identitas baru.');
        }
    }
}
