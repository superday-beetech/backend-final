# Modul Sales (termasuk POS)

## Tanggung jawab
Sales adalah domain transaksi penjualan. POS adalah salah satu antarmuka/kanal untuk membuat dan menyelesaikan sale, bukan sistem terpisah dari backend Sales.

## Struktur yang ditemukan
`SalesService`, `SalesServiceFactory`, `SaleNumberService`, `CashierShiftService`; service decomposition untuk Charges, Customer, Draft, Items, Lifecycle, Maintenance, Posting, Pricing, Query, Stock, Support. API V1 controller: `SalesApiController`.

Migration yang ditemukan mencakup cashier shift management dan offline sync support.

## Lifecycle
Sales memisahkan draft, item/line validation, pricing/charges, posting, lifecycle, query, customer, dan stock concerns. `SalesServiceFactory` membuat InventoryBalanceService dengan koneksi aplikasi yang dipakai Sales. Posting sale dijalankan oleh `Posting/SalePoster.php`. SalePoster menggunakan `StockAllocator` untuk mengonsumsi stok melalui `InventoryBalanceService::consumeInventory()`, menghitung COGS, lalu memanggil `AccountingService::postSale()`. Dengan demikian Sales mengorkestrasi sale lifecycle, Inventory memiliki stock consumption, dan Accounting memiliki journal.

## Cashier shift
`CashierShiftService` menyediakan current, requireActive, open, close, get, report, details, totals. Shift mengikat aktivitas kasir dengan opening/closing cash, transaksi dan laporan. Shift bukan accounting period dan bukan pengganti session login.

## Offline support
Migration `CreateSalesOfflineSyncSupport` membuktikan schema support untuk offline sync. Implementasi frontend memiliki offline order queue. Namun keberadaan schema/queue bukan bukti seluruh kondisi offline conflict/retry telah aman; backend sync controller/service harus diverifikasi saat mengubah kontrak.

## Integrasi
- Master: product, unit, price, customer.
- Inventory: consume stock on posted sale.
- Finance: customer payment, cash and outstanding.
- Accounting: sale and customer payment journals.
- Return: sales return.
- Core: tenant/document number.
- RBAC: cashier and sales permissions.

## Invariants
- Cashier harus berada pada organization/unit dan active shift yang benar jika operasi mewajibkannya.
- Riwayat kasir harus scoped ke cashier/shift yang sedang aktif sesuai endpoint.
- Hold/resume tidak boleh menciptakan sale duplicate atau menghilangkan reservation semantics.
- Offline sync harus idempotent dan mempertahankan client transaction identity.
- Posting sale tidak boleh double-consume stock atau double-post journal.
- Stock-managed vs non-stock item harus mengikuti inventory policy.
- Payment status dan sale status tidak boleh disamakan tanpa aturan.

## Test matrix
POS multi-cashier, open/close shift, opening/closing cash, shift expenses, hold/resume/re-hold, cashier history isolation, offline queue retry/duplicate/conflict, multi-terminal barcode scan, sale posting stock/cogs/journal, return and reconciliation. Test suite yang terlihat masih terbatas dibanding matrix ini.


## Sales Deliveries

Sales Deliveries merupakan workspace Sales untuk mengelola pengiriman yang berasal dari Sales Fulfillment. Dokumen dan detail pengiriman disimpan satu kali oleh modul Logistics (`deliveries`, `delivery_items`); tidak ada tabel delivery duplikat di Sales. Satu fulfillment dapat dikirim melalui beberapa delivery parsial. Sisa kuantitas dihitung dari total item pada delivery yang belum dibatalkan. Dispatch, tracking, dan Proof of Delivery dicatat sebagai event Logistics. Posting stok dan jurnal tetap terjadi di Sales Fulfillment, bukan saat dispatch atau POD.
