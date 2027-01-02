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


## Sales Deliveries (integrasi Sales–Logistics)

Sales Deliveries adalah workspace Sales untuk membuat dan memantau pengiriman dari Sales Fulfillment. Record delivery tetap dimiliki modul Logistics pada tabel `deliveries` dan `delivery_items`; Sales tidak membuat tabel pengiriman kedua.

Alur operasional:
1. Sales Order disetujui dan dipenuhi melalui Sales Fulfillment.
2. Sales Deliveries membuat satu atau beberapa dokumen delivery untuk satu fulfillment.
3. Setiap delivery dapat memuat subset item dan kuantitas parsial.
4. Kuantitas pada delivery draft maupun in-transit dialokasikan terhadap sisa fulfillment. Delivery cancelled membebaskan alokasi.
5. Dispatch mengubah draft menjadi `in_transit`; konfirmasi penerimaan mengubahnya menjadi `delivered` dan menyimpan POD.
6. `delivery_events` menyimpan audit trail aksi, perubahan status, aktor, waktu, dan metadata.

Invariants:
- Semua lookup, insert, update, dan agregasi delivery dibatasi organization dan organization unit aktif.
- Pembuatan delivery mengunci row Sales Fulfillment dengan `FOR UPDATE`, menghitung kuantitas pada delivery yang tidak dibatalkan, dan menolak kuantitas melebihi sisa fulfillment.
- `idempotency_key` dan `request_hash` mencegah retry request membuat dokumen ganda atau menggunakan ulang key untuk payload berbeda.
- Endpoint list/detail/create/dispatch/receive/cancel didaftarkan ke Route Registry beserta HTTP verb dan permission `sales.delivery.*`; permission operasional diberikan ke grup admin/developer, sedangkan user biasa harus diberi akses eksplisit.
- Satu fulfillment dapat memiliki banyak delivery; unique constraint satu-delivery-per-fulfillment dilepas melalui migrasi `2027-01-02-000002`.
- Sales Fulfillment tetap menjadi satu-satunya pemilik posting stok dan jurnal penjualan. Logistics hanya mengeksekusi pengiriman sehingga tidak memposting stok/jurnal kedua kali.
- Detail delivery menampilkan item dan event history untuk tracking serta POD.

Validasi sebelum rilis:
- Jalankan migrasi pada database `cakra_apps` dan `cakra` (schema Route Registry/RBAC).
- Uji dua delivery parsial untuk satu fulfillment, over-allocation, cancel lalu buat ulang, duplicate/concurrent create, tenant mismatch, dispatch, POD, dan replay status.
- Uji endpoint dan tampilan melalui akun multi-tenant dengan hak akses Sales/Logistics yang sesuai.
- CI tidak menggantikan pengujian transaksi pada database lokal.
