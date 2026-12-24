# Peta Integrasi Antar-Modul

Dokumen ini menjelaskan hubungan lintas domain yang ditemukan di implementasi. Garis hubungan berarti ada service yang mengonsumsi atau mem-posting ke domain lain; bukan jaminan semua variasi skenario telah diuji end-to-end.

## 1. Peta dependensi

| Domain sumber | Domain tujuan | Bukti implementasi / tujuan integrasi |
|---|---|---|
| Auth | Core, RBAC, seluruh domain | User terautentikasi menjadi dasar tenant dan permission. |
| Core | Semua domain | Organization/unit context, settings, document numbering, audit. |
| RBAC | Controllers/routes | Filter dan permission membatasi tindakan pengguna. |
| Master | Procurement, Inventory, Sales, Distribution, Pharmacy | Product, unit, price, customer/supplier/master references. |
| Procurement | Inventory | Goods Receipt menambah persediaan melalui penerimaan barang. |
| Procurement | Accounting | Goods Receipt, purchase invoice, supplier payable, purchase return settlement diposting ke journal. |
| Finance | Accounting | Supplier/customer payment, expense, cash transfer dan reversal diposting ke AccountingService. |
| Sales | Inventory | Posting penjualan mengonsumsi stok sesuai policy inventory. |
| Sales | Accounting | `AccountingService::postSale` dan customer payment posting. |
| Sales | Finance/cash | Pembayaran, cash transaction, dan cashier shift terkait arus kas. |
| Return | Inventory | Return memulihkan/mengurangi stok sesuai arah retur dan sumber dokumen. |
| Return | Accounting/Finance | Return dan settlement mengubah dampak finansial; AccountingService memiliki posting purchase/sales return. |
| Distribution | Master, Inventory | Order menggunakan customer/product; delivery memerlukan barang. |
| Logistic | Distribution, Inventory, Accounting | Delivery terkait distribution order, consume inventory, dan postDistributionDelivery. |
| Pharmacy | Master, Inventory, Sales (bergantung use case) | Mode operasi, prescription, replenishment dan analisis stok; prescription menyimpan sale_id/event relation. |
| Backend | RBAC, Core, RouteRegistry | Navigation management, API integration credentials/log/scope, audit, email. |
| RouteRegistry | Semua module routers | Discovery/registry route modul. |

## 2. Purchase-to-pay

```text
Supplier + Product Master
        |
Purchase Order (draft)
        |
Submit -> Approval Workflow -> Approved
        |
Goods Receipt (GR)
        |---- receiveInventory / stock ledger
        |---- AccountingService::postGoodsReceipt (GRNI / receipt accounting)
        |
Purchase Invoice
        |---- link receipt quantities (when receipt-based)
        |---- verify -> post
        |---- AccountingService::postPurchaseInvoice
        |
Supplier Payment
        |---- allocate to one/many invoices or advance
        |---- FinanceService validates outstanding / return credits
        |---- AccountingService supplier-payment posting
        |
Purchase Return
        |---- return received goods
        |---- settlement / invoice credit
        |---- AccountingService purchase-return posting
```

Catatan:
- `ProcurementService` mengelola PO lifecycle, approval, Goods Receipt.
- `PurchaseInvoiceService` mengelola invoice, linking receipt quantities, verify/post, payment allocation, and payable views.
- `FinanceService` mengelola payment lifecycle dan cash transactions.
- `AccountingService` menjadi journal posting layer.
- Purchase return credit harus mengikuti status posted; draft/void return tidak boleh mengurangi outstanding invoice.
- Receipt allocation harus tenant-scoped dan cocok supplier/PO sumber.
- Tidak semua invoice harus berbasis stok; non-stock/expense invoice line didukung melalui service dan migration.

## 3. Order-to-cash: POS/Sales

```text
Customer + Product + Price
        |
Sale Draft / POS Transaction
        |
Validate tenant, cashier/shift, line, price, charge
        |
Post Sale
        |---- consumeInventory (stock-managed items)
        |---- create payment/cash effects as applicable
        |---- AccountingService::postSale
        |
Customer Payment / Advance (Finance)
        |---- Accounting journal
        |
Sales Return
        |---- stock return (where applicable)
        |---- Accounting sales-return posting
```

