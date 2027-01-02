<?php

declare(strict_types=1);

namespace Modules\Accounting\Services;

use Config\Database;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Services\OrganizationContextService;
use Modules\Core\Exceptions\DomainException;
use RuntimeException;
use Throwable;

/**
 * Double-entry accounting engine.
 *
 * Operational services call posting methods while their own database
 * transaction is active. This service deliberately does not commit those
 * transactions, so the source document and its journal remain atomic.
 */
final class AccountingService
{
    private const MONEY_SCALE = 2;

    private $db;

    public function __construct($db = null)
    {
        if ($db !== null) {
            $this->db = $db;
            return;
        }

        $group = config(DatabaseConnect::class);
        $this->db = Database::connect($group->con);
    }

    public function currentUserId(): int
    {
        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
        if ($userId < 1) {
            throw DomainException::unauthorized('User tidak terautentikasi.');
        }
        return $userId;
    }

    /** @return array{organization_id:int,organization_unit_id:int} */
    public function currentTenant(): array
    {
        $userId = $this->currentUserId();

        $context = (new OrganizationContextService())->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);

        if ($organizationId < 1 || $unitId < 1) {
            throw DomainException::validation('Konteks organisasi dan unit aktif wajib dipilih.');
        }

        return [
            'organization_id' => $organizationId,
            'organization_unit_id' => $unitId,
        ];
    }

    /**
     * Install a usable default chart for an organization without overwriting
     * accounts or mappings that an administrator has already customized.
     */
    public function ensureDefaultSetup(array $tenant): void
    {
        $organizationId = (int) ($tenant['organization_id'] ?? 0);
        if ($organizationId < 1) {
            throw DomainException::validation('Organisasi akuntansi tidak valid.');
        }

        $accounts = [
            ['1010', 'Kas', 'asset', 'debit'],
            ['1020', 'Bank', 'asset', 'debit'],
            ['1100', 'Piutang Usaha', 'asset', 'debit'],
            ['1200', 'Persediaan', 'asset', 'debit'],
            ['1300', 'Pajak Masukan', 'asset', 'debit'],
            ['2100', 'Utang Usaha', 'liability', 'credit'],
            ['2200', 'Utang Pajak Keluaran', 'liability', 'credit'],
            ['2110', 'Barang Diterima Belum Ditagih (GRNI)', 'liability', 'credit'],
            ['2120', 'Uang Muka Pembelian', 'asset', 'debit'],
            ['2130', 'Piutang Retur Pembelian', 'asset', 'debit'],
            ['2300', 'Uang Muka Pelanggan', 'liability', 'credit'],
            ['3000', 'Modal', 'equity', 'credit'],
            ['4000', 'Penjualan', 'revenue', 'credit'],
            ['4100', 'Retur Penjualan', 'contra_revenue', 'debit'],
            ['4200', 'Keuntungan Selisih Persediaan', 'revenue', 'credit'],
            ['5000', 'Harga Pokok Penjualan', 'expense', 'debit'],
            ['5200', 'Beban Selisih Persediaan', 'expense', 'debit'],
            ['5100', 'Selisih Harga Pembelian', 'expense', 'debit'],
            ['6000', 'Pembelian Non-Persediaan', 'expense', 'debit'],
            ['6100', 'Beban Operasional', 'expense', 'debit'],
        ];

        $accountTypeIds = [];
        foreach (['asset', 'liability', 'equity', 'revenue', 'contra_revenue', 'expense'] as $accountType) {
            $typeRow = $this->db->table('account_types')
                ->select('id')
                ->where('code', $accountType)
                ->where('is_active', 1)
                ->get()
                ->getRowArray();

            if (!$typeRow) {
                throw DomainException::conflict('Master tipe akun ' . $accountType . ' belum tersedia. Jalankan migration Accounting terbaru.');
            }

            $accountTypeIds[$accountType] = (int) $typeRow['id'];
        }

        foreach ($accounts as [$code, $name, $type, $normalBalance]) {
            $this->db->query(
                'INSERT IGNORE INTO chart_of_accounts
                    (organization_id, code, name, account_type, account_type_id, normal_balance, is_system, allow_posting, is_active, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, 1, 1, 1, NOW(), NOW())',
                [$organizationId, $code, $name, $type, $accountTypeIds[$type], $normalBalance]
            );
        }

        $mappingDefaults = [
            'inventory_asset' => '1200',
            'grni' => '2110',
            'accounts_payable' => '2100',
            'accounts_receivable' => '1100',
            'sales_revenue' => '4000',
            'stock_adjustment_gain' => '4200',
            'output_tax' => '2200',
            'cogs' => '5000',
            'stock_adjustment_loss' => '5200',
            'supplier_advance' => '2120',
            'supplier_return_receivable' => '2130',
            'customer_advance' => '2300',
            'input_tax' => '1300',
            'purchase_price_variance' => '5100',
            'purchase_expense' => '6000',
            'purchase_other_charges' => '6000',
            'operating_expense' => '6100',
            'cash_account:cash' => '1010',
            'cash_account:transfer' => '1020',
            'cash_account:debit' => '1020',
            'cash_account:credit' => '1020',
            'cash_account:qris' => '1020',
            'cash_account:other' => '1010',
        ];

        foreach ($mappingDefaults as $mappingKey => $accountCode) {
            $account = $this->db->table('chart_of_accounts')
                ->select('id')
                ->where('organization_id', $organizationId)
                ->where('code', $accountCode)
                ->where('is_active', 1)
                ->where('allow_posting', 1)
                ->get()
                ->getRowArray();

            if (!$account) {
                throw DomainException::conflict('Akun default ' . $accountCode . ' tidak tersedia.');
            }

            $this->db->query(
                'INSERT IGNORE INTO accounting_account_mappings
                    (organization_id, organization_unit_id, mapping_key, account_id, created_at, updated_at)
                 VALUES (?, 0, ?, ?, NOW(), NOW())',
                [$organizationId, $mappingKey, (int) $account['id']]
            );
        }
    }

    /**
     * Post a POS sale and its inventory cost in one balanced journal.
     */
    public function postSale(int $saleId, string $saleNumber, string $saleDate, ?int $customerId, string $totalAmount, string $taxAmount, string $paidAmount, string $cogsAmount, ?string $paymentMethod, int $userId, array $tenant): int
    {
        $this->ensureDefaultSetup($tenant);
        $total = $this->money($totalAmount);
        $tax = $this->money($taxAmount);
        $paid = $this->money($paidAmount);
        $cogs = $this->money($cogsAmount);
        $receivable = bcsub($total, $paid, self::MONEY_SCALE);
        $netRevenue = bcsub($total, $tax, self::MONEY_SCALE);

        if (bccomp($total, '0.00', 2) <= 0 || bccomp($tax, '0.00', 2) < 0 || bccomp($paid, '0.00', 2) < 0 || bccomp($receivable, '0.00', 2) < 0 || bccomp($netRevenue, '0.00', 2) < 0 || bccomp($cogs, '0.00', 2) < 0) {
            throw DomainException::validation('Nilai penjualan atau HPP tidak valid untuk jurnal.');
        }
        if (bccomp($receivable, '0.00', 2) > 0 && ($customerId ?? 0) < 1) {
            throw DomainException::validation('Penjualan kredit wajib memiliki pelanggan untuk pengakuan piutang.');
        }

        $lines = [];
        if (bccomp($paid, '0.00', 2) > 0) {
            $methodKey = $this->normalizeCashMethod((string) $paymentMethod);
            $lines[] = $this->line($this->accountId('cash_account:' . $methodKey, $tenant), $paid, '0.00', 'Penerimaan pembayaran POS ' . $saleNumber);
        }
        if (bccomp($receivable, '0.00', 2) > 0) {
            $lines[] = $this->line($this->accountId('accounts_receivable', $tenant), $receivable, '0.00', 'Piutang penjualan POS ' . $saleNumber, 'customer', $customerId);
        }
        if (bccomp($netRevenue, '0.00', 2) > 0) {
            $lines[] = $this->line($this->accountId('sales_revenue', $tenant), '0.00', $netRevenue, 'Pendapatan penjualan POS ' . $saleNumber);
        }
        if (bccomp($tax, '0.00', 2) > 0) {
            $lines[] = $this->line($this->accountId('output_tax', $tenant), '0.00', $tax, 'Pajak keluaran penjualan POS ' . $saleNumber);
        }
        if (bccomp($cogs, '0.00', 2) > 0) {
            $lines[] = $this->line($this->accountId('cogs', $tenant), $cogs, '0.00', 'HPP penjualan POS ' . $saleNumber);
            $lines[] = $this->line($this->accountId('inventory_asset', $tenant), '0.00', $cogs, 'Pengurangan persediaan POS ' . $saleNumber);
        }

        return $this->postJournal('sale', $saleId, 'sale_post', $saleNumber, substr($saleDate, 0, 10), 'Penjualan POS ' . $saleNumber, $lines, $userId, $tenant);
    }

    /** Record subsequent settlement of a posted sale's receivable. */
    public function postCustomerPayment(int $paymentId, int $saleId, string $paymentNumber, string $paymentDate, int $customerId, string $amount, string $paymentMethod, int $userId, array $tenant): int
    {
        $this->ensureDefaultSetup($tenant);
        $amount = $this->money($amount);
        if (bccomp($amount, '0.00', 2) <= 0 || $customerId < 1 || $saleId < 1) {
            throw DomainException::validation('Pembayaran pelanggan tidak valid untuk jurnal.');
        }
        if (!$this->hasJournal('sale', $saleId, 'sale_post', $tenant)) {
            throw DomainException::conflict('Jurnal penjualan asal belum tersedia. Backfill jurnal penjualan sebelum mencatat pelunasan piutang.');
        }
        $methodKey = $this->normalizeCashMethod($paymentMethod);
        return $this->postJournal(
            'customer_payment',
            $paymentId,
            'customer_payment_post',
            $paymentNumber,
            $paymentDate,
            'Pelunasan piutang pelanggan ' . $paymentNumber,
            [
                $this->line($this->accountId('cash_account:' . $methodKey, $tenant), $amount, '0.00', 'Penerimaan pembayaran pelanggan', 'customer', $customerId),
                $this->line($this->accountId('accounts_receivable', $tenant), '0.00', $amount, 'Pengurangan piutang pelanggan', 'customer', $customerId),
            ],
            $userId,
            $tenant
        );
    }

    /**
     * Payments received before a sale/receivable is recognized are held as
     * customer advances (liabilities), not credited to an unrecognized AR.
     */
    public function postCustomerAdvance(
        int $paymentId,
        string $paymentNumber,
        string $paymentDate,
        int $customerId,
        string $amount,
        string $paymentMethod,
        int $userId,
        array $tenant
    ): int {
        $this->ensureDefaultSetup($tenant);
        $amount = $this->money($amount);
        if ($paymentId < 1 || $customerId < 1 || $userId < 1 || bccomp($amount, '0.00', self::MONEY_SCALE) <= 0) {
            throw DomainException::validation('Pembayaran uang muka pelanggan tidak valid untuk jurnal.');
        }

        $methodKey = $this->normalizeCashMethod($paymentMethod);

        return $this->postJournal(
            'customer_payment',
            $paymentId,
            'customer_payment_post',
            $paymentNumber,
            $paymentDate,
            'Uang muka pelanggan ' . $paymentNumber,
            [
                $this->line(
                    $this->accountId('cash_account:' . $methodKey, $tenant),
                    $amount,
                    '0.00',
                    'Penerimaan uang muka pelanggan',
                    'customer',
                    $customerId
                ),
                $this->line(
                    $this->accountId('customer_advance', $tenant),
                    '0.00',
                    $amount,
                    'Kewajiban uang muka pelanggan',
                    'customer',
                    $customerId
                ),
            ],
            $userId,
            $tenant
        );
    }

    private function normalizeCashMethod(string $method): string
    {
        $methodKey = strtolower(trim($method));
        $methodKey = preg_replace('/[^a-z0-9_-]+/', '_', $methodKey) ?? '';
        $methodKey = trim($methodKey, '_-');
        if ($methodKey === '' || strlen($methodKey) > 40) {
            throw DomainException::validation('Metode pembayaran tidak dapat dipetakan ke akun kas/bank.');
        }
        return $methodKey;
    }

    /**
     * Goods Receipt posting: debit inventory (or non-stock purchases) and
     * credit GRNI. Amounts are supplied by InventoryService from the exact
     * receipt lines being posted.
     *
     * @param array<string,string> $debitAmounts mapping key => decimal amount
     */
    public function postGoodsReceipt(
        int $receiptId,
        string $receiptNumber,
        string $receiptDate,
        array $debitAmounts,
        int $userId,
        array $tenant
    ): ?int {
        $this->ensureDefaultSetup($tenant);

        $lines = [];
        $total = '0.00';

        foreach (['inventory_asset', 'purchase_expense'] as $mappingKey) {
            $amount = $this->money($debitAmounts[$mappingKey] ?? '0');
            if (bccomp($amount, '0.00', self::MONEY_SCALE) <= 0) {
                continue;
            }

            $lines[] = $this->line(
                $this->accountId($mappingKey, $tenant),
                $amount,
                '0.00',
                $mappingKey === 'inventory_asset' ? 'Penerimaan persediaan' : 'Pembelian non-persediaan'
            );
            $total = bcadd($total, $amount, self::MONEY_SCALE);
        }

        if (bccomp($total, '0.00', self::MONEY_SCALE) <= 0) {
            return null;
        }

        $lines[] = $this->line(
            $this->accountId('grni', $tenant),
            '0.00',
            $total,
            'Akrual barang diterima belum ditagih'
        );

        return $this->postJournal(
            'goods_receipt',
            $receiptId,
            'goods_receipt_post',
            $receiptNumber,
            $receiptDate,
            'Penerimaan barang ' . $receiptNumber,
            $lines,
            $userId,
            $tenant
        );
    }

    /**
     * Purchase Invoice posting clears GRNI, recognizes price differences and
     * input tax, and credits Accounts Payable.
     */
    public function postPurchaseInvoice(
        int $invoiceId,
        string $invoiceNumber,
        string $invoiceDate,
        int $supplierId,
        string $subtotal,
        string $discount,
        string $tax,
        string $otherCharges,
        string $invoiceTotal,
        string $grniAmount,
        int $userId,
        array $tenant
    ): int {
        $this->ensureDefaultSetup($tenant);

        $subtotal = $this->money($subtotal);
        $discount = $this->money($discount);
        $tax = $this->money($tax);
        $otherCharges = $this->money($otherCharges);
        $invoiceTotal = $this->money($invoiceTotal);
        $grniAmount = $this->money($grniAmount);

        $netGoods = bcsub($subtotal, $discount, self::MONEY_SCALE);
        if (bccomp($netGoods, '0.00', self::MONEY_SCALE) < 0) {
            throw DomainException::validation('Nilai bersih barang invoice tidak boleh negatif.');
        }

        $totalPayable = bcadd(bcadd($netGoods, $otherCharges, self::MONEY_SCALE), $tax, self::MONEY_SCALE);
        if (bccomp($totalPayable, $invoiceTotal, self::MONEY_SCALE) !== 0) {
            throw DomainException::conflict('Total invoice tidak konsisten dengan subtotal, diskon, pajak, dan biaya tambahan.');
        }
        $variance = bcsub($netGoods, $grniAmount, self::MONEY_SCALE);

        $lines = [];
        if (bccomp($grniAmount, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('grni', $tenant),
                $grniAmount,
                '0.00',
                'Penyelesaian akrual Goods Receipt'
            );
        }

        if (bccomp($variance, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('purchase_price_variance', $tenant),
                $variance,
                '0.00',
                'Selisih harga invoice terhadap penerimaan'
            );
        } elseif (bccomp($variance, '0.00', self::MONEY_SCALE) < 0) {
            $lines[] = $this->line(
                $this->accountId('purchase_price_variance', $tenant),
                '0.00',
                bcmul($variance, '-1', self::MONEY_SCALE),
                'Selisih harga invoice terhadap penerimaan'
            );
        }

        if (bccomp($otherCharges, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('purchase_other_charges', $tenant),
                $otherCharges,
                '0.00',
                'Biaya tambahan pembelian'
            );
        }

        if (bccomp($tax, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('input_tax', $tenant),
                $tax,
                '0.00',
                'Pajak masukan invoice pembelian'
            );
        }

        if (bccomp($totalPayable, '0.00', self::MONEY_SCALE) <= 0) {
            throw DomainException::validation('Nilai utang invoice harus lebih besar dari nol.');
        }

        $lines[] = $this->line(
            $this->accountId('accounts_payable', $tenant),
            '0.00',
            $totalPayable,
            'Utang supplier ' . $invoiceNumber,
            'supplier',
            $supplierId
        );

        return $this->postJournal(
            'purchase_invoice',
            $invoiceId,
            'purchase_invoice_post',
            $invoiceNumber,
            $invoiceDate,
            'Pengakuan invoice pembelian ' . $invoiceNumber,
            $lines,
            $userId,
            $tenant
        );
    }

    /**
     * Post a non-stock supplier invoice directly to selected expense accounts.
     * This path never touches inventory or GRNI.
     *
     * @param array<int,array<string,mixed>> $expenseLines
     */
    public function postExpensePurchaseInvoice(
        int $invoiceId,
        string $invoiceNumber,
        string $invoiceDate,
        int $supplierId,
        array $expenseLines,
        string $subtotal,
        string $tax,
        string $invoiceTotal,
        int $userId,
        array $tenant
    ): int {
        $this->ensureDefaultSetup($tenant);
        if ($invoiceId < 1 || $supplierId < 1 || $userId < 1 || $expenseLines === []) {
            throw DomainException::validation('Data invoice biaya tidak lengkap.');
        }

        $subtotal = $this->money($subtotal);
        $tax = $this->money($tax);
        $invoiceTotal = $this->money($invoiceTotal);
        if (bccomp(bcadd($subtotal, $tax, self::MONEY_SCALE), $invoiceTotal, self::MONEY_SCALE) !== 0) {
            throw DomainException::conflict('Total invoice biaya tidak konsisten dengan subtotal dan pajak.');
        }

        $lines = [];
        $calculatedSubtotal = '0.00';
        foreach ($expenseLines as $index => $expenseLine) {
            $accountId = (int) ($expenseLine['account_id'] ?? 0);
            $amount = $this->money((string) ($expenseLine['subtotal'] ?? '0'));
            $description = trim((string) ($expenseLine['description'] ?? $expenseLine['notes'] ?? ''));
            if ($accountId < 1 || bccomp($amount, '0.00', self::MONEY_SCALE) <= 0 || $description === '') {
                throw DomainException::validation('Baris invoice biaya tidak valid.');
            }
            $account = $this->db->query(
                "SELECT id FROM chart_of_accounts
                 WHERE id = ? AND organization_id = ? AND account_type = 'expense'
                   AND is_active = 1 AND allow_posting = 1 FOR UPDATE",
                [$accountId, $tenant['organization_id']]
            )->getRowArray();
            if (!$account) {
                throw DomainException::validation('Akun invoice biaya harus akun beban aktif pada organisasi yang sama.');
            }
            $calculatedSubtotal = bcadd($calculatedSubtotal, $amount, self::MONEY_SCALE);
            $lines[] = $this->line($accountId, $amount, '0.00', $description);
        }

        if (bccomp($calculatedSubtotal, $subtotal, self::MONEY_SCALE) !== 0) {
            throw DomainException::conflict('Subtotal baris beban tidak sama dengan subtotal invoice.');
        }
        if (bccomp($tax, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('input_tax', $tenant),
                $tax,
                '0.00',
                'Pajak masukan invoice biaya'
            );
        }
        $lines[] = $this->line(
            $this->accountId('accounts_payable', $tenant),
            '0.00',
            $invoiceTotal,
            'Utang supplier ' . $invoiceNumber,
            'supplier',
            $supplierId
        );

        return $this->postJournal(
            'purchase_invoice',
            $invoiceId,
            'purchase_invoice_post',
            $invoiceNumber,
            $invoiceDate,
            'Pengakuan invoice biaya non-persediaan ' . $invoiceNumber,
            $lines,
            $userId,
            $tenant
        );
    }

    /**
     * Recognize a posted Distribution delivery. Revenue and tax are accrued
     * to the customer receivable; inventory is relieved at the batch cost
     * captured by the delivery service. Source document and journal share
     * the caller's transaction.
     */
    /**
     * Post a Sales Order invoice. Fulfillment has already relieved inventory;
     * this journal recognizes receivable, revenue, output tax and the matching COGS.
     */
    public function postSalesInvoice(
        int $invoiceId,
        string $invoiceNumber,
        string $invoiceDate,
        int $customerId,
        string $netRevenue,
        string $taxAmount,
        string $cogsAmount,
        int $userId,
        array $tenant
    ): int {
        $this->ensureDefaultSetup($tenant);
        $revenue = $this->money($netRevenue);
        $tax = $this->money($taxAmount);
        $cogs = $this->money($cogsAmount);
        $receivable = bcadd($revenue, $tax, self::MONEY_SCALE);

        if (
            $invoiceId < 1 || $customerId < 1 || $userId < 1
            || bccomp($revenue, '0.00', self::MONEY_SCALE) <= 0
            || bccomp($tax, '0.00', self::MONEY_SCALE) < 0
            || bccomp($cogs, '0.00', self::MONEY_SCALE) < 0
        ) {
            throw DomainException::validation('Nilai Sales Invoice tidak valid untuk jurnal.');
        }

        $invoice = $this->db->query(
            'SELECT id, customer_id, status, total_amount
               FROM sales_invoices
              WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
              FOR UPDATE',
            [$invoiceId, $tenant['organization_id'], $tenant['organization_unit_id']]
        )->getRowArray();
        if (!$invoice || (int) $invoice['customer_id'] !== $customerId) {
            throw DomainException::notFound('Sales Invoice tidak ditemukan pada tenant aktif.');
        }
        if (bccomp($this->money($invoice['total_amount']), $receivable, self::MONEY_SCALE) !== 0) {
            throw DomainException::conflict('Nilai jurnal tidak sama dengan total Sales Invoice.');
        }

        $lines = [
            $this->line($this->accountId('accounts_receivable', $tenant), $receivable, '0.00', 'Piutang Sales Invoice ' . $invoiceNumber, 'customer', $customerId),
            $this->line($this->accountId('sales_revenue', $tenant), '0.00', $revenue, 'Pendapatan Sales Invoice ' . $invoiceNumber),
        ];
        if (bccomp($tax, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line($this->accountId('output_tax', $tenant), '0.00', $tax, 'Pajak keluaran Sales Invoice ' . $invoiceNumber);
        }
        if (bccomp($cogs, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line($this->accountId('cogs', $tenant), $cogs, '0.00', 'HPP Sales Invoice ' . $invoiceNumber);
            $lines[] = $this->line($this->accountId('inventory_asset', $tenant), '0.00', $cogs, 'Pengurangan persediaan Sales Invoice ' . $invoiceNumber);
        }

        return $this->postJournal(
            'sales_invoice',
            $invoiceId,
            'sales_invoice_post',
            $invoiceNumber,
            substr($invoiceDate, 0, 10),
            'Pengakuan piutang, pendapatan dan HPP ' . $invoiceNumber,
            $lines,
            $userId,
            $tenant
        );
    }

    /** Record subsequent settlement of a Sales Invoice receivable. */
    public function postSalesInvoicePayment(
        int $paymentId,
        int $invoiceId,
        string $paymentNumber,
        string $paymentDate,
        int $customerId,
        string $amount,
        string $paymentMethod,
        int $userId,
        array $tenant
    ): int {
        $this->ensureDefaultSetup($tenant);
        $amount = $this->money($amount);
        if ($paymentId < 1 || $invoiceId < 1 || $customerId < 1 || $userId < 1 || bccomp($amount, '0.00', 2) <= 0) {
            throw DomainException::validation('Pembayaran Sales Invoice tidak valid.');
        }
        if (!$this->hasJournal('sales_invoice', $invoiceId, 'sales_invoice_post', $tenant)) {
            throw DomainException::conflict('Jurnal Sales Invoice belum tersedia.');
        }
        $invoice = $this->db->query(
            'SELECT id, customer_id FROM sales_invoices WHERE id=? AND organization_id=? AND organization_unit_id=? FOR UPDATE',
            [$invoiceId, $tenant['organization_id'], $tenant['organization_unit_id']]
        )->getRowArray();
        if (!$invoice || (int) $invoice['customer_id'] !== $customerId) {
            throw DomainException::notFound('Sales Invoice tidak ditemukan untuk pelanggan aktif.');
        }
        $methodKey = $this->normalizeCashMethod($paymentMethod);
        return $this->postJournal(
            'customer_payment',
            $paymentId,
            'customer_payment_post',
            $paymentNumber,
            $paymentDate,
            'Pelunasan Sales Invoice ' . $paymentNumber,
            [
                $this->line($this->accountId('cash_account:' . $methodKey, $tenant), $amount, '0.00', 'Penerimaan pembayaran Sales Invoice', 'customer', $customerId),
                $this->line($this->accountId('accounts_receivable', $tenant), '0.00', $amount, 'Pengurangan piutang Sales Invoice', 'customer', $customerId),
            ],
            $userId,
            $tenant
        );
    }

    public function postDistributionDelivery(
        int $deliveryId,
        string $deliveryNumber,
        string $deliveryDate,
        int $customerId,
        int $distributionOrderId,
        string $netRevenue,
        string $taxAmount,
        string $cogsAmount,
        int $userId,
        array $tenant
    ): int {
        $this->ensureDefaultSetup($tenant);
        $revenue = $this->money($netRevenue);
        $tax = $this->money($taxAmount);
        $cogs = $this->money($cogsAmount);
        $gross = bcadd($revenue, $tax, self::MONEY_SCALE);

        if (
            $deliveryId < 1 || $distributionOrderId < 1 || $customerId < 1 || $userId < 1
            || bccomp($revenue, '0.00', self::MONEY_SCALE) <= 0
            || bccomp($tax, '0.00', self::MONEY_SCALE) < 0
            || bccomp($cogs, '0.00', self::MONEY_SCALE) < 0
        ) {
            throw DomainException::validation('Nilai pengakuan pengiriman distribusi tidak valid.');
        }

        $order = $this->db->query(
            'SELECT id, customer_id
               FROM distribution_orders
              WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
              FOR UPDATE',
            [$distributionOrderId, $tenant['organization_id'], $tenant['organization_unit_id']]
        )->getRowArray();
        $sourceDelivery = $this->db->query(
            'SELECT id
               FROM deliveries
              WHERE id = ? AND distribution_order_id = ?
                AND organization_id = ? AND organization_unit_id = ?
              FOR UPDATE',
            [$deliveryId, $distributionOrderId, $tenant['organization_id'], $tenant['organization_unit_id']]
        )->getRowArray();
        if (!$order) {
            throw DomainException::notFound('Pesanan Distribution tidak ditemukan pada tenant aktif.');
        }
        if ((int) $order['customer_id'] !== $customerId) {
            throw DomainException::conflict('Pelanggan Delivery tidak sesuai dengan pelanggan pesanan.');
        }
        if (!$sourceDelivery) {
            throw DomainException::conflict('Delivery tidak terhubung ke pesanan pada tenant aktif.');
        }

        $advanceApplied = '0.00';
        if ($distributionOrderId > 0) {
            $advanceAccount = $this->accountId('customer_advance', $tenant);
            $allocated = $this->db->query(
                'SELECT COALESCE(SUM(LEAST(alloc.allocated_amount, COALESCE(pa.amount, 0))), 0) AS total
                   FROM (
                        SELECT cpa.customer_payment_id, SUM(cpa.allocated_amount) AS allocated_amount
                          FROM customer_payment_allocations cpa
                         WHERE cpa.distribution_order_id = ?
                           AND cpa.organization_id = ?
                           AND cpa.organization_unit_id = ?
                         GROUP BY cpa.customer_payment_id
                   ) alloc
                   INNER JOIN customer_payments cp
                     ON cp.id = alloc.customer_payment_id
                    AND cp.organization_id = ?
                    AND cp.organization_unit_id = ?
                   INNER JOIN journal_entries pj
                     ON pj.source_type = ?
                    AND pj.source_id = cp.id
                    AND pj.journal_code = ?
                    AND pj.status = ?
                    AND pj.organization_id = ?
                    AND pj.organization_unit_id = ?
                   LEFT JOIN (
                        SELECT journal_entry_id, SUM(credit - debit) AS amount
                          FROM journal_lines
                         WHERE account_id = ?
                         GROUP BY journal_entry_id
                   ) pa ON pa.journal_entry_id = pj.id
                  WHERE cp.customer_id = ?',
                [
                    $distributionOrderId,
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    'customer_payment',
                    'customer_payment_post',
                    'posted',
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $advanceAccount,
                    $customerId,
                ]
            )->getRowArray();

            $previouslyApplied = $this->db->query(
                'SELECT COALESCE(SUM(jl.debit - jl.credit), 0) AS total
                   FROM journal_entries je
                   INNER JOIN journal_lines jl ON jl.journal_entry_id = je.id
                   INNER JOIN deliveries d
                     ON d.id = je.source_id
                    AND d.organization_id = je.organization_id
                    AND d.organization_unit_id = je.organization_unit_id
                  WHERE je.organization_id = ?
                    AND je.organization_unit_id = ?
                    AND je.source_type = ?
                    AND je.journal_code = ?
                    AND d.distribution_order_id = ?
                    AND jl.account_id = ?
                    AND je.source_id <> ?',
                [
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    'delivery',
                    'distribution_delivery_post',
                    $distributionOrderId,
                    $advanceAccount,
                    $deliveryId,
                ]
            )->getRowArray();

            $availableAdvance = bcsub(
                $this->money($allocated['total'] ?? '0'),
                $this->money($previouslyApplied['total'] ?? '0'),
                self::MONEY_SCALE
            );
            if (bccomp($availableAdvance, '0.00', self::MONEY_SCALE) < 0) {
                $availableAdvance = '0.00';
            }
            $advanceApplied = bccomp($availableAdvance, $gross, self::MONEY_SCALE) >= 0
                ? $gross
                : $availableAdvance;
        }

        $receivable = bcsub($gross, $advanceApplied, self::MONEY_SCALE);
        $lines = [];
        if (bccomp($advanceApplied, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('customer_advance', $tenant),
                $advanceApplied,
                '0.00',
                'Pemakaian uang muka pelanggan untuk Delivery ' . $deliveryNumber,
                'customer',
                $customerId
            );
        }
        if (bccomp($receivable, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('accounts_receivable', $tenant),
                $receivable,
                '0.00',
                'Piutang pelanggan atas pengiriman ' . $deliveryNumber,
                'customer',
                $customerId
            );
        }
        $lines[] = $this->line(
            $this->accountId('sales_revenue', $tenant),
            '0.00',
            $revenue,
            'Pendapatan distribusi ' . $deliveryNumber
        );

        if (bccomp($tax, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('output_tax', $tenant),
                '0.00',
                $tax,
                'Pajak keluaran pengiriman ' . $deliveryNumber
            );
        }

        if (bccomp($cogs, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('cogs', $tenant),
                $cogs,
                '0.00',
                'HPP pengiriman ' . $deliveryNumber
            );
            $lines[] = $this->line(
                $this->accountId('inventory_asset', $tenant),
                '0.00',
                $cogs,
                'Pengurangan persediaan pengiriman ' . $deliveryNumber
            );
        }

        return $this->postJournal(
            'delivery',
            $deliveryId,
            'distribution_delivery_post',
            $deliveryNumber,
            substr($deliveryDate, 0, 10),
            'Pengakuan pendapatan dan HPP pengiriman ' . $deliveryNumber,
            $lines,
            $userId,
            $tenant
        );
    }

    /**
     * Recognize a Distribution sales return as a customer credit note.
     * Revenue and output tax are reversed proportionally to the original
     * delivery journal; only saleable goods restore inventory and reverse COGS.
     */
    public function postDistributionSalesReturn(
        int $returnId,
        string $returnNumber,
        string $returnDate,
        int $deliveryId,
        int $customerId,
        string $returnGrossAmount,
        string $restockedCogsAmount,
        int $userId,
        array $tenant
    ): int {
        $this->ensureDefaultSetup($tenant);
        $returnGross = $this->money($returnGrossAmount);
        $restockedCogs = $this->money($restockedCogsAmount);

        if (
            $returnId < 1 || $deliveryId < 1 || $customerId < 1 || $userId < 1
            || bccomp($returnGross, '0.00', self::MONEY_SCALE) <= 0
            || bccomp($restockedCogs, '0.00', self::MONEY_SCALE) < 0
        ) {
            throw DomainException::validation('Nilai retur penjualan distribusi tidak valid.');
        }

        $source = $this->db->query(
            'SELECT o.customer_id
               FROM deliveries d
               INNER JOIN distribution_orders o
                 ON o.id = d.distribution_order_id
                AND o.organization_id = d.organization_id
                AND o.organization_unit_id = d.organization_unit_id
              WHERE d.id = ? AND d.organization_id = ? AND d.organization_unit_id = ?
              FOR UPDATE',
            [$deliveryId, $tenant['organization_id'], $tenant['organization_unit_id']]
        )->getRowArray();
        if (!$source || (int) $source['customer_id'] !== $customerId) {
            throw DomainException::conflict('Pelanggan Sales Return tidak sesuai dengan Delivery asal.');
        }

        $original = $this->db->query(
            'SELECT id, status
               FROM journal_entries
              WHERE organization_id = ?
                AND organization_unit_id = ?
                AND source_type = ?
                AND source_id = ?
                AND journal_code = ?
              LIMIT 1
              FOR UPDATE',
            [
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                'delivery',
                $deliveryId,
                'distribution_delivery_post',
            ]
        )->getRowArray();

        if (!$original || $original['status'] !== 'posted') {
            throw DomainException::conflict('Jurnal pengakuan Delivery asal belum tersedia. Posting Delivery harus dilakukan sebelum Sales Return.');
        }

        $revenueAccount = $this->accountId('sales_revenue', $tenant);
        $taxAccount = $this->accountId('output_tax', $tenant);
        $receivableAccount = $this->accountId('accounts_receivable', $tenant);
        $advanceAccount = $this->accountId('customer_advance', $tenant);
        $originalAmounts = $this->db->query(
            'SELECT
                COALESCE(SUM(CASE WHEN account_id = ? THEN credit - debit ELSE 0 END), 0) AS revenue,
                COALESCE(SUM(CASE WHEN account_id = ? THEN credit - debit ELSE 0 END), 0) AS tax,
                COALESCE(SUM(CASE WHEN account_id = ? THEN debit - credit ELSE 0 END), 0) AS receivable,
                COALESCE(SUM(CASE WHEN account_id = ? THEN debit - credit ELSE 0 END), 0) AS customer_advance,
                COALESCE(SUM(CASE WHEN account_id = ? THEN debit - credit ELSE 0 END), 0) AS cogs
             FROM journal_lines
             WHERE journal_entry_id = ?
               AND organization_id = ?
               AND organization_unit_id = ?',
            [
                $revenueAccount,
                $taxAccount,
                $receivableAccount,
                $advanceAccount,
                $this->accountId('cogs', $tenant),
                (int) $original['id'],
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
            ]
        )->getRowArray();

        $originalRevenue = $this->money($originalAmounts['revenue'] ?? '0');
        $originalTax = $this->money($originalAmounts['tax'] ?? '0');
        $originalReceivable = $this->money($originalAmounts['receivable'] ?? '0');
        $originalAdvance = $this->money($originalAmounts['customer_advance'] ?? '0');
        $originalCogs = $this->money($originalAmounts['cogs'] ?? '0');
        $originalGross = bcadd($originalRevenue, $originalTax, self::MONEY_SCALE);
        $settlementGross = bcadd($originalReceivable, $originalAdvance, self::MONEY_SCALE);

        if (bccomp($settlementGross, $originalGross, self::MONEY_SCALE) !== 0) {
            throw DomainException::conflict('Saldo piutang dan uang muka pada jurnal Delivery tidak seimbang dengan nilai pendapatan dan pajak.');
        }

        if (bccomp($originalGross, '0.00', self::MONEY_SCALE) <= 0
            || bccomp($returnGross, $originalGross, self::MONEY_SCALE) > 0) {
            throw DomainException::validation('Nilai retur melebihi nilai pengiriman yang telah diakui.');
        }

        $priorReturns = $this->db->query(
            'SELECT
                COALESCE(SUM(CASE WHEN jl.account_id = ? THEN jl.debit - jl.credit ELSE 0 END), 0) AS revenue_reversed,
                COALESCE(SUM(CASE WHEN jl.account_id = ? THEN jl.debit - jl.credit ELSE 0 END), 0) AS tax_reversed,
                COALESCE(SUM(CASE WHEN jl.account_id = ? THEN jl.credit - jl.debit ELSE 0 END), 0) AS cogs_reversed
             FROM journal_entries je
             INNER JOIN journal_lines jl ON jl.journal_entry_id = je.id
             WHERE je.organization_id = ?
               AND je.organization_unit_id = ?
               AND je.source_type = ?
               AND je.journal_code = ?
               AND je.status = ?
               AND je.reversed_from_id = ?
               AND je.source_id <> ?',
            [
                $revenueAccount,
                $taxAccount,
                $this->accountId('cogs', $tenant),
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                'sales_return',
                'sales_return_post',
                'posted',
                (int) $original['id'],
                $returnId,
            ]
        )->getRowArray();

        $priorReturnGross = bcadd(
            $this->money($priorReturns['revenue_reversed'] ?? '0'),
            $this->money($priorReturns['tax_reversed'] ?? '0'),
            self::MONEY_SCALE
        );
        $priorCogsReversed = $this->money($priorReturns['cogs_reversed'] ?? '0');
        if (
            bccomp(bcadd($priorReturnGross, $returnGross, self::MONEY_SCALE), $originalGross, self::MONEY_SCALE) > 0
            || bccomp(bcadd($priorCogsReversed, $restockedCogs, self::MONEY_SCALE), $originalCogs, self::MONEY_SCALE) > 0
        ) {
            throw DomainException::validation('Akumulasi nilai Sales Return melebihi pendapatan atau HPP Delivery asal.');
        }

        $ratio = bcdiv($returnGross, $originalGross, 8);
        $taxReversal = $this->money(bcmul($originalTax, $ratio, 8));
        $revenueReversal = bcsub($returnGross, $taxReversal, self::MONEY_SCALE);
        if (bccomp($revenueReversal, '0.00', self::MONEY_SCALE) < 0) {
            throw DomainException::validation('Alokasi pajak retur melebihi nilai retur.');
        }
        $lines = [];
        if (bccomp($revenueReversal, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $revenueAccount,
                $revenueReversal,
                '0.00',
                'Pembalikan pendapatan Sales Return ' . $returnNumber
            );
        }
        $receivableCredit = $this->money(bcmul($originalReceivable, $ratio, 8));
        $advanceCredit = bcsub($returnGross, $receivableCredit, self::MONEY_SCALE);
        if (bccomp($receivableCredit, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $receivableAccount,
                '0.00',
                $receivableCredit,
                'Nota kredit piutang pelanggan Sales Return ' . $returnNumber,
                'customer',
                $customerId
            );
        }
        if (bccomp($advanceCredit, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $advanceAccount,
                '0.00',
                $advanceCredit,
                'Saldo kredit pelanggan dari Sales Return ' . $returnNumber,
                'customer',
                $customerId
            );
        }

        if (bccomp($taxReversal, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $taxAccount,
                $taxReversal,
                '0.00',
                'Pembalikan pajak keluaran Sales Return ' . $returnNumber
            );
        }

        if (bccomp($restockedCogs, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('inventory_asset', $tenant),
                $restockedCogs,
                '0.00',
                'Persediaan barang layak jual dari Sales Return ' . $returnNumber
            );
            $lines[] = $this->line(
                $this->accountId('cogs', $tenant),
                '0.00',
                $restockedCogs,
                'Pembalikan HPP barang yang diretur ' . $returnNumber
            );
        }

        return $this->postJournal(
            'sales_return',
            $returnId,
            'sales_return_post',
            $returnNumber,
            substr($returnDate, 0, 10),
            'Retur penjualan distribusi ' . $returnNumber,
            $lines,
            $userId,
            $tenant,
            (int) $original['id']
        );
    }

    /**
     * Recognize a supplier return as a receivable/credit-note claim while
     * reducing the inventory value at the original receipt cost.
     */
    /**
     * Post a supplier return by reversing uninvoiced GRNI, reducing unpaid
     * invoice liabilities, and recognizing any excess credit as a supplier
     * receivable. Inventory and tax reversals remain in the same journal.
     *
     * $split values are gross amounts: GRNI, AP reduction, and supplier
     * receivable together equal the supplier credit before variance.
     */
    public function postPurchaseReturnSettlement(
        int $returnId,
        string $returnNumber,
        string $returnDate,
        int $supplierId,
        string $inventoryCost,
        array $split,
        int $userId,
        array $tenant
    ): int {
        $this->ensureDefaultSetup($tenant);
        $inventoryCost = $this->money($inventoryCost);
        $grni = $this->money((string) ($split['grni'] ?? '0'));
        $payable = $this->money((string) ($split['payable'] ?? '0'));
        $receivable = $this->money((string) ($split['receivable'] ?? '0'));
        $tax = $this->money((string) ($split['tax'] ?? '0'));

        if (
            $returnId < 1 || $supplierId < 1 || $userId < 1
            || bccomp($inventoryCost, '0.00', self::MONEY_SCALE) <= 0
            || bccomp($grni, '0.00', self::MONEY_SCALE) < 0
            || bccomp($payable, '0.00', self::MONEY_SCALE) < 0
            || bccomp($receivable, '0.00', self::MONEY_SCALE) < 0
            || bccomp($tax, '0.00', self::MONEY_SCALE) < 0
        ) {
            throw DomainException::validation('Nilai settlement retur pembelian tidak valid untuk jurnal.');
        }

        $lines = [];
        $add = function (
            string $accountKey,
            string $debit,
            string $credit,
            string $memo,
            bool $supplierPartner = false
        ) use (&$lines, $tenant, $supplierId): void {
            if (
                bccomp($debit, '0.00', self::MONEY_SCALE) === 0
                && bccomp($credit, '0.00', self::MONEY_SCALE) === 0
            ) {
                return;
            }

            $accountId = $this->accountId($accountKey, $tenant);
            $lines[] = $supplierPartner
                ? $this->line($accountId, $debit, $credit, $memo, 'supplier', $supplierId)
                : $this->line($accountId, $debit, $credit, $memo);
        };

        $add('grni', $grni, '0.00', 'Pembalikan akrual barang belum ditagih');
        $add('accounts_payable', $payable, '0.00', 'Nota kredit retur mengurangi utang supplier', true);
        $add('supplier_return_receivable', $receivable, '0.00', 'Saldo kredit retur yang menjadi piutang supplier', true);
        $add('inventory_asset', '0.00', $inventoryCost, 'Pengurangan persediaan karena retur supplier');
        $add('input_tax', '0.00', $tax, 'Pembalikan pajak masukan atas barang retur');

        $debitsBeforeVariance = bcadd(bcadd($grni, $payable, 2), $receivable, 2);
        $creditsBeforeVariance = bcadd($inventoryCost, $tax, 2);
        $variance = bcsub($debitsBeforeVariance, $creditsBeforeVariance, 2);

        if (bccomp($variance, '0.00', self::MONEY_SCALE) > 0) {
            $add('purchase_price_variance', '0.00', $variance, 'Selisih nilai retur terhadap nilai persediaan');
        } elseif (bccomp($variance, '0.00', self::MONEY_SCALE) < 0) {
            $add('purchase_price_variance', bcmul($variance, '-1', 2), '0.00', 'Selisih nilai retur terhadap nilai persediaan');
        }

        return $this->postJournal(
            'purchase_return',
            $returnId,
            'purchase_return_post',
            $returnNumber,
            $returnDate,
            'Retur pembelian ' . $returnNumber,
            $lines,
            $userId,
            $tenant
        );
    }

    public function postPurchaseReturn(
        int $returnId,
        string $returnNumber,
        string $returnDate,
        int $supplierId,
        string $amount,
        int $userId,
        array $tenant
    ): int {
        $this->ensureDefaultSetup($tenant);
        $amount = $this->money($amount);
        if ($returnId < 1 || $supplierId < 1 || $userId < 1 || bccomp($amount, '0.00', self::MONEY_SCALE) <= 0) {
            throw DomainException::validation('Nilai retur pembelian tidak valid untuk jurnal.');
        }

        return $this->postJournal(
            'purchase_return',
            $returnId,
            'purchase_return_post',
            $returnNumber,
            $returnDate,
            'Retur pembelian ' . $returnNumber,
            [
                $this->line(
                    $this->accountId('supplier_return_receivable', $tenant),
                    $amount,
                    '0.00',
                    'Piutang/nota kredit retur kepada supplier',
                    'supplier',
                    $supplierId
                ),
                $this->line(
                    $this->accountId('inventory_asset', $tenant),
                    '0.00',
                    $amount,
                    'Pengurangan nilai persediaan karena retur supplier'
                ),
            ],
            $userId,
            $tenant
        );
    }

    /**
     * Post quantity variances from a stock opname using the inventory layer
     * cost supplied by the inventory service.
     */
    public function postStockAdjustment(
        int $opnameId,
        string $opnameNumber,
        string $opnameDate,
        string $gainAmount,
        string $lossAmount,
        int $userId,
        array $tenant
    ): ?int {
        $this->ensureDefaultSetup($tenant);
        $gain = $this->money($gainAmount);
        $loss = $this->money($lossAmount);

        if (
            $opnameId < 1 || $userId < 1
            || bccomp($gain, '0.00', self::MONEY_SCALE) < 0
            || bccomp($loss, '0.00', self::MONEY_SCALE) < 0
        ) {
            throw DomainException::validation('Nilai penyesuaian persediaan tidak valid.');
        }

        if (bccomp($gain, '0.00', self::MONEY_SCALE) === 0
            && bccomp($loss, '0.00', self::MONEY_SCALE) === 0) {
            return null;
        }

        $lines = [];
        if (bccomp($gain, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('inventory_asset', $tenant),
                $gain,
                '0.00',
                'Penambahan persediaan hasil stock opname'
            );
            $lines[] = $this->line(
                $this->accountId('stock_adjustment_gain', $tenant),
                '0.00',
                $gain,
                'Keuntungan selisih persediaan'
            );
        }

        if (bccomp($loss, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('stock_adjustment_loss', $tenant),
                $loss,
                '0.00',
                'Kerugian selisih persediaan'
            );
            $lines[] = $this->line(
                $this->accountId('inventory_asset', $tenant),
                '0.00',
                $loss,
                'Pengurangan persediaan hasil stock opname'
            );
        }

        return $this->postJournal(
            'stock_opname',
            $opnameId,
            'stock_opname_post',
            $opnameNumber,
            $opnameDate,
            'Penyesuaian persediaan ' . $opnameNumber,
            $lines,
            $userId,
            $tenant
        );
    }


    /**
     * Post a generic inventory adjustment. The source key is deliberately
     * distinct from stock_opname so both documents remain independently
     * traceable and idempotent in the journal ledger.
     */
    public function postInventoryAdjustment(
        int $adjustmentId,
        string $adjustmentNumber,
        string $adjustmentDate,
        string $gainAmount,
        string $lossAmount,
        int $userId,
        array $tenant
    ): ?int {
        $this->ensureDefaultSetup($tenant);
        $gain = $this->money($gainAmount);
        $loss = $this->money($lossAmount);

        if (
            $adjustmentId < 1 || $userId < 1
            || bccomp($gain, '0.00', self::MONEY_SCALE) < 0
            || bccomp($loss, '0.00', self::MONEY_SCALE) < 0
        ) {
            throw DomainException::validation('Nilai stock adjustment tidak valid.');
        }

        if (
            bccomp($gain, '0.00', self::MONEY_SCALE) === 0
            && bccomp($loss, '0.00', self::MONEY_SCALE) === 0
        ) {
            return null;
        }

        $lines = [];
        if (bccomp($gain, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('inventory_asset', $tenant),
                $gain,
                '0.00',
                'Penambahan persediaan stock adjustment ' . $adjustmentNumber
            );
            $lines[] = $this->line(
                $this->accountId('stock_adjustment_gain', $tenant),
                '0.00',
                $gain,
                'Keuntungan selisih persediaan ' . $adjustmentNumber
            );
        }

        if (bccomp($loss, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('stock_adjustment_loss', $tenant),
                $loss,
                '0.00',
                'Kerugian selisih persediaan ' . $adjustmentNumber
            );
            $lines[] = $this->line(
                $this->accountId('inventory_asset', $tenant),
                '0.00',
                $loss,
                'Pengurangan persediaan stock adjustment ' . $adjustmentNumber
            );
        }

        return $this->postJournal(
            'inventory_adjustment',
            $adjustmentId,
            'inventory_adjustment_post',
            $adjustmentNumber,
            substr($adjustmentDate, 0, 10),
            'Penyesuaian persediaan ' . $adjustmentNumber,
            $lines,
            $userId,
            $tenant
        );
    }

    /**
     * Transfer funds between two mapped cash/bank accounts.
     * Optional bank fees are recognized as operating expense in the same journal.
     */
    public function postCashTransfer(
        int $transferId,
        string $transferNumber,
        string $transferDate,
        string $fromPaymentMethod,
        string $toPaymentMethod,
        string $amount,
        string $feeAmount,
        ?string $feePaymentMethod,
        int $userId,
        array $tenant
    ): int {
        $this->ensureDefaultSetup($tenant);
        $amount = $this->money($amount);
        $fee = $this->money($feeAmount);

        if (
            $transferId < 1
            || $userId < 1
            || bccomp($amount, '0.00', self::MONEY_SCALE) <= 0
            || bccomp($fee, '0.00', self::MONEY_SCALE) < 0
        ) {
            throw DomainException::validation('Nilai transfer kas/bank tidak valid.');
        }

        $fromKey = $this->normalizeCashMethod($fromPaymentMethod);
        $toKey = $this->normalizeCashMethod($toPaymentMethod);
        $fromAccountId = $this->accountId('cash_account:' . $fromKey, $tenant);
        $toAccountId = $this->accountId('cash_account:' . $toKey, $tenant);

        if ($fromAccountId === $toAccountId) {
            throw DomainException::validation('Rekening asal dan tujuan harus menggunakan akun kas/bank yang berbeda.');
        }

        $lines = [
            $this->line(
                $toAccountId,
                $amount,
                '0.00',
                'Penerimaan transfer ke rekening ' . $toPaymentMethod
            ),
            $this->line(
                $fromAccountId,
                '0.00',
                $amount,
                'Pengeluaran transfer dari rekening ' . $fromPaymentMethod
            ),
        ];

        if (bccomp($fee, '0.00', self::MONEY_SCALE) > 0) {
            $feeMethod = $this->normalizeCashMethod(
                $feePaymentMethod !== null && trim($feePaymentMethod) !== ''
                    ? $feePaymentMethod
                    : $fromPaymentMethod
            );
            $lines[] = $this->line(
                $this->accountId('operating_expense', $tenant),
                $fee,
                '0.00',
                'Biaya administrasi transfer ' . $transferNumber
            );
            $lines[] = $this->line(
                $this->accountId('cash_account:' . $feeMethod, $tenant),
                '0.00',
                $fee,
                'Pembayaran biaya administrasi transfer'
            );
        }

        return $this->postJournal(
            'cash_transfer',
            $transferId,
            'cash_transfer_post',
            $transferNumber,
            substr($transferDate, 0, 10),
            'Transfer kas/bank ' . $transferNumber,
            $lines,
            $userId,
            $tenant
        );
    }

    /**
     * Post an operational expense and its cash/bank settlement atomically
     * with the source expense record.
     */
    public function postExpense(
        int $expenseId,
        string $expenseNumber,
        string $expenseDate,
        string $amount,
        string $paymentMethod,
        string $description,
        int $userId,
        array $tenant
    ): int {
        $this->ensureDefaultSetup($tenant);

        $amount = $this->money($amount);
        if ($expenseId < 1 || $userId < 1 || bccomp($amount, '0.00', self::MONEY_SCALE) <= 0) {
            throw DomainException::validation('Data pengeluaran tidak valid untuk jurnal.');
        }

        $methodKey = $this->normalizeCashMethod($paymentMethod);

        return $this->postJournal(
            'expense',
            $expenseId,
            'expense_post',
            $expenseNumber,
            $expenseDate,
            'Pengeluaran operasional ' . $expenseNumber,
            [
                $this->line(
                    $this->accountId('operating_expense', $tenant),
                    $amount,
                    '0.00',
                    $description
                ),
                $this->line(
                    $this->accountId('cash_account:' . $methodKey, $tenant),
                    '0.00',
                    $amount,
                    'Pembayaran pengeluaran operasional ' . $expenseNumber
                ),
            ],
            $userId,
            $tenant
        );
    }

    /**
     * Allocated payments debit AP. Unallocated payments debit supplier
     * advances. Both credit the mapped cash/bank account.
     */
    public function postSupplierPayment(
        int $paymentId,
        string $paymentNumber,
        string $paymentDate,
        int $supplierId,
        string $amount,
        string $paymentMethod,
        bool $allocatedToInvoice,
        int $userId,
        array $tenant
    ): int {
        return $this->postSupplierPaymentSplit(
            $paymentId,
            $paymentNumber,
            $paymentDate,
            $supplierId,
            $allocatedToInvoice ? $amount : '0.00',
            $allocatedToInvoice ? '0.00' : $amount,
            $paymentMethod,
            $userId,
            $tenant
        );
    }

    /**
     * Supports historical payments that were partially allocated before the
     * accounting ledger was introduced.
     */
    public function postSupplierPaymentSplit(
        int $paymentId,
        string $paymentNumber,
        string $paymentDate,
        int $supplierId,
        string $allocatedAmount,
        string $advanceAmount,
        string $paymentMethod,
        int $userId,
        array $tenant
    ): int {
        $this->ensureDefaultSetup($tenant);

        $allocatedAmount = $this->money($allocatedAmount);
        $advanceAmount = $this->money($advanceAmount);
        $totalAmount = bcadd($allocatedAmount, $advanceAmount, self::MONEY_SCALE);
        if (
            bccomp($allocatedAmount, '0.00', self::MONEY_SCALE) < 0
            || bccomp($advanceAmount, '0.00', self::MONEY_SCALE) < 0
            || bccomp($totalAmount, '0.00', self::MONEY_SCALE) <= 0
        ) {
            throw DomainException::validation('Pembagian nominal pembayaran supplier tidak valid.');
        }

        $methodKey = strtolower(trim($paymentMethod));
        $methodKey = preg_replace('/[^a-z0-9_-]+/', '_', $methodKey) ?? '';
        $methodKey = trim($methodKey, '_-');
        if ($methodKey === '' || strlen($methodKey) > 40) {
            throw DomainException::validation('Metode pembayaran tidak dapat dipetakan ke akun kas/bank.');
        }

        $lines = [];
        if (bccomp($allocatedAmount, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('accounts_payable', $tenant),
                $allocatedAmount,
                '0.00',
                'Pelunasan utang supplier',
                'supplier',
                $supplierId
            );
        }
        if (bccomp($advanceAmount, '0.00', self::MONEY_SCALE) > 0) {
            $lines[] = $this->line(
                $this->accountId('supplier_advance', $tenant),
                $advanceAmount,
                '0.00',
                'Uang muka supplier',
                'supplier',
                $supplierId
            );
        }
        $lines[] = $this->line(
            $this->accountId('cash_account:' . $methodKey, $tenant),
            '0.00',
            $totalAmount,
            'Pengeluaran kas/bank metode ' . $paymentMethod
        );

        return $this->postJournal(
            'supplier_payment',
            $paymentId,
            'supplier_payment_post',
            $paymentNumber,
            $paymentDate,
            'Pembayaran supplier ' . $paymentNumber,
            $lines,
            $userId,
            $tenant
        );
    }

    /**
     * Reclassify an already-paid supplier advance when it is allocated to an invoice.
     * The cumulative allocation amount forms an idempotency version for the
     * existing one-row-per-payment/invoice allocation model.
     */
    public function postSupplierPaymentAllocation(
        int $allocationId,
        string $paymentNumber,
        string $allocationDate,
        int $supplierId,
        string $amount,
        string $cumulativeAllocatedAmount,
        int $userId,
        array $tenant
    ): int {
        $this->ensureDefaultSetup($tenant);

        $amount = $this->money($amount);
        $cumulative = $this->money($cumulativeAllocatedAmount);
        if (
            bccomp($amount, '0.00', self::MONEY_SCALE) <= 0
            || bccomp($cumulative, $amount, self::MONEY_SCALE) < 0
        ) {
            throw DomainException::validation('Nilai alokasi supplier tidak valid untuk akuntansi.');
        }

        $version = substr(hash('sha256', $cumulative), 0, 12);
        $journalCode = 'supplier_payment_allocation_' . $version;

        return $this->postJournal(
            'supplier_payment_allocation',
            $allocationId,
            $journalCode,
            $paymentNumber,
            $allocationDate,
            'Alokasi uang muka supplier ' . $paymentNumber . ' ke invoice',
            [
                $this->line(
                    $this->accountId('accounts_payable', $tenant),
                    $amount,
                    '0.00',
                    'Pengakuan pelunasan utang supplier',
                    'supplier',
                    $supplierId
                ),
                $this->line(
                    $this->accountId('supplier_advance', $tenant),
                    '0.00',
                    $amount,
                    'Reklasifikasi uang muka supplier',
                    'supplier',
                    $supplierId
                ),
            ],
            $userId,
            $tenant
        );
    }

    /**
     * Reclassify a historical supplier advance after a legacy allocation was
     * created without an accounting journal. The cumulative value is part of
     * the idempotency key so later allocation increments remain retryable.
     */
    public function postSupplierPaymentAllocationBackfill(
        int $paymentId,
        string $paymentNumber,
        string $allocationDate,
        int $supplierId,
        string $amount,
        string $cumulativeAllocatedAmount,
        int $userId,
        array $tenant
    ): int {
        $this->ensureDefaultSetup($tenant);
        $amount = $this->money($amount);
        $cumulative = $this->money($cumulativeAllocatedAmount);

        if (
            $paymentId < 1 || $supplierId < 1 || $userId < 1
            || bccomp($amount, '0.00', self::MONEY_SCALE) <= 0
            || bccomp($cumulative, $amount, self::MONEY_SCALE) < 0
        ) {
            throw DomainException::validation('Reklasifikasi uang muka supplier tidak valid.');
        }

        $version = substr(hash('sha256', $cumulative), 0, 12);

        return $this->postJournal(
            'supplier_payment_allocation_backfill',
            $paymentId,
            'supplier_payment_allocation_backfill_' . $version,
            $paymentNumber,
            $allocationDate,
            'Backfill alokasi uang muka supplier ' . $paymentNumber,
            [
                $this->line(
                    $this->accountId('accounts_payable', $tenant),
                    $amount,
                    '0.00',
                    'Reklasifikasi uang muka menjadi pelunasan utang supplier',
                    'supplier',
                    $supplierId
                ),
                $this->line(
                    $this->accountId('supplier_advance', $tenant),
                    '0.00',
                    $amount,
                    'Pengurangan uang muka supplier historis',
                    'supplier',
                    $supplierId
                ),
            ],
            $userId,
            $tenant
        );
    }

    public function reversePurchaseInvoice(int $invoiceId, string $invoiceNumber, int $userId, array $tenant): ?int
    {
        $original = $this->db->table('journal_entries')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('source_type', 'purchase_invoice')
            ->where('source_id', $invoiceId)
            ->where('journal_code', 'purchase_invoice_post')
            ->where('status', 'posted')
            ->get()
            ->getRowArray();

        if (!$original) {
            return null;
        }

        $existingReversal = $this->db->table('journal_entries')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('source_type', 'purchase_invoice')
            ->where('source_id', $invoiceId)
            ->where('journal_code', 'purchase_invoice_void')
            ->get()
            ->getRowArray();

        if ($existingReversal) {
            return (int) $existingReversal['id'];
        }

        $originalLines = $this->db->table('journal_lines')
            ->where('journal_entry_id', (int) $original['id'])
            ->orderBy('line_number', 'ASC')
            ->get()
            ->getResultArray();

        $lines = [];
        foreach ($originalLines as $line) {
            $lines[] = [
                'account_id' => (int) $line['account_id'],
                'debit' => (string) $line['credit'],
                'credit' => (string) $line['debit'],
                'description' => 'Pembalikan: ' . (string) ($line['description'] ?? ''),
                'partner_type' => $line['partner_type'] ?? null,
                'partner_id' => $line['partner_id'] ?? null,
            ];
        }

        return $this->postJournal(
            'purchase_invoice',
            $invoiceId,
            'purchase_invoice_void',
            'VOID-' . $invoiceNumber,
            date('Y-m-d'),
            'Pembalikan invoice pembelian ' . $invoiceNumber,
            $lines,
            $userId,
            $tenant,
            (int) $original['id']
        );
    }

    /**
     * Reverse a posted Goods Receipt journal after the inventory service has
     * confirmed that every source layer is untouched.
     */
    public function reverseGoodsReceipt(
        int $receiptId,
        string $receiptNumber,
        int $userId,
        array $tenant
    ): ?int {
        $original = $this->db->table('journal_entries')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('source_type', 'goods_receipt')
            ->where('source_id', $receiptId)
            ->where('journal_code', 'goods_receipt_post')
            ->where('status', 'posted')
            ->get()->getRowArray();
        if (!$original) {
            return null;
        }
        $existing = $this->db->table('journal_entries')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('source_type', 'goods_receipt')
            ->where('source_id', $receiptId)
            ->where('journal_code', 'goods_receipt_void')
            ->get()->getRowArray();
        if ($existing) {
            return (int) $existing['id'];
        }
        $originalLines = $this->db->table('journal_lines')
            ->where('journal_entry_id', (int) $original['id'])
            ->orderBy('line_number', 'ASC')->get()->getResultArray();
        if ($originalLines === []) {
            throw DomainException::conflict('Jurnal Goods Receipt tidak memiliki baris untuk dibalik.');
        }
        $lines = [];
        foreach ($originalLines as $line) {
            $lines[] = [
                'account_id' => (int) $line['account_id'],
                'debit' => (string) $line['credit'],
                'credit' => (string) $line['debit'],
                'description' => 'Pembalikan Goods Receipt: ' . (string) ($line['description'] ?? ''),
                'partner_type' => $line['partner_type'] ?? null,
                'partner_id' => $line['partner_id'] ?? null,
            ];
        }
        return $this->postJournal(
            'goods_receipt',
            $receiptId,
            'goods_receipt_void',
            'VOID-' . $receiptNumber,
            date('Y-m-d'),
            'Pembalikan Goods Receipt ' . $receiptNumber,
            $lines,
            $userId,
            $tenant,
            (int) $original['id']
        );
    }

    /**
     * Reverse a supplier payment journal without mutating the posted journal.
     * Allocated advances are reversed first, followed by the original payment journal.
     */
    public function reverseSupplierPayment(
        int $paymentId,
        string $paymentNumber,
        int $userId,
        array $tenant
    ): ?int {
        $original = $this->db->table('journal_entries')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('source_type', 'supplier_payment')
            ->where('source_id', $paymentId)
            ->where('journal_code', 'supplier_payment_post')
            ->where('status', 'posted')
            ->get()->getRowArray();
        if (!$original) {
            throw DomainException::conflict('Jurnal pembayaran supplier tidak ditemukan atau belum posted.');
        }

        $existing = $this->db->table('journal_entries')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('source_type', 'supplier_payment')
            ->where('source_id', $paymentId)
            ->where('journal_code', 'supplier_payment_void')
            ->get()->getRowArray();
        if ($existing) {
            return (int) $existing['id'];
        }

        $allocationIds = $this->db->table('supplier_payment_allocations')
            ->select('id')
            ->where('supplier_payment_id', $paymentId)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->get()->getResultArray();
        $allocationIdList = array_map(static fn (array $row): int => (int) $row['id'], $allocationIds);
        $allocationJournals = [];
        if ($allocationIdList !== []) {
            $allocationJournals = $this->db->table('journal_entries')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('source_type', 'supplier_payment_allocation')
                ->whereIn('source_id', $allocationIdList)
                ->where('status', 'posted')
                ->orderBy('id', 'ASC')
                ->get()->getResultArray();
        }
        $backfillJournals = $this->db->table('journal_entries')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('source_type', 'supplier_payment_allocation_backfill')
            ->where('source_id', $paymentId)
            ->where('status', 'posted')
            ->orderBy('id', 'ASC')
            ->get()->getResultArray();
        foreach (array_merge($allocationJournals, $backfillJournals) as $allocationJournal) {
            $alreadyReversed = $this->db->table('journal_entries')
                ->where('reversed_from_id', (int) $allocationJournal['id'])
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->countAllResults();
            if ($alreadyReversed > 0) {
                continue;
            }
            $allocationLines = $this->db->table('journal_lines')
                ->where('journal_entry_id', (int) $allocationJournal['id'])
                ->orderBy('line_number', 'ASC')->get()->getResultArray();
            if ($allocationLines === []) {
                throw DomainException::conflict('Jurnal alokasi uang muka supplier tidak memiliki baris untuk dibalik.');
            }
            $reversalLines = [];
            foreach ($allocationLines as $allocationLine) {
                $reversalLines[] = [
                    'account_id' => (int) $allocationLine['account_id'],
                    'debit' => (string) $allocationLine['credit'],
                    'credit' => (string) $allocationLine['debit'],
                    'description' => 'Pembalikan alokasi supplier: ' . (string) ($allocationLine['description'] ?? ''),
                    'partner_type' => $allocationLine['partner_type'] ?? null,
                    'partner_id' => $allocationLine['partner_id'] ?? null,
                ];
            }
            $sourceType = (string) $allocationJournal['source_type'];
            $sourceId = (int) $allocationJournal['source_id'];
            $reversalCode = $sourceType . '_void_' . (int) $allocationJournal['id'];
            $this->postJournal(
                $sourceType,
                $sourceId,
                $reversalCode,
                'VOID-' . $paymentNumber . '-' . (int) $allocationJournal['id'],
                date('Y-m-d'),
                'Pembalikan alokasi pembayaran supplier ' . $paymentNumber,
                $reversalLines,
                $userId,
                $tenant,
                (int) $allocationJournal['id']
            );
        }

        $originalLines = $this->db->table('journal_lines')
            ->where('journal_entry_id', (int) $original['id'])
            ->orderBy('line_number', 'ASC')->get()->getResultArray();
        if ($originalLines === []) {
            throw DomainException::conflict('Jurnal pembayaran supplier tidak memiliki baris untuk dibalik.');
        }

        $lines = [];
        foreach ($originalLines as $line) {
            $lines[] = [
                'account_id' => (int) $line['account_id'],
                'debit' => (string) $line['credit'],
                'credit' => (string) $line['debit'],
                'description' => 'Pembalikan pembayaran: ' . (string) ($line['description'] ?? ''),
                'partner_type' => $line['partner_type'] ?? null,
                'partner_id' => $line['partner_id'] ?? null,
            ];
        }

        return $this->postJournal(
            'supplier_payment',
            $paymentId,
            'supplier_payment_void',
            'VOID-' . $paymentNumber,
            date('Y-m-d'),
            'Pembalikan pembayaran supplier ' . $paymentNumber,
            $lines,
            $userId,
            $tenant,
            (int) $original['id']
        );
    }

    public function createAccount(array $data, ?array $tenant = null): int
    {
        $tenant ??= $this->currentTenant();
        $this->ensureDefaultSetup($tenant);

        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        $name = trim((string) ($data['name'] ?? ''));
        $type = strtolower(trim((string) ($data['account_type'] ?? '')));
        $normalBalance = strtolower(trim((string) ($data['normal_balance'] ?? '')));
        $accountType = $this->db->table('account_types')
            ->select('id, normal_balance')
            ->where('code', $type)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        if (
            preg_match('/^[A-Z0-9._-]{2,30}$/', $code) !== 1
            || $name === ''
            || strlen($name) > 150
            || !$accountType
            || $accountType['normal_balance'] !== $normalBalance
        ) {
            throw DomainException::validation('Kode, nama, tipe akun, atau saldo normal tidak valid. Saldo normal harus sesuai master tipe akun.');
        }

        $existing = $this->db->table('chart_of_accounts')
            ->select('id')
            ->where('organization_id', $tenant['organization_id'])
            ->where('code', $code)
            ->get()
            ->getRowArray();
        if ($existing) {
            throw DomainException::conflict('Kode akun sudah digunakan pada organisasi aktif.');
        }

        $description = isset($data['description']) ? trim((string) $data['description']) : null;
        if ($description !== null && strlen($description) > 500) {
            throw DomainException::validation('Keterangan akun maksimal 500 karakter.');
        }

        $parentId = !empty($data['parent_id']) ? (int) $data['parent_id'] : null;
        if ($parentId !== null) {
            $parent = $this->db->table('chart_of_accounts')
                ->where('id', $parentId)
                ->where('organization_id', $tenant['organization_id'])
                ->get()
                ->getRowArray();
            if (!$parent) {
                throw DomainException::notFound('Akun induk tidak ditemukan pada organisasi aktif.');
            }
        }

        $this->db->table('chart_of_accounts')->insert([
            'organization_id' => $tenant['organization_id'],
            'code' => $code,
            'name' => $name,
            'account_type' => $type,
            'account_type_id' => (int) $accountType['id'],
            'normal_balance' => $normalBalance,
            'parent_id' => $parentId,
            'is_system' => 0,
            'allow_posting' => array_key_exists('allow_posting', $data) ? (int) (bool) $data['allow_posting'] : 1,
            'is_active' => 1,
            'description' => $description,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $id = (int) $this->db->insertID();
        if ($id < 1) {
            throw new RuntimeException('Gagal membuat akun baru.');
        }

        return $id;
    }

    private function assertDateRange(string $dateFrom, string $dateTo): void
    {
        $from = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateFrom);
        $to = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateTo);
        if (
            !$from || !$to
            || $from->format('Y-m-d') !== $dateFrom
            || $to->format('Y-m-d') !== $dateTo
            || $dateFrom > $dateTo
        ) {
            throw DomainException::validation('Rentang tanggal laporan akuntansi tidak valid.');
        }
    }

    /**
     * Close a monthly period after verifying that every posted journal still
     * reconciles to its detail lines. Posting methods lock the same period row.
     */
    public function closePeriod(int $year, int $month, int $userId, ?array $tenant = null): array
    {
        $tenant ??= $this->currentTenant();
        if ($year < 2000 || $year > 2200 || $month < 1 || $month > 12 || $userId < 1) {
            throw DomainException::validation('Periode akuntansi tidak valid.');
        }

        $this->db->transBegin();
        try {
            $period = $this->db->query(
                'SELECT * FROM accounting_periods
                 WHERE organization_id = ? AND organization_unit_id = ?
                   AND period_year = ? AND period_month = ?
                 FOR UPDATE',
                [$tenant['organization_id'], $tenant['organization_unit_id'], $year, $month]
            )->getRowArray();

            if (!$period) {
                throw DomainException::notFound('Periode belum memiliki aktivitas akuntansi.');
            }
            if ($period['status'] !== 'open') {
                throw DomainException::conflict('Periode akuntansi sudah ditutup.');
            }

            $unbalanced = $this->db->query(
                'SELECT COUNT(*) AS total
                 FROM journal_entries je
                 LEFT JOIN (
                    SELECT journal_entry_id, SUM(debit) AS debit_total, SUM(credit) AS credit_total
                    FROM journal_lines
                    WHERE organization_id = ? AND organization_unit_id = ?
                    GROUP BY journal_entry_id
                 ) jl ON jl.journal_entry_id = je.id
                 WHERE je.organization_id = ?
                   AND je.organization_unit_id = ?
                   AND je.period_id = ?
                   AND je.status = "posted"
                   AND (
                     je.total_debit <> je.total_credit
                     OR je.total_debit <> COALESCE(jl.debit_total, 0)
                     OR je.total_credit <> COALESCE(jl.credit_total, 0)
                   )',
                [
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    (int) $period['id'],
                ]
            )->getRowArray();

            if ((int) ($unbalanced['total'] ?? 0) > 0) {
                throw DomainException::conflict('Periode tidak dapat ditutup karena ditemukan jurnal yang tidak seimbang atau detail jurnal tidak cocok.');
            }

            $this->db->table('accounting_periods')
                ->where('id', (int) $period['id'])
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->update([
                    'status' => 'closed',
                    'closed_at' => date('Y-m-d H:i:s'),
                    'closed_by' => $userId,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

            if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                throw new RuntimeException('Gagal menutup periode akuntansi.');
            }

            return [
                'id' => (int) $period['id'],
                'year' => $year,
                'month' => $month,
                'status' => 'closed',
                'closed_at' => date('Y-m-d H:i:s'),
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Idempotently creates journals for already-posted purchasing documents.
     * Each source document is processed in its own transaction so one invalid
     * historical row does not roll back the entire backfill.
     */
    public function backfillPurchaseCycle(int $userId, array $tenant): array
    {
        $this->ensureDefaultSetup($tenant);

        $summary = [
            'goods_receipts_posted' => 0,
            'purchase_invoices_posted' => 0,
            'purchase_invoice_reversals_posted' => 0,
            'supplier_payments_posted' => 0,
            'supplier_payment_allocations_posted' => 0,
            'purchase_returns_posted' => 0,
            'stock_opnames_posted' => 0,
            'skipped' => 0,
            'errors' => [],
        ];

        $process = function (
            string $kind,
            int $sourceId,
            bool $alreadyPosted,
            callable $callback
        ) use (&$summary): void {
            $this->db->transBegin();
            try {
                $posted = $callback();
                if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                    throw new RuntimeException('Transaksi backfill gagal disimpan.');
                }

                if ($alreadyPosted || !$posted) {
                    $summary['skipped']++;
                } else {
                    $summary[$kind]++;
                }
            } catch (Throwable $e) {
                $this->db->transRollback();
                $summary['errors'][] = [
                    'source_type' => $kind,
                    'source_id' => $sourceId,
                    'message' => $e->getMessage(),
                ];
            }
        };

        $receipts = $this->db->table('goods_receipts')
            ->select('id, receipt_number, received_date')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('status', 'posted')
            ->orderBy('received_date', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $policyService = new \Modules\Inventory\Services\InventoryPolicyService($this->db);
        foreach ($receipts as $receipt) {
            $receiptId = (int) $receipt['id'];
            $alreadyPosted = $this->hasJournal('goods_receipt', $receiptId, 'goods_receipt_post', $tenant);
            $process('goods_receipts_posted', $receiptId, $alreadyPosted, function () use ($receipt, $receiptId, $tenant, $userId, $policyService): bool {
                $items = $this->db->table('goods_receipt_items')
                    ->where('goods_receipt_id', $receiptId)
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->orderBy('id', 'ASC')
                    ->get()
                    ->getResultArray();

                $amounts = ['inventory_asset' => '0.0000', 'purchase_expense' => '0.0000'];
                foreach ($items as $item) {
                    $policy = $policyService->resolve(
                        (int) $tenant['organization_id'],
                        (int) $tenant['organization_unit_id'],
                        (int) $item['product_id']
                    );
                    $amount = bcmul((string) $item['quantity_received'], (string) $item['unit_cost'], 4);
                    $key = $policy['stock_managed'] ? 'inventory_asset' : 'purchase_expense';
                    $amounts[$key] = bcadd($amounts[$key], $amount, 4);
                }

                return $this->postGoodsReceipt(
                    $receiptId,
                    (string) $receipt['receipt_number'],
                    (string) $receipt['received_date'],
                    $amounts,
                    $userId,
                    $tenant
                ) !== null;
            });
        }

        $invoices = $this->db->table('purchase_invoices')
            ->select('id, invoice_number, invoice_date, supplier_id, subtotal, discount_amount, tax_amount, other_charges, total_amount, status, posted_at')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->whereIn('status', ['posted', 'void'])
            ->where('posted_at IS NOT NULL', null, false)
            ->orderBy('invoice_date', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($invoices as $invoice) {
            $invoiceId = (int) $invoice['id'];
            $hasOriginal = $this->hasJournal('purchase_invoice', $invoiceId, 'purchase_invoice_post', $tenant);
            $hasReversal = $this->hasJournal('purchase_invoice', $invoiceId, 'purchase_invoice_void', $tenant);

            $process('purchase_invoices_posted', $invoiceId, $hasOriginal, function () use ($invoice, $invoiceId, $tenant, $userId): bool {
                $grniAmount = $this->invoiceGrniAmount($invoiceId, $tenant);
                $lineTax = $this->db->table('purchase_invoice_items')
                    ->selectSum('tax_amount', 'total_line_tax')
                    ->where('purchase_invoice_id', $invoiceId)
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->get()
                    ->getRowArray();

                $taxTotal = bcadd(
                    (string) $invoice['tax_amount'],
                    (string) ($lineTax['total_line_tax'] ?? '0'),
                    self::MONEY_SCALE
                );

                $this->postPurchaseInvoice(
                    $invoiceId,
                    (string) $invoice['invoice_number'],
                    (string) $invoice['invoice_date'],
                    (int) $invoice['supplier_id'],
                    (string) $invoice['subtotal'],
                    (string) $invoice['discount_amount'],
                    $taxTotal,
                    (string) $invoice['other_charges'],
                    (string) $invoice['total_amount'],
                    $grniAmount,
                    $userId,
                    $tenant
                );

                return true;
            });

            if ($invoice['status'] === 'void') {
                $process('purchase_invoice_reversals_posted', $invoiceId, $hasReversal, function () use (
                    $invoice,
                    $invoiceId,
                    $tenant,
                    $userId
                ): bool {
                    $this->reversePurchaseInvoice(
                        $invoiceId,
                        (string) $invoice['invoice_number'],
                        $userId,
                        $tenant
                    );
                    return true;
                });
            }
        }

        $payments = $this->db->table('supplier_payments')
            ->select('id, payment_number, payment_date, supplier_id, amount, payment_method')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->orderBy('payment_date', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($payments as $payment) {
            $paymentId = (int) $payment['id'];
            $alreadyPosted = $this->hasJournal('supplier_payment', $paymentId, 'supplier_payment_post', $tenant);
            if ($alreadyPosted) {
                $existing = $this->db->table('journal_entries')
                    ->select('total_debit, total_credit')
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->where('source_type', 'supplier_payment')
                    ->where('source_id', $paymentId)
                    ->where('journal_code', 'supplier_payment_post')
                    ->where('status', 'posted')
                    ->get()
                    ->getRowArray();

                if (
                    !$existing
                    || bccomp($this->money($existing['total_debit']), $this->money($payment['amount']), self::MONEY_SCALE) !== 0
                    || bccomp($this->money($existing['total_credit']), $this->money($payment['amount']), self::MONEY_SCALE) !== 0
                ) {
                    $summary['errors'][] = [
                        'source_type' => 'supplier_payments',
                        'source_id' => $paymentId,
                        'message' => 'Nominal jurnal pembayaran supplier tidak cocok dengan transaksi sumber.',
                    ];
                    continue;
                }
            }

            $process('supplier_payments_posted', $paymentId, $alreadyPosted, function () use ($payment, $paymentId, $tenant, $userId, $alreadyPosted): bool {
                if ($alreadyPosted) {
                    return false;
                }

                $allocation = $this->db->table('supplier_payment_allocations')
                    ->selectSum('allocated_amount', 'allocated_total')
                    ->where('supplier_payment_id', $paymentId)
                    ->where('organization_id', $tenant['organization_id'])
                    ->where('organization_unit_id', $tenant['organization_unit_id'])
                    ->get()
                    ->getRowArray();

                $allocatedAmount = $this->money($allocation['allocated_total'] ?? '0');
                $advanceAmount = bcsub((string) $payment['amount'], $allocatedAmount, self::MONEY_SCALE);
                if (bccomp($advanceAmount, '0.00', self::MONEY_SCALE) < 0) {
                    throw DomainException::conflict('Total alokasi historis melebihi nominal pembayaran supplier.');
                }

                $this->postSupplierPaymentSplit(
                    $paymentId,
                    (string) $payment['payment_number'],
                    (string) $payment['payment_date'],
                    (int) $payment['supplier_id'],
                    $allocatedAmount,
                    $advanceAmount,
                    (string) $payment['payment_method'],
                    $userId,
                    $tenant
                );

                return true;
            });
        }

        // Reconcile allocations created after a supplier payment journal was
        // originally posted as an advance. Only the unrepresented delta is
        // reclassified, avoiding a second AP debit for allocations already
        // included in the original payment journal.
        $allocationStates = $this->db->query(
            "SELECT sp.id, sp.payment_number, sp.payment_date, sp.supplier_id,
                    sp.amount,
                    COALESCE(SUM(spa.allocated_amount), 0) AS current_allocated,
                    COALESCE(MAX(spa.allocation_date), sp.payment_date) AS allocation_date
             FROM supplier_payments sp
             INNER JOIN journal_entries base
                ON base.organization_id = sp.organization_id
               AND base.organization_unit_id = sp.organization_unit_id
               AND base.source_type = 'supplier_payment'
               AND base.source_id = sp.id
               AND base.journal_code = 'supplier_payment_post'
               AND base.status = 'posted'
             LEFT JOIN supplier_payment_allocations spa
                ON spa.supplier_payment_id = sp.id
               AND spa.organization_id = sp.organization_id
               AND spa.organization_unit_id = sp.organization_unit_id
             WHERE sp.organization_id = ?
               AND sp.organization_unit_id = ?
             GROUP BY sp.id, sp.payment_number, sp.payment_date, sp.supplier_id, sp.amount
             HAVING current_allocated > 0",
            [$tenant['organization_id'], $tenant['organization_unit_id']]
        )->getResultArray();

        $payableAccountId = $this->accountId('accounts_payable', $tenant);
        foreach ($allocationStates as $state) {
            $paymentId = (int) $state['id'];
            $baseJournal = $this->db->table('journal_entries')
                ->select('id')
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('source_type', 'supplier_payment')
                ->where('source_id', $paymentId)
                ->where('journal_code', 'supplier_payment_post')
                ->where('status', 'posted')
                ->get()
                ->getRowArray();

            if (!$baseJournal) {
                continue;
            }

            $baseAllocatedRow = $this->db->table('journal_lines')
                ->selectSum('debit', 'total')
                ->where('journal_entry_id', (int) $baseJournal['id'])
                ->where('organization_id', $tenant['organization_id'])
                ->where('organization_unit_id', $tenant['organization_unit_id'])
                ->where('account_id', $payableAccountId)
                ->get()
                ->getRowArray();
            $baseAllocated = $this->money($baseAllocatedRow['total'] ?? '0');

            $allocationJournalRow = $this->db->query(
                "SELECT COALESCE(SUM(jl.debit), 0) AS total
                 FROM journal_entries je
                 INNER JOIN journal_lines jl
                    ON jl.journal_entry_id = je.id
                   AND jl.organization_id = je.organization_id
                   AND jl.organization_unit_id = je.organization_unit_id
                 INNER JOIN supplier_payment_allocations spa
                    ON spa.id = je.source_id
                   AND spa.supplier_payment_id = ?
                   AND spa.organization_id = je.organization_id
                   AND spa.organization_unit_id = je.organization_unit_id
                 WHERE je.organization_id = ?
                   AND je.organization_unit_id = ?
                   AND je.source_type = 'supplier_payment_allocation'
                   AND je.status = 'posted'
                   AND jl.account_id = ?",
                [$paymentId, $tenant['organization_id'], $tenant['organization_unit_id'], $payableAccountId]
            )->getRowArray();

            $backfillJournalRow = $this->db->query(
                "SELECT COALESCE(SUM(jl.debit), 0) AS total
                 FROM journal_entries je
                 INNER JOIN journal_lines jl
                    ON jl.journal_entry_id = je.id
                   AND jl.organization_id = je.organization_id
                   AND jl.organization_unit_id = je.organization_unit_id
                 WHERE je.organization_id = ?
                   AND je.organization_unit_id = ?
                   AND je.source_type = 'supplier_payment_allocation_backfill'
                   AND je.source_id = ?
                   AND je.status = 'posted'
                   AND jl.account_id = ?",
                [$tenant['organization_id'], $tenant['organization_unit_id'], $paymentId, $payableAccountId]
            )->getRowArray();

            $alreadyReclassified = bcadd(
                $this->money($allocationJournalRow['total'] ?? '0'),
                $this->money($backfillJournalRow['total'] ?? '0'),
                self::MONEY_SCALE
            );
            $currentAllocated = $this->money($state['current_allocated']);
            $delta = bcsub(
                bcsub($currentAllocated, $baseAllocated, self::MONEY_SCALE),
                $alreadyReclassified,
                self::MONEY_SCALE
            );

            if (bccomp($delta, '0.00', self::MONEY_SCALE) < 0) {
                $summary['errors'][] = [
                    'source_type' => 'supplier_payment_allocations',
                    'source_id' => $paymentId,
                    'message' => 'Alokasi historis lebih kecil daripada nilai yang sudah tercermin pada jurnal pembayaran/alokasi. Perlu pemeriksaan manual.',
                ];
                continue;
            }

            if (bccomp($delta, '0.00', self::MONEY_SCALE) === 0) {
                $summary['skipped']++;
                continue;
            }

            if (bccomp($currentAllocated, $this->money($state['amount']), self::MONEY_SCALE) > 0) {
                $summary['errors'][] = [
                    'source_type' => 'supplier_payment_allocations',
                    'source_id' => $paymentId,
                    'message' => 'Total alokasi historis melebihi nominal pembayaran supplier.',
                ];
                continue;
            }

            $process('supplier_payment_allocations_posted', $paymentId, false, function () use (
                $state,
                $paymentId,
                $delta,
                $currentAllocated,
                $tenant,
                $userId
            ): bool {
                $this->postSupplierPaymentAllocationBackfill(
                    $paymentId,
                    (string) $state['payment_number'],
                    (string) $state['allocation_date'],
                    (int) $state['supplier_id'],
                    $delta,
                    $currentAllocated,
                    $userId,
                    $tenant
                );
                return true;
            });
        }

        $purchaseReturns = $this->db->table('purchase_returns')
            ->select('id, return_number, return_date, supplier_id, total_amount')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('status', 'posted')
            ->orderBy('return_date', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($purchaseReturns as $return) {
            $returnId = (int) $return['id'];
            $alreadyPosted = $this->hasJournal('purchase_return', $returnId, 'purchase_return_post', $tenant);
            $process('purchase_returns_posted', $returnId, $alreadyPosted, function () use (
                $return,
                $returnId,
                $tenant,
                $userId
            ): bool {
                $this->postPurchaseReturn(
                    $returnId,
                    (string) $return['return_number'],
                    (string) $return['return_date'],
                    (int) $return['supplier_id'],
                    (string) $return['total_amount'],
                    $userId,
                    $tenant
                );
                return true;
            });
        }

        $opnames = $this->db->table('stock_opnames')
            ->select('id, opname_number, opname_date')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('status', 'posted')
            ->orderBy('opname_date', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($opnames as $opname) {
            $opnameId = (int) $opname['id'];
            $alreadyPosted = $this->hasJournal('stock_opname', $opnameId, 'stock_opname_post', $tenant);
            $process('stock_opnames_posted', $opnameId, $alreadyPosted, function () use (
                $opname,
                $opnameId,
                $tenant,
                $userId,
                $alreadyPosted
            ): bool {
                $movementTotals = $this->db->query(
                    "SELECT
                        COALESCE(SUM(CASE WHEN movement_type = 'in' THEN quantity_in * unit_cost ELSE 0 END), 0) AS gain_amount,
                        COALESCE(SUM(CASE WHEN movement_type = 'out' THEN quantity_out * unit_cost ELSE 0 END), 0) AS loss_amount
                     FROM stock_movements
                     WHERE reference_type = 'stock_opname'
                       AND reference_id = ?
                       AND organization_id = ?
                       AND organization_unit_id = ?",
                    [$opnameId, $tenant['organization_id'], $tenant['organization_unit_id']]
                )->getRowArray();

                $journalId = $this->postStockAdjustment(
                    $opnameId,
                    (string) $opname['opname_number'],
                    (string) $opname['opname_date'],
                    (string) ($movementTotals['gain_amount'] ?? '0'),
                    (string) ($movementTotals['loss_amount'] ?? '0'),
                    $userId,
                    $tenant
                );

                if ($alreadyPosted && $journalId === null) {
                    throw DomainException::conflict('Jurnal stock opname ada, tetapi mutasi sumber tidak lagi memiliki selisih nilai.');
                }

                return $journalId !== null;
            });
        }

        return $summary;
    }

    /**
     * Backfill POS sale journals first, then subsequent customer settlements.
     * POS checkout payments are already included in the sale journal and are
     * intentionally excluded from the separate settlement pass.
     */
    public function backfillSalesCycle(int $userId, array $tenant): array
    {
        if ($userId < 1) {
            throw DomainException::validation('Pengguna backfill tidak valid.');
        }

        $this->ensureDefaultSetup($tenant);

        $summary = [
            'sales_posted' => 0,
            'customer_payments_posted' => 0,
            'skipped' => 0,
            'errors' => [],
        ];

        $process = function (
            string $kind,
            int $sourceId,
            bool $alreadyPosted,
            callable $callback
        ) use (&$summary): void {
            $this->db->transBegin();
            try {
                $callback();

                if ($this->db->transStatus() === false || !$this->db->transCommit()) {
                    throw new RuntimeException('Transaksi backfill gagal disimpan.');
                }

                if ($alreadyPosted) {
                    $summary['skipped']++;
                } else {
                    $summary[$kind]++;
                }
            } catch (Throwable $e) {
                $this->db->transRollback();
                $summary['errors'][] = [
                    'source_type' => $kind,
                    'source_id' => $sourceId,
                    'message' => $e->getMessage(),
                ];
            }
        };

        $sales = $this->db->query(
            "SELECT s.id, s.sale_number, s.sale_date, s.customer_id,
                    s.total_amount, s.tax_amount, s.paid_amount, s.payment_method,
                    COALESCE(
                        NULLIF((
                            SELECT SUM(ct.amount)
                            FROM cash_transactions ct
                            WHERE ct.reference_type = 'sale'
                              AND ct.reference_id = s.id
                              AND ct.organization_id = s.organization_id
                              AND ct.organization_unit_id = s.organization_unit_id
                        ), 0),
                        NULLIF((
                            SELECT SUM(pos.amount)
                            FROM customer_payments pos
                            WHERE pos.sale_id = s.id
                              AND pos.organization_id = s.organization_id
                              AND pos.organization_unit_id = s.organization_unit_id
                              AND pos.notes = CONCAT('Pembayaran POS ', s.sale_number)
                        ), 0),
                        GREATEST(
                            s.paid_amount - COALESCE((
                                SELECT SUM(settlement.amount)
                                FROM customer_payments settlement
                                WHERE settlement.sale_id = s.id
                                  AND settlement.organization_id = s.organization_id
                                  AND settlement.organization_unit_id = s.organization_unit_id
                                  AND COALESCE(settlement.notes, '') <> CONCAT('Pembayaran POS ', s.sale_number)
                            ), 0),
                            0
                        )
                    ) AS pos_paid_amount
             FROM sales s
             WHERE s.organization_id = ?
               AND s.organization_unit_id = ?
               AND s.status = 'posted'
             ORDER BY s.sale_date ASC, s.id ASC",
            [$tenant['organization_id'], $tenant['organization_unit_id']]
        )->getResultArray();

        $inventoryPolicies = new \Modules\Inventory\Services\InventoryPolicyService($this->db);

        foreach ($sales as $sale) {
            $saleId = (int) $sale['id'];
            $alreadyPosted = $this->hasJournal('sale', $saleId, 'sale_post', $tenant);

            $process('sales_posted', $saleId, $alreadyPosted, function () use (
                $sale,
                $saleId,
                $tenant,
                $userId,
                $inventoryPolicies
            ): void {
                $costRows = $this->db->query(
                    'SELECT product_id, COALESCE(SUM(quantity * unit_cost), 0) AS cogs_amount
                     FROM sale_items
                     WHERE sale_id = ?
                     GROUP BY product_id',
                    [$saleId]
                )->getResultArray();

                $cogsTotal = '0.00';
                foreach ($costRows as $costRow) {
                    $policy = $inventoryPolicies->resolve(
                        (int) $tenant['organization_id'],
                        (int) $tenant['organization_unit_id'],
                        (int) $costRow['product_id']
                    );

                    if ($policy['stock_managed']) {
                        $cogsTotal = bcadd(
                            $cogsTotal,
                            $this->money($costRow['cogs_amount'] ?? '0'),
                            self::MONEY_SCALE
                        );
                    }
                }

                $settlements = $this->db->query(
                    "SELECT COALESCE(SUM(amount), 0) AS total
                     FROM customer_payments
                     WHERE sale_id = ?
                       AND organization_id = ?
                       AND organization_unit_id = ?
                       AND COALESCE(notes, '') <> CONCAT('Pembayaran POS ', ?)",
                    [
                        $saleId,
                        $tenant['organization_id'],
                        $tenant['organization_unit_id'],
                        $sale['sale_number'],
                    ]
                )->getRowArray();
                $posPaid = $this->money($sale['pos_paid_amount'] ?? '0');
                $settlementPaid = $this->money($settlements['total'] ?? '0');
                $recordedPaid = $this->money($sale['paid_amount'] ?? '0');
                $reconciledPaid = bcadd($posPaid, $settlementPaid, self::MONEY_SCALE);

                if (
                    bccomp($reconciledPaid, $this->money($sale['total_amount']), self::MONEY_SCALE) > 0
                    || bccomp($reconciledPaid, $recordedPaid, self::MONEY_SCALE) !== 0
                ) {
                    throw DomainException::conflict(
                        'Total pembayaran sumber penjualan tidak cocok dengan paid_amount. Periksa transaksi POS dan pelunasan sebelum backfill.'
                    );
                }

                $this->postSale(
                    $saleId,
                    (string) $sale['sale_number'],
                    (string) $sale['sale_date'],
                    !empty($sale['customer_id']) ? (int) $sale['customer_id'] : null,
                    (string) $sale['total_amount'],
                    (string) ($sale['tax_amount'] ?? '0'),
                    $posPaid,
                    $cogsTotal,
                    isset($sale['payment_method']) ? (string) $sale['payment_method'] : null,
                    $userId,
                    $tenant
                );
            });
        }

        $payments = $this->db->query(
            "SELECT cp.id, cp.payment_number, cp.payment_date, cp.customer_id,
                    cp.sale_id, cp.amount, cp.payment_method, cp.notes,
                    s.sale_number, s.customer_id AS sale_customer_id
             FROM customer_payments cp
             INNER JOIN sales s
                ON s.id = cp.sale_id
               AND s.organization_id = cp.organization_id
               AND s.organization_unit_id = cp.organization_unit_id
             WHERE cp.organization_id = ?
               AND cp.organization_unit_id = ?
               AND cp.sale_id IS NOT NULL
               AND cp.distribution_order_id IS NULL
               AND s.status = 'posted'
               AND COALESCE(cp.notes, '') <> CONCAT('Pembayaran POS ', s.sale_number)
             ORDER BY cp.payment_date ASC, cp.id ASC",
            [$tenant['organization_id'], $tenant['organization_unit_id']]
        )->getResultArray();

        foreach ($payments as $payment) {
            $paymentId = (int) $payment['id'];
            $alreadyPosted = $this->hasJournal(
                'customer_payment',
                $paymentId,
                'customer_payment_post',
                $tenant
            );

            $process('customer_payments_posted', $paymentId, $alreadyPosted, function () use (
                $payment,
                $tenant,
                $userId
            ): void {
                if ((int) $payment['customer_id'] !== (int) $payment['sale_customer_id']) {
                    throw DomainException::conflict('Pelanggan pada pembayaran tidak sesuai dengan pelanggan penjualan asal.');
                }

                $this->postCustomerPayment(
                    (int) $payment['id'],
                    (int) $payment['sale_id'],
                    (string) $payment['payment_number'],
                    (string) $payment['payment_date'],
                    (int) $payment['customer_id'],
                    (string) $payment['amount'],
                    (string) $payment['payment_method'],
                    $userId,
                    $tenant
                );
            });
        }

        $advancePayments = $this->db->table('customer_payments')
            ->select('id, payment_number, payment_date, customer_id, amount, payment_method')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('sale_id', null)
            ->orderBy('payment_date', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($advancePayments as $payment) {
            $paymentId = (int) $payment['id'];
            $alreadyPosted = $this->hasJournal(
                'customer_payment',
                $paymentId,
                'customer_payment_post',
                $tenant
            );

            $process('customer_payments_posted', $paymentId, $alreadyPosted, function () use (
                $payment,
                $tenant,
                $userId
            ): void {
                $this->postCustomerAdvance(
                    (int) $payment['id'],
                    (string) $payment['payment_number'],
                    (string) $payment['payment_date'],
                    (int) $payment['customer_id'],
                    (string) $payment['amount'],
                    (string) $payment['payment_method'],
                    $userId,
                    $tenant
                );
            });
        }

        // Distribution delivery recognition is backfilled after customer
        // advances so order-linked prepayments can be applied in delivery order.
        $summary['distribution_deliveries_posted'] = 0;
        $summary['sales_returns_posted'] = 0;

        $deliveries = $this->db->query(
            "SELECT d.id, d.delivery_number, d.delivery_date, d.distribution_order_id,
                    o.customer_id
               FROM deliveries d
               INNER JOIN distribution_orders o
                 ON o.id = d.distribution_order_id
                AND o.organization_id = d.organization_id
                AND o.organization_unit_id = d.organization_unit_id
              WHERE d.organization_id = ?
                AND d.organization_unit_id = ?
                AND d.status = 'posted'
              ORDER BY d.delivery_date ASC, d.id ASC",
            [$tenant['organization_id'], $tenant['organization_unit_id']]
        )->getResultArray();

        foreach ($deliveries as $delivery) {
            $deliveryId = (int) $delivery['id'];
            $alreadyPosted = $this->hasJournal(
                'delivery',
                $deliveryId,
                'distribution_delivery_post',
                $tenant
            );

            $process('distribution_deliveries_posted', $deliveryId, $alreadyPosted, function () use (
                $delivery,
                $deliveryId,
                $tenant,
                $userId
            ): void {
                $amounts = $this->distributionDeliveryAccountingAmounts($deliveryId, $tenant);
                $this->postDistributionDelivery(
                    $deliveryId,
                    (string) $delivery['delivery_number'],
                    (string) $delivery['delivery_date'],
                    (int) $delivery['customer_id'],
                    (int) $delivery['distribution_order_id'],
                    $amounts['net_revenue'],
                    $amounts['tax_amount'],
                    $amounts['cogs_amount'],
                    $userId,
                    $tenant
                );
            });
        }

        // Returns depend on the source Delivery journal and therefore run only
        // after all eligible Delivery postings have been attempted.
        $salesReturns = $this->db->query(
            "SELECT sr.id, sr.return_number, sr.return_date, sr.delivery_id, sr.customer_id
               FROM sales_returns sr
               INNER JOIN deliveries d
                 ON d.id = sr.delivery_id
                AND d.organization_id = sr.organization_id
                AND d.organization_unit_id = sr.organization_unit_id
              WHERE sr.organization_id = ?
                AND sr.organization_unit_id = ?
                AND sr.status = 'posted'
              ORDER BY sr.return_date ASC, sr.id ASC",
            [$tenant['organization_id'], $tenant['organization_unit_id']]
        )->getResultArray();

        foreach ($salesReturns as $salesReturn) {
            $returnId = (int) $salesReturn['id'];
            $alreadyPosted = $this->hasJournal(
                'sales_return',
                $returnId,
                'sales_return_post',
                $tenant
            );

            $process('sales_returns_posted', $returnId, $alreadyPosted, function () use (
                $salesReturn,
                $returnId,
                $tenant,
                $userId
            ): void {
                $amounts = $this->distributionReturnAccountingAmounts($returnId, $tenant);
                $this->postDistributionSalesReturn(
                    $returnId,
                    (string) $salesReturn['return_number'],
                    (string) $salesReturn['return_date'],
                    (int) $salesReturn['delivery_id'],
                    (int) $salesReturn['customer_id'],
                    $amounts['return_gross'],
                    $amounts['restocked_cogs'],
                    $userId,
                    $tenant
                );
            });
        }

        return $summary;
    }

    /**
     * Rebuild the exact revenue/tax/COGS payload for a posted delivery using
     * immutable delivery lines and stock movement costs.
     *
     * @return array{net_revenue:string,tax_amount:string,cogs_amount:string}
     */
    private function distributionDeliveryAccountingAmounts(int $deliveryId, array $tenant): array
    {
        $delivery = $this->db->query(
            'SELECT d.id, d.distribution_order_id, o.subtotal, o.discount_amount, o.tax_amount
               FROM deliveries d
               INNER JOIN distribution_orders o
                 ON o.id = d.distribution_order_id
                AND o.organization_id = d.organization_id
                AND o.organization_unit_id = d.organization_unit_id
              WHERE d.id = ? AND d.organization_id = ? AND d.organization_unit_id = ?',
            [$deliveryId, $tenant['organization_id'], $tenant['organization_unit_id']]
        )->getRowArray();

        if (!$delivery) {
            throw DomainException::validation('Delivery sumber backfill tidak ditemukan.');
        }

        $orderItems = $this->db->table('distribution_items')
            ->select('quantity, subtotal, discount_amount')
            ->where('distribution_order_id', (int) $delivery['distribution_order_id'])
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $allItemSubtotal = '0.00';
        $itemDiscountTotal = '0.00';
        foreach ($orderItems as $item) {
            $allItemSubtotal = bcadd($allItemSubtotal, (string) $item['subtotal'], 2);
            $itemDiscountTotal = bcadd($itemDiscountTotal, (string) $item['discount_amount'], 2);
        }

        $deliveryLines = $this->db->query(
            'SELECT di.quantity_dispatched, oi.quantity, oi.subtotal
               FROM delivery_items di
               INNER JOIN distribution_items oi ON oi.id = di.distribution_item_id
              WHERE di.delivery_id = ?
              ORDER BY di.id ASC',
            [$deliveryId]
        )->getResultArray();

        $deliveredSubtotal = 0.0;
        foreach ($deliveryLines as $line) {
            $orderedQuantity = (float) $line['quantity'];
            if ($orderedQuantity <= 0) {
                throw DomainException::validation('Kuantitas item Delivery tidak valid untuk backfill.');
            }
            $deliveredSubtotal += ((float) $line['subtotal'] / $orderedQuantity)
                * (float) $line['quantity_dispatched'];
        }

        $allSubtotal = (float) $allItemSubtotal;
        if ($allSubtotal <= 0 || $deliveredSubtotal <= 0) {
            throw DomainException::validation('Nilai item Delivery tidak valid untuk backfill.');
        }

        $headerDiscount = max(
            0.0,
            (float) $delivery['discount_amount'] - (float) $itemDiscountTotal
        );
        $netRevenue = max(
            0.0,
            $deliveredSubtotal - ($headerDiscount * ($deliveredSubtotal / $allSubtotal))
        );
        $totalNetOrder = max(
            0.0,
            (float) $delivery['subtotal'] - (float) $delivery['discount_amount']
        );
        if ($netRevenue <= 0 || $totalNetOrder <= 0) {
            throw DomainException::validation('Nilai bersih Delivery tidak valid untuk backfill.');
        }

        $taxAmount = (float) $delivery['tax_amount'] * ($netRevenue / $totalNetOrder);
        $cogs = $this->db->query(
            "SELECT COALESCE(SUM(quantity_out * unit_cost), 0) AS total
               FROM stock_movements
              WHERE reference_type = 'delivery'
                AND reference_id = ?
                AND movement_type = 'out'
                AND organization_id = ?
                AND organization_unit_id = ?",
            [$deliveryId, $tenant['organization_id'], $tenant['organization_unit_id']]
        )->getRowArray();

        return [
            'net_revenue' => number_format($netRevenue, 2, '.', ''),
            'tax_amount' => number_format($taxAmount, 2, '.', ''),
            'cogs_amount' => $this->money($cogs['total'] ?? '0'),
        ];
    }

    /**
     * Calculate a return credit note from original order discounts and tax.
     * Only stock movements created by restockable returns reverse COGS.
     *
     * @return array{return_gross:string,restocked_cogs:string}
     */
    private function distributionReturnAccountingAmounts(int $returnId, array $tenant): array
    {
        $return = $this->db->query(
            'SELECT sr.id, sr.delivery_id, sr.total_amount,
                    o.id AS order_id, o.subtotal AS order_subtotal,
                    o.discount_amount AS order_discount, o.tax_amount AS order_tax
               FROM sales_returns sr
               INNER JOIN deliveries d
                 ON d.id = sr.delivery_id
                AND d.organization_id = sr.organization_id
                AND d.organization_unit_id = sr.organization_unit_id
               INNER JOIN distribution_orders o
                 ON o.id = d.distribution_order_id
                AND o.organization_id = d.organization_id
                AND o.organization_unit_id = d.organization_unit_id
              WHERE sr.id = ? AND sr.organization_id = ? AND sr.organization_unit_id = ?',
            [$returnId, $tenant['organization_id'], $tenant['organization_unit_id']]
        )->getRowArray();

        if (!$return) {
            throw DomainException::validation('Sales Return sumber backfill tidak ditemukan.');
        }

        $orderItems = $this->db->table('distribution_items')
            ->select('subtotal, discount_amount')
            ->where('distribution_order_id', (int) $return['order_id'])
            ->get()
            ->getResultArray();

        $allItemSubtotal = 0.0;
        $itemDiscountTotal = 0.0;
        foreach ($orderItems as $item) {
            $allItemSubtotal += (float) $item['subtotal'];
            $itemDiscountTotal += (float) $item['discount_amount'];
        }
        if ($allItemSubtotal <= 0) {
            throw DomainException::validation('Nilai pesanan asal Sales Return tidak valid.');
        }

        $returnLines = $this->db->query(
            'SELECT sri.quantity, sri.unit_price, sri.subtotal,
                    oi.quantity AS ordered_quantity, oi.discount_amount
               FROM sales_return_items sri
               INNER JOIN delivery_items di ON di.id = sri.delivery_item_id
               INNER JOIN distribution_items oi ON oi.id = di.distribution_item_id
              WHERE sri.sales_return_id = ?
              ORDER BY sri.delivery_item_id ASC',
            [$returnId]
        )->getResultArray();

        if (!$returnLines) {
            throw DomainException::validation('Detail Sales Return sumber kosong.');
        }

        $returnBeforeHeaderDiscount = 0.0;
        foreach ($returnLines as $line) {
            $orderedQuantity = (float) $line['ordered_quantity'];
            if ($orderedQuantity <= 0) {
                throw DomainException::validation('Kuantitas item asal Sales Return tidak valid.');
            }
            $ratio = (float) $line['quantity'] / $orderedQuantity;
            $returnBeforeHeaderDiscount += (float) $line['subtotal']
                - ((float) $line['discount_amount'] * $ratio);
        }

        $headerDiscount = max(
            0.0,
            (float) $return['order_discount'] - $itemDiscountTotal
        );
        $returnNet = max(
            0.0,
            $returnBeforeHeaderDiscount
                - ($headerDiscount * ($returnBeforeHeaderDiscount / $allItemSubtotal))
        );
        $totalNetOrder = max(
            0.0,
            (float) $return['order_subtotal'] - (float) $return['order_discount']
        );
        if ($returnNet <= 0 || $totalNetOrder <= 0) {
            throw DomainException::validation('Nilai bersih Sales Return tidak valid untuk backfill.');
        }

        $returnTax = (float) $return['order_tax'] * ($returnNet / $totalNetOrder);
        $restocked = $this->db->query(
            "SELECT COALESCE(SUM(quantity_in * unit_cost), 0) AS total
               FROM stock_movements
              WHERE reference_type = 'sales_return'
                AND reference_id = ?
                AND movement_type = 'in'
                AND organization_id = ?
                AND organization_unit_id = ?",
            [$returnId, $tenant['organization_id'], $tenant['organization_unit_id']]
        )->getRowArray();

        return [
            'return_gross' => number_format($returnNet + $returnTax, 2, '.', ''),
            'restocked_cogs' => $this->money($restocked['total'] ?? '0'),
        ];
    }

    private function hasJournal(string $sourceType, int $sourceId, string $journalCode, array $tenant): bool
    {
        return $this->db->table('journal_entries')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->where('journal_code', $journalCode)
            ->countAllResults() > 0;
    }

    private function invoiceGrniAmount(int $invoiceId, array $tenant): string
    {
        $rows = $this->db->query(
            'SELECT pia.quantity_base_allocated, gri.unit_cost, gri.conversion_factor
             FROM purchase_invoice_receipt_allocations pia
             INNER JOIN purchase_invoice_items pii ON pii.id = pia.purchase_invoice_item_id
             INNER JOIN goods_receipt_items gri ON gri.id = pia.goods_receipt_item_id
             WHERE pii.purchase_invoice_id = ?
               AND pia.organization_id = ?
               AND pia.organization_unit_id = ?
             ORDER BY pia.id ASC',
            [$invoiceId, $tenant['organization_id'], $tenant['organization_unit_id']]
        )->getResultArray();

        $grniAmount = '0.00000000';
        foreach ($rows as $row) {
            $factor = bcadd((string) $row['conversion_factor'], '0', 8);
            if (bccomp($factor, '0', 8) <= 0) {
                throw DomainException::validation('Faktor konversi Goods Receipt tidak valid untuk akuntansi.');
            }
            $baseUnitCost = bcdiv((string) $row['unit_cost'], $factor, 8);
            $grniAmount = bcadd(
                $grniAmount,
                bcmul((string) $row['quantity_base_allocated'], $baseUnitCost, 8),
                8
            );
        }

        return $this->money($grniAmount);
    }

    public function getChartOfAccounts(): array
    {
        $tenant = $this->currentTenant();
        $this->ensureDefaultSetup($tenant);

        return $this->db->table('chart_of_accounts')
            ->where('organization_id', $tenant['organization_id'])
            ->orderBy('code', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getAccountMappings(): array
    {
        $tenant = $this->currentTenant();
        $this->ensureDefaultSetup($tenant);

        return $this->db->query(
            'SELECT m.id, m.mapping_key, m.organization_unit_id, m.account_id,
                    a.code AS account_code, a.name AS account_name
             FROM accounting_account_mappings m
             INNER JOIN chart_of_accounts a ON a.id = m.account_id
             WHERE m.organization_id = ?
               AND m.organization_unit_id IN (0, ?)
             ORDER BY m.mapping_key, m.organization_unit_id',
            [$tenant['organization_id'], $tenant['organization_unit_id']]
        )->getResultArray();
    }

    public function updateAccountMapping(string $mappingKey, int $accountId, bool $unitSpecific = false, ?array $tenant = null): void
    {
        $tenant ??= $this->currentTenant();
        $this->ensureDefaultSetup($tenant);

        if (!$this->isAllowedMappingKey($mappingKey) || $accountId < 1) {
            throw DomainException::validation('Pemetaan akun tidak valid.');
        }

        $account = $this->db->table('chart_of_accounts a')
            ->select('a.id, a.account_type, a.normal_balance, a.account_type_id, at.code AS master_account_type, at.normal_balance AS master_normal_balance')
            ->join('account_types at', 'at.id = a.account_type_id', 'inner')
            ->where('a.id', $accountId)
            ->where('a.organization_id', $tenant['organization_id'])
            ->where('a.is_active', 1)
            ->where('a.allow_posting', 1)
            ->get()
            ->getRowArray();

        if (!$account) {
            throw DomainException::notFound('Akun tidak ditemukan atau tidak dapat menerima posting pada organisasi aktif.');
        }

        $expected = $this->mappingAccountRule($mappingKey);
        if (
            $account['master_account_type'] !== $expected['account_type']
            || $account['master_normal_balance'] !== $expected['normal_balance']
            || $account['account_type'] !== $account['master_account_type']
            || $account['normal_balance'] !== $account['master_normal_balance']
        ) {
            throw DomainException::validation(sprintf(
                'Mapping %s harus menggunakan akun %s dengan saldo normal %s.',
                $mappingKey,
                $expected['account_type'],
                $expected['normal_balance']
            ));
        }

        $scopeUnitId = $unitSpecific ? $tenant['organization_unit_id'] : 0;
        $this->db->query(
            'INSERT INTO accounting_account_mappings
                (organization_id, organization_unit_id, mapping_key, account_id, created_at, updated_at)
             VALUES (?, ?, ?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE account_id = VALUES(account_id), updated_at = NOW()',
            [$tenant['organization_id'], $scopeUnitId, $mappingKey, $accountId]
        );
    }

    /**
     * Reconcile posted journal headers against their detail lines for a period.
     * The result is tenant-scoped and includes only posted entries.
     */
    public function getReconciliation(string $dateFrom, string $dateTo, ?array $tenant = null): array
    {
        $tenant ??= $this->currentTenant();
        $this->assertDateRange($dateFrom, $dateTo);

        $summary = $this->db->query(
            'SELECT COUNT(*) AS journal_count,
                    COALESCE(SUM(je.total_debit), 0) AS header_debit,
                    COALESCE(SUM(je.total_credit), 0) AS header_credit,
                    COALESCE(SUM(COALESCE(journal_line_totals.line_debit, 0)), 0) AS line_debit,
                    COALESCE(SUM(COALESCE(journal_line_totals.line_credit, 0)), 0) AS line_credit
             FROM journal_entries je
             LEFT JOIN (
                 SELECT journal_entry_id, organization_id, organization_unit_id,
                        SUM(debit) AS line_debit, SUM(credit) AS line_credit
                 FROM journal_lines
                 WHERE organization_id = ? AND organization_unit_id = ?
                 GROUP BY journal_entry_id, organization_id, organization_unit_id
             ) journal_line_totals ON journal_line_totals.journal_entry_id = je.id
                   AND journal_line_totals.organization_id = je.organization_id
                   AND journal_line_totals.organization_unit_id = je.organization_unit_id
             WHERE je.organization_id = ? AND je.organization_unit_id = ?
               AND je.status = "posted" AND je.journal_date BETWEEN ? AND ?',
            [
                $tenant['organization_id'], $tenant['organization_unit_id'],
                $tenant['organization_id'], $tenant['organization_unit_id'],
                $dateFrom, $dateTo,
            ]
        )->getRowArray() ?? [];

        $exceptions = $this->db->query(
            'SELECT je.id, je.journal_number, je.journal_date, je.source_type,
                    je.source_id, je.total_debit AS header_debit,
                    je.total_credit AS header_credit,
                    COALESCE(journal_line_totals.line_debit, 0) AS line_debit,
                    COALESCE(journal_line_totals.line_credit, 0) AS line_credit
             FROM journal_entries je
             LEFT JOIN (
                 SELECT journal_entry_id, organization_id, organization_unit_id,
                        SUM(debit) AS line_debit, SUM(credit) AS line_credit
                 FROM journal_lines
                 WHERE organization_id = ? AND organization_unit_id = ?
                 GROUP BY journal_entry_id, organization_id, organization_unit_id
             ) journal_line_totals ON journal_line_totals.journal_entry_id = je.id
                   AND journal_line_totals.organization_id = je.organization_id
                   AND journal_line_totals.organization_unit_id = je.organization_unit_id
             WHERE je.organization_id = ? AND je.organization_unit_id = ?
               AND je.status = "posted" AND je.journal_date BETWEEN ? AND ?
               AND (
                   ABS(je.total_debit - je.total_credit) > 0.005
                   OR ABS(je.total_debit - COALESCE(journal_line_totals.line_debit, 0)) > 0.005
                   OR ABS(je.total_credit - COALESCE(journal_line_totals.line_credit, 0)) > 0.005
                   OR journal_line_totals.journal_entry_id IS NULL
               )
             ORDER BY je.journal_date, je.id',
            [
                $tenant['organization_id'], $tenant['organization_unit_id'],
                $tenant['organization_id'], $tenant['organization_unit_id'],
                $dateFrom, $dateTo,
            ]
        )->getResultArray();

        $summary['is_reconciled'] = count($exceptions) === 0
            && abs((float) ($summary['header_debit'] ?? 0) - (float) ($summary['header_credit'] ?? 0)) <= 0.005
            && abs((float) ($summary['line_debit'] ?? 0) - (float) ($summary['line_credit'] ?? 0)) <= 0.005;

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'summary' => $summary,
            'exceptions' => $exceptions,
        ];
    }

    /**
     * Summarize input and output tax accounts from posted journals.
     * This is an accounting summary, not a statutory tax return.
     */
    public function getTaxReport(string $dateFrom, string $dateTo, ?array $tenant = null): array
    {
        $tenant ??= $this->currentTenant();
        $this->assertDateRange($dateFrom, $dateTo);
        $this->ensureDefaultSetup($tenant);

        $taxAccounts = [
            'input_tax' => $this->accountId('input_tax', $tenant),
            'output_tax' => $this->accountId('output_tax', $tenant),
        ];
        $result = [];
        foreach ($taxAccounts as $key => $accountId) {
            $account = $this->db->table('chart_of_accounts')
                ->select('id, code, name, normal_balance')
                ->where('id', $accountId)
                ->where('organization_id', $tenant['organization_id'])
                ->get()->getRowArray();

            $totals = $this->db->query(
                'SELECT COALESCE(SUM(jl.debit), 0) AS debit,
                        COALESCE(SUM(jl.credit), 0) AS credit
                 FROM journal_lines jl
                 INNER JOIN journal_entries je
                    ON je.id = jl.journal_entry_id
                   AND je.organization_id = jl.organization_id
                   AND je.organization_unit_id = jl.organization_unit_id
                 WHERE jl.account_id = ?
                   AND jl.organization_id = ? AND jl.organization_unit_id = ?
                   AND je.status = "posted" AND je.journal_date BETWEEN ? AND ?',
                [$accountId, $tenant['organization_id'], $tenant['organization_unit_id'], $dateFrom, $dateTo]
            )->getRowArray() ?? [];

            $items = $this->db->query(
                'SELECT je.id AS journal_id, je.journal_number, je.journal_date,
                        je.source_type, je.source_id, jl.description,
                        jl.debit, jl.credit
                 FROM journal_lines jl
                 INNER JOIN journal_entries je
                    ON je.id = jl.journal_entry_id
                   AND je.organization_id = jl.organization_id
                   AND je.organization_unit_id = jl.organization_unit_id
                 WHERE jl.account_id = ?
                   AND jl.organization_id = ? AND jl.organization_unit_id = ?
                   AND je.status = "posted" AND je.journal_date BETWEEN ? AND ?
                 ORDER BY je.journal_date, je.id, jl.line_number',
                [$accountId, $tenant['organization_id'], $tenant['organization_unit_id'], $dateFrom, $dateTo]
            )->getResultArray();

            $result[$key] = [
                'account' => $account,
                'debit' => (string) ($totals['debit'] ?? '0.00'),
                'credit' => (string) ($totals['credit'] ?? '0.00'),
                'net' => bcsub((string) ($totals['credit'] ?? '0.00'), (string) ($totals['debit'] ?? '0.00'), self::MONEY_SCALE),
                'items' => $items,
            ];
        }

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'input_tax' => $result['input_tax'],
            'output_tax' => $result['output_tax'],
            'net_tax_position' => bcsub($result['output_tax']['credit'], $result['input_tax']['debit'], self::MONEY_SCALE),
            'disclaimer' => 'Ringkasan berdasarkan jurnal yang sudah diposting; bukan formulir atau pelaporan pajak resmi.',
        ];
    }

    public function getJournalEntries(array $filters = []): array
    {
        $tenant = $this->currentTenant();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(10, (int) ($filters['per_page'] ?? 25)));
        $builder = $this->db->table('journal_entries')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id']);

        if (!empty($filters['date_from'])) {
            $builder->where('journal_date >=', $filters['date_from']);
        }
        if (!empty($filters['date_to'])) {
            $builder->where('journal_date <=', $filters['date_to']);
        }
        if (!empty($filters['search'])) {
            $builder->groupStart()
                ->like('journal_number', trim((string) $filters['search']))
                ->orLike('description', trim((string) $filters['search']))
                ->orLike('source_number', trim((string) $filters['search']))
            ->groupEnd();
        }

        $total = (clone $builder)->countAllResults();
        $items = $builder->orderBy('journal_date', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()
            ->getResultArray();

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    public function getJournalDetail(int $journalId): array
    {
        $tenant = $this->currentTenant();
        $journal = $this->db->table('journal_entries')
            ->where('id', $journalId)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->get()
            ->getRowArray();

        if (!$journal) {
            throw DomainException::notFound('Jurnal tidak ditemukan pada unit aktif.');
        }

        $journal['lines'] = $this->db->table('journal_lines jl')
            ->select('jl.*, a.code AS account_code, a.name AS account_name')
            ->join('chart_of_accounts a', 'a.id = jl.account_id', 'inner')
            ->where('jl.journal_entry_id', $journalId)
            ->where('jl.organization_id', $tenant['organization_id'])
            ->where('jl.organization_unit_id', $tenant['organization_unit_id'])
            ->orderBy('jl.line_number', 'ASC')
            ->get()
            ->getResultArray();

        return $journal;
    }

    public function getTrialBalance(string $dateFrom, string $dateTo, ?array $tenant = null): array
    {
        $tenant ??= $this->currentTenant();
        $this->assertDateRange($dateFrom, $dateTo);

        return $this->db->query(
            'SELECT a.id AS account_id, a.code, a.name, a.account_type, a.normal_balance,
                    GREATEST(COALESCE(SUM(CASE WHEN je.journal_date < ? THEN jl.debit - jl.credit ELSE 0 END), 0), 0) AS opening_debit,
                    GREATEST(COALESCE(SUM(CASE WHEN je.journal_date < ? THEN jl.credit - jl.debit ELSE 0 END), 0), 0) AS opening_credit,
                    COALESCE(SUM(CASE WHEN je.journal_date BETWEEN ? AND ? THEN jl.debit ELSE 0 END), 0) AS period_debit,
                    COALESCE(SUM(CASE WHEN je.journal_date BETWEEN ? AND ? THEN jl.credit ELSE 0 END), 0) AS period_credit,
                    COALESCE(SUM(CASE WHEN je.id IS NOT NULL THEN jl.debit - jl.credit ELSE 0 END), 0) AS closing_net,
                    GREATEST(COALESCE(SUM(CASE WHEN je.id IS NOT NULL THEN jl.debit - jl.credit ELSE 0 END), 0), 0) AS closing_debit,
                    GREATEST(COALESCE(SUM(CASE WHEN je.id IS NOT NULL THEN jl.credit - jl.debit ELSE 0 END), 0), 0) AS closing_credit
             FROM chart_of_accounts a
             LEFT JOIN journal_lines jl
               ON jl.account_id = a.id
              AND jl.organization_id = a.organization_id
              AND jl.organization_unit_id = ?
             LEFT JOIN journal_entries je
               ON je.id = jl.journal_entry_id
              AND je.organization_id = jl.organization_id
              AND je.organization_unit_id = jl.organization_unit_id
              AND je.status = "posted"
              AND je.journal_date <= ?
             WHERE a.organization_id = ?
             GROUP BY a.id, a.code, a.name, a.account_type, a.normal_balance
             ORDER BY a.code',
            [
                $dateFrom,
                $dateFrom,
                $dateFrom,
                $dateTo,
                $dateFrom,
                $dateTo,
                $tenant['organization_unit_id'],
                $dateTo,
                $tenant['organization_id'],
            ]
        )->getResultArray();
    }

    /**
     * Financial statements derived only from posted journal lines in the active tenant.
     *
     * @return array<string, mixed>
     */
    public function getFinancialStatements(string $dateFrom, string $dateTo, ?array $tenant = null): array
    {
        $tenant ??= $this->currentTenant();
        $this->assertDateRange($dateFrom, $dateTo);

        $rows = $this->db->query(
            'SELECT a.id AS account_id, a.code, a.name, a.account_type, a.normal_balance,
                    COALESCE(SUM(CASE WHEN je.journal_date BETWEEN ? AND ? THEN jl.debit ELSE 0 END), 0) AS period_debit,
                    COALESCE(SUM(CASE WHEN je.journal_date BETWEEN ? AND ? THEN jl.credit ELSE 0 END), 0) AS period_credit,
                    COALESCE(SUM(CASE WHEN je.id IS NOT NULL THEN jl.debit ELSE 0 END), 0) AS closing_debit,
                    COALESCE(SUM(CASE WHEN je.id IS NOT NULL THEN jl.credit ELSE 0 END), 0) AS closing_credit
             FROM chart_of_accounts a
             LEFT JOIN journal_lines jl
               ON jl.account_id = a.id
              AND jl.organization_id = a.organization_id
              AND jl.organization_unit_id = ?
             LEFT JOIN journal_entries je
               ON je.id = jl.journal_entry_id
              AND je.organization_id = jl.organization_id
              AND je.organization_unit_id = jl.organization_unit_id
              AND je.status = "posted"
              AND je.journal_date <= ?
             WHERE a.organization_id = ?
               AND a.is_active = 1
             GROUP BY a.id, a.code, a.name, a.account_type, a.normal_balance
             ORDER BY a.code',
            [
                $dateFrom, $dateTo, $dateFrom, $dateTo,
                $tenant['organization_unit_id'], $dateTo, $tenant['organization_id'],
            ]
        )->getResultArray();

        $profitLoss = ['revenue' => [], 'contra_revenue' => [], 'expenses' => []];
        $balanceSheet = ['assets' => [], 'liabilities' => [], 'equity' => []];
        $revenueTotal = '0.00';
        $contraRevenueTotal = '0.00';
        $expenseTotal = '0.00';
        $assetTotal = '0.00';
        $liabilityTotal = '0.00';
        $equityTotal = '0.00';

        foreach ($rows as $row) {
            $periodDebit = (string) $row['period_debit'];
            $periodCredit = (string) $row['period_credit'];
            $closingDebit = (string) $row['closing_debit'];
            $closingCredit = (string) $row['closing_credit'];
            $periodBalance = $row['normal_balance'] === 'credit'
                ? bcsub($periodCredit, $periodDebit, self::MONEY_SCALE)
                : bcsub($periodDebit, $periodCredit, self::MONEY_SCALE);
            $closingBalance = $row['normal_balance'] === 'credit'
                ? bcsub($closingCredit, $closingDebit, self::MONEY_SCALE)
                : bcsub($closingDebit, $closingCredit, self::MONEY_SCALE);

            $line = [
                'account_id' => (int) $row['account_id'],
                'code' => $row['code'],
                'name' => $row['name'],
                'amount' => $periodBalance,
                'closing_balance' => $closingBalance,
            ];

            switch ($row['account_type']) {
                case 'revenue':
                    $profitLoss['revenue'][] = $line;
                    $revenueTotal = bcadd($revenueTotal, $periodBalance, self::MONEY_SCALE);
                    break;
                case 'contra_revenue':
                    $profitLoss['contra_revenue'][] = $line;
                    $contraRevenueTotal = bcadd($contraRevenueTotal, $periodBalance, self::MONEY_SCALE);
                    break;
                case 'expense':
                    $profitLoss['expenses'][] = $line;
                    $expenseTotal = bcadd($expenseTotal, $periodBalance, self::MONEY_SCALE);
                    break;
                case 'asset':
                    $balanceSheet['assets'][] = $line;
                    $assetTotal = bcadd($assetTotal, $closingBalance, self::MONEY_SCALE);
                    break;
                case 'liability':
                    $balanceSheet['liabilities'][] = $line;
                    $liabilityTotal = bcadd($liabilityTotal, $closingBalance, self::MONEY_SCALE);
                    break;
                case 'equity':
                    $balanceSheet['equity'][] = $line;
                    $equityTotal = bcadd($equityTotal, $closingBalance, self::MONEY_SCALE);
                    break;
            }
        }

        $netRevenue = bcsub($revenueTotal, $contraRevenueTotal, self::MONEY_SCALE);
        $netIncome = bcsub($netRevenue, $expenseTotal, self::MONEY_SCALE);
        $equityIncludingCurrentEarnings = bcadd($equityTotal, $netIncome, self::MONEY_SCALE);
        $liabilitiesAndEquity = bcadd($liabilityTotal, $equityIncludingCurrentEarnings, self::MONEY_SCALE);

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'profit_loss' => [
                'revenue' => $profitLoss['revenue'],
                'contra_revenue' => $profitLoss['contra_revenue'],
                'expenses' => $profitLoss['expenses'],
                'revenue_total' => $revenueTotal,
                'contra_revenue_total' => $contraRevenueTotal,
                'net_revenue' => $netRevenue,
                'expense_total' => $expenseTotal,
                'net_income' => $netIncome,
            ],
            'balance_sheet' => [
                'assets' => $balanceSheet['assets'],
                'liabilities' => $balanceSheet['liabilities'],
                'equity' => $balanceSheet['equity'],
                'asset_total' => $assetTotal,
                'liability_total' => $liabilityTotal,
                'equity_total' => $equityTotal,
                'current_period_earnings' => $netIncome,
                'liabilities_and_equity_total' => $liabilitiesAndEquity,
                'balance_difference' => bcsub($assetTotal, $liabilitiesAndEquity, self::MONEY_SCALE),
            ],
        ];
    }

    /**
     * Returns opening and running balances for one account within a date range.
     */
    public function getGeneralLedger(int $accountId, string $dateFrom, string $dateTo, ?array $tenant = null): array
    {
        $tenant ??= $this->currentTenant();
        $this->assertDateRange($dateFrom, $dateTo);

        $account = $this->db->table('chart_of_accounts')
            ->where('id', $accountId)
            ->where('organization_id', $tenant['organization_id'])
            ->get()
            ->getRowArray();
        if (!$account) {
            throw DomainException::notFound('Akun buku besar tidak ditemukan pada organisasi aktif.');
        }

        $openingRow = $this->db->query(
            'SELECT COALESCE(SUM(jl.debit - jl.credit), 0) AS opening_balance
             FROM journal_lines jl
             INNER JOIN journal_entries je ON je.id = jl.journal_entry_id
             WHERE jl.account_id = ?
               AND jl.organization_id = ?
               AND jl.organization_unit_id = ?
               AND je.status = "posted"
               AND je.journal_date < ?',
            [$accountId, $tenant['organization_id'], $tenant['organization_unit_id'], $dateFrom]
        )->getRowArray();

        $openingBalance = bcadd((string) ($openingRow['opening_balance'] ?? '0'), '0', self::MONEY_SCALE);
        if ($account['normal_balance'] === 'credit') {
            $openingBalance = bcmul($openingBalance, '-1', self::MONEY_SCALE);
        }
        $runningBalance = $openingBalance;

        $items = $this->db->query(
            'SELECT je.journal_date, je.journal_number, je.description AS journal_description,
                    jl.line_number, jl.description, jl.debit, jl.credit,
                    jl.partner_type, jl.partner_id
             FROM journal_lines jl
             INNER JOIN journal_entries je ON je.id = jl.journal_entry_id
             WHERE jl.account_id = ?
               AND jl.organization_id = ?
               AND jl.organization_unit_id = ?
               AND je.status = "posted"
               AND je.journal_date BETWEEN ? AND ?
             ORDER BY je.journal_date, je.id, jl.line_number',
            [
                $accountId,
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                $dateFrom,
                $dateTo,
            ]
        )->getResultArray();

        foreach ($items as &$item) {
            $movement = bcsub((string) $item['debit'], (string) $item['credit'], self::MONEY_SCALE);
            if ($account['normal_balance'] === 'credit') {
                $movement = bcmul($movement, '-1', self::MONEY_SCALE);
            }
            $runningBalance = bcadd($runningBalance, $movement, self::MONEY_SCALE);
            $item['running_balance'] = $runningBalance;
        }
        unset($item);

        return [
            'account_id' => $accountId,
            'account_code' => $account['code'],
            'account_name' => $account['name'],
            'normal_balance' => $account['normal_balance'],
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'opening_balance' => $openingBalance,
            'closing_balance' => $runningBalance,
            'items' => $items,
        ];
    }

    private function postJournal(
        string $sourceType,
        int $sourceId,
        string $journalCode,
        string $sourceNumber,
        string $journalDate,
        string $description,
        array $lines,
        int $userId,
        array $tenant,
        ?int $reversedFromId = null
    ): int {
        $totalDebit = '0.00';
        $totalCredit = '0.00';
        $normalizedLines = [];

        foreach ($lines as $line) {
            $debit = $this->money($line['debit'] ?? '0');
            $credit = $this->money($line['credit'] ?? '0');
            if (
                bccomp($debit, '0.00', self::MONEY_SCALE) < 0
                || bccomp($credit, '0.00', self::MONEY_SCALE) < 0
                || (bccomp($debit, '0.00', self::MONEY_SCALE) > 0 && bccomp($credit, '0.00', self::MONEY_SCALE) > 0)
                || (bccomp($debit, '0.00', self::MONEY_SCALE) === 0 && bccomp($credit, '0.00', self::MONEY_SCALE) === 0)
            ) {
                throw DomainException::validation('Baris jurnal harus memiliki debit atau kredit positif, tidak keduanya.');
            }

            $this->assertPostingAccount((int) $line['account_id'], $tenant);
            $totalDebit = bcadd($totalDebit, $debit, self::MONEY_SCALE);
            $totalCredit = bcadd($totalCredit, $credit, self::MONEY_SCALE);
            $normalizedLines[] = [
                'account_id' => (int) $line['account_id'],
                'description' => $line['description'] ?? null,
                'debit' => $debit,
                'credit' => $credit,
                'partner_type' => $line['partner_type'] ?? null,
                'partner_id' => $line['partner_id'] ?? null,
            ];
        }

        if ($normalizedLines === [] || bccomp($totalDebit, $totalCredit, self::MONEY_SCALE) !== 0) {
            throw DomainException::conflict('Jurnal tidak seimbang. Total debit dan kredit harus sama.');
        }

        // An idempotent retry is accepted only when its accounting payload
        // is identical to the already-posted journal.
        $existing = $this->db->table('journal_entries')
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->where('journal_code', $journalCode)
            ->get()
            ->getRowArray();

        if ($existing) {
            $this->assertExistingJournalMatches(
                $existing,
                $journalDate,
                $description,
                $sourceNumber,
                $totalDebit,
                $totalCredit,
                $normalizedLines,
                $reversedFromId
            );
            return (int) $existing['id'];
        }

        // Serialize postings in the same organization/unit accounting
        // period. The source transaction must remain open while this lock is
        // held; recheck the unique source identity after acquiring the lock.
        $periodId = $this->lockOrCreatePeriod($journalDate, $tenant);

        // Locking read is a current read in InnoDB REPEATABLE READ, so a
        // transaction that waited on the period lock sees the competing
        // transaction's committed journal rather than its old snapshot.
        $existing = $this->db->query(
            'SELECT *
               FROM journal_entries
              WHERE organization_id = ?
                AND organization_unit_id = ?
                AND source_type = ?
                AND source_id = ?
                AND journal_code = ?
              LIMIT 1
              FOR UPDATE',
            [
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                $sourceType,
                $sourceId,
                $journalCode,
            ]
        )->getRowArray();

        if ($existing) {
            $this->assertExistingJournalMatches(
                $existing,
                $journalDate,
                $description,
                $sourceNumber,
                $totalDebit,
                $totalCredit,
                $normalizedLines,
                $reversedFromId
            );
            return (int) $existing['id'];
        }

        // The unique source-event key is the final concurrency guard. IGNORE
        // allows a losing concurrent insert to re-read and validate the winner
        // without marking the outer transaction as failed.
        $this->db->query(
            'INSERT IGNORE INTO journal_entries (
                organization_id, organization_unit_id, journal_number,
                journal_date, period_id, description, source_type, source_id,
                source_number, journal_code, status, total_debit, total_credit,
                reversed_from_id, posted_at, posted_by, created_at, created_by
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $tenant['organization_id'],
                $tenant['organization_unit_id'],
                'TMP-' . bin2hex(random_bytes(8)),
                $journalDate,
                $periodId,
                $description,
                $sourceType,
                $sourceId,
                $sourceNumber,
                $journalCode,
                'draft',
                $totalDebit,
                $totalCredit,
                $reversedFromId,
                date('Y-m-d H:i:s'),
                $userId,
                date('Y-m-d H:i:s'),
                $userId,
            ]
        );

        if ($this->db->affectedRows() === 0) {
            $existing = $this->db->query(
                'SELECT *
                   FROM journal_entries
                  WHERE organization_id = ?
                    AND organization_unit_id = ?
                    AND source_type = ?
                    AND source_id = ?
                    AND journal_code = ?
                  LIMIT 1
                  FOR UPDATE',
                [
                    $tenant['organization_id'],
                    $tenant['organization_unit_id'],
                    $sourceType,
                    $sourceId,
                    $journalCode,
                ]
            )->getRowArray();

            if (!$existing) {
                throw new RuntimeException('Journal tidak berhasil dibuat dan tidak ditemukan jurnal sumber yang sudah ada.');
            }

            $this->assertExistingJournalMatches(
                $existing,
                $journalDate,
                $description,
                $sourceNumber,
                $totalDebit,
                $totalCredit,
                $normalizedLines,
                $reversedFromId
            );
            return (int) $existing['id'];
        }

        $journalId = (int) $this->db->insertID();
        if ($journalId < 1) {
            throw new RuntimeException('Gagal membuat header jurnal.');
        }

        $journalNumber = sprintf('JRN-%s-%08d', str_replace('-', '', substr($journalDate, 0, 7)), $journalId);
        $this->db->table('journal_entries')
            ->where('id', $journalId)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->update(['journal_number' => $journalNumber]);

        foreach ($normalizedLines as $index => $line) {
            $this->db->table('journal_lines')->insert([
                'journal_entry_id' => $journalId,
                'organization_id' => $tenant['organization_id'],
                'organization_unit_id' => $tenant['organization_unit_id'],
                'line_number' => $index + 1,
                'account_id' => $line['account_id'],
                'description' => $line['description'],
                'debit' => $line['debit'],
                'credit' => $line['credit'],
                'partner_type' => $line['partner_type'],
                'partner_id' => $line['partner_id'],
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        // The database guard permits only the draft -> posted transition,
        // and validates that the completed lines match the journal totals.
        $this->db->table('journal_entries')
            ->where('id', $journalId)
            ->where('organization_id', $tenant['organization_id'])
            ->where('organization_unit_id', $tenant['organization_unit_id'])
            ->where('status', 'draft')
            ->update(['status' => 'posted']);

        if ($this->db->transStatus() === false) {
            throw new RuntimeException('Gagal menyimpan jurnal akuntansi.');
        }

        return $journalId;
    }

    /**
     * Prevent a retry with the same source identity from silently accepting
     * a changed accounting payload.
     */
    private function assertExistingJournalMatches(
        array $existing,
        string $journalDate,
        string $description,
        string $sourceNumber,
        string $totalDebit,
        string $totalCredit,
        array $expectedLines,
        ?int $reversedFromId
    ): void {
        $headerMatches =
            $existing['status'] === 'posted'
            && $existing['journal_date'] === substr($journalDate, 0, 10)
            && $existing['description'] === $description
            && $existing['source_number'] === $sourceNumber
            && bccomp((string) $existing['total_debit'], $totalDebit, self::MONEY_SCALE) === 0
            && bccomp((string) $existing['total_credit'], $totalCredit, self::MONEY_SCALE) === 0
            && (int) ($existing['reversed_from_id'] ?? 0) === (int) ($reversedFromId ?? 0);

        // Use a locking/current read so a retry that waited on a competing
        // transaction sees its committed lines even under REPEATABLE READ.
        $actualLines = $this->db->query(
            'SELECT *
               FROM journal_lines
              WHERE journal_entry_id = ?
                AND organization_id = ?
                AND organization_unit_id = ?
              ORDER BY line_number ASC
              FOR UPDATE',
            [
                (int) $existing['id'],
                (int) $existing['organization_id'],
                (int) $existing['organization_unit_id'],
            ]
        )->getResultArray();

        if (!$headerMatches || count($actualLines) !== count($expectedLines)) {
            throw DomainException::conflict('Identitas jurnal sudah digunakan dengan payload berbeda. Jurnal lama tidak diubah.');
        }

        foreach ($expectedLines as $index => $expected) {
            $actual = $actualLines[$index];
            if (
                (int) $actual['account_id'] !== (int) $expected['account_id']
                || bccomp((string) $actual['debit'], (string) $expected['debit'], self::MONEY_SCALE) !== 0
                || bccomp((string) $actual['credit'], (string) $expected['credit'], self::MONEY_SCALE) !== 0
                || (string) ($actual['description'] ?? '') !== (string) ($expected['description'] ?? '')
                || (string) ($actual['partner_type'] ?? '') !== (string) ($expected['partner_type'] ?? '')
                || (int) ($actual['partner_id'] ?? 0) !== (int) ($expected['partner_id'] ?? 0)
            ) {
                throw DomainException::conflict('Identitas jurnal sudah digunakan dengan payload berbeda. Jurnal lama tidak diubah.');
            }
        }
    }

    private function lockOrCreatePeriod(string $date, array $tenant): int
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));
        if (!$parsed || $parsed->format('Y-m-d') !== substr($date, 0, 10)) {
            throw DomainException::validation('Tanggal jurnal tidak valid.');
        }

        $year = (int) $parsed->format('Y');
        $month = (int) $parsed->format('m');
        $start = $parsed->modify('first day of this month')->format('Y-m-d');
        $end = $parsed->modify('last day of this month')->format('Y-m-d');

        $this->db->query(
            'INSERT IGNORE INTO accounting_periods
                (organization_id, organization_unit_id, period_year, period_month, start_date, end_date, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, "open", NOW(), NOW())',
            [$tenant['organization_id'], $tenant['organization_unit_id'], $year, $month, $start, $end]
        );

        $period = $this->db->query(
            'SELECT id, status FROM accounting_periods
             WHERE organization_id = ? AND organization_unit_id = ?
               AND period_year = ? AND period_month = ?
             FOR UPDATE',
            [$tenant['organization_id'], $tenant['organization_unit_id'], $year, $month]
        )->getRowArray();

        if (!$period || $period['status'] !== 'open') {
            throw DomainException::conflict('Periode akuntansi tidak tersedia atau sudah ditutup.');
        }

        return (int) $period['id'];
    }

    private function accountId(string $mappingKey, array $tenant): int
    {
        $row = $this->db->query(
            'SELECT m.account_id, a.account_type, a.normal_balance, a.is_active, a.allow_posting
             FROM accounting_account_mappings m
             INNER JOIN chart_of_accounts a
                ON a.id = m.account_id AND a.organization_id = m.organization_id
             WHERE m.organization_id = ? AND m.organization_unit_id IN (0, ?)
               AND m.mapping_key = ?
             ORDER BY m.organization_unit_id DESC
             LIMIT 1',
            [$tenant['organization_id'], $tenant['organization_unit_id'], $mappingKey]
        )->getRowArray();

        if (!$row) {
            throw DomainException::conflict('Pemetaan akun belum tersedia: ' . $mappingKey . '. Atur pemetaan pada modul Accounting.');
        }

        $expected = $this->mappingAccountRule($mappingKey);
        if (
            (int) $row['is_active'] !== 1
            || (int) $row['allow_posting'] !== 1
            || $row['account_type'] !== $expected['account_type']
            || $row['normal_balance'] !== $expected['normal_balance']
        ) {
            throw DomainException::conflict('Pemetaan akun ' . $mappingKey . ' tidak valid atau akun tidak dapat menerima posting. Periksa konfigurasi Accounting.');
        }

        return (int) $row['account_id'];
    }

    private function assertPostingAccount(int $accountId, array $tenant): void
    {
        $account = $this->db->table('chart_of_accounts a')
            ->select('a.id, a.account_type, a.normal_balance, at.code AS master_account_type, at.normal_balance AS master_normal_balance')
            ->join('account_types at', 'at.id = a.account_type_id', 'inner')
            ->where('a.id', $accountId)
            ->where('a.organization_id', $tenant['organization_id'])
            ->where('a.is_active', 1)
            ->where('a.allow_posting', 1)
            ->get()
            ->getRowArray();

        if (!$account) {
            throw DomainException::validation('Akun jurnal tidak aktif, tidak dapat menerima posting, atau bukan milik organisasi aktif.');
        }

        if (
            $account['account_type'] !== $account['master_account_type']
            || $account['normal_balance'] !== $account['master_normal_balance']
        ) {
            throw DomainException::validation('Kelompok dan saldo normal akun jurnal tidak konsisten dengan master tipe akun.');
        }
    }

    private function line(
        int $accountId,
        string $debit,
        string $credit,
        string $description,
        ?string $partnerType = null,
        ?int $partnerId = null
    ): array {
        return [
            'account_id' => $accountId,
            'debit' => $debit,
            'credit' => $credit,
            'description' => $description,
            'partner_type' => $partnerType,
            'partner_id' => $partnerId,
        ];
    }

    private function money(mixed $value): string
    {
        if (!is_numeric($value) || !is_finite((float) $value)) {
            throw DomainException::validation('Nilai akuntansi harus berupa angka yang valid.');
        }

        $raw = trim((string) $value);
        if (preg_match('/^([+-]?)(\\d*)(?:\\.(\\d+))?$/', $raw, $matches) !== 1) {
            $raw = sprintf('%.8F', (float) $value);
            preg_match('/^([+-]?)(\\d*)(?:\\.(\\d+))?$/', $raw, $matches);
        }

        $negative = ($matches[1] ?? '') === '-';
        $whole = ($matches[2] ?? '') !== '' ? $matches[2] : '0';
        $fraction = $matches[3] ?? '';
        $cents = str_pad(substr($fraction, 0, self::MONEY_SCALE), self::MONEY_SCALE, '0');
        $rounded = bcadd($whole . '.' . $cents, '0', self::MONEY_SCALE);

        if (isset($fraction[self::MONEY_SCALE]) && (int) $fraction[self::MONEY_SCALE] >= 5) {
            $rounded = bcadd($rounded, '0.01', self::MONEY_SCALE);
        }

        if ($negative && bccomp($rounded, '0.00', self::MONEY_SCALE) !== 0) {
            return bcmul($rounded, '-1', self::MONEY_SCALE);
        }

        return $rounded;
    }

    /**
     * The mapping contract follows the actual debit/credit role used by
     * the posting methods. Purchase price variance may be credited for a
     * favorable variance, but its account remains an expense account.
     *
     * @return array{account_type:string,normal_balance:string}
     */
    private function mappingAccountRule(string $key): array
    {
        if (str_starts_with($key, 'cash_account:')) {
            return ['account_type' => 'asset', 'normal_balance' => 'debit'];
        }

        $rules = [
            'inventory_asset' => ['account_type' => 'asset', 'normal_balance' => 'debit'],
            'grni' => ['account_type' => 'liability', 'normal_balance' => 'credit'],
            'accounts_payable' => ['account_type' => 'liability', 'normal_balance' => 'credit'],
            'supplier_advance' => ['account_type' => 'asset', 'normal_balance' => 'debit'],
            'supplier_return_receivable' => ['account_type' => 'asset', 'normal_balance' => 'debit'],
            'customer_advance' => ['account_type' => 'liability', 'normal_balance' => 'credit'],
            'input_tax' => ['account_type' => 'asset', 'normal_balance' => 'debit'],
            'purchase_price_variance' => ['account_type' => 'expense', 'normal_balance' => 'debit'],
            'purchase_expense' => ['account_type' => 'expense', 'normal_balance' => 'debit'],
            'purchase_other_charges' => ['account_type' => 'expense', 'normal_balance' => 'debit'],
            'operating_expense' => ['account_type' => 'expense', 'normal_balance' => 'debit'],
            'accounts_receivable' => ['account_type' => 'asset', 'normal_balance' => 'debit'],
            'sales_revenue' => ['account_type' => 'revenue', 'normal_balance' => 'credit'],
            'stock_adjustment_gain' => ['account_type' => 'revenue', 'normal_balance' => 'credit'],
            'output_tax' => ['account_type' => 'liability', 'normal_balance' => 'credit'],
            'cogs' => ['account_type' => 'expense', 'normal_balance' => 'debit'],
            'stock_adjustment_loss' => ['account_type' => 'expense', 'normal_balance' => 'debit'],
        ];

        if (!isset($rules[$key])) {
            throw DomainException::validation('Jenis mapping akun tidak dikenal: ' . $key);
        }

        return $rules[$key];
    }

    private function isAllowedMappingKey(string $key): bool
    {
        return in_array($key, [
            'inventory_asset',
            'grni',
            'accounts_payable',
            'supplier_advance',
            'supplier_return_receivable',
            'customer_advance',
            'input_tax',
            'purchase_price_variance',
            'purchase_expense',
            'purchase_other_charges',
            'operating_expense',
            'accounts_receivable',
            'sales_revenue',
            'stock_adjustment_gain',
            'output_tax',
            'cogs',
            'stock_adjustment_loss',
        ], true) || preg_match('/^cash_account:[a-z0-9_-]{1,40}$/', $key) === 1;
    }
}
