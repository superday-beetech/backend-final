diff --git a/modules/Accounting/Services/AccountingService.php b/modules/Accounting/Services/AccountingService.php
index 85898b6..dabeeda 100644
--- a/modules/Accounting/Services/AccountingService.php
+++ b/modules/Accounting/Services/AccountingService.php
@@ -997,6 +997,57 @@ final class AccountingService
      * Recognize a supplier return as a receivable/credit-note claim while
      * reducing the inventory value at the original receipt cost.
      */
+    /** Jurnal retur: balik GRNI, kurangi utang, sisanya piutang; selisih ke price variance. */
+    public function postPurchaseReturnSettlement(
+        int $returnId,
+        string $returnNumber,
+        string $returnDate,
+        int $supplierId,
+        string $inventoryCost,
+        array $split,
+        int $userId,
+        array $tenant
+    ): int {
+        $this->ensureDefaultSetup($tenant);
+        $lines = [];
+        $add = function (string $key, string $debit, string $credit, string $memo, bool $partner = false) use (&$lines, $tenant, $supplierId): void {
+            if (bccomp($debit, '0.00', 2) === 0 && bccomp($credit, '0.00', 2) === 0) {
+                return;
+            }
+            $lines[] = $partner
+                ? $this->line($this->accountId($key, $tenant), $debit, $credit, $memo, 'supplier', $supplierId)
+                : $this->line($this->accountId($key, $tenant), $debit, $credit, $memo);
+        };
+        $inventoryCost = $this->money($inventoryCost);
+        $add('grni', $split['grni'], '0.00', 'Pembalikan akrual barang belum ditagih');
+        $add('accounts_payable', $split['payable'], '0.00', 'Nota kredit retur mengurangi utang', true);
+        $add('supplier_return_receivable', $split['receivable'], '0.00', 'Piutang retur ke supplier', true);
+        $add('inventory_asset', '0.00', $inventoryCost, 'Persediaan keluar karena retur');
+        $add('input_tax', '0.00', $split['tax'], 'Pembalikan pajak masukan');
+        $variance = bcsub(
+            bcadd(bcadd($split['grni'], $split['payable'], 2), $split['receivable'], 2),
+            bcadd($inventoryCost, $split['tax'], 2),
+            2
+        );
+        if (bccomp($variance, '0.00', 2) > 0) {
+            $add('purchase_price_variance', '0.00', $variance, 'Selisih nilai retur');
+        } else {
+            $add('purchase_price_variance', bcmul($variance, '-1', 2), '0.00', 'Selisih nilai retur');
+        }
+
+        return $this->postJournal(
+            'purchase_return',
+            $returnId,
+            'purchase_return_post',
+            $returnNumber,
+            $returnDate,
+            'Retur pembelian ' . $returnNumber,
+            $lines,
+            $userId,
+            $tenant
+        );
+    }
+
     public function postPurchaseReturn(
         int $returnId,
         string $returnNumber,
diff --git a/modules/Core/Database/Migrations/2026-12-23-000001_CreatePurchaseReturnCredits.php b/modules/Core/Database/Migrations/2026-12-23-000001_CreatePurchaseReturnCredits.php
new file mode 100644
index 0000000..b9f6587
--- /dev/null
+++ b/modules/Core/Database/Migrations/2026-12-23-000001_CreatePurchaseReturnCredits.php
@@ -0,0 +1,43 @@
+<?php
+
+declare(strict_types=1);
+
+namespace Modules\Core\Database\Migrations;
+
+use CodeIgniter\Database\Migration;
+use Config\Database;
+
+class CreatePurchaseReturnCredits extends Migration
+{
+    public function up(): void
+    {
+        $apps = Database::connect('apps');
+
+        $apps->query('ALTER TABLE purchase_return_items
+            ADD COLUMN uninvoiced_quantity_base DECIMAL(18,3) NULL AFTER quantity');
+
+        $apps->query('CREATE TABLE purchase_return_credits (
+            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
+            purchase_return_id BIGINT UNSIGNED NOT NULL,
+            purchase_invoice_id BIGINT UNSIGNED NOT NULL,
+            goods_receipt_item_id BIGINT UNSIGNED NOT NULL,
+            quantity_base DECIMAL(18,3) NOT NULL,
+            credit_amount DECIMAL(18,2) NOT NULL,
+            applied_amount DECIMAL(18,2) NOT NULL,
+            organization_id BIGINT UNSIGNED NOT NULL,
+            organization_unit_id BIGINT UNSIGNED NOT NULL,
+            created_by BIGINT UNSIGNED NULL,
+            created_at DATETIME NOT NULL,
+            KEY idx_prc_invoice (purchase_invoice_id),
+            KEY idx_prc_gr_item (goods_receipt_item_id),
+            KEY idx_prc_return (purchase_return_id)
+        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
+    }
+
+    public function down(): void
+    {
+        $apps = Database::connect('apps');
+        $apps->query('DROP TABLE purchase_return_credits');
+        $apps->query('ALTER TABLE purchase_return_items DROP COLUMN uninvoiced_quantity_base');
+    }
+}
diff --git a/modules/Finance/Services/FinanceService.php b/modules/Finance/Services/FinanceService.php
index 35f45b5..66bcf02 100644
--- a/modules/Finance/Services/FinanceService.php
+++ b/modules/Finance/Services/FinanceService.php
@@ -255,6 +255,11 @@ class FinanceService
                 )->getRowArray();
                 $previouslyAllocated = bcadd((string) ($allocatedRow['total'] ?? '0'), '0', 2);
                 $outstanding = bcsub((string) $invoice['total_amount'], $previouslyAllocated, 2);
+                $credit = $this->db->query(
+                    'SELECT COALESCE(SUM(applied_amount), 0) AS total FROM purchase_return_credits WHERE purchase_invoice_id = ?',
+                    [$invoiceId]
+                )->getRowArray();
+                $outstanding = bcsub($outstanding, (string) ($credit['total'] ?? '0'), 2);
                 if (bccomp($outstanding, '0.00', 2) <= 0) {
                     throw new RuntimeException("Invoice {$invoice['invoice_number']} sudah lunas.");
                 }
@@ -429,6 +434,11 @@ class FinanceService
             )->getRowArray();
             $allocated = bcadd((string) ($allocatedRow['total'] ?? '0'), '0', 2);
             $outstanding = bcsub((string) $invoice['total_amount'], $allocated, 2);
+            $credit = $this->db->query(
+                'SELECT COALESCE(SUM(applied_amount), 0) AS total FROM purchase_return_credits WHERE purchase_invoice_id = ?',
+                [$invoiceId]
+            )->getRowArray();
+            $outstanding = bcsub($outstanding, (string) ($credit['total'] ?? '0'), 2);
             if (bccomp($outstanding, '0.00', 2) <= 0) {
                 throw new RuntimeException('Invoice sudah lunas.');
             }
@@ -1127,7 +1137,25 @@ class FinanceService
             ]
         )->getRowArray();
 
