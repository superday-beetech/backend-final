<?php

declare(strict_types=1);

namespace Modules\Finance\Services;

use Config\Database;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Services\OrganizationContextService;
use Modules\Accounting\Services\AccountingService;
use Modules\Sales\Services\CashierShiftService;
use RuntimeException;
use Throwable;

class FinanceService
{
    protected $db;
    private DatabaseConnect $dbGroup;
    private ?array $tenantContext = null;

    public function __construct()
    {
        $this->dbGroup = config(DatabaseConnect::class);

        $this->db = Database::connect($this->dbGroup->con);
    }

    private function currentTenant(): array
    {
        if ($this->tenantContext !== null) {
            return $this->tenantContext;
        }

        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);

        if ($userId < 1) {
            throw new RuntimeException('User tidak terautentikasi.');
        }

        $context = (new OrganizationContextService())->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);

        if ($organizationId < 1 || $unitId < 1) {
            throw new RuntimeException('Konteks organisasi dan unit aktif wajib dipilih.');
        }

        return $this->tenantContext = [
            'organization_id' => $organizationId,
            'organization_unit_id' => $unitId,
        ];
    }

    public function resetTenantContext(): void
    {
        $this->tenantContext = null;
    }

    /**
     * Mencatat pembayaran/uang muka supplier.
     *
     * Pembayaran disimpan sebagai kredit supplier yang belum dialokasikan.
     * Alokasi ke satu atau beberapa Purchase Invoice divalidasi terhadap
     * invoice posted dan outstanding dalam transaksi yang sama.
     */
    public function createSupplierPayment(array $data, int $userId): int
    {
        if (array_key_exists('allocations', $data)) {
            if (!is_array($data['allocations']) || $data['allocations'] === []) {
                throw new RuntimeException('Daftar alokasi invoice wajib berupa array yang tidak kosong.');
            }
            $result = $this->createSupplierPaymentWithAllocations(
                $data,
                $data['allocations'],
                $userId
            );
            return (int) $result['payment_id'];
        }

        // The shared Finance form may select a posted invoice. Route that
        // payload through the atomic invoice-allocation workflow instead of
        // silently recording it as an unallocated supplier advance.
        $invoiceId = (int) ($data['purchase_invoice_id'] ?? 0);
        if ($invoiceId > 0) {
            $result = $this->createSupplierPaymentForInvoice($data, $invoiceId, $userId);
            return (int) $result['payment_id'];
        }

        $this->validatePaymentData($data);
        $tenant = $this->currentTenant();
        $supplierId = (int) ($data['supplier_id'] ?? 0);
        if ($supplierId < 1) {
            throw new RuntimeException('Supplier wajib dipilih.');
        }

        $amount = $this->normalizePaymentAmount($data['amount'] ?? null);
        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $idempotencyKey)) {
            throw new RuntimeException('Kunci idempotensi wajib valid untuk pembayaran uang muka supplier.');
        }

        $this->db->transBegin();
        try {
            $existingPayment = $this->db->table('supplier_payments')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('idempotency_key', $idempotencyKey)
                ->get()->getRowArray();
            if ($existingPayment) {
                if (($existingPayment['status'] ?? 'posted') !== 'posted') {
                    throw new RuntimeException('Kunci idempotensi ini sudah digunakan pada pembayaran yang dibatalkan. Buat pembayaran baru dengan kunci baru.');
                }
                /* $samePayload = (int) $existingPayment['supplier_id'] === $supplierId
                    && bccomp((string) $existingPayment['amount'], $amount, 2) === 0
                    && (string) $existingPayment['payment_date'] === (string) $data['payment_date']
                    && (string) $existingPayment['payment_method'] === trim((string) $data['payment_method'])
                    && (string) ($existingPayment['reference_number'] ?? '') === trim((string) ($data['reference_number'] ?? ''));
                 */
                $samePayload = (int) $existingPayment['supplier_id'] === $supplierId
                    && bccomp((string) $existingPayment['amount'], $amount, 2) === 0
                    && (string) $existingPayment['payment_date'] === (string) $data['payment_date']
                    && (string) $existingPayment['payment_method'] === trim((string) $data['payment_method'])
                    && (string) ($existingPayment['reference_number'] ?? '') === trim((string) ($data['reference_number'] ?? ''))
                    && trim((string) ($existingPayment['notes'] ?? '')) === trim((string) ($data['notes'] ?? ''));

                if (!$samePayload) {
                    throw new RuntimeException('Kunci idempotensi sudah digunakan untuk payload pembayaran yang berbeda.');
                }
                $this->completeTransaction();
                return (int) $existingPayment['id'];
            }

            $supplier = $this->db->table('suppliers')
                ->where('id', $supplierId)
                ->where('organization_id', $tenant['organization_id'])
                ->get()->getRowArray();

            if (!$supplier) {
                throw new RuntimeException('Supplier tidak ditemukan pada organisasi aktif.');
            }

            $context = (new OrganizationContextService())->getCurrentContext($userId);
            $locationCode = strtoupper(trim((string) ($context['unit']['code'] ?? '')));
            if ($locationCode === '') {
                throw new RuntimeException('Kode unit aktif belum tersedia.');
            }

            // Nomor hanya dialokasikan saat transaksi disimpan, bukan dari browser.
            $paymentNumber = service('DocumentNumberService')->next(
                'supplier_payment',
                $locationCode,
                $tenant['organization_id'],
                $tenant['organization_unit_id']
            );

            $this->db->table('supplier_payments')->insert([
                'payment_number' => $paymentNumber,
                'idempotency_key' => $idempotencyKey,
                'organization_id' => $tenant['organization_id'],
                'organization_unit_id' => $tenant['organization_unit_id'],
                'supplier_id' => $supplierId,
                'purchase_order_id' => null,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'payment_method' => trim((string) $data['payment_method']),
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            $paymentId = (int) $this->db->insertID();
            $this->createCashTransaction([
                'transaction_number' => $this->makeCashTransactionNumber($paymentNumber),
                'transaction_date' => $data['payment_date'],
                'transaction_type' => 'out',
                'reference_type' => 'supplier_payment',
                'reference_id' => $paymentId,
                'description' => 'Pembayaran supplier: ' . $supplier['name'],
                'amount' => $amount,
                'payment_method' => trim((string) $data['payment_method']),
                'created_by' => $userId,
            ]);

            (new AccountingService($this->db))->postSupplierPayment(
                $paymentId,
                $paymentNumber,
                (string) $data['payment_date'],
                $supplierId,
                $amount,
                trim((string) $data['payment_method']),
                false,
                $userId,
                $tenant
            );

            $this->completeTransaction();
            return $paymentId;
            /* } catch (Throwable $e) {
                $this->db->transRollback();
                throw $e;
            } */
        } catch (Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'FinanceService::createSupplierPayment failed: {message}', [
                'message' => $e->getMessage(),
                'exception' => $e::class,
                'supplier_id' => $supplierId ?? null,
                'user_id' => $userId,
            ]);
            throw $e;
        }
    }


    /**
     * Create one supplier payment and allocate it across multiple posted invoices.
     * Any unallocated remainder is retained as a supplier advance.
     *
     * @param array<int,array{purchase_invoice_id:int,amount:string|int|float}> $allocations
     * @return array<string,mixed>
     */
    public function createSupplierPaymentWithAllocations(
        array $data,
        array $allocations,
        int $userId
    ): array {
        $this->validatePaymentData($data);
        $tenant = $this->currentTenant();
        $supplierId = (int) ($data['supplier_id'] ?? 0);
        $paymentAmount = $this->normalizePaymentAmount($data['amount'] ?? null);
        $paymentDate = (string) ($data['payment_date'] ?? '');
        $paymentMethod = trim((string) ($data['payment_method'] ?? ''));
        $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $paymentDate);

        if ($supplierId < 1 || $allocations === []) {
            throw new RuntimeException('Supplier dan minimal satu alokasi invoice wajib ditentukan.');
        }
        if (bccomp($paymentAmount, '0.00', 2) <= 0) {
            throw new RuntimeException('Nominal pembayaran harus lebih besar dari nol.');
        }
        if (!$parsedDate || $parsedDate->format('Y-m-d') !== $paymentDate) {
            throw new RuntimeException('Format tanggal pembayaran harus YYYY-MM-DD.');
        }
        if ($paymentMethod === '') {
            throw new RuntimeException('Metode pembayaran wajib diisi.');
        }

        $normalized = [];
        foreach ($allocations as $allocation) {
            if (!is_array($allocation)) {
                throw new RuntimeException('Format alokasi invoice tidak valid.');
            }
            $invoiceId = filter_var(
                $allocation['purchase_invoice_id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );
            if ($invoiceId === false) {
                throw new RuntimeException('ID invoice alokasi tidak valid.');
            }
            $amount = $this->normalizePaymentAmount($allocation['amount'] ?? null, 'Nominal alokasi');
            if (isset($normalized[(int) $invoiceId])) {
                throw new RuntimeException('Invoice yang sama tidak boleh muncul lebih dari satu kali.');
            }
            $normalized[(int) $invoiceId] = $amount;
        }
        ksort($normalized, SORT_NUMERIC);

        $allocatedTotal = '0.00';
        foreach ($normalized as $amount) {
            $allocatedTotal = bcadd($allocatedTotal, $amount, 2);
        }
        if (bccomp($allocatedTotal, $paymentAmount, 2) > 0) {
            throw new RuntimeException('Total alokasi melebihi nominal pembayaran supplier.');
        }
        $advanceAmount = bcsub($paymentAmount, $allocatedTotal, 2);
        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $idempotencyKey)) {
            throw new RuntimeException('Kunci idempotensi wajib valid untuk setiap pembayaran supplier, termasuk pembayaran yang seluruhnya dialokasikan.');
        }

        $this->db->transBegin();
        try {
            // if ($idempotencyKey !== '') {
            $existingPayment = $this->db->table('supplier_payments')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('idempotency_key', $idempotencyKey)
                ->get()->getRowArray();
            if ($existingPayment) {
                if (($existingPayment['status'] ?? 'posted') !== 'posted') {
                    throw new RuntimeException('Kunci idempotensi ini sudah digunakan pada pembayaran yang dibatalkan. Buat pembayaran baru dengan kunci baru.');
                }
                /*  $samePayload = (int) $existingPayment['supplier_id'] === $supplierId
                     && bccomp((string) $existingPayment['amount'], $paymentAmount, 2) === 0
                     && (string) $existingPayment['payment_date'] === $paymentDate
                     && (string) $existingPayment['payment_method'] === $paymentMethod
                     && (string) ($existingPayment['reference_number'] ?? '') === trim((string) ($data['reference_number'] ?? '')); */
                $samePayload = (int) $existingPayment['supplier_id'] === $supplierId
                    && bccomp((string) $existingPayment['amount'], $paymentAmount, 2) === 0
                    && (string) $existingPayment['payment_date'] === $paymentDate
                    && (string) $existingPayment['payment_method'] === $paymentMethod
                    && (string) ($existingPayment['reference_number'] ?? '') === trim((string) ($data['reference_number'] ?? ''))
                    && trim((string) ($existingPayment['notes'] ?? '')) === trim((string) ($data['notes'] ?? ''));

                if (!$samePayload) {
                    throw new RuntimeException('Kunci idempotensi sudah digunakan untuk pembayaran supplier yang berbeda.');
                }
                $existingAllocations = $this->db->table('supplier_payment_allocations')
                    ->where('supplier_payment_id', (int) $existingPayment['id'])
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->orderBy('purchase_invoice_id')->get()->getResultArray();
                if (count($existingAllocations) !== count($normalized)) {
                    throw new RuntimeException('Kunci idempotensi sudah digunakan dengan susunan alokasi invoice yang berbeda.');
                }
                foreach ($existingAllocations as $existingAllocation) {
                    $expected = $normalized[(int) $existingAllocation['purchase_invoice_id']] ?? null;
                    if ($expected === null || bccomp((string) $existingAllocation['allocated_amount'], $expected, 2) !== 0) {
                        throw new RuntimeException('Kunci idempotensi sudah digunakan dengan nominal alokasi yang berbeda.');
                    }
                }
                /* $this->completeTransaction();
                return [
                    'payment_id' => (int) $existingPayment['id'],
                    'payment_number' => (string) $existingPayment['payment_number'],
                    'amount' => $paymentAmount,
                    'allocated_amount' => $allocatedTotal,
                    'advance_amount' => $advanceAmount,
                    'allocations' => $existingAllocations,
                ]; */

                $this->completeTransaction();
                $replayAllocations = [];
                foreach ($existingAllocations as $existingAllocation) {
                    $replayAllocations[] = [
                        'id' => (int) $existingAllocation['id'],
                        'invoice_id' => (int) $existingAllocation['purchase_invoice_id'],
                        'amount' => (string) $existingAllocation['allocated_amount'],
                        // Outstanding setelah alokasi ini tidak disimpan; biarkan null agar
                        // pemanggil tidak salah mengira nilai ini adalah outstanding terkini.
                        'outstanding_after' => null,
                    ];
                }
                return [
                    'payment_id' => (int) $existingPayment['id'],
                    'payment_number' => (string) $existingPayment['payment_number'],
                    'amount' => $paymentAmount,
                    'allocated_amount' => $allocatedTotal,
                    'advance_amount' => $advanceAmount,
                    'allocations' => $replayAllocations,
                ];
            }
            // }
            $allocationRows = [];
            foreach ($normalized as $invoiceId => $amount) {
                $invoice = $this->db->query(
                    "SELECT id, invoice_number, supplier_id, total_amount
                     FROM purchase_invoices
                     WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
                       AND status = 'posted' AND deleted_at IS NULL
                     FOR UPDATE",
                    [$invoiceId, $tenant['organization_id'], $tenant['organization_unit_id']]
                )->getRowArray();
                if (!$invoice) {
                    throw new RuntimeException("Invoice {$invoiceId} tidak ditemukan, belum posted, atau bukan milik unit aktif.");
                }
                if ((int) $invoice['supplier_id'] !== $supplierId) {
                    throw new RuntimeException('Semua invoice harus berasal dari supplier yang dipilih.');
                }

                $allocatedRow = $this->db->query(
                    'SELECT COALESCE(SUM(allocated_amount), 0) AS total
                     FROM supplier_payment_allocations
                     WHERE purchase_invoice_id = ?
                       AND organization_id = ?
                       AND organization_unit_id = ?
                       AND voided_at IS NULL',
                    [$invoiceId, $tenant['organization_id'], $tenant['organization_unit_id']]
                )->getRowArray();
                $previouslyAllocated = bcadd((string) ($allocatedRow['total'] ?? '0'), '0', 2);
                $returnCreditRow = $this->db->table('purchase_return_invoice_allocations')
                    ->selectSum('credit_amount', 'total')
                    ->where('purchase_invoice_id', $invoiceId)
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->get()->getRowArray();
                $outstanding = bcsub(
                    bcsub((string) $invoice['total_amount'], $previouslyAllocated, 2),
                    (string) ($returnCreditRow['total'] ?? '0.00'),
                    2
                );
                if (bccomp($outstanding, '0.00', 2) <= 0) {
                    throw new RuntimeException("Invoice {$invoice['invoice_number']} sudah lunas.");
                }
                if (bccomp($amount, $outstanding, 2) > 0) {
                    throw new RuntimeException(
                        "Alokasi invoice {$invoice['invoice_number']} melebihi outstanding {$outstanding}."
                    );
                }

                $allocationRows[] = [
                    'invoice_id' => (int) $invoiceId,
                    'invoice_number' => (string) $invoice['invoice_number'],
                    'amount' => $amount,
                    'outstanding_after' => bcsub($outstanding, $amount, 2),
                ];
            }

            // Lock supplier after invoice rows, matching the single-invoice
            // payment workflow's lock order and reducing deadlock risk.
            $supplier = $this->db->query(
                'SELECT id, name FROM suppliers
                 WHERE id = ? AND organization_id = ?
                 FOR UPDATE',
                [$supplierId, $tenant['organization_id']]
            )->getRowArray();
            if (!$supplier) {
                throw new RuntimeException('Supplier tidak ditemukan pada organisasi aktif.');
            }

            $context = (new OrganizationContextService())->getCurrentContext($userId);
            $locationCode = strtoupper(trim((string) ($context['unit']['code'] ?? '')));
            if ($locationCode === '') {
                throw new RuntimeException('Kode unit aktif belum tersedia.');
            }
            $paymentNumber = service('DocumentNumberService')->next(
                'supplier_payment',
                $locationCode,
                $tenant['organization_id'],
                $tenant['organization_unit_id']
            );

            $this->db->table('supplier_payments')->insert([
                'payment_number' => $paymentNumber,
                'idempotency_key' => $idempotencyKey,
                'organization_id' => $tenant['organization_id'],
                'organization_unit_id' => $tenant['organization_unit_id'],
                'supplier_id' => $supplierId,
                'purchase_order_id' => null,
                'payment_date' => $paymentDate,
                'amount' => $paymentAmount,
                'payment_method' => $paymentMethod,
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);
            $paymentId = (int) $this->db->insertID();
            if ($paymentId < 1) {
                throw new RuntimeException('Gagal menyimpan pembayaran supplier.');
            }

            $this->createCashTransaction([
                'transaction_number' => $this->makeCashTransactionNumber($paymentNumber),
                'transaction_date' => $paymentDate,
                'transaction_type' => 'out',
                'reference_type' => 'supplier_payment',
                'reference_id' => $paymentId,
                'description' => 'Pembayaran supplier: ' . $supplier['name'],
                'amount' => $paymentAmount,
                'payment_method' => $paymentMethod,
                'created_by' => $userId,
            ]);

            /* $now = date('Y-m-d H:i:s');
            foreach ($allocationRows as $allocation) {
                $this->db->table('supplier_payment_allocations')->insert([
                    'supplier_payment_id' => $paymentId,
                    'purchase_invoice_id' => $allocation['invoice_id'],
                    'allocated_amount' => $allocation['amount'],
                    'allocation_date' => $paymentDate,
                    'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                        ? trim((string) $data['notes'])
                        : null,
                    'created_by' => $userId,
                    'organization_id' => $tenant['organization_id'],
                    'organization_unit_id' => $tenant['organization_unit_id'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } */

            $now = date('Y-m-d H:i:s');
            foreach ($allocationRows as $index => $allocation) {
                $this->db->table('supplier_payment_allocations')->insert([
                    'supplier_payment_id' => $paymentId,
                    'purchase_invoice_id' => $allocation['invoice_id'],
                    'allocated_amount' => $allocation['amount'],
                    'allocation_date' => $paymentDate,
                    'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                        ? trim((string) $data['notes'])
                        : null,
                    'created_by' => $userId,
                    'organization_id' => $tenant['organization_id'],
                    'organization_unit_id' => $tenant['organization_unit_id'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $allocationRows[$index]['id'] = (int) $this->db->insertID();
            }

            (new AccountingService($this->db))->postSupplierPaymentSplit(
                $paymentId,
                $paymentNumber,
                $paymentDate,
                $supplierId,
                $allocatedTotal,
                $advanceAmount,
                $paymentMethod,
                $userId,
                $tenant
            );

            $this->completeTransaction();
            return [
                'payment_id' => $paymentId,
                'payment_number' => $paymentNumber,
                'amount' => $paymentAmount,
                'allocated_amount' => $allocatedTotal,
                'advance_amount' => $advanceAmount,
                'allocations' => $allocationRows,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }


    /**
     * Membuat pembayaran supplier dan mengalokasikannya ke invoice dalam satu transaksi.
     */
    /* public function createSupplierPaymentForInvoice(array $data, int $invoiceId, int $userId): array
    {
        if ($invoiceId < 1) {
            throw new RuntimeException('Invoice wajib ditentukan.');
        }

        $amount = $this->normalizePaymentAmount($data['amount'] ?? null);
        $result = $this->createSupplierPaymentWithAllocations(
            $data,
            [['purchase_invoice_id' => $invoiceId, 'amount' => $amount]],
            $userId
        );

        $tenant = $this->currentTenant();
        $allocation = $this->db->table('supplier_payment_allocations')
            ->where('supplier_payment_id', (int) $result['payment_id'])
            ->where('purchase_invoice_id', $invoiceId)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('voided_at', null)
            ->orderBy('id', 'DESC')
            ->get()->getRowArray();

        if (!$allocation) {
            throw new RuntimeException('Alokasi pembayaran invoice tidak ditemukan setelah transaksi berhasil.');
        }

        $invoice = $this->db->table('purchase_invoices')
            ->select('total_amount')
            ->where('id', $invoiceId)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->get()->getRowArray();
        $paid = $this->db->table('supplier_payment_allocations')
            ->selectSum('allocated_amount', 'total')
            ->where('purchase_invoice_id', $invoiceId)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('voided_at', null)->get()->getRowArray();
        $credits = $this->db->table('purchase_return_invoice_allocations')
            ->selectSum('credit_amount', 'total')
            ->where('purchase_invoice_id', $invoiceId)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->get()->getRowArray();
        $outstanding = bcsub(
            bcsub((string) ($invoice['total_amount'] ?? '0.00'), (string) ($paid['total'] ?? '0.00'), 2),
            (string) ($credits['total'] ?? '0.00'),
            2
        );

        return [
            'payment_id' => (int) $result['payment_id'],
            'payment_number' => (string) $result['payment_number'],
            'allocation_id' => (int) $allocation['id'],
            'invoice_id' => $invoiceId,
            'allocated_amount' => (string) $allocation['allocated_amount'],
            'outstanding_amount' => bccomp($outstanding, '0.00', 2) > 0 ? $outstanding : '0.00',
        ];
    }
 */

    public function createSupplierPaymentForInvoice(array $data, int $invoiceId, int $userId): array
    {
        if ($invoiceId < 1) {
            throw new RuntimeException('Invoice wajib ditentukan.');
        }

        $amount = $this->normalizePaymentAmount($data['amount'] ?? null);
        $result = $this->createSupplierPaymentWithAllocations(
            $data,
            [['purchase_invoice_id' => $invoiceId, 'amount' => $amount]],
            $userId
        );

        // Ambil data alokasi langsung dari hasil transaksi — tanpa query ulang
        // di luar transaksi. Ini menghindari race condition dan menjaga konsistensi
        // outstanding_after yang sudah dihitung di dalam lock.
        $matched = null;
        foreach (($result['allocations'] ?? []) as $allocation) {
            if ((int) ($allocation['invoice_id'] ?? 0) === $invoiceId) {
                $matched = $allocation;
                break;
            }
        }

        if ($matched === null) {
            throw new RuntimeException('Alokasi pembayaran invoice tidak ditemukan pada hasil transaksi.');
        }

        // $outstandingAfter = (string) ($matched['outstanding_after'] ?? '0.00');
        // Di Patch 5, ganti bagian outstandingAfter:
        $outstandingAfter = $matched['outstanding_after'] ?? null;
        if ($outstandingAfter === null) {
            $tenant = $this->currentTenant();
            $invoice = $this->db->table('purchase_invoices')
                ->select('total_amount')
                ->where('id', $invoiceId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->get()->getRowArray();
            $paid = $this->db->table('supplier_payment_allocations')
                ->selectSum('allocated_amount', 'total')
                ->where('purchase_invoice_id', $invoiceId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('voided_at', null)->get()->getRowArray();
            $credits = $this->db->table('purchase_return_invoice_allocations')
                ->selectSum('credit_amount', 'total')
                ->where('purchase_invoice_id', $invoiceId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->get()->getRowArray();
            $outstandingAfter = bcsub(
                bcsub((string) ($invoice['total_amount'] ?? '0.00'), (string) ($paid['total'] ?? '0.00'), 2),
                (string) ($credits['total'] ?? '0.00'),
                2
            );
        }
        return [
            'payment_id' => (int) $result['payment_id'],
            'payment_number' => (string) $result['payment_number'],
            'allocation_id' => (int) ($matched['id'] ?? 0),
            'invoice_id' => $invoiceId,
            'allocated_amount' => (string) $matched['amount'],
            'outstanding_amount' => bccomp($outstandingAfter, '0.00', 2) > 0 ? $outstandingAfter : '0.00',
        ];
    }
    public function voidSupplierPayment(int $paymentId, string $reason, int $userId): void
    {
        $reason = trim($reason);
        if ($paymentId < 1 || $reason === '' || mb_strlen($reason) > 500) {
            throw new RuntimeException('ID pembayaran dan alasan pembatalan wajib diisi (maksimal 500 karakter).');
        }
        $tenant = $this->currentTenant();
        $this->db->transBegin();
        try {
            $payment = $this->db->query(
                'SELECT * FROM supplier_payments
                 WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
                 FOR UPDATE',
                [$paymentId, $tenant['organization_id'], $tenant['organization_unit_id']]
            )->getRowArray();
            if (!$payment) {
                throw new RuntimeException('Pembayaran supplier tidak ditemukan pada unit aktif.');
            }
            if (($payment['status'] ?? 'posted') !== 'posted') {
                throw new RuntimeException('Pembayaran supplier sudah dibatalkan.');
            }
            (new AccountingService($this->db))->reverseSupplierPayment(
                $paymentId,
                (string) $payment['payment_number'],
                $userId,
                $tenant
            );
            $this->db->table('supplier_payment_allocations')
                ->where('supplier_payment_id', $paymentId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('voided_at', null)
                ->update([
                    'voided_at' => date('Y-m-d H:i:s'),
                    'voided_by' => $userId,
                    'void_reason' => $reason,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            /* $this->createCashTransaction([
                'transaction_number' => 'CASH-VOID-SP-' . $paymentId,
                'transaction_date' => date('Y-m-d'),
                'transaction_type' => 'in',
                'reference_type' => 'supplier_payment_void',
                'reference_id' => $paymentId,
                'description' => 'Pembalikan pembayaran supplier ' . $payment['payment_number'] . ': ' . $reason,
                'amount' => (string) $payment['amount'],
                'payment_method' => (string) $payment['payment_method'],
                'created_by' => $userId,
            ]); */
            $voidTransactionNumber = $this->makeCashTransactionNumber('VOID-SP-' . $paymentId);
            $existingVoidCash = $this->db->table('cash_transactions')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('reference_type', 'supplier_payment_void')
                ->where('reference_id', $paymentId)
                ->get()->getRowArray();
            if (!$existingVoidCash) {
                $this->createCashTransaction([
                    'transaction_number' => $voidTransactionNumber,
                    'transaction_date' => date('Y-m-d'),
                    'transaction_type' => 'in',
                    'reference_type' => 'supplier_payment_void',
                    'reference_id' => $paymentId,
                    'description' => 'Pembalikan pembayaran supplier ' . $payment['payment_number'] . ': ' . $reason,
                    'amount' => (string) $payment['amount'],
                    'payment_method' => (string) $payment['payment_method'],
                    'created_by' => $userId,
                ]);
            }
            $this->db->table('supplier_payments')->where('id', $paymentId)->update([
                'status' => 'void',
                'void_reason' => $reason,
                'voided_by' => $userId,
                'voided_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->completeTransaction();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Pembayaran dari pelanggan.
     *
     * distribution_order_id boleh null untuk pembayaran umum pelanggan.
     */
    public function createCustomerPayment(array $data, int $userId): int
    {
        $this->validatePaymentData($data);
        $tenant = $this->currentTenant();
        $customerId = (int) ($data['customer_id'] ?? 0);
        $orderId    = !empty($data['distribution_order_id']) ? (int) $data['distribution_order_id'] : null;
        $saleId     = !empty($data['sale_id']) ? (int) $data['sale_id'] : null;
        $cashierShiftId = isset($data['cashier_shift_id']) ? (int) $data['cashier_shift_id'] : null;
        if ($cashierShiftId !== null && $cashierShiftId < 1) {
            $cashierShiftId = null;
        }

        if ($customerId < 1) {
            throw new RuntimeException('Pelanggan wajib ditentukan.');
        }

        if ($orderId !== null && $saleId !== null) {
            throw new RuntimeException('Pembayaran hanya boleh mengacu ke satu dokumen.');
        }

        $this->db->transBegin();

        try {
            if ($cashierShiftId !== null) {
                (new CashierShiftService())->requireActive($userId, $cashierShiftId);
            }
            $context = (new OrganizationContextService())->getCurrentContext($userId);
            $locationCode = strtoupper(trim((string) ($context['unit']['code'] ?? '')));
            if ($locationCode === '') {
                throw new RuntimeException('Kode unit aktif belum tersedia.');
            }
            $paymentNumber = service('DocumentNumberService')->next(
                'customer_payment',
                $locationCode,
                $tenant['organization_id'],
                $tenant['organization_unit_id']
            );

            $customer = $this->db->table('customers')
                ->where('id', $customerId)
                ->groupStart()
                    ->where('organization_id', null)
                    ->orWhere('organization_id', $tenant['organization_id'])
                ->groupEnd()
                ->get()
                ->getRowArray();
            if (!$customer) {
                throw new RuntimeException('Pelanggan tidak ditemukan.');
            }

            $amount = $this->normalizePaymentAmount($data['amount'], 'Nominal pembayaran pelanggan');

            if ($orderId !== null) {
                $order = $this->db->query(
                    'SELECT * FROM distribution_orders
                     WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
                     FOR UPDATE',
                    [$orderId, $tenant['organization_id'], $tenant['organization_unit_id']]
                )->getRowArray();

                if (!$order) {
                    throw new RuntimeException('Pesanan distribusi tidak ditemukan.');
                }
                if ((int) $order['customer_id'] !== $customerId) {
                    throw new RuntimeException('Pelanggan tidak sesuai dengan pesanan distribusi.');
                }
                if ($order['status'] === 'cancelled') {
                    throw new RuntimeException('Pesanan sudah dibatalkan.');
                }

                $this->validateOutstanding(
                    'customer_payments',
                    'distribution_order_id',
                    $orderId,
                    (string) $order['total_amount'],
                    $amount
                );
            }

            if ($saleId !== null) {
                $sale = $this->db->query(
                    'SELECT * FROM sales
                     WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
                     FOR UPDATE',
                    [$saleId, $tenant['organization_id'], $tenant['organization_unit_id']]
                )->getRowArray();

                if (!$sale || $sale['status'] !== 'posted') {
                    throw new RuntimeException('Penjualan tidak ditemukan atau belum diposting.');
                }
                if ((int) $sale['customer_id'] !== $customerId) {
                    throw new RuntimeException('Pelanggan tidak sesuai dengan penjualan.');
                }

                // paid_amount di sales = pembayaran saat POS + pelunasan susulan.
                $outstanding = bcsub((string) $sale['total_amount'], (string) $sale['paid_amount'], 2);

                if (bccomp($outstanding, '0.00', 2) <= 0) {
                    throw new RuntimeException('Penjualan sudah lunas.');
                }
                if (bccomp($amount, $outstanding, 2) > 0) {
                    throw new RuntimeException('Pembayaran melebihi sisa piutang. Sisa: ' . $outstanding);
                }
            }

            $this->db->table('customer_payments')->insert([
                'payment_number'        => $paymentNumber,
                'organization_id'       => $tenant['organization_id'],
                'organization_unit_id'  => $tenant['organization_unit_id'],
                'cashier_shift_id'      => $cashierShiftId,
                'customer_id'           => $customerId,
                'sale_id'               => $saleId,
                'distribution_order_id' => $orderId,
                'payment_date'          => $data['payment_date'],
                'amount'                => $amount,
                'payment_method'        => $data['payment_method'],
                'reference_number'      => $data['reference_number'] ?? null,
                'notes'                 => $data['notes'] ?? null,
                'created_by'            => $userId,
            ]);
            $paymentId = (int) $this->db->insertID();

            if ($saleId !== null || $orderId !== null) {
                $allocationInserted = $this->db->table('customer_payment_allocations')->insert([
                    'customer_payment_id' => $paymentId,
                    'sale_id' => $saleId,
                    'distribution_order_id' => $orderId,
                    'allocated_amount' => $amount,
                    'allocation_date' => $data['payment_date'],
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $userId,
                    'organization_id' => $tenant['organization_id'],
                    'organization_unit_id' => $tenant['organization_unit_id'],
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                if (!$allocationInserted) {
                    throw new RuntimeException('Gagal mencatat alokasi pembayaran pelanggan.');
                }
            }

            if ($saleId !== null) {
                $newPaid = bcadd((string) $sale['paid_amount'], $amount, 2);
                $this->db->table('sales')
                    ->where('id', $saleId)
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->update([
                    'paid_amount'    => $newPaid,
                    'payment_status' => bccomp($newPaid, (string) $sale['total_amount'], 2) >= 0 ? 'paid' : 'partial',
                    'updated_by'     => $userId,
                    'updated_at'     => date('Y-m-d H:i:s'),
                ]);
            }

            $this->createCashTransaction([
                'transaction_number' => $this->makeCashTransactionNumber($paymentNumber),
                'transaction_date'   => $data['payment_date'],
                'transaction_type'   => 'in',
                'reference_type'     => $saleId !== null ? 'sale_settlement' : 'customer_payment',
                'reference_id'       => $paymentId,
                'description'        => 'Pembayaran pelanggan: ' . $customer['name'],
                'amount'             => $amount,
                'payment_method'     => $data['payment_method'],
                'created_by'         => $userId,
                'cashier_shift_id'   => $cashierShiftId,
            ]);

            $accounting = new AccountingService($this->db);
            if ($saleId !== null) {
                $accounting->postCustomerPayment(
                    $paymentId,
                    $saleId,
                    (string) $paymentNumber,
                    (string) $data['payment_date'],
                    $customerId,
                    $amount,
                    (string) $data['payment_method'],
                    $userId,
                    $tenant
                );
            } else {
                // Distribution-order and unallocated receipts are customer
                // advances until a sale/receivable is formally recognized.
                $accounting->postCustomerAdvance(
                    $paymentId,
                    (string) $paymentNumber,
                    (string) $data['payment_date'],
                    $customerId,
                    $amount,
                    (string) $data['payment_method'],
                    $userId,
                    $tenant
                );
            }

            $this->completeTransaction();

            return $paymentId;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Record a cash/bank transfer, paired cash movements and its GL journal atomically.
     *
     * @return array<string,mixed>
     */
    public function createCashTransfer(array $data, int $userId): array
    {
        $tenant = $this->currentTenant();
        $rawDate = $data['transfer_date'] ?? null;
        $rawFromMethod = $data['from_payment_method'] ?? null;
        $rawToMethod = $data['to_payment_method'] ?? null;
        $transferDate = is_string($rawDate) ? trim($rawDate) : '';
        $fromMethod = is_string($rawFromMethod) ? trim($rawFromMethod) : '';
        $toMethod = is_string($rawToMethod) ? trim($rawToMethod) : '';
        $rawAmount = $data['amount'] ?? null;
        $amountString = is_scalar($rawAmount) && !is_bool($rawAmount)
            ? trim((string) $rawAmount)
            : '';
        $rawFee = $data['fee_amount'] ?? '0';
        $feeString = is_scalar($rawFee) && !is_bool($rawFee)
            ? trim((string) $rawFee)
            : '';
        $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $transferDate);

        if (!$parsedDate || $parsedDate->format('Y-m-d') !== $transferDate) {
            throw new RuntimeException('Tanggal transfer harus menggunakan format YYYY-MM-DD.');
        }
        if ($fromMethod === '' || $toMethod === '') {
            throw new RuntimeException('Rekening asal dan tujuan wajib dipilih.');
        }
        if (
            preg_match('/^\\d+(?:\\.\\d{1,2})?$/', $amountString) !== 1
            || preg_match('/^\\d+(?:\\.\\d{1,2})?$/', $feeString) !== 1
        ) {
            throw new RuntimeException('Nominal transfer atau biaya tidak valid. Gunakan maksimal dua desimal.');
        }

        $amount = bcadd($amountString, '0', 2);
        $fee = bcadd($feeString, '0', 2);
        if (bccomp($amount, '0.00', 2) <= 0 || bccomp($fee, '0.00', 2) < 0) {
            throw new RuntimeException('Nominal transfer harus positif dan biaya tidak boleh negatif.');
        }
        $rawFeeMethod = $data['fee_payment_method'] ?? null;
        $feeMethod = is_string($rawFeeMethod) ? trim($rawFeeMethod) : '';
        if ($feeMethod === '') {
            $feeMethod = $fromMethod;
        }
        $rawReference = $data['reference_number'] ?? null;
        $referenceNumber = is_scalar($rawReference) && !is_bool($rawReference)
            ? trim((string) $rawReference)
            : '';
        $rawNotes = $data['notes'] ?? null;
        $notes = is_scalar($rawNotes) && !is_bool($rawNotes)
            ? trim((string) $rawNotes)
            : '';

        $this->db->transBegin();
        try {
            $context = (new OrganizationContextService())->getCurrentContext($userId);
            $locationCode = strtoupper(trim((string) ($context['unit']['code'] ?? '')));
            if ($locationCode === '') {
                throw new RuntimeException('Kode unit aktif belum tersedia.');
            }
            $transferNumber = service('DocumentNumberService')->next(
                'cash_transfer',
                $locationCode,
                $tenant['organization_id'],
                $tenant['organization_unit_id']
            );

            $now = date('Y-m-d H:i:s');
            $this->db->table('cash_transfers')->insert([
                'organization_id' => $tenant['organization_id'],
                'organization_unit_id' => $tenant['organization_unit_id'],
                'transfer_number' => $transferNumber,
                'transfer_date' => $transferDate,
                'from_payment_method' => $fromMethod,
                'to_payment_method' => $toMethod,
                'amount' => $amount,
                'fee_amount' => $fee,
                'fee_payment_method' => bccomp($fee, '0.00', 2) > 0 ? $feeMethod : null,
                'reference_number' => $referenceNumber !== '' ? $referenceNumber : null,
                'notes' => $notes !== '' ? $notes : null,
                'status' => 'draft',
                'posted_at' => null,
                'posted_by' => null,
                'created_by' => $userId,
                'created_at' => $now,
            ]);
            $transferId = (int) $this->db->insertID();
            if ($transferId < 1) {
                throw new RuntimeException('Gagal menyimpan dokumen transfer kas/bank.');
            }

            $this->createCashTransaction([
                'transaction_number' => $this->makeCashTransactionNumber('CT' . $transferId . '-OUT'),
                'transaction_date' => $transferDate,
                'transaction_type' => 'out',
                'reference_type' => 'cash_transfer_out',
                'reference_id' => $transferId,
                'description' => 'Transfer keluar ' . $transferNumber,
                'amount' => $amount,
                'payment_method' => $fromMethod,
                'created_by' => $userId,
            ]);
            $this->createCashTransaction([
                'transaction_number' => $this->makeCashTransactionNumber('CT' . $transferId . '-IN'),
                'transaction_date' => $transferDate,
                'transaction_type' => 'in',
                'reference_type' => 'cash_transfer_in',
                'reference_id' => $transferId,
                'description' => 'Transfer masuk ' . $transferNumber,
                'amount' => $amount,
                'payment_method' => $toMethod,
                'created_by' => $userId,
            ]);

            if (bccomp($fee, '0.00', 2) > 0) {
                $this->createCashTransaction([
                    'transaction_number' => $this->makeCashTransactionNumber('CT' . $transferId . '-FEE'),
                    'transaction_date' => $transferDate,
                    'transaction_type' => 'out',
                    'reference_type' => 'cash_transfer_fee',
                    'reference_id' => $transferId,
                    'description' => 'Biaya transfer ' . $transferNumber,
                    'amount' => $fee,
                    'payment_method' => $feeMethod,
                    'created_by' => $userId,
                ]);
            }

            (new AccountingService($this->db))->postCashTransfer(
                $transferId,
                $transferNumber,
                $transferDate,
                $fromMethod,
                $toMethod,
                $amount,
                $fee,
                bccomp($fee, '0.00', 2) > 0 ? $feeMethod : null,
                $userId,
                $tenant
            );

            $this->db->table('cash_transfers')
                ->where('id', $transferId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('status', 'draft')
                ->update([
                    'status' => 'posted',
                    'posted_at' => $now,
                    'posted_by' => $userId,
                ]);
            if ($this->db->affectedRows() !== 1 || $this->db->transStatus() === false) {
                throw new RuntimeException('Dokumen transfer gagal diposting setelah jurnal dibuat.');
            }

            $this->completeTransaction();
            return [
                'id' => $transferId,
                'transfer_number' => $transferNumber,
                'amount' => $amount,
                'fee_amount' => $fee,
                'status' => 'posted',
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }


    /**
     * Mencatat pengeluaran operasional.
     */
    public function createExpense(
        array $data,
        int $userId
    ): int {
        foreach (
            [
                'expense_date',
                'category',
                'description',
                'amount',
                'payment_method',
            ] as $field
        ) {
            if (!isset($data[$field]) || $data[$field] === '') {
                throw new RuntimeException("Field {$field} wajib diisi.");
            }
        }

        $rawAmount = $data['amount'] ?? null;
        $amountString = is_scalar($rawAmount) && !is_bool($rawAmount)
            ? trim((string) $rawAmount)
            : '';
        if (preg_match('/^\d+(?:\.\d{1,2})?$/', $amountString) !== 1) {
            throw new RuntimeException('Nominal pengeluaran tidak valid. Gunakan maksimal dua desimal.');
        }
        $amount = bcadd($amountString, '0', 2);
        $parsedExpenseDate = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $data['expense_date']);
        if (!$parsedExpenseDate || $parsedExpenseDate->format('Y-m-d') !== (string) $data['expense_date']) {
            throw new RuntimeException('Tanggal pengeluaran harus menggunakan format YYYY-MM-DD.');
        }
        if (trim((string) $data['category']) === '' || trim((string) $data['description']) === '' || trim((string) $data['payment_method']) === '') {
            throw new RuntimeException('Kategori, deskripsi, dan metode pembayaran wajib diisi.');
        }

        $tenant = $this->currentTenant();
        $cashierShiftId = isset($data['cashier_shift_id']) ? (int) $data['cashier_shift_id'] : null;
        if ($cashierShiftId !== null && $cashierShiftId < 1) {
            $cashierShiftId = null;
        }

        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new RuntimeException('Nominal pengeluaran harus lebih besar dari nol.');
        }

        $this->db->transBegin();

        try {
            if ($cashierShiftId !== null) {
                (new CashierShiftService())->requireActive($userId, $cashierShiftId);
            }
            $context = (new OrganizationContextService())->getCurrentContext($userId);
            $locationCode = strtoupper(trim((string) ($context['unit']['code'] ?? '')));
            if ($locationCode === '') {
                throw new RuntimeException('Kode unit aktif belum tersedia.');
            }
            $expenseNumber = service('DocumentNumberService')->next(
                'expense',
                $locationCode,
                $tenant['organization_id'],
                $tenant['organization_unit_id']
            );
            $this->db->table('expenses')->insert([
                'expense_number' => $expenseNumber,
                'organization_id' => $tenant['organization_id'],
                'organization_unit_id' => $tenant['organization_unit_id'],
                'cashier_shift_id' => $cashierShiftId,
                'expense_date' => $data['expense_date'],
                'category' => $data['category'],
                'description' => $data['description'],
                'amount' => $amount,
                'payment_method' => $data['payment_method'],
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            $expenseId = (int) $this->db->insertID();

            $this->createCashTransaction([
                'transaction_number' => $this->makeCashTransactionNumber($expenseNumber),
                'transaction_date' => $data['expense_date'],
                'transaction_type' => 'out',
                'reference_type' => 'expense',
                'reference_id' => $expenseId,
                'description' => $data['description'],
                'amount' => $amount,
                'payment_method' => $data['payment_method'],
                'created_by' => $userId,
                'cashier_shift_id' => $cashierShiftId,
            ]);

            (new AccountingService($this->db))->postExpense(
                $expenseId,
                $expenseNumber,
                (string) $data['expense_date'],
                $amount,
                (string) $data['payment_method'],
                (string) $data['description'],
                $userId,
                $tenant
            );

            $this->completeTransaction();

            return $expenseId;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Menghitung sisa tagihan PO atau pesanan pelanggan.
     */
    public function getOutstanding(string $type, int $referenceId): array
    {
        $tenant = $this->currentTenant();

        if ($type === 'sale') {
            $sale = $this->db->table('sales')
                ->where('id', $referenceId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->get()->getRowArray();

            if (!$sale || $sale['status'] !== 'posted') {
                throw new RuntimeException('Penjualan tidak ditemukan atau belum diposting.');
            }

            /* $total = (float) $sale['total_amount'];
            $paid  = (float) $sale['paid_amount'];

            return [
                'total_amount'       => $total,
                'paid_amount'        => $paid,
                'outstanding_amount' => max(0, round($total - $paid, 2)),
                'due_date'           => $sale['due_date'] ?? null,
            ]; */

            $total = bcadd((string) $sale['total_amount'], '0', 2);
            $paid  = bcadd((string) $sale['paid_amount'], '0', 2);
            $outstanding = bcsub($total, $paid, 2);

            return [
                'total_amount'       => (float) $total,
                'paid_amount'        => (float) $paid,
                'outstanding_amount' => bccomp($outstanding, '0.00', 2) > 0 ? (float) $outstanding : 0.0,
                'due_date'           => $sale['due_date'] ?? null,
            ];
        }

        if ($type === 'supplier') {
            $order = $this->db->table('purchase_orders')
                ->where('id', $referenceId)
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->get()
                ->getRowArray();

            if (!$order) {
                throw new RuntimeException('Purchase Order tidak ditemukan.');
            }

            $total = $this->getSupplierPayableAmount($referenceId, $tenant);
            // Supplier payments are normally allocated to invoices, not directly to PO.
            // Count only allocations attached to posted invoices for this PO; unallocated
            // advances must remain unapplied until an invoice allocation exists.
            $paidRow = $this->db->query(
                "SELECT COALESCE(SUM(LEAST(
                    COALESCE(payment_totals.paid_amount, 0),
                    GREATEST(pi.total_amount - COALESCE(return_totals.credit_amount, 0), 0)
                 )), 0) AS total_paid
                 FROM purchase_invoices pi
                 LEFT JOIN (
                    SELECT spa.purchase_invoice_id, SUM(spa.allocated_amount) AS paid_amount
                    FROM supplier_payment_allocations spa
                    INNER JOIN supplier_payments sp
                        ON sp.id = spa.supplier_payment_id
                       AND sp.organization_id = spa.organization_id
                       AND sp.organization_unit_id = spa.organization_unit_id
                    WHERE spa.organization_id = ? AND spa.organization_unit_id = ?
                      AND spa.voided_at IS NULL AND sp.status = 'posted'
                    GROUP BY spa.purchase_invoice_id
                 ) payment_totals ON payment_totals.purchase_invoice_id = pi.id
                 LEFT JOIN (
                    SELECT pra.purchase_invoice_id, SUM(pra.credit_amount) AS credit_amount
                    FROM purchase_return_invoice_allocations pra
                    INNER JOIN purchase_return_items pri ON pri.id = pra.purchase_return_item_id
                    INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                       AND pr.organization_id = pra.organization_id
                       AND pr.organization_unit_id = pra.organization_unit_id
                    WHERE pra.organization_id = ? AND pra.organization_unit_id = ?
                      AND pr.status = 'posted'
                    GROUP BY pra.purchase_invoice_id
                 ) return_totals ON return_totals.purchase_invoice_id = pi.id
                 WHERE pi.purchase_order_id = ?
                   AND pi.organization_id = ? AND pi.organization_unit_id = ?
                   AND pi.status = 'posted' AND pi.deleted_at IS NULL",
                [
                    $tenant['organization_id'], $tenant['organization_unit_id'],
                    $tenant['organization_id'], $tenant['organization_unit_id'],
                    $referenceId, $tenant['organization_id'], $tenant['organization_unit_id'],
                ]
            )->getRowArray();

            /* $paid = (float) ($paidRow['total_paid'] ?? 0);

            return [
                'total_amount' => $total,
                'paid_amount' => $paid,
                'outstanding_amount' => max(0, round($total - $paid, 2)),
            ]; */

            $paid = bcadd((string) ($paidRow['total_paid'] ?? '0'), '0', 2);
            $totalStr = bcadd((string) $total, '0', 2);
            $outstanding = bcsub($totalStr, $paid, 2);

            return [
                'total_amount' => (float) $totalStr,
                'paid_amount' => (float) $paid,
                'outstanding_amount' => bccomp($outstanding, '0.00', 2) > 0 ? (float) $outstanding : 0.0,
            ];
        }

        if ($type !== 'customer') {
            throw new RuntimeException('Jenis tagihan tidak valid.');
        }

        $order = $this->db->table('distribution_orders')
            ->where('id', $referenceId)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->get()
            ->getRowArray();

        if (!$order) {
            throw new RuntimeException('Dokumen tagihan tidak ditemukan.');
        }

        $paidRow = $this->db->table('customer_payments')
            ->selectSum('amount', 'total_paid')
            ->where('distribution_order_id', $referenceId)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->get()
            ->getRowArray();

        /* $total = (float) $order['total_amount'];
        $paid = (float) ($paidRow['total_paid'] ?? 0);

        return [
            'total_amount' => $total,
            'paid_amount' => $paid,
            'outstanding_amount' => max(0, round($total - $paid, 2)),
        ]; */

        $total = bcadd((string) $order['total_amount'], '0', 2);
        $paid = bcadd((string) ($paidRow['total_paid'] ?? '0'), '0', 2);
        $outstanding = bcsub($total, $paid, 2);

        return [
            'total_amount' => (float) $total,
            'paid_amount' => (float) $paid,
            'outstanding_amount' => bccomp($outstanding, '0.00', 2) > 0 ? (float) $outstanding : 0.0,
        ];
    }

    /**
     * Total kewajiban supplier berdasarkan harga aktual dari Goods Receipt
     * yang sudah diposting. quantity_received dan unit_cost memakai satuan
     * transaksi yang sama pada goods_receipt_items.
     *
     * @param array{organization_id:int,organization_unit_id:int} $tenant
     */
    private function getSupplierPayableAmount(
        int $purchaseOrderId,
        array $tenant
    ): float {
        // Posted invoices become AP; cap each invoice's credit-adjusted amount
        // at zero so an excess supplier credit cannot offset another invoice.
        // Remaining uninvoiced receipt quantity is still recognized as GRNI.
        $row = $this->db->query(
            "SELECT
                (
                    SELECT COALESCE(SUM(GREATEST(
                        pi.total_amount
                        - (
                            SELECT COALESCE(SUM(pra.credit_amount), 0)
                            FROM purchase_return_invoice_allocations pra
                            INNER JOIN purchase_return_items pri ON pri.id = pra.purchase_return_item_id
                            INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                              AND pr.organization_id = pra.organization_id
                              AND pr.organization_unit_id = pra.organization_unit_id
                            WHERE pra.purchase_invoice_id = pi.id
                              AND pra.organization_id = ? AND pra.organization_unit_id = ?
                              AND pr.status = 'posted'
                        ),
                        0
                    )), 0)
                    FROM purchase_invoices pi
                    WHERE pi.purchase_order_id = ?
                      AND pi.organization_id = ? AND pi.organization_unit_id = ?
                      AND pi.status = 'posted' AND pi.deleted_at IS NULL
                )
                + (
                    SELECT COALESCE(SUM(
                        GREATEST(
                            gri.quantity_base
                            - (
                                SELECT COALESCE(SUM(pira.quantity_base_allocated), 0)
                                FROM purchase_invoice_receipt_allocations pira
                                INNER JOIN purchase_invoice_items pii ON pii.id = pira.purchase_invoice_item_id
                                INNER JOIN purchase_invoices pi ON pi.id = pii.purchase_invoice_id
                                WHERE pira.goods_receipt_item_id = gri.id
                                  AND pira.organization_id = ? AND pira.organization_unit_id = ?
                                  AND pi.organization_id = ? AND pi.organization_unit_id = ?
                                  AND pi.status = 'posted' AND pi.deleted_at IS NULL
                            )
                            - (
                                SELECT COALESCE(SUM(pri.uninvoiced_quantity_base), 0)
                                FROM purchase_return_items pri
                                INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                                WHERE pri.goods_receipt_item_id = gri.id
                                  AND pr.status = 'posted'
                                  AND pr.organization_id = ? AND pr.organization_unit_id = ?
                            ),
                            0
                        /*) * (gri.unit_cost / NULLIF(gri.conversion_factor, 0))*/
                        ) * (gri.unit_cost / COALESCE(NULLIF(gri.conversion_factor, 0), 1))
                    ), 0)
                    FROM goods_receipts gr
                    INNER JOIN goods_receipt_items gri ON gri.goods_receipt_id = gr.id
                    WHERE gr.purchase_order_id = ?
                      AND gr.status = 'posted'
                      AND gr.organization_id = ? AND gr.organization_unit_id = ?
                      AND gr.deleted_at IS NULL
                ) AS payable_amount",
            [
                $tenant['organization_id'], $tenant['organization_unit_id'],
                $purchaseOrderId, $tenant['organization_id'], $tenant['organization_unit_id'],
                $tenant['organization_id'], $tenant['organization_unit_id'],
                $tenant['organization_id'], $tenant['organization_unit_id'],
                $tenant['organization_id'], $tenant['organization_unit_id'],
                $purchaseOrderId, $tenant['organization_id'], $tenant['organization_unit_id'],
            ]
        )->getRowArray();

        return round((float) ($row['payable_amount'] ?? 0), 2);
    }

    /**
     * Menambahkan transaksi kas/bank.
     * Method ini hanya dipanggil dari dalam transaksi service.
     */
    private function createCashTransaction(array $data): void
    {
        $tenant = $this->currentTenant();

        $this->db->table('cash_transactions')->insert([
            'transaction_number' => $data['transaction_number'],
            'organization_id' => $tenant['organization_id'],
            'organization_unit_id' => $tenant['organization_unit_id'],
            'cashier_shift_id' => $data['cashier_shift_id'] ?? null,
            'transaction_date' => $data['transaction_date'],
            'transaction_type' => $data['transaction_type'],
            'reference_type' => $data['reference_type'],
            'reference_id' => $data['reference_id'],
            'description' => $data['description'],
            'amount' => $data['amount'],
            'payment_method' => $data['payment_method'],
            'created_by' => $data['created_by'],
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Validasi agar pembayaran tidak melebihi sisa tagihan.
     */
    private function validateOutstanding(
        string $paymentTable,
        string $referenceColumn,
        int $referenceId,
        string|float $invoiceAmount,
        string|float $paymentAmount
    ): void {
        $invoiceAmount = bcadd((string) $invoiceAmount, '0', 2);
        $paymentAmount = bcadd((string) $paymentAmount, '0', 2);
        if (bccomp($paymentAmount, '0.00', 2) <= 0) {
            throw new RuntimeException('Nominal pembayaran tidak valid.');
        }

        $tenant = $this->currentTenant();

        $paidRow = $this->db->table($paymentTable)
            ->selectSum('amount', 'total_paid')
            ->where($referenceColumn, $referenceId)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->get()
            ->getRowArray();

        $alreadyPaid = bcadd((string) ($paidRow['total_paid'] ?? '0'), '0', 2);
        $outstanding = bcsub($invoiceAmount, $alreadyPaid, 2);

        if (bccomp($outstanding, '0.00', 2) <= 0) {
            throw new RuntimeException('Tagihan sudah lunas.');
        }

        if (bccomp($paymentAmount, $outstanding, 2) > 0) {
            throw new RuntimeException(
                'Pembayaran melebihi sisa tagihan. Sisa: ' . $outstanding
            );
        }
    }

    private function validatePaymentData(array $data): void
    {
        foreach (['payment_date', 'amount', 'payment_method'] as $field) {
            if (!isset($data[$field]) || $data[$field] === '') {
                throw new RuntimeException("Field {$field} wajib diisi.");
            }
        }

        $this->normalizePaymentAmount($data['amount']);

        $paymentDate = (string) $data['payment_date'];
        $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $paymentDate);
        if (!$parsedDate || $parsedDate->format('Y-m-d') !== $paymentDate) {
            throw new RuntimeException('Format tanggal pembayaran harus YYYY-MM-DD.');
        }

        if (trim((string) $data['payment_method']) === '') {
            throw new RuntimeException('Metode pembayaran wajib diisi.');
        }

        /* if (empty($data['supplier_id']) && empty($data['customer_id'])) {
            throw new RuntimeException('Supplier atau pelanggan wajib ditentukan.');
        } */
        $supplierId = filter_var($data['supplier_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $customerId = filter_var($data['customer_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($supplierId === false && $customerId === false) {
            throw new RuntimeException('Supplier atau pelanggan wajib ditentukan dengan ID valid.');
        }
    }

    /**
     * Normalize money without binary floating-point conversion.
     * Only plain decimal values with at most two fractional digits are accepted.
     */
    private function normalizePaymentAmount(mixed $value, string $label = 'Nominal pembayaran'): string
    {
        if (!is_scalar($value) || is_bool($value)) {
            throw new RuntimeException("{$label} tidak valid.");
        }

        $raw = trim((string) $value);
        if (preg_match('/^\\d+(?:\\.\\d{1,2})?$/D', $raw) !== 1) {
            throw new RuntimeException("{$label} tidak valid. Gunakan angka dengan maksimal dua desimal.");
        }

        $amount = bcadd($raw, '0', 2);
        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new RuntimeException("{$label} harus lebih besar dari nol.");
        }

        return $amount;
    }

    private function makeCashTransactionNumber(string $reference): string
    {
        return 'CASH-' . $reference;
    }

    private function completeTransaction(): void
    {
        if ($this->db->transStatus() === false) {
            throw new RuntimeException('Transaksi database gagal.');
        }

        if (!$this->db->transCommit()) {
            throw new RuntimeException('Commit transaksi database gagal.');
        }
    }
}


/**
 * Pembayaran Supllier
 * $service = new FinanceService();

$paymentId = $service->createSupplierPayment([
    'payment_number' => 'SP-001',
    'supplier_id' => 1,
    'purchase_order_id' => 1,
    'payment_date' => '2026-11-05',
    'amount' => 500000,
    'payment_method' => 'transfer',
    'reference_number' => 'TRF-001',
], $userId);


Pembayaran Pelanggan
$paymentId = $service->createCustomerPayment([
    'payment_number' => 'CP-001',
    'customer_id' => 1,
    'distribution_order_id' => 1,
    'payment_date' => '2026-11-05',
    'amount' => 750000,
    'payment_method' => 'cash',
], $userId);


pengeluaran operasional
$expenseId = $service->createExpense([
    'expense_number' => 'EXP-001',
    'expense_date' => '2026-11-05',
    'category' => 'Operasional',
    'description' => 'Biaya transportasi',
    'amount' => 100000,
    'payment_method' => 'cash',
], $userId);
 */
