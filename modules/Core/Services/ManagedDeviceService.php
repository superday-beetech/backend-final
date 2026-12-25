<?php

declare(strict_types=1);

namespace Modules\\Core\\Services;

use CodeIgniter\\Database\\BaseConnection;
use InvalidArgumentException;
use Modules\Core\Exceptions\ConflictException;
use RuntimeException;
use Throwable;

/**
 * Shared domain service for managed terminal identity and authorization.
 *
 * The managed-device table is the authoritative source for device identity,
 * enrollment token and approval state. Printer configuration remains stored
 * in its existing table and is keyed by the same normalized device key.
 */
final class ManagedDeviceService
{
    public function __construct(private BaseConnection $db)
    {
    }

    /**
     * Resolve the authenticated user's active organization and unit.
     *
     * @return array{user_id:int,organization_id:int,unit_id:int}
     */
    public function resolveScope(int $userId): array
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('User tidak terautentikasi.');
        }

        $context = service('organizationContext')->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);

        if ($organizationId < 1 || $unitId < 1) {
            throw new InvalidArgumentException('Pilih organisasi dan unit aktif terlebih dahulu.');
        }

        return [
            'user_id' => $userId,
            'organization_id' => $organizationId,
            'unit_id' => $unitId,
        ];
    }

    public function normalizeDeviceKey(mixed $key): string
    {
        if (!is_string($key) || preg_match('/^[a-f0-9-]{32,64}$/i', $key) !== 1) {
            throw new InvalidArgumentException('Identitas perangkat tidak valid.');
        }

        return strtolower($key);
    }

    public function hashDeviceKey(mixed $key): string
    {
        return hash('sha256', $this->normalizeDeviceKey($key));
    }

    /**
     * Return null when the device is approved for this user's active scope.
     * Otherwise return a stable denial reason for the RBAC audit response.
     */
    public function authorize(int $userId, mixed $deviceKey, mixed $deviceToken): ?string
    {
        try {
            $key = $this->normalizeDeviceKey($deviceKey);
        } catch (InvalidArgumentException) {
            return 'device_not_registered';
        }

        if (!is_string($deviceToken) || preg_match('/^[a-f0-9]{64}$/i', $deviceToken) !== 1) {
            return 'device_not_registered';
        }

        try {
            $scope = $this->resolveScope($userId);
        } catch (InvalidArgumentException) {
            return 'device_scope_unavailable';
        }

        try {
            $row = $this->db->table('managed_devices')
                ->select('status')
                ->where('organization_id', $scope['organization_id'])
                ->where('unit_id', $scope['unit_id'])
                ->where('device_key_hash', hash('sha256', $key))
                ->where('device_token_hash', hash('sha256', strtolower($deviceToken)))
                ->get()
                ->getRowArray();

            if ($row === null) {
                return 'device_not_registered';
            }

            return (string) $row['status'] === 'active'
                ? null
                : 'device_not_authorized';
        } catch (Throwable $e) {
            log_message('critical', '[ManagedDeviceService::authorize] ' . $e->getMessage());
            return 'device_authorization_unavailable';
        }
    }

    /**
     * Register or re-enroll a device and its audit event atomically.
     *
     * @param array{user_id:int,organization_id:int,unit_id:int} $scope
     * @return array{device:array<string,mixed>,device_token:string}
     */
    public function register(array $scope, array $data, ?string $clientIp): array
    {
        $keyHash = $this->hashDeviceKey($data['device_key'] ?? null);
        $name = trim((string) ($data['device_name'] ?? ''));
        $type = (string) ($data['device_type'] ?? 'workstation');

        if ($name === '' || mb_strlen($name) > 120) {
            throw new InvalidArgumentException('Nama perangkat wajib diisi (maksimal 120 karakter).');
        }

        if (!in_array($type, ['server', 'cashier', 'workstation', 'mobile', 'tablet'], true)) {
            throw new InvalidArgumentException('Jenis perangkat tidak valid.');
        }

        $capabilities = $this->jsonArray($data['capabilities'] ?? []);
        $network = $this->jsonArray($data['network'] ?? []);
        $deviceToken = bin2hex(random_bytes(32));
        $deviceTokenHash = hash('sha256', $deviceToken);
        $now = date('Y-m-d H:i:s');

        if (!$this->db->transBegin()) {
            throw new RuntimeException('Transaksi pendaftaran perangkat gagal dimulai.');
        }

        try {
            $result = $this->db->query(
                "INSERT INTO managed_devices
                    (organization_id, unit_id, device_key_hash, device_token_hash,
                     device_name, device_type, platform, browser, status, capabilities,
                     network, current_ip, ip_last_seen_at, last_seen_at, created_by,
                     created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    id = LAST_INSERT_ID(id),
                    device_token_hash = VALUES(device_token_hash),
                    device_name = VALUES(device_name),
                    device_type = VALUES(device_type),
                    platform = VALUES(platform),
                    browser = VALUES(browser),
                    capabilities = VALUES(capabilities),
                    network = VALUES(network),
                    current_ip = VALUES(current_ip),
                    ip_last_seen_at = VALUES(ip_last_seen_at),
                    last_seen_at = VALUES(last_seen_at),
                    updated_at = VALUES(updated_at)",
                [
                    $scope['organization_id'],
                    $scope['unit_id'],
                    $keyHash,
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

            if ($result === false) {
                throw new RuntimeException('Gagal menyimpan identitas perangkat.');
            }

            $device = $this->db->table('managed_devices')
                ->where('organization_id', $scope['organization_id'])
                ->where('unit_id', $scope['unit_id'])
                ->where('device_key_hash', $keyHash)
                ->get()
                ->getRowArray();

            if ($device === null) {
                throw new RuntimeException('Perangkat gagal dimuat setelah pendaftaran.');
            }

            $eventInserted = $this->db->table('managed_device_events')->insert([
                'device_id' => (int) $device['id'],
                'organization_id' => $scope['organization_id'],
                'unit_id' => $scope['unit_id'],
                'actor_id' => $scope['user_id'],
                'event_type' => 'registration_requested',
                'to_status' => (string) $device['status'],
                'metadata' => json_encode([
                    'platform' => $data['platform'] ?? null,
                    'browser' => $data['browser'] ?? null,
                ], JSON_THROW_ON_ERROR),
            ]);

            if (!$eventInserted || $this->db->transStatus() === false) {
                throw new RuntimeException('Gagal mencatat audit pendaftaran perangkat.');
            }

            if (!$this->db->transCommit()) {
                throw new RuntimeException('Pendaftaran perangkat gagal dikonfirmasi.');
            }

            return [
                'device' => $device,
                'device_token' => $deviceToken,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** @param array{user_id:int,organization_id:int,unit_id:int} $scope */
    public function heartbeat(array $scope, array $data, ?string $clientIp): array
    {
        $keyHash = $this->hashDeviceKey($data['device_key'] ?? null);
        $token = $data['device_token'] ?? null;
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/i', $token) !== 1) {
            throw new InvalidArgumentException('Token perangkat tidak tersedia. Daftarkan ulang terminal.');
        }

        $tokenHash = hash('sha256', strtolower($token));
        $capabilities = $this->jsonArray($data['capabilities'] ?? []);
        $network = $this->jsonArray($data['network'] ?? []);
        $now = date('Y-m-d H:i:s');

        $this->db->table('managed_devices')
            ->where('organization_id', $scope['organization_id'])
            ->where('unit_id', $scope['unit_id'])
            ->where('device_key_hash', $keyHash)
            ->where('device_token_hash', $tokenHash)
            ->update([
                'capabilities' => json_encode($capabilities, JSON_THROW_ON_ERROR),
                'network' => json_encode($network, JSON_THROW_ON_ERROR),
                'current_ip' => $clientIp,
                'ip_last_seen_at' => $now,
                'last_seen_at' => $now,
            ]);

        $row = $this->db->table('managed_devices')
            ->select('id, status, last_seen_at')
            ->where('organization_id', $scope['organization_id'])
            ->where('unit_id', $scope['unit_id'])
            ->where('device_key_hash', $keyHash)
            ->where('device_token_hash', $tokenHash)
            ->get()
            ->getRowArray();

        if ($row === null) {
            throw new InvalidArgumentException('Perangkat/token tidak terdaftar atau token sudah dirotasi.');
        }

        return [
            'status' => (string) $row['status'],
            'device_id' => (int) $row['id'],
            'last_seen_at' => $row['last_seen_at'],
        ];
    }

    /** @param array{user_id:int,organization_id:int,unit_id:int} $scope */
    public function current(array $scope, mixed $deviceKey): ?array
    {
        $row = $this->db->table('managed_devices')
            ->where('organization_id', $scope['organization_id'])
            ->where('unit_id', $scope['unit_id'])
            ->where('device_key_hash', $this->hashDeviceKey($deviceKey))
            ->get()
            ->getRowArray();

        return $row === null ? null : $this->present($row);
    }

    /** @param array{user_id:int,organization_id:int,unit_id:int} $scope */
    public function listDevices(array $scope): array
    {
        $rows = $this->db->table('managed_devices')
            ->where('organization_id', $scope['organization_id'])
            ->where('unit_id', $scope['unit_id'])
            ->orderBy('last_seen_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->get(200)
            ->getResultArray();

        return array_map(fn (array $row): array => $this->present($row), $rows);
    }

    /** @param array{user_id:int,organization_id:int,unit_id:int} $scope */
    public function events(array $scope, int $deviceId): array
    {
        $rows = $this->db->table('managed_device_events')
            ->where('device_id', $deviceId)
            ->where('organization_id', $scope['organization_id'])
            ->where('unit_id', $scope['unit_id'])
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->get(50)
            ->getResultArray();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'event_type' => (string) $row['event_type'],
            'from_status' => $row['from_status'],
            'to_status' => $row['to_status'],
            'reason' => $row['reason'],
            'actor_id' => $row['actor_id'] !== null ? (int) $row['actor_id'] : null,
            'created_at' => $row['created_at'],
        ], $rows);
    }

    /** @param array{user_id:int,organization_id:int,unit_id:int} $scope */
    public function changeStatus(array $scope, int $deviceId, mixed $status, mixed $reason): ?array
    {
        if (!is_string($status) || !in_array($status, ['active', 'restricted', 'blocked', 'revoked'], true)) {
            throw new InvalidArgumentException('Status perangkat tidak valid.');
        }
        $reason = trim((string) ($reason ?? ''));
        if (mb_strlen($reason) > 255) {
            throw new InvalidArgumentException('Alasan maksimal 255 karakter.');
        }

        $this->beginTransaction('status perangkat');
        try {
            $row = $this->db->query(
                'SELECT * FROM managed_devices WHERE id = ? AND organization_id = ? AND unit_id = ? FOR UPDATE',
                [$deviceId, $scope['organization_id'], $scope['unit_id']]
            )->getRowArray();

            if ($row === null) {
                $this->db->transRollback();
                return null;
            }

            $from = (string) $row['status'];
            if ($from !== $status) {
                $now = date('Y-m-d H:i:s');
                $updated = $this->db->table('managed_devices')->where('id', $deviceId)->update([
                    'status' => $status,
                    'approved_by' => $status === 'active' ? $scope['user_id'] : $row['approved_by'],
                    'approved_at' => $status === 'active' ? $now : $row['approved_at'],
                    'blocked_by' => in_array($status, ['blocked', 'revoked'], true) ? $scope['user_id'] : null,
                    'blocked_at' => in_array($status, ['blocked', 'revoked'], true) ? $now : null,
                    'status_reason' => $reason !== '' ? $reason : null,
                ]);
                $event = $this->db->table('managed_device_events')->insert([
                    'device_id' => $deviceId,
                    'organization_id' => $scope['organization_id'],
                    'unit_id' => $scope['unit_id'],
                    'actor_id' => $scope['user_id'],
                    'event_type' => 'status_changed',
                    'from_status' => $from,
                    'to_status' => $status,
                    'reason' => $reason !== '' ? $reason : null,
                ]);
                if (!$updated || !$event) {
                    throw new RuntimeException('Perubahan status perangkat atau audit trail gagal disimpan.');
                }
            }

            $this->commitTransaction('status perangkat');
            return ['id' => $deviceId, 'status' => $status];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** @param array{user_id:int,organization_id:int,unit_id:int} $scope */
    public function renameDevice(array $scope, int $deviceId, mixed $deviceName): ?array
    {
        $name = trim((string) ($deviceName ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            throw new InvalidArgumentException('Nama perangkat wajib diisi (maksimal 120 karakter).');
        }

        $this->beginTransaction('nama perangkat');
        try {
            $row = $this->db->query(
                'SELECT device_name FROM managed_devices WHERE id = ? AND organization_id = ? AND unit_id = ? FOR UPDATE',
                [$deviceId, $scope['organization_id'], $scope['unit_id']]
            )->getRowArray();

            if ($row === null) {
                $this->db->transRollback();
                return null;
            }

            $previous = (string) $row['device_name'];
            if ($previous !== $name) {
                $updated = $this->db->table('managed_devices')->where('id', $deviceId)->update(['device_name' => $name]);
                $event = $this->db->table('managed_device_events')->insert([
                    'device_id' => $deviceId,
                    'organization_id' => $scope['organization_id'],
                    'unit_id' => $scope['unit_id'],
                    'actor_id' => $scope['user_id'],
                    'event_type' => 'device_name_changed',
                    'metadata' => json_encode(['from' => $previous, 'to' => $name], JSON_THROW_ON_ERROR),
                ]);
                if (!$updated || !$event) {
                    throw new RuntimeException('Nama perangkat gagal disimpan bersama audit trail.');
                }
            }

            $this->commitTransaction('nama perangkat');
            return ['id' => $deviceId, 'device_name' => $name];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** @param array{user_id:int,organization_id:int,unit_id:int} $scope */
    public function assignIp(array $scope, int $deviceId, mixed $assignedIp): ?array
    {
        if ($assignedIp !== null && $assignedIp !== '') {
            if (!is_string($assignedIp) || filter_var($assignedIp, FILTER_VALIDATE_IP) === false) {
                throw new InvalidArgumentException('IP yang ditetapkan harus berupa alamat IPv4 atau IPv6 yang valid.');
            }
            $ip = trim($assignedIp);
        } else {
            $ip = null;
        }

        $this->beginTransaction('pemetaan IP');
        try {
            $row = $this->db->query(
                'SELECT id, assigned_ip FROM managed_devices WHERE id = ? AND organization_id = ? AND unit_id = ? FOR UPDATE',
                [$deviceId, $scope['organization_id'], $scope['unit_id']]
            )->getRowArray();

            if ($row === null) {
                $this->db->transRollback();
                return null;
            }

            if ($ip !== null) {
                $duplicate = $this->db->table('managed_devices')->select('id')
                    ->where('organization_id', $scope['organization_id'])
                    ->where('unit_id', $scope['unit_id'])
                    ->where('assigned_ip', $ip)
                    ->where('id !=', $deviceId)
                    ->get()
                    ->getRowArray();
                if ($duplicate) {
                    throw new ConflictException('IP tersebut sudah ditetapkan ke perangkat lain dalam unit ini.');
                }
            }

            $previous = $row['assigned_ip'];
            if ($previous !== $ip) {
                $updated = $this->db->table('managed_devices')->where('id', $deviceId)->update(['assigned_ip' => $ip]);
                $event = $this->db->table('managed_device_events')->insert([
                    'device_id' => $deviceId,
                    'organization_id' => $scope['organization_id'],
                    'unit_id' => $scope['unit_id'],
                    'actor_id' => $scope['user_id'],
                    'event_type' => 'ip_assignment_changed',
                    'metadata' => json_encode(['from' => $previous, 'to' => $ip], JSON_THROW_ON_ERROR),
                ]);
                if (!$updated || !$event) {
                    throw new RuntimeException('Pemetaan IP atau audit trail gagal disimpan.');
                }
            }

            $this->commitTransaction('pemetaan IP');
            return ['id' => $deviceId, 'assigned_ip' => $ip];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function beginTransaction(string $label): void
    {
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Transaksi ' . $label . ' gagal dimulai.');
        }
    }

    private function commitTransaction(string $label): void
    {
        if ($this->db->transStatus() === false || !$this->db->transCommit()) {
            throw new RuntimeException('Transaksi ' . $label . ' gagal dikonfirmasi.');
        }
    }

    private function present(array $row): array
    {
        $decode = static function ($value): array {
            $decoded = json_decode((string) ($value ?? ''), true);
            return is_array($decoded) ? $decoded : [];
        };

        return [
            'id' => (int) $row['id'],
            'device_name' => (string) $row['device_name'],
            'device_type' => (string) $row['device_type'],
            'platform' => $row['platform'],
            'browser' => $row['browser'],
            'status' => (string) $row['status'],
            'capabilities' => $decode($row['capabilities']),
            'network' => $decode($row['network']),
            'current_ip' => $row['current_ip'] ?? null,
            'assigned_ip' => $row['assigned_ip'] ?? null,
            'ip_last_seen_at' => $row['ip_last_seen_at'] ?? null,
            'printer_configuration' => $this->printerConfiguration(
                (int) $row['organization_id'],
                (int) $row['unit_id'],
                (string) $row['device_key_hash']
            ),
            'last_seen_at' => $row['last_seen_at'],
            'status_reason' => $row['status_reason'],
            'created_at' => $row['created_at'],
        ];
    }

    private function printerConfiguration(int $organizationId, int $unitId, string $deviceKeyHash): array
    {
        try {
            $row = $this->db->query(
                'SELECT configuration, device_name, device_type, updated_at
                   FROM printer_device_configurations
                  WHERE organization_id = ? AND unit_id = ? AND SHA2(LOWER(device_key), 256) = ?
                  LIMIT 1',
                [$organizationId, $unitId, $deviceKeyHash]
            )->getRowArray();

            if (!$row) {
                return ['registered' => false, 'profiles' => [], 'routes' => []];
            }

            $config = json_decode((string) $row['configuration'], true);
            $config = is_array($config) ? $config : [];
            $profiles = is_array($config['profiles'] ?? null) ? $config['profiles'] : [];
            $routes = is_array($config['routes'] ?? null) ? $config['routes'] : [];
            $mapped = [];

            foreach (['receipt', 'label', 'invoice', 'report', 'document'] as $purpose) {
                $profileId = $routes[$purpose] ?? '';
                $profile = null;
                foreach ($profiles as $candidate) {
                    if (is_array($candidate) && ($candidate['id'] ?? null) === $profileId) {
                        $profile = $candidate;
                        break;
                    }
                }
                $mapped[$purpose] = $profile ? [
                    'profile_id' => $profileId,
                    'profile_name' => (string) ($profile['name'] ?? ''),
                    'printer_name' => (string) ($profile['deviceName'] ?? ''),
                    'connection' => (string) ($profile['connection'] ?? ''),
                ] : null;
            }

            return [
                'registered' => true,
                'device_name' => (string) $row['device_name'],
                'profiles_count' => count($profiles),
                'routes' => $mapped,
                'updated_at' => $row['updated_at'],
            ];
        } catch (Throwable $e) {
            log_message('warning', '[ManagedDeviceService::printerConfiguration] ' . $e->getMessage());
            return ['registered' => false, 'profiles' => [], 'routes' => [], 'error' => 'unavailable'];
        }
    }

    private function jsonArray(mixed $value, int $maxBytes = 12000): array
    {
        if (!is_array($value) || strlen((string) json_encode($value)) > $maxBytes) {
            throw new InvalidArgumentException('Data kemampuan perangkat tidak valid atau terlalu besar.');
        }

        return $value;
    }
}