-        return round((float) ($row['payable_amount'] ?? 0), 2);
+        $returned = $this->db->query(
+            "SELECT
+               (SELECT COALESCE(SUM(pri.uninvoiced_quantity_base * gri.unit_cost / gri.conversion_factor), 0)
+                  FROM purchase_return_items pri
+                  INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id AND pr.status = 'posted'
+                  INNER JOIN goods_receipt_items gri ON gri.id = pri.goods_receipt_item_id
+                  INNER JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id
+                 WHERE gr.purchase_order_id = ? AND gr.organization_id = ? AND gr.organization_unit_id = ?)
+             + (SELECT COALESCE(SUM(prc.applied_amount), 0)
+                  FROM purchase_return_credits prc
+                  INNER JOIN purchase_invoices pi ON pi.id = prc.purchase_invoice_id
+                 WHERE pi.purchase_order_id = ? AND pi.organization_id = ? AND pi.organization_unit_id = ?) AS total",
+            [
+                $purchaseOrderId, $tenant['organization_id'], $tenant['organization_unit_id'],
+                $purchaseOrderId, $tenant['organization_id'], $tenant['organization_unit_id'],
+            ]
+        )->getRowArray();
+
+        return round((float) ($row['payable_amount'] ?? 0) - (float) ($returned['total'] ?? 0), 2);
     }
 
     /**
diff --git a/modules/Inventory/Services/Receipt/GoodsReceiptPostingService.php b/modules/Inventory/Services/Receipt/GoodsReceiptPostingService.php
index 6d2beb4..30c8f68 100644
--- a/modules/Inventory/Services/Receipt/GoodsReceiptPostingService.php
+++ b/modules/Inventory/Services/Receipt/GoodsReceiptPostingService.php
@@ -63,6 +63,7 @@ class GoodsReceiptPostingService
                 ->where('id', $receiptId)
                 ->where('organization_id', $tenant['organization_id'])
                 ->where('organization_unit_id', $tenant['organization_unit_id'])
+                ->where('deleted_at', null)
                 ->get()
                 ->getRowArray();
 
@@ -83,6 +84,7 @@ class GoodsReceiptPostingService
             $purchaseOrder = $this->db->query(
                 'SELECT * FROM purchase_orders
                  WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
+                   AND deleted_at IS NULL
                  FOR UPDATE',
                 [$purchaseOrderId, $tenant['organization_id'], $tenant['organization_unit_id']]
             )->getRowArray();
@@ -108,6 +110,7 @@ class GoodsReceiptPostingService
             $receipt = $this->db->query(
                 'SELECT * FROM goods_receipts
                  WHERE id = ? AND organization_id = ? AND organization_unit_id = ?
+                   AND deleted_at IS NULL
                  FOR UPDATE',
                 [$receiptId, $tenant['organization_id'], $tenant['organization_unit_id']]
             )->getRowArray();
diff --git a/modules/Procurement/Controllers/API/V1/PurchaseApiController.php b/modules/Procurement/Controllers/API/V1/PurchaseApiController.php
index e349f87..0ab31fc 100644
--- a/modules/Procurement/Controllers/API/V1/PurchaseApiController.php
+++ b/modules/Procurement/Controllers/API/V1/PurchaseApiController.php
@@ -541,7 +541,7 @@ class PurchaseApiController extends ApiController
                            WHERE poi.purchase_order_id = po.id AND pi.organization_id = po.organization_id
                              AND pi.organization_unit_id = po.organization_unit_id
                              AND pi.status = 'posted' AND pi.deleted_at IS NULL), 0) AS paid_amount,
-                       COALESCE((SELECT SUM(GREATEST(pi.total_amount -
+                       COALESCE((SELECT SUM(GREATEST(pi.total_amount - (SELECT COALESCE(SUM(prc.applied_amount),0) FROM purchase_return_credits prc WHERE prc.purchase_invoice_id = pi.id) -
                            (SELECT COALESCE(SUM(spa.allocated_amount), 0)
                             FROM supplier_payment_allocations spa
                             WHERE spa.purchase_invoice_id = pi.id
@@ -551,7 +551,11 @@ class PurchaseApiController extends ApiController
                            WHERE pi.purchase_order_id = po.id AND pi.organization_id = po.organization_id
                              AND pi.organization_unit_id = po.organization_unit_id
                              AND pi.status = 'posted' AND pi.deleted_at IS NULL
-                             AND pi.due_date IS NOT NULL AND pi.due_date < CURRENT_DATE()), 0) AS overdue_amount
+                             AND pi.due_date IS NOT NULL AND pi.due_date < CURRENT_DATE()), 0) AS overdue_amount,
+                       COALESCE((SELECT SUM(prc.applied_amount) FROM purchase_return_credits prc
+                           INNER JOIN purchase_invoices pi ON pi.id = prc.purchase_invoice_id
+                           WHERE pi.purchase_order_id = po.id AND pi.organization_id = po.organization_id
+                             AND pi.organization_unit_id = po.organization_unit_id), 0) AS return_credit_amount
                 FROM purchase_orders po
                 INNER JOIN suppliers s ON s.id = po.supplier_id AND s.organization_id = po.organization_id
                 WHERE {$where}";
@@ -627,8 +631,9 @@ class PurchaseApiController extends ApiController
                 $orderPaid = bccomp((string) $order['paid_amount'], (string) $order['invoiced_amount'], 2) > 0
                     ? (string) $order['invoiced_amount'] : (string) $order['paid_amount'];
                 $order['paid_amount'] = $orderPaid;
-                $order['outstanding_amount'] = bccomp((string) $order['invoiced_amount'], $orderPaid, 2) > 0
-                    ? bcsub((string) $order['invoiced_amount'], $orderPaid, 2) : '0.00';
+                $net = bcsub((string) $order['invoiced_amount'], (string) $order['return_credit_amount'], 2);
+                $order['outstanding_amount'] = bccomp($net, $orderPaid, 2) > 0
+                    ? bcsub($net, $orderPaid, 2) : '0.00';
                 $order['unbilled_received_amount'] = bccomp((string) $order['received_amount'], (string) $order['invoiced_amount'], 2) > 0
                     ? bcsub((string) $order['received_amount'], (string) $order['invoiced_amount'], 2) : '0.00';
                 $order['payments'] = $this->db->query(
@@ -670,7 +675,7 @@ class PurchaseApiController extends ApiController
                         COALESCE(SUM(m.invoiced_amount), 0) AS invoiced_amount,
                         COALESCE(SUM(GREATEST(m.received_amount - m.invoiced_amount, 0)), 0) AS unbilled_received_amount,
                         COALESCE(SUM(m.paid_amount), 0) AS paid_amount,
-                        COALESCE(SUM(GREATEST(m.invoiced_amount - m.paid_amount, 0)), 0) AS outstanding_amount,
+                        COALESCE(SUM(GREATEST(m.invoiced_amount - m.return_credit_amount - m.paid_amount, 0)), 0) AS outstanding_amount,
                         COALESCE(SUM(m.overdue_amount), 0) AS overdue_amount
                  FROM ({$baseSql}) m",
                 $params
@@ -688,12 +693,13 @@ class PurchaseApiController extends ApiController
                 $invoiced = (string) $row['invoiced_amount'];
                 $paid = bccomp((string) $row['paid_amount'], $invoiced, 2) > 0 ? $invoiced : (string) $row['paid_amount'];
                 $row['paid_amount'] = $paid;
-                $row['outstanding_amount'] = bccomp($invoiced, $paid, 2) > 0 ? bcsub($invoiced, $paid, 2) : '0.00';
+                $net = bcsub($invoiced, (string) $row['return_credit_amount'], 2);
+                $row['outstanding_amount'] = bccomp($net, $paid, 2) > 0 ? bcsub($net, $paid, 2) : '0.00';
                 $row['unbilled_received_amount'] = bccomp((string) $row['received_amount'], $invoiced, 2) > 0
                     ? bcsub((string) $row['received_amount'], $invoiced, 2) : '0.00';
                 $row['payment_status'] = bccomp($invoiced, '0.00', 2) <= 0
                     ? (bccomp((string) $row['received_amount'], '0.00', 2) > 0 ? 'not_invoiced' : 'not_received')
-                    : (bccomp($paid, '0.00', 2) <= 0 ? 'unpaid' : (bccomp($paid, $invoiced, 2) >= 0 ? 'paid' : 'partial'));
+                    : (bccomp($paid, $net, 2) >= 0 ? 'paid' : (bccomp($paid, '0.00', 2) <= 0 ? 'unpaid' : 'partial'));
             }
             unset($row);
 
diff --git a/modules/Procurement/Services/ProcurementService.php b/modules/Procurement/Services/ProcurementService.php
index 0999ce0..1663fcc 100644
--- a/modules/Procurement/Services/ProcurementService.php
+++ b/modules/Procurement/Services/ProcurementService.php
@@ -1072,7 +1072,13 @@ class ProcurementService
                     'unit_id'                => (int) $poItem['unit_id'],
                     'conversion_factor'      => $conversionFactor,
                     'quantity_received'      => $quantityReceived,
-                    'unit_cost'              => $poItem['unit_cost'],
+                    // Harga bersih: diskon baris + porsi diskon header PO.
+                    'unit_cost'              => \Modules\Procurement\Support\NetUnitCost::of(
+                        (string) $poItem['subtotal'],
+                        (string) $poItem['quantity'],
+                        (string) $order['subtotal'],
+                        (string) $order['discount_amount']
+                    ),
                     'notes'                  => $item['notes'] ?? null,
                 ];
             }
diff --git a/modules/Procurement/Services/PurchaseInvoiceService.php b/modules/Procurement/Services/PurchaseInvoiceService.php
index 4b80921..356bc47 100644
--- a/modules/Procurement/Services/PurchaseInvoiceService.php
+++ b/modules/Procurement/Services/PurchaseInvoiceService.php
@@ -63,7 +63,8 @@ final class PurchaseInvoiceService
         $builder = $this->db->table('purchase_invoices pi')
             ->select("pi.*, s.name AS supplier_name,
                 (SELECT COALESCE(SUM(spa.allocated_amount),0) FROM supplier_payment_allocations spa WHERE spa.purchase_invoice_id = pi.id) AS allocated_payment_amount,
-                (pi.total_amount - (SELECT COALESCE(SUM(spa2.allocated_amount),0) FROM supplier_payment_allocations spa2 WHERE spa2.purchase_invoice_id = pi.id)) AS outstanding_amount")
+                (pi.total_amount - (SELECT COALESCE(SUM(spa2.allocated_amount),0) FROM supplier_payment_allocations spa2 WHERE spa2.purchase_invoice_id = pi.id) - (SELECT COALESCE(SUM(prc.applied_amount),0) FROM purchase_return_credits prc WHERE prc.purchase_invoice_id = pi.id)) AS outstanding_amount,
+                (SELECT COALESCE(SUM(prc.applied_amount),0) FROM purchase_return_credits prc WHERE prc.purchase_invoice_id = pi.id) AS return_credit_amount")
             ->join('suppliers s', 's.id = pi.supplier_id AND s.organization_id = pi.organization_id', 'inner', false)
             ->where('pi.organization_id', $tenant['organization_id'])
             ->where('pi.organization_unit_id', $tenant['organization_unit_id'])
@@ -119,7 +120,9 @@ final class PurchaseInvoiceService
                         gri.conversion_factor, gri.quantity_base, gri.unit_cost,
                         p.sku, p.name AS product_name, u.name AS unit_name,
                         COALESCE(SUM(CASE WHEN pi.status <> 'void' THEN pira.quantity_base_allocated ELSE 0 END), 0) AS billed_quantity_base,
-                        GREATEST(gri.quantity_base - COALESCE(SUM(CASE WHEN pi.status <> 'void' THEN pira.quantity_base_allocated ELSE 0 END), 0), 0) AS remaining_quantity_base
+                        GREATEST(gri.quantity_base - COALESCE(SUM(CASE WHEN pi.status <> 'void' THEN pira.quantity_base_allocated ELSE 0 END), 0) - (SELECT COALESCE(SUM(pri.uninvoiced_quantity_base),0) FROM purchase_return_items pri
+                           INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
+                           WHERE pri.goods_receipt_item_id = gri.id AND pr.status = 'posted'), 0) AS remaining_quantity_base
                  FROM goods_receipt_items gri
                  INNER JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id
                  LEFT JOIN products p ON p.id = gri.product_id
@@ -182,7 +185,12 @@ final class PurchaseInvoiceService
             ->selectSum('allocated_amount', 'paid_amount')->where('purchase_invoice_id', $invoiceId)
             ->get()->getRowArray();
         $invoice['allocated_payment_amount'] = (string) ($paid['paid_amount'] ?? '0.00');
-        $invoice['outstanding_amount'] = bcsub((string) $invoice['total_amount'], $invoice['allocated_payment_amount'], 2);
+        $invoice['return_credit_amount'] = $this->returnCredit($invoiceId);
+        $invoice['outstanding_amount'] = bcsub(
+            bcsub((string) $invoice['total_amount'], $invoice['allocated_payment_amount'], 2),
+            $invoice['return_credit_amount'],
+            2
+        );
         return $invoice;
     }
 
@@ -819,12 +827,12 @@ final class PurchaseInvoiceService
             }
 
             $lineTaxRow = $this->db->query(
+                // Tenant sudah diverifikasi lewat header invoice (findInvoice FOR UPDATE).
+                // Tabel purchase_invoice_items tidak punya kolom organization_*.
                 'SELECT COALESCE(SUM(tax_amount), 0) AS total_line_tax
                  FROM purchase_invoice_items
-                 WHERE purchase_invoice_id = ?
-                   AND organization_id = ?
-                   AND organization_unit_id = ?',
-                [$invoiceId, $tenant['organization_id'], $tenant['organization_unit_id']]
+                 WHERE purchase_invoice_id = ?',
+                [$invoiceId]
             )->getRowArray();
             $totalTaxAmount = bcadd(
                 (string) $invoice['tax_amount'],
@@ -871,6 +879,9 @@ final class PurchaseInvoiceService
             }
             $this->lockInvoiceDependencies($invoice, $tenant);
             $invoice = $this->findInvoice($invoiceId, $tenant, true);
+            if ((int) $this->db->table('purchase_return_credits')->where('purchase_invoice_id', $invoiceId)->countAllResults() > 0) {
+                throw DomainException::conflict('Invoice yang sudah memiliki nota kredit retur tidak dapat di-void.');
+            }
             if ($invoice['status'] === 'void') {
                 throw DomainException::conflict('Invoice sudah void.');
             }
@@ -923,6 +934,7 @@ final class PurchaseInvoiceService
             )->getRowArray();
             $paymentRemaining = bcsub((string) $payment['amount'], (string) $paymentUsed['total'], 2);
             $invoiceRemaining = bcsub((string) $invoice['total_amount'], (string) $invoiceUsed['total'], 2);
+            $invoiceRemaining = bcsub($invoiceRemaining, $this->returnCredit($invoiceId), 2);
             if (bccomp($amount, $paymentRemaining, 2) > 0) {
                 throw DomainException::conflict('Alokasi melebihi sisa pembayaran supplier.');
             }
@@ -1057,12 +1069,20 @@ final class PurchaseInvoiceService
             "SELECT COALESCE(SUM(pr.total_amount),0) AS total
              FROM purchase_returns pr
              WHERE pr.supplier_id = ? AND pr.organization_id = ? AND pr.organization_unit_id = ?
-               AND pr.status IN ('approved','posted')",
+               AND pr.status IN ('approved','posted')
+               AND NOT EXISTS (SELECT 1 FROM purchase_return_items pri
+                               WHERE pri.purchase_return_id = pr.id AND pri.uninvoiced_quantity_base IS NOT NULL)",
             [$supplierId, $tenant['organization_id'], $tenant['organization_unit_id']]
         )->getRowArray();
         $total = (string) ($invoice['total'] ?? '0.00');
         $allocated = (string) ($paid['total'] ?? '0.00');
-        $credit = (string) ($returns['total'] ?? '0.00');
+        $applied = $this->db->query(
+            'SELECT COALESCE(SUM(prc.applied_amount),0) AS total FROM purchase_return_credits prc
+             INNER JOIN purchase_invoices pi ON pi.id = prc.purchase_invoice_id
+             WHERE pi.supplier_id = ? AND prc.organization_id = ? AND prc.organization_unit_id = ?',
+            [$supplierId, $tenant['organization_id'], $tenant['organization_unit_id']]
+        )->getRowArray();
+        $credit = bcadd((string) ($returns['total'] ?? '0.00'), (string) ($applied['total'] ?? '0.00'), 2);
         $outstanding = bcsub(bcsub($total, $allocated, 2), $credit, 2);
         if (bccomp($outstanding, '0', 2) < 0) {
             $outstanding = '0.00';
@@ -1074,6 +1094,16 @@ final class PurchaseInvoiceService
         ];
     }
 
+    private function returnCredit(int $invoiceId): string
+    {
+        $row = $this->db->query(
+            'SELECT COALESCE(SUM(applied_amount),0) AS total FROM purchase_return_credits WHERE purchase_invoice_id = ?',
+            [$invoiceId]
+        )->getRowArray();
+
+        return bcadd((string) ($row['total'] ?? '0'), '0', 2);
+    }
+
     private function lockInvoiceDependencies(array $invoice, array $tenant): void
     {
         if (!empty($invoice['purchase_order_id'])) {
@@ -1147,7 +1177,13 @@ final class PurchaseInvoiceService
              WHERE pira.goods_receipt_item_id = ? AND pi.status <> 'void' AND pi.deleted_at IS NULL",
             [$grItemId]
         )->getRowArray();
-        $remaining = bcsub($receiptQty, (string) ($used['total'] ?? '0'), 3);
+        $returned = $this->db->query(
+            "SELECT COALESCE(SUM(pri.uninvoiced_quantity_base),0) AS total FROM purchase_return_items pri
+             INNER JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
+             WHERE pri.goods_receipt_item_id = ? AND pr.status = 'posted'",
+            [$grItemId]
+        )->getRowArray();
+        $remaining = bcsub(bcsub($receiptQty, (string) ($used['total'] ?? '0'), 3), (string) ($returned['total'] ?? '0'), 3);
         if (bccomp($requested, $remaining, 3) > 0) {
             throw DomainException::conflict('Kuantitas alokasi melebihi sisa kuantitas Goods Receipt yang belum ditagihkan.');
         }
diff --git a/modules/Procurement/Support/NetUnitCost.php b/modules/Procurement/Support/NetUnitCost.php
new file mode 100644
index 0000000..f7610d0
--- /dev/null
+++ b/modules/Procurement/Support/NetUnitCost.php
@@ -0,0 +1,20 @@
+<?php
+
+declare(strict_types=1);
+
+namespace Modules\Procurement\Support;
+
+final class NetUnitCost
+{
+    /** Harga satuan PO setelah diskon baris dan porsi diskon header, dibulatkan 2 desimal. */
+    public static function of(string $lineSubtotal, string $quantity, string $poSubtotal, string $poDiscount): string
+    {
+        if (bccomp($quantity, '0', 4) <= 0 || bccomp($poSubtotal, '0', 2) <= 0) {
+            return '0.00';
+        }
+        $net = bcmul($lineSubtotal, bcsub($poSubtotal, $poDiscount, 2), 10);
+        $unit = bcdiv($net, bcmul($poSubtotal, $quantity, 10), 10);
+
+        return bcadd($unit, '0.005', 2);
+    }
+}
diff --git a/modules/Return/Services/PurchaseReturnSettlement.php b/modules/Return/Services/PurchaseReturnSettlement.php
new file mode 100644
index 0000000..32fc73d
--- /dev/null
+++ b/modules/Return/Services/PurchaseReturnSettlement.php
@@ -0,0 +1,152 @@
+<?php
+
+declare(strict_types=1);
+
+namespace Modules\Return\Services;
+
+use Modules\Return\Support\ReturnCreditMath as M;
+use RuntimeException;
+
+/**
+ * Memisahkan retur pembelian menjadi porsi belum ditagih (membalik GRNI) dan sudah ditagih
+ * (mengurangi utang invoice; kelebihan atas sisa utang menjadi piutang ke supplier).
+ * WAJIB dipanggil di dalam transaksi yang sudah mengunci header Goods Receipt.
+ */
+final class PurchaseReturnSettlement
+{
+    public function __construct(private $db)
+    {
+    }
+
+    /**
+     * @param list<array{id:int,goods_receipt_item_id:int,quantity:string,value:string}> $rows
+     * @return array{grni:string,payable:string,receivable:string,tax:string}
+     */
+    public function settle(int $returnId, array $rows, int $userId, array $tenant): array
+    {
+        $totals = ['grni' => '0.00', 'payable' => '0.00', 'receivable' => '0.00', 'tax' => '0.00'];
+        $outstanding = [];
+
+        $byItem = [];
+        foreach ($rows as $row) {
+            $byItem[$row['goods_receipt_item_id']][] = $row;
+        }
+        ksort($byItem);
+
+        foreach ($byItem as $grItemId => $itemRows) {
+            $state = $this->db->query(
+                "SELECT gri.quantity_base,
+                    (SELECT COALESCE(SUM(a.quantity_base_allocated),0)
+                       FROM purchase_invoice_receipt_allocations a
+                       JOIN purchase_invoice_items i ON i.id = a.purchase_invoice_item_id
+                       JOIN purchase_invoices pi ON pi.id = i.purchase_invoice_id
+                      WHERE a.goods_receipt_item_id = gri.id AND pi.status <> 'void' AND pi.deleted_at IS NULL) AS billed,
+                    (SELECT COALESCE(SUM(pri.uninvoiced_quantity_base),0)
+                       FROM purchase_return_items pri
+                       JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
+                      WHERE pri.goods_receipt_item_id = gri.id AND pr.status = 'posted') AS returned_uninvoiced
+                 FROM goods_receipt_items gri WHERE gri.id = ? FOR UPDATE",
+                [$grItemId]
+            )->getRowArray();
+            if (!$state) {
+                throw new RuntimeException('Baris Goods Receipt retur tidak ditemukan.');
+            }
+
+            $free = bcsub(bcsub((string) $state['quantity_base'], (string) $state['billed'], 3), (string) $state['returned_uninvoiced'], 3);
+            if (bccomp($free, '0', 3) < 0) {
+                $free = '0.000';
+            }
+
+            $invoicedQty = '0.000';
+            foreach ($itemRows as $row) {
+                $uninvoiced = M::min($row['quantity'], $free);
+                $free = bcsub($free, $uninvoiced, 3);
+                $invoicedQty = bcadd($invoicedQty, bcsub($row['quantity'], $uninvoiced, 3), 3);
+                $value = bcdiv(bcmul($row['value'], $uninvoiced, 8), $row['quantity'], 8);
+                $totals['grni'] = bcadd($totals['grni'], bcadd($value, '0.005', 2), 2);
+                $this->db->table('purchase_return_items')->where('id', $row['id'])
+                    ->update(['uninvoiced_quantity_base' => $uninvoiced]);
+            }
+
+            if (bccomp($invoicedQty, '0', 3) <= 0) {
+                continue;
+            }
+
+            $lines = $this->db->query(
+                "SELECT i.id, i.quantity_base, i.total_amount, i.tax_amount, i.purchase_invoice_id,
+                        a.quantity_base_allocated AS allocated
+                   FROM purchase_invoice_receipt_allocations a
+                   JOIN purchase_invoice_items i ON i.id = a.purchase_invoice_item_id
+                   JOIN purchase_invoices pi ON pi.id = i.purchase_invoice_id
+                  WHERE a.goods_receipt_item_id = ? AND pi.status = 'posted' AND pi.deleted_at IS NULL
+                    AND pi.organization_id = ? AND pi.organization_unit_id = ?
+                  ORDER BY pi.id, i.id FOR UPDATE",
+                [$grItemId, $tenant['organization_id'], $tenant['organization_unit_id']]
+            )->getResultArray();
+
+            // Kuantitas yang sudah pernah dikredit pada baris GR ini, per invoice.
+            $used = [];
+            foreach ($this->db->query(
+                'SELECT purchase_invoice_id, SUM(quantity_base) AS qty FROM purchase_return_credits
+                  WHERE goods_receipt_item_id = ? GROUP BY purchase_invoice_id',
+                [$grItemId]
+            )->getResultArray() as $u) {
+                $used[(int) $u['purchase_invoice_id']] = (string) $u['qty'];
+            }
+
+            foreach ($lines as $line) {
+                if (bccomp($invoicedQty, '0', 3) <= 0) {
+                    break;
+                }
+                $invoiceId = (int) $line['purchase_invoice_id'];
+                $alreadyUsed = M::min($used[$invoiceId] ?? '0', (string) $line['allocated']);
+                $used[$invoiceId] = bcsub($used[$invoiceId] ?? '0', $alreadyUsed, 3);
+                $qty = M::min($invoicedQty, bcsub((string) $line['allocated'], $alreadyUsed, 3));
+                if (bccomp($qty, '0', 3) <= 0) {
+                    continue;
+                }
+
+                $invoice = $this->db->query('SELECT * FROM purchase_invoices WHERE id = ? FOR UPDATE', [$invoiceId])->getRowArray();
+                $lineTotals = (string) $this->db->query(
+                    'SELECT SUM(total_amount) AS t FROM purchase_invoice_items WHERE purchase_invoice_id = ?',
+                    [$invoiceId]
+                )->getRowArray()['t'];
+                $value = M::credit($line, $invoice, $lineTotals, $qty);
+
+                $outstanding[$invoiceId] ??= (string) $this->db->query(
+                    'SELECT pi.total_amount
+                        - (SELECT COALESCE(SUM(allocated_amount),0) FROM supplier_payment_allocations WHERE purchase_invoice_id = pi.id)
+                        - (SELECT COALESCE(SUM(applied_amount),0) FROM purchase_return_credits WHERE purchase_invoice_id = pi.id) AS o
+                       FROM purchase_invoices pi WHERE pi.id = ?',
+                    [$invoiceId]
+                )->getRowArray()['o'];
+                $applied = M::min($value['credit'], bccomp($outstanding[$invoiceId], '0', 2) > 0 ? $outstanding[$invoiceId] : '0', 2);
+                $outstanding[$invoiceId] = bcsub($outstanding[$invoiceId], $applied, 2);
+
+                $this->db->table('purchase_return_credits')->insert([
+                    'purchase_return_id' => $returnId,
+                    'purchase_invoice_id' => $invoiceId,
+                    'goods_receipt_item_id' => $grItemId,
+                    'quantity_base' => $qty,
+                    'credit_amount' => $value['credit'],
+                    'applied_amount' => $applied,
+                    'organization_id' => $tenant['organization_id'],
+                    'organization_unit_id' => $tenant['organization_unit_id'],
+                    'created_by' => $userId,
+                    'created_at' => date('Y-m-d H:i:s'),
+                ]);
+
+                $totals['payable'] = bcadd($totals['payable'], $applied, 2);
+                $totals['receivable'] = bcadd($totals['receivable'], bcsub($value['credit'], $applied, 2), 2);
+                $totals['tax'] = bcadd($totals['tax'], $value['tax'], 2);
+                $invoicedQty = bcsub($invoicedQty, $qty, 3);
+            }
+
+            if (bccomp($invoicedQty, '0', 3) > 0) {
+                throw new RuntimeException('Sebagian barang retur masih ada di invoice draft/verified. Posting atau void invoice tersebut terlebih dahulu.');
+            }
+        }
+
+        return $totals;
+    }
+}
diff --git a/modules/Return/Services/ReturnsService.php b/modules/Return/Services/ReturnsService.php
index 0ae07f3..63fb6ac 100644
--- a/modules/Return/Services/ReturnsService.php
+++ b/modules/Return/Services/ReturnsService.php
@@ -211,6 +211,7 @@ class ReturnsService
                 'return_number' => $data['return_number'],
                 'supplier_id' => $supplierId,
                 'goods_receipt_id' => $receiptId,
