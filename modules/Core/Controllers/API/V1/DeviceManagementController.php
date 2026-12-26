<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\API\V1;

use App\Core\ApiController;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use InvalidArgumentException;
use Modules\Core\Services\OrganizationContextService;
use Throwable;

final class DeviceManagementController extends ApiController
{
    private const TYPES = ['server', 'cashier', 'workstation', 'mobile', 'tablet'];
    private const STATUSES = ['active', 'restricted', 'blocked', 'revoked'];

    private function scope(): array|ResponseInterface
    {
        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
        if ($userId < 1) return $this->apiFail('User tidak terautentikasi.', 401);
        $context = (new OrganizationContextService())->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);
        if ($organizationId < 1 || $unitId < 1) return $this->apiFail('Pilih organisasi dan unit aktif terlebih dahulu.', 422);
        return ['user_id' => $userId, 'organization_id' => $organizationId, 'unit_id' => $unitId];
    }

    private function keyHash(mixed $key): string
    {
        if (!is_string($key) || preg_match('/^[a-f0-9-]{32,64}$/i', $key) !== 1) {
            throw new InvalidArgumentException('Identitas perangkat tidak valid.');
        }
        return hash('sha256', strtolower($key));
    }

    private function jsonArray(mixed $value, int $maxBytes = 12000): array
    {
        if (!is_array($value) || strlen((string) json_encode($value)) > $maxBytes) {
            throw new InvalidArgumentException('Data kemampuan perangkat tidak valid atau terlalu besar.');
        }
        return $value;
    }

    public function register(): ResponseInterface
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

            $allowed = [
                'device_key',
                'device_token',
                'device_name',
                'device_type',
                'platform',
                'browser',
                'capabilities',
                'network',
            ];
            if (array_diff(array_keys($data), $allowed) !== []) {
                throw new InvalidArgumentException('Payload memuat field yang tidak diizinkan.');
            }

            $hash = $this->keyHash($data['device_key'] ?? null);
            $name = trim((string) ($data['device_name'] ?? ''));
            $type = (string) ($data['device_type'] ?? 'workstation');
            if ($name === '' || mb_strlen($name) > 120) {
                throw new InvalidArgumentException('Nama perangkat wajib diisi (maksimal 120 karakter).');
            }
            if (!in_array($type, self::TYPES, true)) {
                throw new InvalidArgumentException('Jenis perangkat tidak valid.');
            }

            $suppliedToken = $data['device_token'] ?? null;
            if ($suppliedToken !== null && (
                !is_string($suppliedToken)
                || preg_match('/^[a-f0-9]{64}$/i', $suppliedToken) !== 1
            )) {
                throw new InvalidArgumentException('Token perangkat tidak valid.');
            }

            $capabilities = $this->jsonArray($data['capabilities'] ?? []);
            $network = $this->jsonArray($data['network'] ?? []);
            $deviceToken = bin2hex(random_bytes(32));
            $deviceTokenHash = hash('sha256', $deviceToken);
            $now = date('Y-m-d H:i:s');
            $clientIp = $this->clientIp();

            $db = Database::connect('apps');
            if (!$db->transBegin()) {
                throw new \\RuntimeException('Transaksi pendaftaran perangkat gagal dimulai.');
            }
            $transactionActive = true;

            // Unique key (organization_id, unit_id, device_key_hash) arbitrates
            // simultaneous first registrations. Existing credentials are never overwritten.
            $db->query(
                "INSERT INTO managed_devices
                    (organization_id, unit_id, device_key_hash, device_token_hash,
                     device_name, device_type, platform, browser, status, capabilities,
                     network, current_ip, ip_last_seen_at, last_seen_at, created_by,
                     created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)",
                [
                    $scope['organization_id'],
                    $scope['unit_id'],
                    $hash,
                    $deviceTokenHash,
                    $name,
                    $type,
                    mb_substr((string) ($data['platform'] ?? ''), 0, 120),
                    mb_substr((string) ($data['browser'] ?? ''), 0, 120),
                    json_encode($capabilities, JSON_THROW_ON_ERROR),
                    json_encode($network, JSON_THROW_ON_ERROR),
                    $clientIp,
                    $now,
                    $now,
                    $scope['user_id'],
                    $now,
                    $now,
                ]
            );

            $row = $db->query(
                'SELECT * FROM managed_devices
                 WHERE organization_id = ? AND unit_id = ? AND device_key_hash = ?
                 FOR UPDATE',
                [$scope['organization_id'], $scope['unit_id'], $hash]
            )->getRowArray();

            if (!$row) {
                throw new \\RuntimeException('Perangkat gagal dimuat setelah pendaftaran.');
            }

            $isNewRegistration = hash_equals($deviceTokenHash, (string) $row['device_token_hash']);
            if (!$isNewRegistration) {
                $providedHash = is_string($suppliedToken)
                    ? hash('sha256', strtolower($suppliedToken))
                    : '';

                if ($providedHash === '' || !hash_equals((string) $row['device_token_hash'], $providedHash)) {
                    $db->transRollback();
                    $transactionActive = false;
                    return $this->apiFail(
                        'Perangkat sudah terdaftar. Token lama wajib disertakan untuk memperbarui identitas terminal.',
                        409
                    );
                }

                $updated = $db->table('managed_devices')
                    ->where('id', (int) $row['id'])
                    ->where('organization_id', $scope['organization_id'])
                    ->where('unit_id', $scope['unit_id'])
                    ->update([
                        'device_name' => $name,
                        'device_type' => $type,
                        'platform' => mb_substr((string) ($data['platform'] ?? ''), 0, 120),
                        'browser' => mb_substr((string) ($data['browser'] ?? ''), 0, 120),
                        'capabilities' => json_encode($capabilities, JSON_THROW_ON_ERROR),
                        'network' => json_encode($network, JSON_THROW_ON_ERROR),
                        'current_ip' => $clientIp,
                        'ip_last_seen_at' => $now,
                        'last_seen_at' => $now,
                        'updated_at' => $now,
                    ]);

                if ($updated === false) {
                    throw new \\RuntimeException('Gagal memperbarui identitas perangkat.');
                }

                $row = array_merge($row, [
                    'device_name' => $name,
                    'device_type' => $type,
                    'platform' => mb_substr((string) ($data['platform'] ?? ''), 0, 120),
                    'browser' => mb_substr((string) ($data['browser'] ?? ''), 0, 120),
                    'capabilities' => json_encode($capabilities, JSON_THROW_ON_ERROR),
                    'network' => json_encode($network, JSON_THROW_ON_ERROR),
                    'current_ip' => $clientIp,
                    'ip_last_seen_at' => $now,
                    'last_seen_at' => $now,
                ]);
                $deviceToken = '';
            }

            $eventInserted = $db->table('managed_device_events')->insert([
                'device_id' => (int) $row['id'],
                'organization_id' => $scope['organization_id'],
                'unit_id' => $scope['unit_id'],
                'actor_id' => $scope['user_id'],
                'event_type' => $isNewRegistration ? 'registration_requested' : 'registration_refreshed',
                'to_status' => (string) $row['status'],
                'metadata' => json_encode([
                    'platform' => $data['platform'] ?? null,
                    'browser' => $data['browser'] ?? null,
                ], JSON_THROW_ON_ERROR),
            ]);

            if (!$eventInserted || $db->transStatus() === false || !$db->transCommit()) {
                throw new \\RuntimeException('Pendaftaran perangkat dan audit trail gagal disimpan.');
            }
            $transactionActive = false;

            $response = $this->present($row);
            if ($isNewRegistration) {
                $response['device_token'] = $deviceToken;
            }

            return $this->apiOk(
                $response,
                'Perangkat terdaftar. Persetujuan admin tetap diperlukan sebelum POS dapat digunakan.'
            );
        } catch (InvalidArgumentException $e) {
            if ($db !== null && $transactionActive) {
                $db->transRollback();
            }
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            if ($db !== null && $transactionActive) {
                $db->transRollback();
            }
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
            $hash = $this->keyHash($data['device_key'] ?? null);
            $deviceToken = $data['device_token'] ?? null;
            if (!is_string($deviceToken) || preg_match('/^[a-f0-9]{64}$/i', $deviceToken) !== 1) {
                return $this->apiFail('Token perangkat tidak tersedia. Daftarkan ulang terminal.', 401);
            }
            $tokenHash = hash('sha256', $deviceToken);
            $capabilities = $this->jsonArray($data['capabilities'] ?? []);
            $network = $this->jsonArray($data['network'] ?? []);
            $db = Database::connect('apps');
            $db->table('managed_devices')->where('organization_id', $scope['organization_id'])->where('unit_id', $scope['unit_id'])->where('device_key_hash', $hash)->where('device_token_hash', $tokenHash)->update([
                'capabilities' => json_encode($capabilities, JSON_THROW_ON_ERROR),
                'network' => json_encode($network, JSON_THROW_ON_ERROR),
                'current_ip' => $this->clientIp(),
                'ip_last_seen_at' => date('Y-m-d H:i:s'),
                'last_seen_at' => date('Y-m-d H:i:s'),
            ]);
            $row = $db->table('managed_devices')->where('organization_id', $scope['organization_id'])->where('unit_id', $scope['unit_id'])->where('device_key_hash', $hash)->where('device_token_hash', $tokenHash)->get()->getRowArray();
            if (!$row) return $this->apiFail('Perangkat/token tidak terdaftar atau token sudah dirotasi.', 401);
            return $this->apiOk(['status' => $row['status'], 'device_id' => (int) $row['id'], 'last_seen_at' => $row['last_seen_at']], 'Heartbeat perangkat diterima.');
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
            $hash = $this->keyHash($this->request->getGet('device_key'));
            $row = Database::connect('apps')->table('managed_devices')
                ->where('organization_id', $scope['organization_id'])
                ->where('unit_id', $scope['unit_id'])
                ->where('device_key_hash', $hash)->get()->getRowArray();
            return $this->apiOk($row ? $this->present($row) : null, $row ? 'Status perangkat dimuat.' : 'Perangkat belum terdaftar.');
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
            $rows = Database::connect('apps')->table('managed_devices')
                ->where('organization_id', $scope['organization_id'])->where('unit_id', $scope['unit_id'])
                ->orderBy('last_seen_at', 'DESC')->orderBy('id', 'DESC')->get(200)->getResultArray();
            return $this->apiOk(['items' => array_map(fn (array $row): array => $this->present($row), $rows)], 'Daftar perangkat berhasil dimuat.');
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
            $rows = Database::connect('apps')->table('managed_device_events')
                ->where('device_id', $id)
                ->where('organization_id', $scope['organization_id'])
                ->where('unit_id', $scope['unit_id'])
                ->orderBy('created_at', 'DESC')->orderBy('id', 'DESC')
                ->get(50)->getResultArray();
            return $this->apiOk(['items' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'event_type' => (string) $row['event_type'],
                'from_status' => $row['from_status'],
                'to_status' => $row['to_status'],
                'reason' => $row['reason'],
                'actor_id' => $row['actor_id'] !== null ? (int) $row['actor_id'] : null,
                'created_at' => $row['created_at'],
            ], $rows)], 'Aktivitas perangkat berhasil dimuat.');
        } catch (Throwable $e) {
            log_message('error', '[DeviceManagementController::events] ' . $e->getMessage());
            return $this->apiFail('Gagal memuat aktivitas perangkat.', 500);
        }
    }

    public function changeStatus(int $id): ResponseInterface
    {
        $db = null;
        $active = false;
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) return $scope;
            $data = $this->getRequestData();
            if (!is_array($data)) throw new InvalidArgumentException('Payload status tidak valid.');
            if (array_diff(array_keys($data), ['status', 'reason']) !== []) throw new InvalidArgumentException('Payload memuat field yang tidak diizinkan.');
            $status = $data['status'] ?? null;
            $reason = trim((string) ($data['reason'] ?? ''));
            if (!is_string($status) || !in_array($status, self::STATUSES, true)) throw new InvalidArgumentException('Status perangkat tidak valid.');
            if (mb_strlen($reason) > 255) throw new InvalidArgumentException('Alasan maksimal 255 karakter.');
            $db = Database::connect('apps');
            if (!$db->transBegin()) throw new \RuntimeException('Transaksi status perangkat gagal dimulai.');
            $active = true;
            $row = $db->query('SELECT * FROM managed_devices WHERE id = ? AND organization_id = ? AND unit_id = ? FOR UPDATE', [$id, $scope['organization_id'], $scope['unit_id']])->getRowArray();
            if (!$row) { $db->transRollback(); $active = false; return $this->apiFail('Perangkat tidak ditemukan.', 404); }
            $from = (string) $row['status'];
            if ($from !== $status) {
                $now = date('Y-m-d H:i:s');
                $db->table('managed_devices')->where('id', $id)->update([
                    'status' => $status,
                    'approved_by' => $status === 'active' ? $scope['user_id'] : $row['approved_by'],
                    'approved_at' => $status === 'active' ? $now : $row['approved_at'],
                    'blocked_by' => in_array($status, ['blocked', 'revoked'], true) ? $scope['user_id'] : null,
                    'blocked_at' => in_array($status, ['blocked', 'revoked'], true) ? $now : null,
                    'status_reason' => $reason !== '' ? $reason : null,
                ]);
                $db->table('managed_device_events')->insert([
                    'device_id' => $id, 'organization_id' => $scope['organization_id'], 'unit_id' => $scope['unit_id'],
                    'actor_id' => $scope['user_id'], 'event_type' => 'status_changed', 'from_status' => $from,
                    'to_status' => $status, 'reason' => $reason !== '' ? $reason : null,
                ]);
            }
            if ($db->transStatus() === false || !$db->transCommit()) throw new \RuntimeException('Perubahan status perangkat gagal disimpan.');
            $active = false;
            return $this->apiOk(['id' => $id, 'status' => $status], 'Status perangkat berhasil diperbarui.');
        } catch (InvalidArgumentException $e) {
            if ($db !== null && $active) $db->transRollback();
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            if ($db !== null && $active) $db->transRollback();
            log_message('error', '[DeviceManagementController::changeStatus] ' . $e->getMessage());
            return $this->apiFail('Gagal mengubah status perangkat.', 500);
        }
    }

    public function updateDeviceIdentity(int $id): ResponseInterface
    {
        $db = null;
        $transactionActive = false;
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) return $scope;
            $data = $this->getRequestData();
            if (!is_array($data) || array_diff(array_keys($data), ['device_name']) !== []) {
                throw new InvalidArgumentException('Payload identitas perangkat tidak valid.');
            }
            $name = trim((string) ($data['device_name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 120) {
                throw new InvalidArgumentException('Nama perangkat wajib diisi (maksimal 120 karakter).');
            }
            $db = Database::connect('apps');
            if (!$db->transBegin()) throw new \RuntimeException('Transaksi nama perangkat gagal dimulai.');
            $transactionActive = true;
            $row = $db->query('SELECT device_name FROM managed_devices WHERE id = ? AND organization_id = ? AND unit_id = ? FOR UPDATE', [$id, $scope['organization_id'], $scope['unit_id']])->getRowArray();
            if (!$row) {
                $db->transRollback();
                $transactionActive = false;
                return $this->apiFail('Perangkat tidak ditemukan.', 404);
            }
            $previous = (string) $row['device_name'];
            if ($previous !== $name) {
                $db->table('managed_devices')->where('id', $id)->update(['device_name' => $name]);
                $db->table('managed_device_events')->insert([
                    'device_id' => $id, 'organization_id' => $scope['organization_id'], 'unit_id' => $scope['unit_id'],
                    'actor_id' => $scope['user_id'], 'event_type' => 'device_name_changed',
                    'metadata' => json_encode(['from' => $previous, 'to' => $name], JSON_THROW_ON_ERROR),
                ]);
            }
            if ($db->transStatus() === false || !$db->transCommit()) throw new \RuntimeException('Nama perangkat gagal disimpan bersama audit trail.');
            $transactionActive = false;
            return $this->apiOk(['id' => $id, 'device_name' => $name], 'Nama perangkat berhasil diperbarui.');
        } catch (InvalidArgumentException $e) {
            if ($db !== null && $transactionActive) $db->transRollback();
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            if ($db !== null && $transactionActive) $db->transRollback();
            log_message('error', '[DeviceManagementController::updateDeviceIdentity] ' . $e->getMessage());
            return $this->apiFail('Gagal memperbarui nama perangkat.', 500);
        }
    }

    public function updateNetworkAssignment(int $id): ResponseInterface
    {
        $db = null;
        $transactionActive = false;
        try {
            $scope = $this->scope();
            if ($scope instanceof ResponseInterface) return $scope;
            $data = $this->getRequestData();
            if (!is_array($data) || array_diff(array_keys($data), ['assigned_ip']) !== []) {
                throw new InvalidArgumentException('Payload pemetaan IP tidak valid.');
            }
            $ip = $data['assigned_ip'] ?? null;
            if ($ip !== null && $ip !== '') {
                if (!is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
                    throw new InvalidArgumentException('IP yang ditetapkan harus berupa alamat IPv4 atau IPv6 yang valid.');
                }
                $ip = trim($ip);
            } else {
                $ip = null;
            }
            $db = Database::connect('apps');
            if (!$db->transBegin()) throw new \RuntimeException('Transaksi pemetaan IP gagal dimulai.');
            $transactionActive = true;
            $row = $db->query('SELECT id, assigned_ip FROM managed_devices WHERE id = ? AND organization_id = ? AND unit_id = ? FOR UPDATE', [$id, $scope['organization_id'], $scope['unit_id']])->getRowArray();
            if (!$row) {
                $db->transRollback();
                $transactionActive = false;
                return $this->apiFail('Perangkat tidak ditemukan.', 404);
            }
            if ($ip !== null) {
                $duplicate = $db->table('managed_devices')->select('id')
                    ->where('organization_id', $scope['organization_id'])->where('unit_id', $scope['unit_id'])
                    ->where('assigned_ip', $ip)->where('id !=', $id)->get()->getRowArray();
                if ($duplicate) {
                    $db->transRollback();
                    $transactionActive = false;
                    return $this->apiFail('IP tersebut sudah ditetapkan ke perangkat lain dalam unit ini.', 409);
                }
            }
            $previous = $row['assigned_ip'];
            if ($previous !== $ip) {
                $db->table('managed_devices')->where('id', $id)->update(['assigned_ip' => $ip]);
                $db->table('managed_device_events')->insert([
                    'device_id' => $id, 'organization_id' => $scope['organization_id'], 'unit_id' => $scope['unit_id'],
                    'actor_id' => $scope['user_id'], 'event_type' => 'ip_assignment_changed',
                    'metadata' => json_encode(['from' => $previous, 'to' => $ip], JSON_THROW_ON_ERROR),
                ]);
            }
            if ($db->transStatus() === false || !$db->transCommit()) {
                throw new \RuntimeException('Pemetaan IP atau audit trail gagal disimpan.');
            }
            $transactionActive = false;
            return $this->apiOk(['id' => $id, 'assigned_ip' => $ip], 'Pemetaan IP berhasil diperbarui.');
        } catch (InvalidArgumentException $e) {
            if ($db !== null && $transactionActive) $db->transRollback();
            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            if ($db !== null && $transactionActive) $db->transRollback();

            if ($this->isDuplicateKeyError($e)) {
                return $this->apiFail('IP tersebut sudah ditetapkan ke perangkat lain dalam unit ini.', 409);
            }

            log_message('error', '[DeviceManagementController::updateNetworkAssignment] ' . $e->getMessage());
            return $this->apiFail('Gagal memperbarui pemetaan IP.', 500);
        }
    }

    private function isDuplicateKeyError(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if ((int) $current->getCode() === 1062) {
                return true;
            }

            $message = strtolower($current->getMessage());
            if (
                str_contains($message, 'duplicate entry')
                || str_contains($message, 'uq_managed_device_assigned_ip')
            ) {
                return true;
            }
        }

        return false;
    }

    private function clientIp(): ?string
    {
        $ip = trim((string) $this->request->getIPAddress());
        return $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null;
    }

    private function printerConfiguration(int $organizationId, int $unitId, string $deviceKeyHash): array
    {
        try {
            $row = Database::connect('apps')->query(
                'SELECT configuration, device_name, device_type, updated_at
                   FROM printer_device_configurations
                  WHERE organization_id = ? AND unit_id = ? AND SHA2(LOWER(device_key), 256) = ?
                  LIMIT 1',
                [$organizationId, $unitId, $deviceKeyHash]
            )->getRowArray();
            if (!$row) return ['registered' => false, 'profiles' => [], 'routes' => []];
            $config = json_decode((string) $row['configuration'], true);
            $config = is_array($config) ? $config : [];
            $profiles = is_array($config['profiles'] ?? null) ? $config['profiles'] : [];
            $routes = is_array($config['routes'] ?? null) ? $config['routes'] : [];
            $mapped = [];
            foreach (['receipt', 'label', 'invoice', 'report', 'document'] as $purpose) {
                $profileId = $routes[$purpose] ?? '';
                $profile = null;
                foreach ($profiles as $candidate) {
                    if (is_array($candidate) && ($candidate['id'] ?? null) === $profileId) { $profile = $candidate; break; }
                }
                $mapped[$purpose] = $profile ? [
                    'profile_id' => $profileId,
                    'profile_name' => (string) ($profile['name'] ?? ''),
                    'printer_name' => (string) ($profile['deviceName'] ?? ''),
                    'connection' => (string) ($profile['connection'] ?? ''),
                ] : null;
            }
            return ['registered' => true, 'device_name' => (string) $row['device_name'], 'profiles_count' => count($profiles), 'routes' => $mapped, 'updated_at' => $row['updated_at']];
        } catch (Throwable $e) {
            log_message('warning', '[DeviceManagementController::printerConfiguration] ' . $e->getMessage());
            return ['registered' => false, 'profiles' => [], 'routes' => [], 'error' => 'unavailable'];
        }
    }

    private function present(array $row): array
    {
        $decode = static function ($value): array {
            $decoded = json_decode((string) ($value ?? ''), true);
            return is_array($decoded) ? $decoded : [];
        };
        return [
            'id' => (int) $row['id'], 'device_name' => (string) $row['device_name'],
            'device_type' => (string) $row['device_type'], 'platform' => $row['platform'],
            'browser' => $row['browser'], 'status' => (string) $row['status'],
            'capabilities' => $decode($row['capabilities']), 'network' => $decode($row['network']),
            'current_ip' => $row['current_ip'] ?? null,
            'assigned_ip' => $row['assigned_ip'] ?? null,
            'ip_last_seen_at' => $row['ip_last_seen_at'] ?? null,
            'printer_configuration' => $this->printerConfiguration((int) $row['organization_id'], (int) $row['unit_id'], (string) $row['device_key_hash']),
            'last_seen_at' => $row['last_seen_at'], 'status_reason' => $row['status_reason'],
            'created_at' => $row['created_at'],
        ];
    }
}
