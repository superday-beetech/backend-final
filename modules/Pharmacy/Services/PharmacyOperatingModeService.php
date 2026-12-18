<?php

declare(strict_types=1);

namespace Modules\\Pharmacy\\Services;

use Config\\Database;
use InvalidArgumentException;
use Modules\\Core\\Config\\DatabaseConnect;
use Modules\\Core\\Services\\OrganizationContextService;
use RuntimeException;

class PharmacyOperatingModeService
{
    private $db;

    public function __construct()
    {
        $this->db = Database::connect(config(DatabaseConnect::class)->con);
    }

    private function context(): array
    {
        $user = service('authResolver')->getAuthenticatedUser();
        $userId = (int) ($user?->id ?? 0);
        if ($userId < 1) {
            throw new RuntimeException('User tidak terautentikasi.');
        }

        $context = (new OrganizationContextService())->getCurrentContext($userId);
        $orgId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);
        if ($orgId < 1 || $unitId < 1) {
            throw new RuntimeException('Konteks organisasi dan unit aktif wajib dipilih.');
        }

        return [$orgId, $unitId, $userId];
    }

    public function getSettings(): array
    {
        [$orgId, $unitId] = $this->context();
        $row = $this->db->table('pharmacy_operating_settings')
            ->where('organization_id', $orgId)
            ->where('organization_unit_id', $unitId)
            ->get()->getRowArray();

        return $this->normalize($row ?? []);
    }

    public function saveSettings(array $input): array
    {
        [$orgId, $unitId, $userId] = $this->context();
        $mode = strtolower(trim((string) ($input['default_mode'] ?? '')));
        if (!in_array($mode, ['distribution', 'patient', 'hybrid'], true)) {
            throw new InvalidArgumentException('Mode default harus distribution, patient, atau hybrid.');
        }

        $patientEnabled = filter_var($input['patient_service_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $distributionEnabled = filter_var($input['distribution_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $reviewRequired = filter_var($input['require_pharmacist_review'] ?? true, FILTER_VALIDATE_BOOLEAN);

        if (!$patientEnabled && !$distributionEnabled) {
            throw new InvalidArgumentException('Minimal satu layanan farmasi harus diaktifkan.');
        }
        if ($mode === 'patient' && !$patientEnabled) {
            throw new InvalidArgumentException('Mode pasien tidak dapat dipilih karena layanan pasien dinonaktifkan.');
        }
        if ($mode === 'distribution' && !$distributionEnabled) {
            throw new InvalidArgumentException('Mode distribusi tidak dapat dipilih karena distribusi dinonaktifkan.');
        }
        if ($mode === 'hybrid' && (!$patientEnabled || !$distributionEnabled)) {
            throw new InvalidArgumentException('Mode hybrid memerlukan layanan pasien dan distribusi aktif.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->query(
            'INSERT INTO pharmacy_operating_settings
                (organization_id, organization_unit_id, default_mode, patient_service_enabled,
                 distribution_enabled, require_pharmacist_review, created_by, updated_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                default_mode = VALUES(default_mode),
                patient_service_enabled = VALUES(patient_service_enabled),
                distribution_enabled = VALUES(distribution_enabled),
                require_pharmacist_review = VALUES(require_pharmacist_review),
                updated_by = VALUES(updated_by),
                updated_at = VALUES(updated_at)',
            [$orgId, $unitId, $mode, (int) $patientEnabled, (int) $distributionEnabled,
             (int) $reviewRequired, $userId, $userId, $now, $now]
        );

        return $this->getSettings();
    }

    private function normalize(array $row): array
    {
        return [
            'default_mode' => (string) ($row['default_mode'] ?? 'distribution'),
            'patient_service_enabled' => (bool) ($row['patient_service_enabled'] ?? false),
            'distribution_enabled' => (bool) ($row['distribution_enabled'] ?? true),
            'require_pharmacist_review' => (bool) ($row['require_pharmacist_review'] ?? true),
            'available_modes' => ['distribution', 'patient', 'hybrid'],
            'mode_labels' => [
                'distribution' => 'Grosir & Distribusi',
                'patient' => 'Apotek & Pelayanan Pasien',
                'hybrid' => 'Gabungan',
            ],
        ];
    }
}