+                'location_id' => (int) $receipt['location_id'],
                 'return_date' => $data['return_date'],
                 'status' => 'draft',
                 'reason' => $data['reason'] ?? null,
@@ -231,6 +232,8 @@ class ReturnsService
             // 8. Simpan detail.
             foreach ($items as $item) {
                 $item['purchase_return_id'] = $returnId;
+                $item['organization_id'] = $tenant['organization_id'];
+                $item['organization_unit_id'] = $tenant['organization_unit_id'];
 
                 $this->db->table('purchase_return_items')->insert($item);
             }
@@ -255,10 +258,7 @@ class ReturnsService
         int $userId
     ): array {
         $tenant = $this->currentTenant();
-        $locationId = $this->inventoryBalances->resolveDefaultLocationId(
-            $tenant['organization_id'],
-            $tenant['organization_unit_id']
-        );
+        $locationId = 0;
         $this->db->transBegin();
 
         try {
@@ -276,6 +276,13 @@ class ReturnsService
                 );
             }
 
+            // Stok keluar dari lokasi penerimaan barang, bukan lokasi default.
+            $locationId = $this->inventoryBalances->resolveLocationId(
+                $tenant['organization_id'],
+                $tenant['organization_unit_id'],
+                (int) $return['location_id']
+            );
+
             // 2. Kunci dokumen penerimaan asal.
             $receipt = $this->db->query(
                 'SELECT * FROM goods_receipts
@@ -305,6 +312,7 @@ class ReturnsService
 
             $totalReturned = 0.0;
             $totalReturnAmount = '0.00';
+            $settlementRows = [];
 
             foreach ($items as $item) {
                 $receiptItemId = (int) $item['goods_receipt_item_id'];
@@ -462,16 +470,25 @@ class ReturnsService
                     2
                 );
                 $totalReturnAmount = bcadd($totalReturnAmount, $lineValue, 2);
+                $settlementRows[] = [
+                    'id' => (int) $item['id'],
+                    'goods_receipt_item_id' => $receiptItemId,
+                    'quantity' => number_format($quantity, 3, '.', ''),
+                    'value' => $lineValue,
+                ];
             }
 
             // Retur barang mengurangi nilai persediaan dan membentuk piutang/nota
             // kredit kepada supplier. Tetap satu transaksi dengan mutasi stok.