Sales mempunyai service decomposition (Draft, Items, Pricing, Charges, Posting, Lifecycle, Query, Stock, Customer, Support) dan `SalesServiceFactory` membangun dependency termasuk InventoryBalanceService. Cashier shift adalah domain operasional kasir yang disediakan Sales.

## 4. Distribution-to-delivery

```text
Customer + Product
       |
Distribution Order
       |
Delivery
       |---- InventoryBalanceService::consumeInventory
       |---- AccountingService::postDistributionDelivery
       |
Distribution Return
       |---- accounting return posting
```

`DeliveryService` mengambil distribution order dalam tenant yang sama, menginisialisasi InventoryBalanceService dengan koneksi yang sama, dan memanggil AccountingService untuk posting delivery. Detail status dan partial delivery harus diverifikasi pada implementasi/controller sebelum memperluas kontrak.

## 5. Pharmacy flow

Pharmacy adalah vertical domain dengan mode:
- `distribution`
- `patient`
- `hybrid`

`PharmacyOperatingModeService` menyimpan pengaturan per organization/unit dan memvalidasi kombinasi mode dengan layanan yang aktif. `PrescriptionService` mensyaratkan patient service aktif, mengelola prescription, dan merekam perubahan/event ke `prescription_events` dengan actor, status transition, sale reference, notes, metadata. Jangan memindahkan aturan resep ke modul Inventory atau Sales.

## 6. Accounting as downstream ledger

AccountingService adalah penerima dampak transaksi, bukan pemilik dokumen operasional. Source documents tetap dimiliki Procurement, Sales, Finance, Return, Inventory, Distribution, atau Logistic.

Posting methods yang terlihat antara lain:
- sale/customer payment/customer advance;
- goods receipt;
- purchase invoice/expense purchase invoice;
- supplier payment/allocation/reversal;
- expense/cash transfer;
- distribution delivery/return;
- purchase return/settlement;
- stock/inventory adjustment.

Journal posting menggunakan chart of accounts dan account mapping. Perubahan mapping berdampak pada posting berikutnya; jangan hardcode akun di modul sumber.

## 7. Integrasi yang harus dijaga

1. **Tenant identity:** seluruh relasi dokumen lintas modul harus cocok organization dan unit.
2. **Source ownership:** satu domain menjadi pemilik dokumen dan status sumber.
3. **Stock identity:** product, location, batch/lot/serial, unit conversion, dan stock policy harus konsisten.
4. **Financial identity:** invoice payable, payment allocation, return credit, cash transaction, dan journal harus merekonsiliasi.
5. **Posting lifecycle:** posted documents harus dibatalkan melalui reversal yang terkontrol.
6. **Idempotency:** retry tidak boleh menggandakan dokumen, stok, cash, atau jurnal.
7. **Atomicity:** bila satu operasi mengubah sumber + stock + journal, semua bagian yang wajib atomic harus memakai transaksi/koneksi yang sama.
8. **Ordering:** pertahankan urutan lock yang digunakan oleh purchase order, receipt, invoice, payment allocation, dan return services.
9. **Audit:** actor dan event harus tercatat untuk approval, posting, void, dan workflow penting.

## 8. Area yang memerlukan pengujian E2E khusus

- PO multi-step approval dengan pemohon, approver berbeda, reject/revise, cancel.
- GR partial/multiple receipts, duplicate submission, reversal, and stock valuation.
- Invoice split across receipts, over-receipt allocation, non-stock expense lines, invoice posting and void.
- Supplier payment partial/full/multi-invoice/advance, posted return credits, void and concurrent same-key retry.
- Journal idempotency, reversal, period close and reconciliation.
- POS active shift, hold/resume, cashier isolation, offline sync duplicate/retry, multiple terminals.
- FEFO/FIFO issue selection vs FIFO/weighted-average valuation.
- Pharmacy prescription events and link to sale.
- Distribution delivery partial/cancel/return and stock/accounting impact.

## 9. Boundary anti-patterns

- Jangan membuat jurnal manual di Procurement/Finance/Sales jika AccountingService adalah posting owner.
- Jangan update saldo inventory langsung dengan SQL ketika InventoryBalanceService/ledger harus digunakan.
- Jangan menghitung outstanding hanya dari total invoice minus semua payment rows; status payment/return/allocation menentukan kelayakan.
- Jangan menganggap semua produk stock-managed.
- Jangan menganggap cashier shift sama dengan accounting period.
- Jangan memakai customer/supplier/product id tanpa memvalidasi scope organisasi dan unit.
