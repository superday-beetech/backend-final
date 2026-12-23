# UAT — Siklus Purchase Order sampai Pembayaran Supplier

Dokumen ini untuk pengujian operasional oleh staf pada database **testing/staging**, bukan untuk menguji transaksi pada database produksi. Gunakan supplier, produk, dan nomor dokumen khusus UAT.

## 1. Persiapan data

Pastikan tersedia:

- Satu supplier aktif pada organisasi dan unit yang diuji.
- Satu produk aktif dengan tracking stok `none` atau `lot`, satuan pembelian dan konversi valid.
- Satu lokasi penerimaan aktif.
- Kebijakan inventory produk aktif dan metode valuasi yang ditetapkan unit.
- Mapping akun aktif untuk `inventory_asset`, `grni`, `purchase_price_variance`, `input_tax`, `accounts_payable`, dan akun kas/bank untuk metode pembayaran yang akan dipakai.
- Periode akuntansi masih terbuka.
- Empat akun staf UAT berbeda: pembuat PO (A), persetujuan awal (B), reviewer (C), dan persetujuan akhir (D). RBAC sengaja tidak menjadi bagian skenario ini; pemisahan pelaku workflow tetap diuji.

Gunakan contoh angka berikut agar hasilnya mudah direkonsiliasi:

| Data | Nilai |
|---|---:|
| Kuantitas PO | 10 unit |
| Harga PO / biaya penerimaan per unit | Rp100.000 |
| Nilai GR total | Rp1.000.000 |
| Harga invoice supplier per unit | Rp105.000 |
| Subtotal invoice | Rp1.050.000 |
| Pajak masukan 10% | Rp105.000 |
| Total invoice | Rp1.155.000 |
| Pembayaran pertama | Rp500.000 |
| Pembayaran kedua | Rp655.000 |

## 2. PO dan persetujuan berurutan

1. Login sebagai staf A, buat PO 10 unit dengan harga PO Rp100.000 per unit, lalu simpan.
2. Ajukan PO untuk persetujuan.
3. Login sebagai staf B dan selesaikan tahap **Persetujuan Awal**.
4. Login sebagai staf C dan selesaikan tahap **Review**.
5. Login sebagai staf D dan selesaikan **Persetujuan Akhir**.
6. Buka kembali detail PO dan pastikan ketiga tahap tampil lengkap dengan pelaku, status, serta waktu tindakan.

**Hasil wajib:**

- Sebelum tahap akhir selesai, status PO tetap menunggu persetujuan dan GR tidak boleh diposting.
- Pembuat PO tidak dapat menyetujui PO sendiri.
- Staf yang sudah menyelesaikan satu tahap tidak dapat menyelesaikan tahap berikutnya pada putaran yang sama.
- Penolakan harus meminta alasan. Pengajuan ulang membuat putaran baru tanpa menghapus riwayat sebelumnya.

## 3. Penerimaan barang dan inventory

1. Login sebagai staf gudang.
2. Buat GR pertama sebanyak 6 unit dari PO tersebut.
3. Periksa produk, satuan, lokasi, kuantitas, harga, dan tanggal penerimaan. Posting GR.
4. Buat GR kedua sebanyak 4 unit dan posting.
5. Periksa detail PO, riwayat GR, mutasi stok, saldo lokasi, dan valuasi.

**Hasil wajib:**

- GR pertama menambah stok 6 unit; GR kedua menambah 4 unit.
- Saldo akhir bertambah tepat 10 unit, bukan 16 atau 20 akibat posting ulang.
- Nilai penerimaan persediaan total Rp1.000.000.
- PO menjadi diterima setelah seluruh kuantitas terpenuhi.
- GR yang sama tidak dapat diposting dua kali.
- Penerimaan melebihi sisa PO harus ditolak.

## 4. Invoice supplier dan hutang

1. Dari GR posted, pilih **Buat Draft Invoice**.
2. Masukkan nomor invoice asli dari supplier. Nomor ini harus unik untuk supplier tersebut.
3. Pastikan item dan alokasi kuantitas GR sama dengan barang yang diterima.
4. Ubah harga invoice menjadi Rp105.000 per unit, kuantitas 10, pajak masukan Rp105.000, dan biaya tambahan/diskon sesuai skenario.
5. Simpan, verifikasi, lalu posting invoice.
6. Buka detail invoice dan laporan hutang supplier.