-            (new AccountingService($this->db))->postPurchaseReturn(
+            $settlement = (new PurchaseReturnSettlement($this->db))
+                ->settle($returnId, $settlementRows, $userId, $tenant);
+            (new AccountingService($this->db))->postPurchaseReturnSettlement(
                 $returnId,
                 (string) $return['return_number'],
                 (string) $return['return_date'],
                 (int) $return['supplier_id'],
                 $totalReturnAmount,
+                $settlement,
                 $userId,
                 $tenant
             );
diff --git a/modules/Return/Support/ReturnCreditMath.php b/modules/Return/Support/ReturnCreditMath.php
new file mode 100644
index 0000000..9a06e1c
--- /dev/null
+++ b/modules/Return/Support/ReturnCreditMath.php
@@ -0,0 +1,35 @@
+<?php
+
+declare(strict_types=1);
+
+namespace Modules\Return\Support;
+
+final class ReturnCreditMath
+{
+    public static function min(string $a, string $b, int $scale = 3): string
+    {
+        return bccomp($a, $b, $scale) <= 0 ? bcadd($a, '0', $scale) : bcadd($b, '0', $scale);
+    }
+
+    /**
+     * Nilai kredit (termasuk pajak, tanpa biaya tambahan) untuk $qty satuan dasar dari satu baris invoice.
+     * Diskon dan pajak header dibagi proporsional terhadap total baris.
+     *
+     * @return array{credit:string, tax:string}
+     */
+    public static function credit(array $line, array $invoice, string $lineTotals, string $qty): array
+    {
+        if (bccomp($lineTotals, '0', 2) <= 0 || bccomp((string) $line['quantity_base'], '0', 3) <= 0) {
+            return ['credit' => '0.00', 'tax' => '0.00'];
+        }
+        $share = bcdiv((string) $line['total_amount'], $lineTotals, 12);
+        $ratio = bcdiv($qty, (string) $line['quantity_base'], 12);
+        $goods = bcsub((string) $invoice['total_amount'], (string) $invoice['other_charges'], 2);
+        $tax = bcadd((string) $line['tax_amount'], bcmul((string) $invoice['tax_amount'], $share, 10), 10);
+
+        return [
+            'credit' => bcadd(bcmul(bcmul($goods, $share, 12), $ratio, 12), '0.005', 2),
+            'tax' => bcadd(bcmul($tax, $ratio, 12), '0.005', 2),
+        ];
+    }
+}
