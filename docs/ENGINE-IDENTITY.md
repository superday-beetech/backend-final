# Identitas Engine: Sistem Apa yang Sebenarnya Dibangun?

> Dokumen ini adalah kesimpulan arsitektural berdasarkan implementasi backend pada branch `main`, bukan turunan dari grand design, nama produk, atau asumsi pemasaran.

## Kesimpulan

Repository ini mengimplementasikan **modular, multi-tenant business operations engine**: sebuah mesin operasi dan transaksi bisnis terpadu dengan karakter **ERP operasional**, yang menggabungkan master data, organisasi dan hak akses, pengadaan, persediaan, penjualan/POS, distribusi, pengiriman, retur, keuangan, serta pembukuan.

Sistem ini **bukan sekadar aplikasi POS**. POS adalah salah satu kanal/workspace transaksi penjualan yang berjalan di atas layanan penjualan, persediaan, shift kasir, pembayaran, dan akuntansi yang sama. Sistem juga bukan hanya aplikasi akuntansi: jurnal merupakan pencatatan finansial atas peristiwa bisnis yang berasal dari modul operasional.

Istilah yang paling akurat untuk engine ini adalah:

**Integrated Multi-Tenant Business Operations & Transaction Engine (ERP-class), dengan POS, procurement, inventory, distribution, finance, dan accounting sebagai domain terintegrasi.**

## Mengapa kesimpulan ini diambil

Kesimpulan berasal dari keterkaitan kode yang dapat ditelusuri:

1. **Organisasi dan unit kerja menjadi konteks transaksi.** Core menyediakan konteks organisasi/membership/unit; service domain mengambil tenant aktif dan membatasi pembacaan serta penulisan berdasarkan `organization_id` dan `organization_unit_id`.
2. **Master data digunakan lintas domain.** Produk, satuan, harga, atribut, pelanggan, pemasok, dan kode dokumen dipakai oleh transaksi pembelian, stok, penjualan, distribusi, dan farmasi.
3. **Pengadaan membentuk siklus barang dan kewajiban.** Procurement membuat PO, menjalankan submit/approval/reject/cancel, menerima barang melalui Goods Receipt, lalu Purchase Invoice menghubungkan invoice pemasok dengan kuantitas barang yang diterima.
4. **Inventory adalah layanan lintas domain.** Goods Receipt dan proses pembelian menambah stok; Sales/POS mengonsumsi stok; delivery distribusi mengonsumsi stok; retur dan adjustment memengaruhi saldo/ledger. `InventoryBalanceService` menyediakan operasi `receiveInventory` dan `consumeInventory`.
5. **Sales bukan hanya POS UI.** Sales memiliki lifecycle penjualan, customer/payment, pricing, posting, stock, draft, query, serta `CashierShiftService`. Migration juga menunjukkan dukungan cashier shift dan offline sync.
6. **Finance menjalankan transaksi kas dan pembayaran.** Finance menangani pembayaran supplier/customer, alokasi invoice, void pembayaran, cash transfer, dan expense. Service Finance memanggil Accounting untuk posting atau reversal jurnal.
7. **Accounting menerima peristiwa dari beberapa domain.** `AccountingService` menyediakan posting untuk sale, goods receipt, purchase invoice, supplier payment, expense, stock adjustment, cash transfer, distribution delivery/return, purchase return, serta customer payment; juga menyediakan jurnal, trial balance, general ledger, reconciliation, tax report, dan period close.
8. **Retur menghubungkan kembali dokumen asal dengan stok dan settlement.** ReturnsService memiliki alur purchase return dan sales return; settlement pembelian dipisah dalam `PurchaseReturnSettlement`.
9. **Distribution dan Logistic memperluas alur di luar kasir.** Distribution mengelola pesanan distribusi; Logistic mengelola delivery dan menghubungkan delivery ke inventory serta accounting.
10. **Pharmacy merupakan domain vertikal.** Pharmacy memiliki mode patient/distribution/hybrid, prescription workflow, event timeline, replenishment, dan analisis farmasi. Ia memakai master product dan layanan stok, tetapi aturan farmasi berada di modul Pharmacy.

## Batas istilah

