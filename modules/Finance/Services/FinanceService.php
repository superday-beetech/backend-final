<?php

declare(strict_types=1);

namespace Modules\Finance\Services;

use Config\Database;
use Modules\Core\Config\DatabaseConnect;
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

        $context = service('organizationAccessPolicy')->requireCurrentContext(true, $userId);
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

        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi keuangan.');
        }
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
                $samePayload = (int) $existingPayment['supplier_id'] === $supplierId
                    && bccomp((string) $existingPayment['amount'], $amount, 2) === 0
                    && (string) $existingPayment['payment_date'] === (string) $data['payment_date']
                    && (string) $existingPayment['payment_method'] === trim((string) $data['payment_method'])
                    && (string) ($existingPayment['reference_number'] ?? '') === trim((string) ($data['reference_number'] ?? ''))
                    && trim((string) ($existingPayment['notes'] ?? '')) === trim((string) ($data['notes'] ?? ''));
                if (!$samePayload) {
                    throw new RuntimeException('Kunci idempotensi sudah digunakan untuk payload pembayaran yang berbeda.');
                }
                $existingAllocation = $this->db->table('supplier_payment_allocations')
                    ->where('supplier_payment_id', (int) $existingPayment['id'])
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->limit(1)
                    ->get()->getRowArray();
                if ($existingAllocation) {
                    throw new RuntimeException('Kunci idempotensi sudah digunakan untuk pembayaran yang memiliki alokasi invoice.');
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

            $context = service('organizationAccessPolicy')->requireCurrentContext(true, $userId);
            if ($idempotencyKey !== '') {
                $existingTransfer = $this->db->table('cash_transfers')
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->where('idempotency_key', $idempotencyKey)
                    ->get()
                    ->getRowArray();

                if ($existingTransfer) {
                    $samePayload = $existingTransfer['transfer_date'] === $transferDate
                        && $existingTransfer['from_payment_method'] === $fromMethod
                        && $existingTransfer['to_payment_method'] === $toMethod
                        && bccomp((string) $existingTransfer['amount'], $amount, 2) === 0
                        && bccomp((string) $existingTransfer['fee_amount'], $fee, 2) === 0
                        && (string) ($existingTransfer['fee_payment_method'] ?? '') === (bccomp($fee, '0.00', 2) > 0 ? $feeMethod : '')
                        && (string) ($existingTransfer['reference_number'] ?? '') === $referenceNumber
                        && (string) ($existingTransfer['notes'] ?? '') === $notes;

                    if (!$samePayload) {
                        throw new RuntimeException('Kunci idempotensi sudah digunakan untuk payload transfer yang berbeda.');
                    }

                    $this->completeTransaction();
                    return [
                        'id' => (int) $existingTransfer['id'],
                        'transfer_number' => $existingTransfer['transfer_number'],
                        'amount' => (string) $existingTransfer['amount'],
                        'fee_amount' => (string) $existingTransfer['fee_amount'],
                        'status' => $existingTransfer['status'],
                        'duplicate' => true,
                    ];
                }
            }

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

            $inserted = $this->db->table('supplier_payments')->insert([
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
            if (!$inserted || $paymentId < 1) {
                throw new RuntimeException('Gagal menyimpan pembayaran supplier.');
            }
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
        } catch (Throwable $e) {
            $this->db->transRollback();

            // Resolve a concurrent winner after leaving the failed transaction.
            $replayedPayment = $this->db->table('supplier_payments')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('idempotency_key', $idempotencyKey)
                ->get()->getRowArray();
            if ($replayedPayment !== null) {
                if (($replayedPayment['status'] ?? 'posted') !== 'posted') {
                    throw new RuntimeException(
                        'Kunci idempotensi ini sudah digunakan pada pembayaran yang dibatalkan. Buat pembayaran baru dengan kunci baru.',
                        0,
                        $e
                    );
                }
                $samePayload = (int) $replayedPayment['supplier_id'] === $supplierId
                    && bccomp((string) $replayedPayment['amount'], $amount, 2) === 0
                    && (string) $replayedPayment['payment_date'] === (string) $data['payment_date']
                    && (string) $replayedPayment['payment_method'] === trim((string) $data['payment_method'])
                    && (string) ($replayedPayment['reference_number'] ?? '') === trim((string) ($data['reference_number'] ?? ''))
                    && trim((string) ($replayedPayment['notes'] ?? '')) === trim((string) ($data['notes'] ?? ''));
                if (!$samePayload) {
                    throw new RuntimeException(
                        'Kunci idempotensi sudah digunakan untuk payload pembayaran yang berbeda.',
                        0,
                        $e
                    );
                }
                $replayAllocation = $this->db->table('supplier_payment_allocations')
                    ->where('supplier_payment_id', (int) $replayedPayment['id'])
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->limit(1)
                    ->get()->getRowArray();
                if ($replayAllocation) {
                    throw new RuntimeException(
                        'Kunci idempotensi sudah digunakan untuk pembayaran yang memiliki alokasi invoice.',
                        0,
                        $e
                    );
                }
                return (int) $replayedPayment['id'];
            }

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

        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi keuangan.');
        }
        try {
            if ($idempotencyKey !== '') {
                $existingPayment = $this->db->table('supplier_payments')
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->where('idempotency_key', $idempotencyKey)
                    ->get()->getRowArray();
                if ($existingPayment) {
                    if (($existingPayment['status'] ?? 'posted') !== 'posted') {
                        throw new RuntimeException('Kunci idempotensi ini sudah digunakan pada pembayaran yang dibatalkan. Buat pembayaran baru dengan kunci baru.');
                    }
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
                    $replayAllocations = [];
                    foreach ($existingAllocations as $existingAllocation) {
                        $replayAllocations[] = [
                            'id' => (int) $existingAllocation['id'],
                            'invoice_id' => (int) $existingAllocation['purchase_invoice_id'],
                            'invoice_number' => null,
                            'amount' => bcadd((string) $existingAllocation['allocated_amount'], '0', 2),
                            // Outstanding is intentionally unknown for a replay:
                            // later payments/returns may have changed it since the original request.
                            'outstanding_after' => null,
                        ];
                    }
                    $this->completeTransaction();
                    return [
                        'payment_id' => (int) $existingPayment['id'],
                        'payment_number' => (string) $existingPayment['payment_number'],
                        'amount' => $paymentAmount,
                        'allocated_amount' => $allocatedTotal,
                        'advance_amount' => $advanceAmount,
                        'allocations' => $replayAllocations,
                    ];
                }
            }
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

                // Locking reads are required here: the idempotency lookup above
                // establishes a REPEATABLE READ snapshot before invoice locks.
                // A plain SUM could therefore miss a payment committed while this
                // request waited for the invoice row, allowing a concurrent overpayment.
                $allocatedRows = $this->db->query(
                    "SELECT spa.allocated_amount
                     FROM supplier_payment_allocations spa
                     INNER JOIN supplier_payments sp
                        ON sp.id = spa.supplier_payment_id
                       AND sp.organization_id = spa.organization_id
                       AND sp.organization_unit_id = spa.organization_unit_id
                     WHERE spa.purchase_invoice_id = ?
                       AND spa.organization_id = ?
                       AND spa.organization_unit_id = ?
                       AND spa.voided_at IS NULL
                       AND sp.status = 'posted'
                     ORDER BY spa.id
                     FOR UPDATE",
                    [$invoiceId, $tenant['organization_id'], $tenant['organization_unit_id']]
                )->getResultArray();
                $previouslyAllocated = '0.00';
                foreach ($allocatedRows as $allocatedRow) {
                    $previouslyAllocated = bcadd(
                        $previouslyAllocated,
                        (string) $allocatedRow['allocated_amount'],
                        2
                    );
                }
                // Only posted purchase returns reduce the invoice outstanding.
                // Draft/rejected returns must never release payable balance.
                $returnCreditRows = $this->db->query(
                    "SELECT pra.credit_amount
                     FROM purchase_return_invoice_allocations pra
                     INNER JOIN purchase_return_items pri
                        ON pri.id = pra.purchase_return_item_id
                     INNER JOIN purchase_returns pr
                        ON pr.id = pri.purchase_return_id
                       AND pr.organization_id = pra.organization_id
                       AND pr.organization_unit_id = pra.organization_unit_id
                     WHERE pra.purchase_invoice_id = ?
                       AND pra.organization_id = ?
                       AND pra.organization_unit_id = ?
                       AND pr.status = 'posted'
                     ORDER BY pra.id
                     FOR UPDATE",
                    [$invoiceId, $tenant['organization_id'], $tenant['organization_unit_id']]
                )->getResultArray();
                $returnCredits = '0.00';
                foreach ($returnCreditRows as $returnCreditRow) {
                    $returnCredits = bcadd($returnCredits, (string) $returnCreditRow['credit_amount'], 2);
                }
                $outstanding = bcsub(
                    bcsub((string) $invoice['total_amount'], $previouslyAllocated, 2),
                    $returnCredits,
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

            $context = service('organizationAccessPolicy')->requireCurrentContext(true, $userId);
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

            $now = date('Y-m-d H:i:s');
            foreach ($allocationRows as &$allocation) {
                $inserted = $this->db->table('supplier_payment_allocations')->insert([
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
                if (!$inserted) {
                    throw new RuntimeException('Gagal menyimpan alokasi pembayaran supplier.');
                }
                $allocation['id'] = (int) $this->db->insertID();
                if ($allocation['id'] < 1) {
                    throw new RuntimeException('ID alokasi pembayaran supplier tidak valid setelah penyimpanan.');
                }
            }
            unset($allocation);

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

            // A concurrent retry can lose the unique idempotency-key insert race.
            // Resolve the winner only after rollback, outside the failed transaction.
            $replayedPayment = $this->findCommittedSupplierPaymentReplay(
                $tenant,
                $idempotencyKey,
                $supplierId,
                $paymentAmount,
                $paymentDate,
                $paymentMethod,
                trim((string) ($data['reference_number'] ?? '')),
                trim((string) ($data['notes'] ?? '')),
                $normalized,
                $allocatedTotal,
                $advanceAmount
            );
            if ($replayedPayment !== null) {
                return $replayedPayment;
            }

            throw $e;
        }
    }

    /**
     * Read a committed winner after a concurrent idempotency-key insert race.
     */
    private function findCommittedSupplierPaymentReplay(
        array $tenant,
        string $idempotencyKey,
        int $supplierId,
        string $paymentAmount,
        string $paymentDate,
        string $paymentMethod,
        string $referenceNumber,
        string $notes,
        array $normalized,
        string $allocatedTotal,
        string $advanceAmount
    ): ?array {
        if ($idempotencyKey === '') {
            return null;
        }

        $existingPayment = $this->db->table('supplier_payments')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('idempotency_key', $idempotencyKey)
            ->get()->getRowArray();

        if (!$existingPayment) {
            return null;
        }
        if (($existingPayment['status'] ?? 'posted') !== 'posted') {
            throw new RuntimeException(
                'Kunci idempotensi ini sudah digunakan pada pembayaran yang dibatalkan. Buat pembayaran baru dengan kunci baru.'
            );
        }

        $samePayload = (int) $existingPayment['supplier_id'] === $supplierId
            && bccomp((string) $existingPayment['amount'], $paymentAmount, 2) === 0
            && (string) $existingPayment['payment_date'] === $paymentDate
            && (string) $existingPayment['payment_method'] === $paymentMethod
            && (string) ($existingPayment['reference_number'] ?? '') === $referenceNumber
            && trim((string) ($existingPayment['notes'] ?? '')) === $notes;
        if (!$samePayload) {
            throw new RuntimeException(
                'Kunci idempotensi sudah digunakan untuk pembayaran supplier yang berbeda.'
            );
        }

        $existingAllocations = $this->db->table('supplier_payment_allocations')
            ->where('supplier_payment_id', (int) $existingPayment['id'])
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->orderBy('purchase_invoice_id')
            ->get()->getResultArray();

        if (count($existingAllocations) !== count($normalized)) {
            throw new RuntimeException(
                'Kunci idempotensi sudah digunakan dengan susunan alokasi invoice yang berbeda.'
            );
        }

        $replayAllocations = [];
        foreach ($existingAllocations as $existingAllocation) {
            $expected = $normalized[(int) $existingAllocation['purchase_invoice_id']] ?? null;
            if (
                $expected === null
                || bccomp((string) $existingAllocation['allocated_amount'], $expected, 2) !== 0
            ) {
                throw new RuntimeException(
                    'Kunci idempotensi sudah digunakan dengan nominal alokasi yang berbeda.'
                );
            }
            $replayAllocations[] = [
                'id' => (int) $existingAllocation['id'],
                'invoice_id' => (int) $existingAllocation['purchase_invoice_id'],
                'invoice_number' => null,
                'amount' => bcadd((string) $existingAllocation['allocated_amount'], '0', 2),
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


    /**
     * Membuat pembayaran supplier dan mengalokasikannya ke invoice dalam satu transaksi.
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

        return [
            'payment_id' => (int) $result['payment_id'],
            'payment_number' => (string) $result['payment_number'],
            'allocation_id' => (int) ($matched['id'] ?? 0),
            'invoice_id' => $invoiceId,
            'allocated_amount' => (string) $matched['amount'],
            // Null on idempotent replay: returning a stale historical outstanding
            // would be misleading after subsequent payments or supplier returns.
            'outstanding_amount' => $matched['outstanding_after'] === null
                ? null
                : (bccomp((string) $matched['outstanding_after'], '0.00', 2) > 0
                    ? (string) $matched['outstanding_after']
                    : '0.00'),
        ];
    }

    public function voidSupplierPayment(int $paymentId, string $reason, int $userId): void
    {
        $reason = trim($reason);
        if ($paymentId < 1 || $reason === '' || mb_strlen($reason) > 500) {
            throw new RuntimeException('ID pembayaran dan alasan pembatalan wajib diisi (maksimal 500 karakter).');
        }
        $tenant = $this->currentTenant();
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi keuangan.');
        }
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
            $existingVoidCash = $this->db->table('cash_transactions')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('reference_type', 'supplier_payment_void')
                ->where('reference_id', $paymentId)
                ->get()->getRowArray();
            if (!$existingVoidCash) {
                $this->createCashTransaction([
                    'transaction_number' => $this->makeCashTransactionNumber('VOID-SP-' . $paymentId),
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
        $invoiceId  = !empty($data['sales_invoice_id']) ? (int) $data['sales_invoice_id'] : null;
        $cashierShiftId = isset($data['cashier_shift_id']) ? (int) $data['cashier_shift_id'] : null;
        if ($cashierShiftId !== null && $cashierShiftId < 1) {
            $cashierShiftId = null;
        }

        if ($customerId < 1) {
            throw new RuntimeException('Pelanggan wajib ditentukan.');
        }

        if (count(array_filter([$orderId, $saleId, $invoiceId], static fn ($value) => $value !== null)) > 1) {
            throw new RuntimeException('Pembayaran hanya boleh mengacu ke satu dokumen.');
        }

        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi keuangan.');
        }

        try {
            if ($cashierShiftId !== null) {
                (new CashierShiftService($this->db))->requireActive($userId, $cashierShiftId);
            }
            $context = service('organizationAccessPolicy')->requireCurrentContext(true, $userId);
            $locationCode = strtoupper(trim((string) ($context['unit']['code'] ?? '')));
            if ($locationCode === '') {
                throw new RuntimeException('Kode unit aktif belum tersedia.');
            }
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
            $idempotencyKey = null;
            if ($invoiceId !== null) {
                $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
                if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $idempotencyKey)) {
                    throw new RuntimeException('Kunci idempotensi UUID v4 wajib untuk pembayaran Sales Invoice.');
                }
                $existing = $this->db->table('customer_payments')
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->where('idempotency_key', $idempotencyKey)->get()->getRowArray();
                if ($existing) {
                    $same = (int) ($existing['sales_invoice_id'] ?? 0) === $invoiceId
                        && (int) $existing['customer_id'] === $customerId
                        && bccomp((string) $existing['amount'], $amount, 2) === 0
                        && (string) $existing['payment_date'] === (string) $data['payment_date']
                        && (string) $existing['payment_method'] === (string) $data['payment_method']
                        && (string) ($existing['reference_number'] ?? '') === (string) ($data['reference_number'] ?? '');
                    if (!$same) throw new RuntimeException('Kunci idempotensi sudah digunakan untuk pembayaran dengan data berbeda.');
                    $this->completeTransaction();
                    return (int) $existing['id'];
                }
            }

            $paymentNumber = service('DocumentNumberService')->next(
                'customer_payment',
                $locationCode,
                $tenant['organization_id'],
                $tenant['organization_unit_id']
            );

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

            if ($invoiceId !== null) {
                $invoice = $this->db->query(
                    'SELECT * FROM sales_invoices WHERE id=? AND organization_id=? AND organization_unit_id=? FOR UPDATE',
                    [$invoiceId, $tenant['organization_id'], $tenant['organization_unit_id']]
                )->getRowArray();
                if (!$invoice || !in_array($invoice['status'], ['unpaid', 'partial'], true)) {
                    throw new RuntimeException('Sales Invoice tidak ditemukan atau sudah lunas/tidak dapat dibayar.');
                }
                if ((int) $invoice['customer_id'] !== $customerId) {
                    throw new RuntimeException('Pelanggan tidak sesuai dengan Sales Invoice.');
                }
                $outstanding = bcsub((string) $invoice['total_amount'], (string) $invoice['paid_amount'], 2);
                if (bccomp($outstanding, '0.00', 2) <= 0 || bccomp($amount, $outstanding, 2) > 0) {
                    throw new RuntimeException('Pembayaran melebihi atau tidak memiliki sisa piutang. Sisa: ' . $outstanding);
                }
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
                'sales_invoice_id'      => $invoiceId,
                'distribution_order_id' => $orderId,
                'idempotency_key'       => $idempotencyKey,
                'payment_date'          => $data['payment_date'],
                'amount'                => $amount,
                'payment_method'        => $data['payment_method'],
                'reference_number'      => $data['reference_number'] ?? null,
                'notes'                 => $data['notes'] ?? null,
                'created_by'            => $userId,
            ]);
            $paymentId = (int) $this->db->insertID();

            if ($saleId !== null || $orderId !== null || $invoiceId !== null) {
                $allocationInserted = $this->db->table('customer_payment_allocations')->insert([
                    'customer_payment_id' => $paymentId,
                    'sale_id' => $saleId,
                    'sales_invoice_id' => $invoiceId,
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

            if ($invoiceId !== null) {
                $newPaid = bcadd((string) $invoice['paid_amount'], $amount, 2);
                $this->db->table('sales_invoices')->where('id', $invoiceId)
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->update([
                        'paid_amount' => $newPaid,
                        'status' => bccomp($newPaid, (string) $invoice['total_amount'], 2) >= 0 ? 'paid' : 'partial',
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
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
                'reference_type'     => $saleId !== null ? 'sale_settlement' : ($invoiceId !== null ? 'sales_invoice_payment' : 'customer_payment'),
                'reference_id'       => $paymentId,
                'description'        => 'Pembayaran pelanggan: ' . $customer['name'],
                'amount'             => $amount,
                'payment_method'     => $data['payment_method'],
                'created_by'         => $userId,
                'cashier_shift_id'   => $cashierShiftId,
            ]);

            $accounting = new AccountingService($this->db);
            if ($invoiceId !== null) {
                $accounting->postSalesInvoicePayment(
                    $paymentId,
                    $invoiceId,
                    (string) $paymentNumber,
                    (string) $data['payment_date'],
                    $customerId,
                    $amount,
                    (string) $data['payment_method'],
                    $userId,
                    $tenant
                );
            } elseif ($saleId !== null) {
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

            // A concurrent retry can win the unique idempotency key while this
            // request waits on the invoice lock. Resolve that winner after rollback.
            if ($invoiceId !== null && isset($idempotencyKey) && $idempotencyKey !== '') {
                $winner = $this->db->table('customer_payments')
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->where('idempotency_key', $idempotencyKey)
                    ->get()->getRowArray();
                if ($winner !== null) {
                    $same = (int) ($winner['sales_invoice_id'] ?? 0) === $invoiceId
                        && (int) $winner['customer_id'] === $customerId
                        && bccomp((string) $winner['amount'], (string) ($amount ?? '0.00'), 2) === 0
                        && (string) $winner['payment_date'] === (string) ($data['payment_date'] ?? '')
                        && (string) $winner['payment_method'] === (string) ($data['payment_method'] ?? '')
                        && (string) ($winner['reference_number'] ?? '') === (string) ($data['reference_number'] ?? '');
                    if ($same) {
                        return (int) $winner['id'];
                    }
                }
            }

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
        $rawIdempotencyKey = $data['idempotency_key'] ?? null;
        $idempotencyKey = is_string($rawIdempotencyKey) ? trim($rawIdempotencyKey) : '';
        if ($idempotencyKey !== '' && preg_match('/^[a-f0-9-]{36}$/i', $idempotencyKey) !== 1) {
            throw new RuntimeException('Kunci idempotensi transfer tidak valid.');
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

        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi keuangan.');
        }
        try {
            $context = service('organizationAccessPolicy')->requireCurrentContext(true, $userId);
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
                'idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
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

        if (!$this->db->transBegin()) {
            throw new RuntimeException('Gagal memulai transaksi keuangan.');
        }

        try {
            if ($cashierShiftId !== null) {
                (new CashierShiftService($this->db))->requireActive($userId, $cashierShiftId);
            }
            $context = service('organizationAccessPolicy')->requireCurrentContext(true, $userId);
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
            $inserted = $this->db->table('expenses')->insert([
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
            if (!$inserted || $expenseId < 1) {
                throw new RuntimeException('Gagal menyimpan pengeluaran operasional.');
            }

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

            $total = (float) $sale['total_amount'];
            $paid  = (float) $sale['paid_amount'];

            return [
                'total_amount'       => $total,
                'paid_amount'        => $paid,
                'outstanding_amount' => max(0, round($total - $paid, 2)),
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

            $paid = (float) ($paidRow['total_paid'] ?? 0);

            return [
                'total_amount' => $total,
                'paid_amount' => $paid,
                'outstanding_amount' => max(0, round($total - $paid, 2)),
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

        $total = (float) $order['total_amount'];
        $paid = (float) ($paidRow['total_paid'] ?? 0);

        return [
            'total_amount' => $total,
            'paid_amount' => $paid,
            'outstanding_amount' => max(0, round($total - $paid, 2)),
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
                        ) * (gri.unit_cost / NULLIF(gri.conversion_factor, 0))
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

        $inserted = $this->db->table('cash_transactions')->insert([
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

        if (!$inserted || (int) $this->db->insertID() < 1) {
            throw new RuntimeException('Gagal menyimpan transaksi kas/bank terkait pembayaran.');
        }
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

        if (empty($data['supplier_id']) && empty($data['customer_id'])) {
            throw new RuntimeException('Supplier atau pelanggan wajib ditentukan.');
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
            throw new RuntimeException('Gagal melakukan commit transaksi keuangan.');
        }
    }

    /**
     * Aging piutang berdasarkan faktur penjualan yang belum lunas.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getReceivablesAging(string $asOfDate): array
    {
        $tenant = $this->currentTenant();
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $asOfDate);
        if (!$date || $date->format('Y-m-d') !== $asOfDate) {
            throw new RuntimeException('Tanggal aging harus menggunakan format YYYY-MM-DD.');
        }

        return $this->db->query(
            "SELECT si.id, si.invoice_number, si.customer_id,
                    c.name AS customer_name, si.invoice_date, si.due_date,
                    si.total_amount, COALESCE(paid.allocated_amount, 0) AS paid_amount,
                    GREATEST(si.total_amount - COALESCE(paid.allocated_amount, 0), 0) AS outstanding_amount,
                    DATEDIFF(?, COALESCE(si.due_date, si.invoice_date)) AS overdue_days,
                    CASE
                      WHEN DATEDIFF(?, COALESCE(si.due_date, si.invoice_date)) <= 0 THEN 'current'
                      WHEN DATEDIFF(?, COALESCE(si.due_date, si.invoice_date)) <= 30 THEN '1_30'
                      WHEN DATEDIFF(?, COALESCE(si.due_date, si.invoice_date)) <= 60 THEN '31_60'
                      WHEN DATEDIFF(?, COALESCE(si.due_date, si.invoice_date)) <= 90 THEN '61_90'
                      ELSE 'over_90'
                    END AS aging_bucket
             FROM sales_invoices si
             INNER JOIN customers c ON c.id = si.customer_id
             LEFT JOIN (
                SELECT cpa.sales_invoice_id, SUM(cpa.allocated_amount) AS allocated_amount
                FROM customer_payment_allocations cpa
                INNER JOIN customer_payments cp
                  ON cp.id = cpa.customer_payment_id
                 AND cp.organization_id = cpa.organization_id
                 AND cp.organization_unit_id = cpa.organization_unit_id
                WHERE cpa.organization_id = ? AND cpa.organization_unit_id = ?
                  AND cpa.allocation_date <= ? AND cp.payment_date <= ?
                GROUP BY cpa.sales_invoice_id
             ) paid ON paid.sales_invoice_id = si.id
             WHERE si.organization_id = ? AND si.organization_unit_id = ?
               AND si.invoice_date <= ? AND si.status <> 'void'
               AND si.total_amount > COALESCE(paid.allocated_amount, 0)
             ORDER BY COALESCE(si.due_date, si.invoice_date), si.invoice_number",
            [$asOfDate, $asOfDate, $asOfDate, $asOfDate, $asOfDate,
             $tenant['organization_id'], $tenant['organization_unit_id'], $asOfDate, $asOfDate,
             $tenant['organization_id'], $tenant['organization_unit_id'], $asOfDate]
        )->getResultArray();
    }

    /**
     * Aging hutang berdasarkan faktur pembelian posted, setelah alokasi pembayaran
     * aktif dan kredit retur supplier.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPayablesAging(string $asOfDate): array
    {
        $tenant = $this->currentTenant();
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $asOfDate);
        if (!$date || $date->format('Y-m-d') !== $asOfDate) {
            throw new RuntimeException('Tanggal aging harus menggunakan format YYYY-MM-DD.');
        }

        return $this->db->query(
            "SELECT pi.id, pi.invoice_number, pi.supplier_id,
                    s.name AS supplier_name, pi.invoice_date, pi.due_date,
                    pi.total_amount,
                    COALESCE(paid.allocated_amount, 0) AS paid_amount,
                    COALESCE(credits.credit_amount, 0) AS credit_amount,
                    GREATEST(pi.total_amount - COALESCE(paid.allocated_amount, 0)
                             - COALESCE(credits.credit_amount, 0), 0) AS outstanding_amount,
                    DATEDIFF(?, COALESCE(pi.due_date, pi.invoice_date)) AS overdue_days,
                    CASE
                      WHEN DATEDIFF(?, COALESCE(pi.due_date, pi.invoice_date)) <= 0 THEN 'current'
                      WHEN DATEDIFF(?, COALESCE(pi.due_date, pi.invoice_date)) <= 30 THEN '1_30'
                      WHEN DATEDIFF(?, COALESCE(pi.due_date, pi.invoice_date)) <= 60 THEN '31_60'
                      WHEN DATEDIFF(?, COALESCE(pi.due_date, pi.invoice_date)) <= 90 THEN '61_90'
                      ELSE 'over_90'
                    END AS aging_bucket
             FROM purchase_invoices pi
             INNER JOIN suppliers s ON s.id = pi.supplier_id
             LEFT JOIN (
                SELECT spa.purchase_invoice_id, SUM(spa.allocated_amount) AS allocated_amount
                FROM supplier_payment_allocations spa
                INNER JOIN supplier_payments sp
                  ON sp.id = spa.supplier_payment_id
                 AND sp.organization_id = spa.organization_id
                 AND sp.organization_unit_id = spa.organization_unit_id
                WHERE spa.organization_id = ? AND spa.organization_unit_id = ?
                  AND spa.voided_at IS NULL AND sp.status = 'posted'
                  AND spa.allocation_date <= ? AND sp.payment_date <= ?
                GROUP BY spa.purchase_invoice_id
             ) paid ON paid.purchase_invoice_id = pi.id
             LEFT JOIN (
                SELECT pra.purchase_invoice_id, SUM(pra.credit_amount) AS credit_amount
                FROM purchase_return_invoice_allocations pra
                INNER JOIN purchase_return_items pri ON pri.id = pra.purchase_return_item_id
                INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                  AND pr.organization_id = pra.organization_id
                  AND pr.organization_unit_id = pra.organization_unit_id
                WHERE pra.organization_id = ? AND pra.organization_unit_id = ?
                  AND pr.status = 'posted' AND pr.return_date <= ?
                GROUP BY pra.purchase_invoice_id
             ) credits ON credits.purchase_invoice_id = pi.id
             WHERE pi.organization_id = ? AND pi.organization_unit_id = ?
               AND pi.invoice_date <= ? AND pi.status = 'posted'
               AND pi.deleted_at IS NULL
               AND pi.total_amount > COALESCE(paid.allocated_amount, 0)
                                      + COALESCE(credits.credit_amount, 0)
             ORDER BY COALESCE(pi.due_date, pi.invoice_date), pi.invoice_number",
            [$asOfDate, $asOfDate, $asOfDate, $asOfDate, $asOfDate,
             $tenant['organization_id'], $tenant['organization_unit_id'], $asOfDate, $asOfDate,
             $tenant['organization_id'], $tenant['organization_unit_id'], $asOfDate,
             $tenant['organization_id'], $tenant['organization_unit_id'], $asOfDate]
        )->getResultArray();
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
