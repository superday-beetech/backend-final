<?php

declare(strict_types=1);

namespace Modules\\Core\\Services;

use CodeIgniter\\Database\\BaseConnection;
use InvalidArgumentException;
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

    private function jsonArray(mixed $value, int $maxBytes = 12000): array
    {
        if (!is_array($value) || strlen((string) json_encode($value)) > $maxBytes) {
            throw new InvalidArgumentException('Data kemampuan perangkat tidak valid atau terlalu besar.');
        }

        return $value;
    }
}
