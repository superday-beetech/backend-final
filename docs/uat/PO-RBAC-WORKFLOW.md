# UAT — RBAC Purchase Order Workflow

## Tujuan

Memastikan workflow PO menggunakan RBAC sebagai satu-satunya sumber kewenangan per tahap, mendukung single operator maupun multi operator, dan tidak mengubah snapshot PO yang sudah diajukan.

## Prasyarat deployment

1. Jalankan `app/Database/Migrations/2026-12-24-000001_AddPurchaseOrderWorkflowPermissions.php` pada database `cakra` (atau file `.sql` pasangannya melalui phpMyAdmin). Migrasi ini mendaftarkan permission RBAC dan mengaktifkan endpoint PO terkait di Route Registry:
   - `procurement.purchase-api.review`
   - `procurement.purchase-api.final-approve`
   - `procurement.workflow.manage`
2. Jalankan `modules/Core/Database/Migrations/2026-12-24-000001_AddPurchaseOrderWorkflowStepPermissions.php` pada database `cakra_apps` (atau file `.sql` pasangannya melalui phpMyAdmin) agar kolom `required_permission` tersedia dan snapshot PO lama tetap memakai permission generik yang kompatibel.
3. Pastikan permission umum `procurement.purchase-api.approve`, `submit`, dan `reject` sudah tersinkron dari Route Registry.
4. Berikan `procurement.workflow.manage` kepada administrator unit yang boleh mengatur workflow.
5. Berikan permission tahap melalui menu RBAC (grup/role atau permission langsung pengguna). Jangan mengandalkan penyembunyian tombol frontend sebagai kontrol keamanan.

## Skenario A — Single operator

1. Buat role `PO Operator`.
2. Berikan `procurement.purchase-api.submit`, `procurement.purchase-api.review`, `procurement.purchase-api.approve`, `procurement.purchase-api.final-approve`, dan `procurement.purchase-api.reject` kepada role tersebut.
3. Login sebagai staf dengan role itu.
4. Buat PO, ajukan, proses review, proses persetujuan, lalu persetujuan akhir sesuai workflow yang dikonfigurasi.
5. Pastikan satu staf yang sama dapat menyelesaikan seluruh tahap berurutan.
6. Pastikan status PO baru menjadi `approved` setelah tahap terakhir selesai.

Hasil yang diharapkan: berhasil. Tidak ada pembatasan actor lintas tahap; setiap aksi tetap diperiksa terhadap permission tahap aktif.

## Skenario B — Multi operator

1. Buat role `PO Maker`, `PO Reviewer`, dan `PO Approver`.
2. Maker memiliki permission submit, Reviewer memiliki permission review, Approver memiliki permission final-approve. Berikan permission approve/reject sesuai kebutuhan kebijakan unit.
3. Buat PO dengan akun Maker dan ajukan.
4. Login sebagai Maker: pastikan Maker tidak dapat menyelesaikan tahap review/final.
5. Login sebagai Reviewer: pastikan Reviewer hanya dapat menyelesaikan tahap review yang aktif.
6. Login sebagai Approver: pastikan Approver hanya dapat menyelesaikan tahap final ketika tahap tersebut aktif.
7. Coba panggil endpoint langsung menggunakan akun tanpa permission tahap aktif; backend harus menolak dengan HTTP 403 walaupun request dibuat manual.

Hasil yang diharapkan: hanya pengguna dengan permission tahap aktif yang dapat memproses tahap itu. Urutan workflow tidak dapat dilewati.

## Skenario C — Isolasi unit dan snapshot

1. Atur workflow Unit A menjadi Review → Persetujuan Akhir.
2. Ajukan PO A sehingga snapshot tahap tercipta.
3. Ubah workflow Unit A menjadi Persetujuan → Persetujuan Akhir.
4. Pastikan PO A tetap menampilkan urutan Review → Persetujuan Akhir.
5. Ajukan PO baru dan pastikan PO baru memakai konfigurasi terbaru.
6. Login ke Unit B dan pastikan konfigurasi Unit A tidak terlihat/terubah.

## Skenario D — Validasi konfigurasi

Pastikan API menolak:
- Workflow kosong atau lebih dari 20 tahap.
- Tahap akhir bukan `final_approve`.
- Tahap `final_approve` di posisi selain terakhir.
- Label kosong atau lebih dari 120 karakter.
- Permission yang tidak terdaftar atau bukan permission tahap PO yang didukung.
- Pengguna tanpa `procurement.workflow.manage`.

## Skenario E — konkurensi

1. Satu pengguna yang memiliki permission beberapa tahap membuka PO pada tahap aktif di dua tab/perangkat.
2. Kedua tab mengirim persetujuan untuk ID tahap yang sama hampir bersamaan.
3. Hanya satu request boleh berhasil. Request kedua wajib menerima konflik karena ID tahap aktif sudah berubah, dan tidak boleh otomatis memproses tahap berikutnya.
4. Muat ulang detail dan pastikan satu tahap saja yang berubah.

## Catatan penerimaan

CI yang lulus bukan pengganti UAT. Tandai setiap skenario di atas setelah diuji pada database dan akun role aktual di lingkungan ACN.
