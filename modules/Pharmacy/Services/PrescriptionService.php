<?php

declare(strict_types=1);

namespace Modules\Pharmacy\Services;

use Config\Database;
use InvalidArgumentException;
use Modules\Core\Config\DatabaseConnect;
use RuntimeException;
use Throwable;

class PrescriptionService
{
    private $db;

    public function __construct()
    {
        $this->db = Database::connect(config(DatabaseConnect::class)->con);
    }

    private function recordEvent(
        int $prescriptionId,
        int $orgId,
        int $unitId,
        int $actorId,
        string $eventType,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        ?int $saleId = null,
        ?string $notes = null,
        array $metadata = []
    ): void {
        $this->db->table('prescription_events')->insert([
            'prescription_id' => $prescriptionId,
            'organization_id' => $orgId,
            'organization_unit_id' => $unitId,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'sale_id' => $saleId,
            'actor_id' => $actorId,
            'notes' => $notes,
            'metadata' => $metadata ? json_encode($metadata, JSON_UNESCAPED_UNICODE) : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function context(bool $requirePatientService = false): array
    {
        $user = service('authResolver')->getAuthenticatedUser();
        $userId = (int) ($user?->id ?? 0);
        if ($userId < 1) {
            throw new RuntimeException('User tidak terautentikasi.');
        }

        $context = service('organizationAccessPolicy')->requireCurrentContext(true, $userId);
        $orgId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);
        if ($orgId < 1 || $unitId < 1) {
            throw new RuntimeException('Konteks organisasi dan unit aktif wajib dipilih.');
        }

        $settings = (new PharmacyOperatingModeService())->getSettings();
        if ($requirePatientService && !$settings['patient_service_enabled']) {
            throw new InvalidArgumentException('Layanan pasien belum diaktifkan pada pengaturan unit farmasi.');
        }

        return [$orgId, $unitId, $userId, $settings];
    }

    public function list(array $filters = []): array
    {
        [$orgId, $unitId] = $this->context();
        $builder = $this->db->table('prescriptions p')
            ->select('p.id, p.prescription_number, p.prescription_date, p.status, p.patient_name, p.patient_age, p.patient_gender, p.doctor_name, p.customer_id, p.sale_id, p.created_at')
            ->where('p.organization_id', $orgId)
            ->where('p.organization_unit_id', $unitId);

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            $builder->where('p.status', $status);
        }
        $keyword = trim((string) ($filters['search'] ?? ''));
        if ($keyword !== '') {
            $builder->groupStart()
                ->like('p.prescription_number', $keyword)
                ->orLike('p.patient_name', $keyword)
                ->orLike('p.doctor_name', $keyword)
            ->groupEnd();
        }

        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(10, min(100, (int) ($filters['per_page'] ?? 20)));
        $total = (clone $builder)->countAllResults();
        $items = $builder->orderBy('p.prescription_date', 'DESC')
            ->orderBy('p.id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()->getResultArray();

        return [
            'items' => $items,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    public function detail(int $id): array
    {
        [$orgId, $unitId] = $this->context();
        $header = $this->db->table('prescriptions p')
            ->select('p.*')
            ->where('p.id', $id)
            ->where('p.organization_id', $orgId)
            ->where('p.organization_unit_id', $unitId)
            ->get()->getRowArray();

        if (!$header) {
            throw new InvalidArgumentException('Resep tidak ditemukan.');
        }

        $header['items'] = $this->db->table('prescription_items pi')
            ->select('pi.*, p.name AS product_name, p.sku, u.name AS unit_name')
            ->join('products p', 'p.id = pi.product_id')
            ->join('units u', 'u.id = pi.unit_id', 'left')
            ->where('pi.prescription_id', $id)
            ->orderBy('pi.sort_order', 'ASC')
            ->orderBy('pi.id', 'ASC')
            ->get()->getResultArray();

        $header['interaction_warnings'] = $this->findInteractionWarnings($header['items']);
        $events = $this->db->table('prescription_events e')
            ->select('e.id, e.event_type, e.from_status, e.to_status, e.sale_id, e.actor_id, e.notes, e.metadata, e.created_at')
            ->where('e.prescription_id', $id)
            ->where('e.organization_id', $orgId)
            ->where('e.organization_unit_id', $unitId)
            ->orderBy('e.id', 'ASC')
            ->get()->getResultArray();

        // Normalize database JSON and nullable identifiers into a stable API shape.
        foreach ($events as &$event) {
            if (is_string($event['metadata'] ?? null) && $event['metadata'] !== '') {
                $decoded = json_decode($event['metadata'], true);
                $event['metadata'] = is_array($decoded) ? $decoded : null;
            } elseif (!is_array($event['metadata'] ?? null)) {
                $event['metadata'] = null;
            }

            $event['actor_id'] = isset($event['actor_id']) ? (int) $event['actor_id'] : null;
            $event['sale_id'] = isset($event['sale_id']) ? (int) $event['sale_id'] : null;
        }
        unset($event);

        $header['events'] = $events;

        return $header;
    }

    /**
     * Find only interactions explicitly maintained in the local drug-interaction
     * reference table. These are review warnings, never an automated clinical decision.
     */
    private function findInteractionWarnings(array $items): array
    {
        $productIds = array_values(array_unique(array_map(
            static fn (array $item): int => (int) $item['product_id'],
            $items
        )));
        if (count($productIds) < 2) {
            return [];
        }

        $ingredients = $this->db->table('product_attributes pa')
            ->select('pa.product_id, pa.ref_id AS ingredient_id, ai.name AS ingredient_name')
            ->join('active_ingredients ai', 'ai.id = pa.ref_id')
            ->whereIn('pa.product_id', $productIds)
            ->where('pa.attr_type', 'ingredient')
            ->where('pa.ref_type', 'active_ingredients')
            ->where('pa.is_active', 1)
            ->get()->getResultArray();

        $byProduct = [];
        foreach ($ingredients as $ingredient) {
            $byProduct[(int) $ingredient['product_id']][] = $ingredient;
        }

        $productNames = [];
        foreach ($items as $item) {
            $productNames[(int) $item['product_id']] = (string) $item['product_name'];
        }

        $warnings = [];
        $count = count($productIds);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $leftProduct = $productIds[$i];
                $rightProduct = $productIds[$j];
                foreach ($byProduct[$leftProduct] ?? [] as $left) {
                    foreach ($byProduct[$rightProduct] ?? [] as $right) {
                        $a = (int) $left['ingredient_id'];
                        $b = (int) $right['ingredient_id'];
                        if ($a < 1 || $b < 1 || $a === $b) {
                            continue;
                        }

                        $interaction = $this->db->table('drug_interactions')
                            ->where('is_active', 1)
                            ->groupStart()
                                ->groupStart()
                                    ->where('ingredient_a_id', $a)
                                    ->where('ingredient_b_id', $b)
                                ->groupEnd()
                                ->orGroupStart()
                                    ->where('ingredient_a_id', $b)
                                    ->where('ingredient_b_id', $a)
                                ->groupEnd()
                            ->groupEnd()
                            ->get()->getRowArray();

                        if ($interaction) {
                            $warnings[] = [
                                'product_a' => $productNames[$leftProduct] ?? '',
                                'product_b' => $productNames[$rightProduct] ?? '',
                                'ingredient_a' => (string) $left['ingredient_name'],
                                'ingredient_b' => (string) $right['ingredient_name'],
                                'severity' => (string) $interaction['severity'],
                                'description' => (string) $interaction['description'],
                                'management' => $interaction['management'] ?? null,
                                'source' => $interaction['source'] ?? null,
                            ];
                        }
                    }
                }
            }
        }

        return $warnings;
    }

    public function create(array $input): array
    {
        [$orgId, $unitId, $userId] = $this->context(true);
        $items = $input['items'] ?? null;
        if (!is_array($items) || $items === []) {
            throw new InvalidArgumentException('Resep wajib memiliki minimal satu item obat.');
        }

        $patientName = trim((string) ($input['patient_name'] ?? ''));
        if ($patientName === '') {
            throw new InvalidArgumentException('Nama pasien wajib diisi.');
        }

        $doctorId = isset($input['doctor_id']) && $input['doctor_id'] !== '' ? (int) $input['doctor_id'] : null;
        $doctor = null;
        if ($doctorId !== null) {
            $doctor = $this->db->table('doctors')->where('id', $doctorId)->where('is_active', 1)->get()->getRowArray();
            if (!$doctor) {
                throw new InvalidArgumentException('Dokter tidak ditemukan atau tidak aktif.');
            }
        }

        $customerId = isset($input['customer_id']) && $input['customer_id'] !== '' ? (int) $input['customer_id'] : null;
        if ($customerId !== null) {
            $customer = $this->db->table('customers')->where('id', $customerId)
                ->groupStart()->where('organization_id', $orgId)->orWhere('organization_id', null)->groupEnd()
                ->where('is_active', 1)->get()->getRowArray();
            if (!$customer) {
                throw new InvalidArgumentException('Data pelanggan/pasien tidak ditemukan.');
            }
        }

        $now = date('Y-m-d H:i:s');
        $date = (string) ($input['prescription_date'] ?? date('Y-m-d'));
        $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('Tanggal resep tidak valid.');
        }

        $this->db->transBegin();
        try {
            $number = 'RX-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
            $this->db->table('prescriptions')->insert([
                'prescription_number' => $number,
                'customer_id' => $customerId,
                'doctor_id' => $doctorId,
                'doctor_name' => $doctor['name'] ?? trim((string) ($input['doctor_name'] ?? '')) ?: null,
                'doctor_sip_number' => $doctor['sip_number'] ?? trim((string) ($input['doctor_sip_number'] ?? '')) ?: null,
                'patient_name' => $patientName,
                'patient_age' => trim((string) ($input['patient_age'] ?? '')) ?: null,
                'patient_gender' => trim((string) ($input['patient_gender'] ?? '')) ?: null,
                'prescription_date' => $date,
                'status' => 'pending',
                'notes' => trim((string) ($input['notes'] ?? '')) ?: null,
                'created_by' => $userId,
                'updated_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
                'organization_id' => $orgId,
                'organization_unit_id' => $unitId,
            ]);
            $prescriptionId = (int) $this->db->insertID();
            $this->recordEvent($prescriptionId, $orgId, $unitId, $userId, 'created', null, 'pending', null, 'Resep dibuat.');

            $seenProducts = [];
            foreach ($items as $index => $item) {
                if (!is_array($item)) {
                    throw new InvalidArgumentException('Format item resep tidak valid.');
                }
                $productId = (int) ($item['product_id'] ?? 0);
                $unitIdItem = (int) ($item['unit_id'] ?? 0);
                $quantity = (float) ($item['quantity'] ?? 0);
                $factor = (float) ($item['conversion_factor'] ?? 1);
                if ($productId < 1 || $unitIdItem < 1 || $quantity <= 0 || $factor <= 0) {
                    throw new InvalidArgumentException('Produk, satuan, jumlah, dan faktor konversi resep wajib valid.');
                }
                if (isset($seenProducts[$productId])) {
                    throw new InvalidArgumentException('Satu produk hanya boleh muncul satu kali dalam resep; gabungkan jumlahnya.');
                }
                $seenProducts[$productId] = true;

                $product = $this->db->table('products')
                    ->select('id, unit_id')
                    ->where('id', $productId)
                    ->where('is_active', 1)
                    ->where('deleted_at', null)
                    ->groupStart()->where('organization_id', $orgId)->orWhere('organization_id', null)->groupEnd()
                    ->get()->getRowArray();
                if (!$product) {
                    throw new InvalidArgumentException('Produk resep tidak ditemukan atau tidak aktif.');
                }

                $productUnit = $this->db->table('product_units')
                    ->select('conversion_factor')
                    ->where('product_id', $productId)
                    ->where('unit_id', $unitIdItem)
                    ->where('is_active', 1)
                    ->get()->getRowArray();
                if ($productUnit) {
                    $factor = (float) $productUnit['conversion_factor'];
                } elseif ((int) $product['unit_id'] === $unitIdItem) {
                    $factor = 1.0;
                } else {
                    throw new InvalidArgumentException('Satuan tidak terdaftar untuk produk resep.');
                }
                if ($factor <= 0) {
                    throw new InvalidArgumentException('Faktor konversi satuan produk tidak valid.');
                }

                $this->db->table('prescription_items')->insert([
                    'prescription_id' => $prescriptionId,
                    'product_id' => $productId,
                    'unit_id' => $unitIdItem,
                    'quantity' => $quantity,
                    'conversion_factor' => $factor,
                    'dosage_instruction' => trim((string) ($item['dosage_instruction'] ?? '')) ?: null,
                    'usage_instruction' => trim((string) ($item['usage_instruction'] ?? '')) ?: null,
                    'notes' => trim((string) ($item['notes'] ?? '')) ?: null,
                    'sort_order' => (int) $index,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if (!$this->db->transStatus()) {
                throw new RuntimeException('Gagal menyimpan resep.');
            }
            $this->db->transCommit();
            return $this->detail($prescriptionId);
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function review(int $id, array $input): array
    {
        [$orgId, $unitId, $userId, $settings] = $this->context(true);
        $status = strtolower(trim((string) ($input['decision'] ?? '')));
        if (!in_array($status, ['reviewed', 'rejected'], true)) {
            throw new InvalidArgumentException('Keputusan pemeriksaan harus reviewed atau rejected.');
        }
        $row = $this->db->table('prescriptions')->where('id', $id)
            ->where('organization_id', $orgId)->where('organization_unit_id', $unitId)
            ->get()->getRowArray();
        if (!$row) throw new InvalidArgumentException('Resep tidak ditemukan.');
        if ($row['status'] !== 'pending') throw new InvalidArgumentException('Hanya resep pending yang dapat diperiksa.');
        $note = trim((string) ($input['review_notes'] ?? ''));
        if ($status === 'rejected' && $note === '') {
            throw new InvalidArgumentException('Alasan penolakan wajib diisi.');
        }

        $this->db->transBegin();
        try {
            $this->db->table('prescriptions')->where('id', $id)
                ->where('organization_id', $orgId)->where('organization_unit_id', $unitId)
                ->where('status', 'pending')->update([
            'status' => $status,
            'reviewed_by' => $userId,
            'reviewed_at' => date('Y-m-d H:i:s'),
            'review_notes' => $note ?: null,
            'rejection_reason' => $status === 'rejected' ? $note : null,
            'updated_by' => $userId,
            'updated_at' => date('Y-m-d H:i:s'),
            ]);
            if ($this->db->affectedRows() !== 1) {
                throw new InvalidArgumentException('Status resep berubah. Muat ulang sebelum memeriksa.');
            }
            $this->recordEvent($id, $orgId, $unitId, $userId, $status === 'reviewed' ? 'approved' : 'rejected', 'pending', $status, null, $note ?: null);
            if (!$this->db->transStatus()) throw new RuntimeException('Gagal menyimpan pemeriksaan resep.');
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
        return $this->detail($id);
    }

    public function attachPostedSale(int $id, int $saleId): array
    {
        [$orgId, $unitId, $userId, $settings] = $this->context(true);
        $prescription = $this->db->table('prescriptions')->where('id', $id)
            ->where('organization_id', $orgId)->where('organization_unit_id', $unitId)
            ->get()->getRowArray();
        if (!$prescription) throw new InvalidArgumentException('Resep tidak ditemukan.');

        $sale = $this->db->table('sales')->where('id', $saleId)
            ->where('organization_id', $orgId)->where('organization_unit_id', $unitId)
            ->where('status', 'posted')->get()->getRowArray();
        if (!$sale) throw new InvalidArgumentException('Transaksi penjualan posted tidak ditemukan pada unit aktif.');

        // Idempotent retry: a lost HTTP response must not turn a successful
        // prescription-to-sale link into a permanent client-side failure.
        if (!empty($prescription['sale_id'])) {
            if ((int) $prescription['sale_id'] === $saleId && $prescription['status'] === 'dispensed') {
                return $this->detail($id);
            }
            throw new InvalidArgumentException('Resep sudah dikaitkan dengan transaksi penjualan lain.');
        }
        $reviewRequired = (bool) ($settings['require_pharmacist_review'] ?? true);
        $allowedStatuses = $reviewRequired ? ['reviewed'] : ['pending', 'reviewed'];
        if (!in_array((string) $prescription['status'], $allowedStatuses, true)) {
            throw new InvalidArgumentException(
                $reviewRequired
                    ? 'Resep harus disetujui apoteker sebelum dikaitkan dengan penyerahan.'
                    : 'Hanya resep pending atau reviewed yang dapat dikaitkan dengan penyerahan.'
            );
        }
        $previousStatus = (string) $prescription['status'];

        $rxItems = $this->db->table('prescription_items')->where('prescription_id', $id)->get()->getResultArray();
        $saleItems = $this->db->table('sale_items')->where('sale_id', $saleId)->get()->getResultArray();
        $saleByProduct = [];
        foreach ($saleItems as $saleItem) $saleByProduct[(int) $saleItem['product_id']] = $saleItem;

        foreach ($rxItems as $rxItem) {
            $saleItem = $saleByProduct[(int) $rxItem['product_id']] ?? null;
            if (!$saleItem || (float) $saleItem['quantity_base'] + 0.0001 < (float) $rxItem['quantity_base']) {
                throw new InvalidArgumentException('Item transaksi tidak memenuhi jumlah obat pada resep.');
            }
        }

        $this->db->transBegin();
        try {
            foreach ($rxItems as $rxItem) {
                $saleItem = $saleByProduct[(int) $rxItem['product_id']];
                $this->db->table('prescription_items')->where('id', $rxItem['id'])->update([
                    'sale_item_id' => (int) $saleItem['id'],
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
            $this->db->table('prescriptions')->where('id', $id)
                ->where('organization_id', $orgId)->where('organization_unit_id', $unitId)
                ->where('status', $previousStatus)->where('sale_id', null)->update([
                'sale_id' => $saleId,
                'status' => 'dispensed',
                'dispensed_by' => $userId,
                'dispensed_at' => date('Y-m-d H:i:s'),
                'updated_by' => $userId,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            if ($this->db->affectedRows() !== 1) {
                throw new InvalidArgumentException('Resep sudah berubah atau dikaitkan dengan transaksi lain. Muat ulang detail resep.');
            }
            $this->recordEvent($id, $orgId, $unitId, $userId, 'dispensed', $previousStatus, 'dispensed', $saleId, $reviewRequired ? 'Resep disetujui apoteker dan dikaitkan dengan transaksi POS.' : 'Pemeriksaan apoteker tidak diwajibkan oleh pengaturan unit; resep dikaitkan dengan transaksi POS.', ['sale_id' => $saleId, 'pharmacist_review_required' => $reviewRequired]);
            if (!$this->db->transStatus()) throw new RuntimeException('Gagal mengaitkan transaksi penyerahan obat.');
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
        return $this->detail($id);
    }
}
