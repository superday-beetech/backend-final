# Modul Accounting

## Tanggung jawab
Accounting adalah posting dan reporting layer finansial. Ia menerima peristiwa bisnis dari modul operasional, membentuk journal entry/lines, dan menyediakan laporan buku besar.

## Service
`AccountingService` adalah pusat implementasi. Method yang terlihat mencakup:
- `postSale`, customer payment/advance;
- `postGoodsReceipt`, `postPurchaseInvoice`, expense purchase invoice;
- `postSupplierPayment`, split payment, allocation, reversal;
- `postExpense`, `postCashTransfer`;
- `postDistributionDelivery`, distribution sales return;
- `postPurchaseReturn`, purchase return settlement;
- stock/inventory adjustment posting;
- journal query/detail, trial balance, general ledger, reconciliation, tax report, period close;
- account mapping dan backfill purchase/sales cycle.

## Konsep akuntansi
Migration menunjukkan chart of accounts, account types, account mappings, accounting periods, journal entries, journal lines, account type consistency, serta journal immutability guards. Source module harus mengirim business facts; AccountingService menentukan akun melalui mapping dan membangun journal.

## Source ownership
Accounting tidak menggantikan dokumen PO, invoice, payment, sale, return, delivery, atau adjustment. Dokumen sumber tetap dimiliki domain masing-masing. Journal merekam dampak finansialnya.

## Integrasi
Procurement -> GR/invoice; Finance -> payment/expense/cash transfer; Sales -> sale/customer payment; Return -> purchase/sales return; Inventory -> adjustment; Logistic/Distribution -> delivery; Core -> tenant and settings.

## Invariants
- Journal balanced: total debit sama dengan total credit.
- Source identity + journal code harus idempotent.
- Journal posted immutable; koreksi melalui reversal.
- Account mapping wajib valid dan akun harus sesuai tenant/scope.
- Period harus terbuka saat posting; closed period tidak boleh menerima transaksi tanpa aturan khusus.
- Tenant scope harus konsisten pada header, lines, account, mapping, period.
- Backfill tidak boleh membuat jurnal ganda dan harus dapat direkonsiliasi.
- Gunakan decimal string/BCMath untuk uang.

## Pengembangan
Jangan menulis journal line di service modul lain. Tambahkan/ubah posting method di AccountingService, lalu integrasikan dari source domain dalam transaction boundary yang benar. Test wajib memastikan source document, journal, reversal, period, dan reconciliation cocok.
