# Modul Logistic

## Tanggung jawab
Logistic mengelola fulfillment/pengiriman. Kode yang ditelaah berpusat pada `DeliveryService`, dengan API controller `LogisticApiController`.

## Implementasi yang ditemukan
`DeliveryService`:
- mengambil daftar delivery dalam organization/unit aktif;
- menghubungkan delivery dengan `distribution_orders` menggunakan tenant pair;
- memiliki dependency `InventoryBalanceService` yang dibangun dengan koneksi DB yang sama;
- memanggil `AccountingService::postDistributionDelivery` untuk dampak finansial yang terkait delivery.

## Integrasi
- Distribution menyediakan order asal.
- Inventory mengurangi stok ketika delivery diposting/fulfillment sesuai lifecycle.
- Accounting mencatat dampak distribusi.
- Return menangani pengembalian jika flow menghubungkan delivery/order dengan return.
- Core menyediakan tenant and numbering.

## Batas
- Logistic tidak memiliki katalog produk, saldo stok, atau chart of accounts.
- Delivery bukan Purchase Order dan bukan Sales POS receipt.
- Jangan mengubah inventory balance langsung dari controller.
- Periksa status delivery, partial fulfillment, cancellation, and return path sebelum menambah endpoint.

## Invariants dan test
- Delivery dan distribution order harus berada pada tenant yang sama.
- Quantity delivery tidak boleh melebihi eligible order quantity.
- Posting delivery harus mengonsumsi stok tepat sekali.
- Accounting journal harus idempotent dan dapat direkonsiliasi.
- Cancellation/reversal harus mengembalikan efek yang sesuai.
- Uji partial delivery, duplicate posting, stock shortage, tenant mismatch, return, and accounting.
