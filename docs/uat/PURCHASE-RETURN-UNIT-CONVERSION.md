# UAT — Purchase Return dengan Konversi Satuan

Pengujian ini wajib dijalankan pada database staging/testing dengan dokumen khusus UAT. Jangan memakai transaksi produksi.

## Prasyarat

- Produk dengan satuan dasar PCS.
- Satuan pembelian BOX dengan faktor konversi 12 PCS per BOX.
- Goods Receipt posted dengan 2 BOX diterima.
- Batch sumber dibuat dari penerimaan tersebut sehingga saldo awal batch = 24 PCS.
- Biaya penerimaan misalnya Rp120.000 per BOX, setara Rp10.000 per PCS.

## Skenario utama

1. Buka Purchase Return dan pilih Goods Receipt UAT.
2. Pastikan jumlah diterima ditampilkan sebagai 2 BOX.
3. Pilih batch sumber. Saldo batch 24 PCS harus ditampilkan setara 2 BOX.
4. Masukkan retur 0,5 BOX.
5. Pastikan batas maksimum yang ditampilkan adalah 2 BOX (atau sisa batch terkini dalam BOX bila stok telah dipakai).
6. Simpan draft dan posting retur.
7. Periksa detail retur, product_batches, inventory_balances, inventory_layers, stock_movements, purchase return settlement, dan jurnal.

## Hasil wajib

- Input pengguna 0,5 BOX dikirim ke ledger sebagai 6 PCS, bukan 0,5 PCS atau 72 PCS.
- Saldo batch dan inventory turun tepat 6 PCS.
- Stock movement quantity_out = 6 PCS.
- Nilai retur = Rp60.000 (0,5 BOX × Rp120.000/BOX = 6 PCS × Rp10.000/PCS).
- Alokasi invoice/GRNI dihitung dari kuantitas dasar dan tidak melebihi kuantitas yang eligible.
- Jurnal debit/kredit seimbang.
- Mengulang posting dokumen yang sama tidak boleh mengurangi stok atau membuat jurnal kedua.

## Skenario batas dan konkurensi

- Faktor konversi 1: tidak ada perubahan kuantitas.
- Faktor konversi pecahan yang sah: hasil dikonversi dan dibulatkan pada presisi kuantitas dasar 3 desimal.
- Retur melebihi saldo batch setelah konversi: ditolak tanpa perubahan stok/jurnal.
- Dua pengguna memposting retur yang bersaing pada batch sama: hanya transaksi yang masih memenuhi saldo dan eligible quantity yang boleh berhasil.
- Retur kedua setelah stok sudah dipakai/diretur: ditolak jika kuantitas eligible tidak mencukupi.

## Kriteria lulus

Semua kuantitas antar dokumen, saldo batch, saldo lokasi, mutasi stok, settlement supplier, dan jurnal harus cocok. Jangan memperbaiki selisih dengan mengubah langsung baris ledger atau jurnal.
