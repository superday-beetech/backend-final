<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;

final class AddFinancePermissions extends Migration
{
    private const PERMISSIONS = [
        ['finance.supplier_payments.view', 'Melihat pembayaran supplier.'],
        ['finance.customer_payments.view', 'Melihat pembayaran pelanggan.'],
        ['finance.expenses.view', 'Melihat pengeluaran operasional.'],
        ['finance.cash_transactions.view', 'Melihat transaksi kas.'],
        ['finance.outstandings.view', 'Melihat sisa tagihan.'],
        ['finance.supplier_payments.create', 'Mencatat pembayaran supplier.'],
        ['finance.customer_payments.create', 'Mencatat pembayaran pelanggan.'],
        ['finance.expenses.create', 'Mencatat pengeluaran operasional.'],
        ['finance.reports.export', 'Mengekspor laporan Finance.'],
    ];

    private const ROUTES = [
        ['supplierPayments', 'finance.supplier_payments.view'],
        ['customerPayments', 'finance.customer_payments.view'],
        ['expenses', 'finance.expenses.view'],
        ['cashTransactions', 'finance.cash_transactions.view'],
        ['outstandings', 'finance.outstandings.view'],
        ['createSupplierPayments', 'finance.supplier_payments.create'],
        ['createCustomerPayments', 'finance.customer_payments.create'],
        ['createExpenses', 'finance.expenses.create'],
        ['supplierPaymentsExportCsv', 'finance.reports.export'],
        ['supplierPaymentsExportExcel', 'finance.reports.export'],
        ['supplierPaymentsExportPdf', 'finance.reports.export'],
        ['customerPaymentsExportCsv', 'finance.reports.export'],
        ['customerPaymentsExportExcel', 'finance.reports.export'],
        ['customerPaymentsExportPdf', 'finance.reports.export'],
        ['expensesExportCsv', 'finance.reports.export'],
        ['expensesExportExcel', 'finance.reports.export'],
        ['expensesExportPdf', 'finance.reports.export'],
        ['cashTransactionsExportCsv', 'finance.reports.export'],
        ['cashTransactionsExportExcel', 'finance.reports.export'],
        ['cashTransactionsExportPdf', 'finance.reports.export'],
    ];

    public function up(): void
    {
        $db = Database::connect();

        foreach (self::PERMISSIONS as [$name, $description]) {
            $db->query(
                'INSERT INTO auth_permissions (name, description, created_at, updated_at)
                 VALUES (?, ?, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE description = VALUES(description), updated_at = NOW()',
                [$name, $description]
            );
        }

        foreach (self::ROUTES as [$method, $permission]) {
            $db->query(
                'INSERT INTO route_registry_permissions (route_id, permission, created_at, updated_at)
                 SELECT rr.id, ?, NOW(), NOW()
                   FROM route_registry rr
                  WHERE rr.module = ?
                    AND rr.controller = ?
                    AND rr.method = ?
                    AND NOT EXISTS (
                        SELECT 1
                          FROM route_registry_permissions existing
                         WHERE existing.route_id = rr.id
                           AND existing.permission = ?
                    )',
                [$permission, 'Finance', 'FinanceApiController', $method, $permission]
            );
        }
    }

    public function down(): void
    {
        // Permission rows are retained because user/group assignments may
        // already reference them. Route mappings are safe to remove only for
        // FinanceApiController entries.
        $db = Database::connect();
        foreach (self::ROUTES as [$method, $permission]) {
            $db->query(
                'DELETE rrp FROM route_registry_permissions rrp
                 INNER JOIN route_registry rr ON rr.id = rrp.route_id
                 WHERE rr.module = ?
                   AND rr.controller = ?
                   AND rr.method = ?
                   AND rrp.permission = ?',
                ['Finance', 'FinanceApiController', $method, $permission]
            );
        }
    }
}