| Istilah | Apakah tepat? | Penjelasan |
|---|---|---|
| Aplikasi POS | Tidak sebagai identitas keseluruhan | POS adalah kanal penjualan, bukan keseluruhan engine. |
| ERP | Ya, sebagai kelas sistem | Ada lintas fungsi operasi, persediaan, procurement, sales, finance, accounting, organisasi, dan distribusi. Namun jangan menyimpulkan semua kapabilitas ERP konvensional telah selesai. |
| Accounting system | Terlalu sempit | Accounting menerima posting dari proses bisnis yang lebih luas. |
| Marketplace | Tidak terbukti | Kode yang ditelaah tidak menunjukkan platform multi-seller marketplace sebagai model inti. |
| E-commerce engine | Tidak terbukti sebagai inti | Tidak cukup bukti bahwa katalog publik, checkout online, payment gateway, dan order orchestration e-commerce adalah fokus engine. |
| Business operations engine | Paling akurat | Menjelaskan orkestrasi transaksi bisnis multi-domain dan multi-tenant tanpa mengunci pada satu jenis usaha. |

## Bentuk sistem secara konseptual

```text
Users / Roles / Permissions
          |
Organization + Business Unit Context
          |
Master Data + Settings + Document Numbering
          |
+---------------- Operational Domains ----------------+
| Procurement -> Goods Receipt -> Inventory           |
| Sales / POS -> Inventory Consumption -> Payments     |
| Distribution Orders -> Delivery -> Inventory         |
| Pharmacy -> Prescriptions / Distribution / Stock     |
| Returns / Adjustments / Transfers                    |
+------------------------------------------------------+
          |
     Finance / Cash
          |
     Accounting Ledger
          |
 Reports / Reconciliation / Period Close
```

Diagram ini menggambarkan hubungan yang terlihat di kode, bukan menyatakan bahwa seluruh alur sudah sempurna atau otomatis pada setiap jenis dokumen. Periksa dokumen modul untuk batas integrasi per domain.

## Karakter arsitektur yang ditemukan

- Backend berbasis CodeIgniter 4, PHP `^8.2`, Shield, dan namespace PSR-4 `Modules\\`.
- Modul ditemukan di `modules/` dan menggunakan pola router dinamis serta API router.
- Prefix API modul dibentuk sebagai `/api/v1/{module-kebab-case}`; contoh modul Procurement, Finance, Inventory, Sales, Accounting, Return, Pharmacy, Distribution, dan Logistic.
- Auto-routing CodeIgniter dinonaktifkan; route modul dimuat dari manifest.
- Konfigurasi database mendefinisikan koneksi default `cakra` dan koneksi `apps` ke `cakra_apps`. `Modules\\Core\\Config\\DatabaseConnect` memilih group `apps` untuk service operasional yang menggunakannya. Tidak semua service memakai koneksi dengan cara yang sama; periksa constructor masing-masing sebelum mengubah transaksi.
- Tenant scope menggunakan organisasi dan unit. Beberapa data master dapat dibagikan melalui `organization_id IS NULL`; akses shared data harus tetap melalui aturan visibility.
- Accounting memakai journal entry/line, chart of accounts, mapping akun, accounting period, dan guard immutability.
- Service domain melakukan validasi status, transaksi database, serta locking pada operasi yang berisiko terhadap stok, invoice, pembayaran, dan PO.

## Yang tidak boleh diasumsikan

1. Keberadaan folder atau route tidak membuktikan seluruh fitur siap digunakan.
2. Keberadaan service method tidak membuktikan seluruh controller/API memanggilnya dengan benar.
3. Keberadaan migration tidak membuktikan migration telah dijalankan pada setiap database client.
4. Lulus CI tidak sama dengan UAT alur bisnis, concurrency, atau rekonsiliasi uang nyata.
5. Dukungan issue strategy FIFO/FEFO tidak sama dengan metode valuasi biaya. Inventory membedakan `issue_strategy` dari `costing_method`; FEFO adalah strategi pemilihan stok berbasis kedaluwarsa, bukan metode valuasi akuntansi.
6. Pharmacy memiliki mode operasi pasien dan distribusi, tetapi itu tidak berarti modul Pharmacy identik dengan seluruh modul Distribution.
7. Jangan menambahkan domain baru ke modul hanya karena secara UI terlihat berdekatan. Tempatkan aturan bisnis pada bounded context yang memiliki sumber kebenarannya.

## Cara memakai dokumentasi ini

- Mulai dari `docs/worked/README.md` untuk peta dokumentasi.
- Baca `docs/worked/ARCHITECTURE.md` sebelum mengubah lintas modul.
- Baca dokumen domain terkait sebelum mengubah service, controller, tabel, status, atau event.
- Baca `docs/worked/INTEGRATION-MAP.md` sebelum mengubah integrasi antardomain.
- Saat implementasi berubah, perbarui dokumen domain dan integration map dalam commit yang sama.