**Jurnal yang diharapkan** (asumsi tidak ada diskon atau biaya tambahan):

| Akun | Debit | Kredit |
|---|---:|---:|
| GRNI | Rp1.000.000 | — |
| Selisih harga pembelian | Rp50.000 | — |
| Pajak masukan | Rp105.000 | — |
| Hutang usaha | — | Rp1.155.000 |
| **Total** | **Rp1.155.000** | **Rp1.155.000** |

**Hasil wajib:**

- Invoice barang tidak dapat diverifikasi sebelum seluruh baris barang dipetakan ke GR posted.
- Kuantitas invoice tidak dapat melebihi kuantitas GR yang belum ditagihkan.
- GR yang sama tidak dapat dialokasikan melebihi jumlah diterimanya, termasuk saat dua staf membuat invoice bersamaan.
- Nomor invoice supplier yang sama tidak dapat dipakai dua kali.
- Posting invoice hanya sekali dan jurnal harus seimbang.
- Selisih harga invoice dengan GR tercatat sebagai selisih harga, bukan mengubah stok yang sudah diterima.

## 5. Pembayaran supplier

1. Dari Finance atau detail invoice, buat pembayaran Rp500.000 ke supplier yang sama.
2. Alokasikan Rp500.000 ke invoice UAT.
3. Simpan dan periksa bukti pembayaran, alokasi, transaksi kas/bank, jurnal, dan outstanding invoice.
4. Buat pembayaran kedua Rp655.000 dan alokasikan ke invoice yang sama.
5. Periksa kembali saldo hutang dan riwayat pembayaran.

**Hasil wajib:**

- Pembayaran pertama mengurangi hutang menjadi Rp655.000.
- Pembayaran kedua membuat outstanding menjadi Rp0.
- Alokasi tidak boleh melebihi sisa pembayaran maupun outstanding invoice.
- Supplier pembayaran harus sama dengan supplier invoice.
- Pengiriman ulang permintaan pembayaran yang sama tidak boleh membuat nomor pembayaran, transaksi kas, alokasi, atau jurnal kedua.
- Pembayaran yang dibatalkan harus memiliki alasan, jurnal pembalik, transaksi kas pembalik, dan status alokasi yang konsisten.

## 6. Rekonsiliasi akhir

Bandingkan dokumen sumber dengan laporan:

| Area | Hasil yang harus sama |
|---|---|
| PO | 10 unit dipesan |
| GR | 6 + 4 = 10 unit diterima |
| Inventory | Saldo bertambah 10 unit |
| Valuasi persediaan | Rp1.000.000 untuk penerimaan UAT |
| Invoice | Total Rp1.155.000 |
| Pembayaran | Rp500.000 + Rp655.000 |
| Outstanding supplier | Rp0 |
| Buku besar | Total debit = total kredit |
| GRNI | Rp0 setelah seluruh nilai GR dialokasikan ke invoice dengan nilai yang sama |

Jika ada perbedaan, hentikan pengujian lanjutan dan catat nomor PO, GR, invoice, pembayaran, unit aktif, waktu kejadian, serta tangkapan layar pesan error. Jangan menghapus atau mengubah langsung baris jurnal untuk menutupi selisih.

## 7. Uji skenario penolakan dan pembatalan

Setelah skenario utama berhasil, ulangi pada dokumen UAT terpisah:

- PO ditolak pada tahap awal, lalu diajukan ulang.
- PO ditolak pada tahap review, lalu diajukan ulang.
- Dua pengguna mencoba menyelesaikan tahap yang sama secara bersamaan.
- Dua GR mencoba menerima kuantitas yang sama hingga berpotensi melebihi PO.
- Dua invoice mencoba mengalokasikan kuantitas GR yang sama.
- Pembayaran dicoba dua kali dengan payload/idempotency key yang sama.
- Pembayaran supplier dibatalkan setelah dialokasikan dan periksa pembalikan jurnal serta outstanding invoice.
- GR yang sudah dikonsumsi atau sudah ditagihkan dicoba untuk dibatalkan; sistem harus menolak jika pembalikan akan merusak stok atau hutang.

**Kriteria lulus UAT:** semua langkah utama dapat diselesaikan melalui antarmuka staf, angka dokumen dan laporan cocok, dan semua skenario penolakan memberikan pesan yang jelas tanpa meninggalkan transaksi parsial.
