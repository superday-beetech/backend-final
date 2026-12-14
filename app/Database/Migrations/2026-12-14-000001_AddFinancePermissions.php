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
            $existing = $db->table('auth_permissions')
                ->select('id')
                ->where('name', $name)
                ->get()
                ->getRowArray();

            if ($existing) {
                $db->table('auth_permissions')
                    ->where('id', (int) $existing['id'])
                    ->update([
                        'description' => $description,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                continue;
            }

            $maxId = $db->table('auth_permissions')
                ->selectMax('id', 'max_id')
                ->get()
                ->getRowArray();

            $db->table('auth_permissions')->insert([
                'id' => (int) ($maxId['max_id'] ?? 0) + 1,
                'name' => $name,
                'description' => $description,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }

        foreach (self::ROUTES as [$method, $permission]) {
            $routes = $db->table('route_registry')
                ->select('id')
                ->where('module', 'Finance')
                ->where('controller', 'FinanceApiController')
                ->where('method', $method)
                ->get()
                ->getResultArray();

            foreach ($routes as $route) {
                $routeId = (int) $route['id'];
                $exists = $db->table('route_registry_permissions')
                    ->where('route_id', $routeId)
                    ->where('permission', $permission)
                    ->countAllResults() > 0;

                if ($exists) {
                    continue;
                }

                $maxId = $db->table('route_registry_permissions')
                    ->selectMax('id', 'max_id')
                    ->get()
                    ->getRowArray();

                $db->table('route_registry_permissions')->insert([
                    'id' => (int) ($maxId['max_id'] ?? 0) + 1,
                    'route_id' => $routeId,
                    'permission' => $permission,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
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
