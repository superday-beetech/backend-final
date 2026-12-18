<?php

declare(strict_types=1);

namespace Modules\Core\Services\Notifications;

use Config\Database;
use Modules\Core\Config\DatabaseConnect;
use RuntimeException;

final class NotificationService
{
    private function db()
    {
        return Database::connect(config(DatabaseConnect::class)->con);
    }

    /**
     * Returns one user's inbox. Unit-level notifications and organization-wide
     * notifications are both visible in the active unit.
     */
    public function inbox(
        int $userId,
        int $organizationId,
        int $unitId,
        int $page = 1,
        int $perPage = 10,
        bool $unreadOnly = false
    ): array {
        $page = max(1, $page);
        $perPage = min(50, max(1, $perPage));
        $db = $this->db();

        $builder = $db->table('notifications')
            ->where('organization_id', $organizationId)
            ->where('recipient_user_id', $userId)
            ->groupStart()
                ->where('organization_unit_id', $unitId)
                ->orWhere('organization_unit_id', null)
            ->groupEnd()
            ->where('archived_at', null)
            ->groupStart()
                ->where('expires_at', null)
                ->orWhere('expires_at >', date('Y-m-d H:i:s'))
            ->groupEnd();

        if ($unreadOnly) {
            $builder->where('read_at', null);
        }

        $total = (clone $builder)->countAllResults();
        $rows = $builder
            ->select('id, category, severity, title, message, source_module, action_url, entity_type, entity_id, metadata, read_at, created_at')
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()
            ->getResultArray();

        return [
            'items' => array_map(static function (array $row): array {
                if (isset($row['metadata']) && is_string($row['metadata'])) {
                    $row['metadata'] = json_decode($row['metadata'], true) ?: null;
                }
                $row['is_read'] = $row['read_at'] !== null;
                return $row;
            }, $rows),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    public function unreadCount(int $userId, int $organizationId, int $unitId): int
    {
        return (int) $this->db()->table('notifications')
            ->where('organization_id', $organizationId)
            ->where('recipient_user_id', $userId)
            ->groupStart()
                ->where('organization_unit_id', $unitId)
                ->orWhere('organization_unit_id', null)
            ->groupEnd()
            ->where('read_at', null)
            ->where('archived_at', null)
            ->groupStart()
                ->where('expires_at', null)
                ->orWhere('expires_at >', date('Y-m-d H:i:s'))
            ->groupEnd()
            ->countAllResults();
    }

    public function markRead(int $id, int $userId, int $organizationId, int $unitId): bool
    {
        $db = $this->db();
        $db->table('notifications')
            ->where('id', $id)
            ->where('organization_id', $organizationId)
            ->where('recipient_user_id', $userId)
            ->groupStart()
                ->where('organization_unit_id', $unitId)
                ->orWhere('organization_unit_id', null)
            ->groupEnd()
            ->where('archived_at', null)
            ->update(['read_at' => date('Y-m-d H:i:s')]);

        return $db->affectedRows() > 0;
    }

    public function markAllRead(int $userId, int $organizationId, int $unitId): int
    {
        $db = $this->db();
        $db->table('notifications')
            ->where('organization_id', $organizationId)
            ->where('recipient_user_id', $userId)
            ->groupStart()
                ->where('organization_unit_id', $unitId)
                ->orWhere('organization_unit_id', null)
            ->groupEnd()
            ->where('read_at', null)
            ->where('archived_at', null)
            ->update(['read_at' => date('Y-m-d H:i:s')]);

        return $db->affectedRows();
    }

    /**
     * Module integration point. Call after the business transaction commits.
     * dedupe_key makes retried event delivery idempotent.
     */
    public function createForUser(array $data): int
    {
        $required = ['organization_id', 'recipient_user_id', 'category', 'title', 'message', 'source_module'];
        foreach ($required as $field) {
            if (!isset($data[$field]) || trim((string) $data[$field]) === '') {
                throw new RuntimeException("Field notifikasi {$field} wajib diisi.");
            }
        }

        $severity = (string) ($data['severity'] ?? 'info');
        if (!in_array($severity, ['info', 'success', 'warning', 'critical'], true)) {
            throw new RuntimeException('Prioritas notifikasi tidak valid.');
        }

        $row = [
            'organization_id' => (int) $data['organization_id'],
            'organization_unit_id' => isset($data['organization_unit_id']) ? (int) $data['organization_unit_id'] : null,
            'recipient_user_id' => (int) $data['recipient_user_id'],
            'created_by' => isset($data['created_by']) ? (int) $data['created_by'] : null,
            'category' => substr((string) $data['category'], 0, 64),
            'severity' => $severity,
            'title' => substr(trim((string) $data['title']), 0, 180),
            'message' => substr(trim((string) $data['message']), 0, 1000),
            'source_module' => substr((string) $data['source_module'], 0, 64),
            'action_url' => isset($data['action_url']) ? substr((string) $data['action_url'], 0, 500) : null,
            'entity_type' => isset($data['entity_type']) ? substr((string) $data['entity_type'], 0, 64) : null,
            'entity_id' => isset($data['entity_id']) ? (int) $data['entity_id'] : null,
            'metadata' => isset($data['metadata']) ? json_encode($data['metadata'], JSON_THROW_ON_ERROR) : null,
            'dedupe_key' => isset($data['dedupe_key']) ? substr((string) $data['dedupe_key'], 0, 191) : null,
            'expires_at' => $data['expires_at'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ];

        $db = $this->db();
        $db->table('notifications')->ignore(true)->insert($row);
        $id = (int) $db->insertID();

        if ($id > 0) {
            return $id;
        }

        if (!empty($row['dedupe_key'])) {
            $existing = $db->table('notifications')
                ->select('id')
                ->where('organization_id', $row['organization_id'])
                ->where('recipient_user_id', $row['recipient_user_id'])
                ->where('dedupe_key', $row['dedupe_key'])
                ->get()->getRowArray();
            return (int) ($existing['id'] ?? 0);
        }

        throw new RuntimeException('Notifikasi gagal disimpan.');
    }
}
