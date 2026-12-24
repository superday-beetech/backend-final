# Arsitektur Backend

## 1. Teknologi dan bootstrap

- PHP requirement pada `composer.json`: `^8.2`.
- Framework: CodeIgniter 4 `^4.7`.
- Authentication package: CodeIgniter Shield `^1.4`.
- Autoload PSR-4: `App\\ => app/`, `Config\\ => app/Config/`, `Modules\\ => modules/`.
- Modul ditempatkan di `modules/{ModuleName}`.
- Module auto-discovery aktif dan path modules diarahkan ke folder `modules`.

## 2. Lapisan modul

Pola yang umum ditemukan:

```text
modules/{Domain}/
  Config/
  Routers/
  Controllers/
  Services/
  Models/ (jika digunakan)
  Repositories/ (jika digunakan)
  Database/ (migration domain bila tersedia)
```

Jangan menganggap setiap modul memiliki seluruh lapisan. Contoh: Accounting mempunyai service terpusat; Inventory mempunyai service dan subfolder domain (Adjustment, Location, Opname, Query, Receipt, Transfer, Support); Sales memisahkan service berdasarkan Charges, Customer, Draft, Items, Lifecycle, Maintenance, Posting, Pricing, Query, Stock, Support.

**Controller** menangani HTTP, input/output, validasi request, dan pemanggilan use case. **Service** memegang aturan bisnis, transaksi, tenant scope, locking, dan koordinasi domain. Model/repository dipakai sesuai implementasi modul, bukan kewajiban seragam.

## 3. Routing

`app/Config/Routes.php` menunjukkan:

- Auto-routing CI dimatikan.
- Modul ditemukan dari manifest di folder modules.
- Prefix modul dibentuk dari nama modul ke kebab-case.
- API modul memakai prefix `/api/v1/{module-prefix}`.
- API route diarahkan ke `Routers/ApiRouter.php`; route web ke `DynamicRouter.php`.
- Verb yang didaftarkan: GET, POST, PUT, PATCH, DELETE.
- Filter RBAC dipakai pada route modul.
- Manifest cache digunakan agar production tidak melakukan scan modul berulang setiap request.

Contoh prefix yang mengikuti pola: `/api/v1/procurement`, `/api/v1/finance`, `/api/v1/inventory`, `/api/v1/sales`, `/api/v1/accounting`.

Periksa router dan controller aktual untuk endpoint lengkap. Jangan mengarang endpoint dari nama service.

## 4. Database dan batas koneksi

Konfigurasi `app/Config/Database.php` mendefinisikan dua group penting:

| Group | Database | Fungsi konfigurasi |
|---|---|---|
| `default` | `cakra` | Koneksi default CI |
| `apps` | `cakra_apps` | Koneksi data aplikasi/domain |

`modules/Core/Config/DatabaseConnect.php` menetapkan `con = 'apps'`. Banyak service operasional membaca konfigurasi ini dan menghubungkan `cakra_apps`. Tetapi beberapa service Core, seperti `OrganizationContextService`, membuat koneksi default secara langsung. Karena itu, jangan menyimpulkan semua tabel Core berada pada satu koneksi hanya dari nama namespace.

Sebelum mengubah query atau transaction:
1. Periksa constructor service dan model.
2. Identifikasi koneksi yang digunakan.
3. Pastikan seluruh operasi yang wajib atomic memakai koneksi yang sama.
4. Jangan menganggap transaksi pada koneksi A melindungi query yang dieksekusi di koneksi B.
5. Pastikan migration dijalankan pada database yang benar.

Konfigurasi pada source adalah konfigurasi dasar; deployment wajib menggunakan secret/env yang sesuai. Jangan menyalin kredensial development ke dokumentasi atau deployment.

## 5. Tenant context

Tenant bisnis menggunakan pasangan:
- `organization_id`
- `organization_unit_id`

`OrganizationContextResolver` membedakan:
- Session: konteks aktif dibaca dari server-side session.
- Token: organisasi dan unit dikirim pada request melalui `X-Organization-Id` dan opsional `X-Organization-Unit-Id`, lalu divalidasi melalui `OrganizationContextService`.

Domain operasional biasanya mensyaratkan organisasi dan unit aktif. Semua query transaksi harus dibatasi pada tenant yang sama, termasuk join, aggregate, allocation, lock, dan reversal.

Ada master product shared dengan `organization_id IS NULL` pada beberapa query visibility. Shared tidak berarti bebas akses; service harus tetap memvalidasi product visibility.

## 6. Alur permintaan dan transaksi

```text
HTTP Request
  -> Explicit Route + RBAC Filter
  -> Controller / API V1
  -> Domain Service
  -> Tenant Context + Domain Validation
  -> Database Transaction / Row Locks
  -> Other Domain Service (same connection where atomicity required)
  -> Persist Source Document / Ledger / Journal
  -> API Response
```

Tidak semua request melakukan semua tahap. Ini pola yang harus diikuti pada use case transaksional.

## 7. Prinsip konsistensi

### Dokumen sumber vs ledger

Dokumen sumber menyimpan fakta operasional (PO, GR, invoice, sale, payment, return). Inventory ledger/balance menyimpan dampak stok. Accounting journal menyimpan dampak finansial. Jangan menyamakan ketiganya.

### Status

Status dokumen mengatur transisi bisnis. Posting adalah batas penting: setelah posted, perubahan harus mengikuti reversal/void/cancellation workflow yang disediakan, bukan mengedit baris sumber secara diam-diam.

### Idempotensi

Endpoint posting/payment yang dapat di-retry harus menggunakan idempotency mechanism jika tersedia. Kunci harus diikat pada tenant dan payload; replay dengan payload berbeda harus ditolak.

### Concurrency

Untuk stok, PO, receipt, invoice, payment allocation, shift, dan journal:
- gunakan transaksi yang tepat;
- gunakan locking read untuk data yang menjadi dasar keputusan;
- pertahankan lock order antarservice;
- hindari check-then-write tanpa unique constraint/locking;
- pastikan reversal idempotent.

### Money and quantity

Gunakan decimal/BCMath untuk uang dan kuantitas presisi tinggi. Hindari float pada perhitungan finansial atau kuantitas yang harus akurat. Validasi skala sesuai kolom dan unit.

## 8. Migration dan schema

- Migration aplikasi berada di `app/Database/Migrations`.
- Migration domain Core ditemukan di `modules/Core/Database/Migrations`.
- Schema SQL `cakra_apps.sql` dan `cakra.sql` juga ada di repository.
- Migration terbaru mencakup organization boundaries, inventory ledger, accounting, pharmacy, cashier shift, offline sales support, purchase invoice/return/payment lifecycle, approval workflow, dan managed devices.

Jangan menganggap migration bernama sama dengan file SQL otomatis saling ekuivalen. Periksa target DB, urutan, idempotency, rollback, dan status migration sebelum deployment.

## 9. Testing yang terlihat di repository

Direktori test saat penelaahan:
- Accounting: `AccountingJournalIntegrationTest.php`
- Inventory: issue strategy resolver dan transfer payload tests
- Return: return credit math test
- Sales: cashier shift connection test

Keberadaan test ini belum membuktikan seluruh lifecycle procurement, finance, POS/offline, pharmacy, distribution, dan logistic diuji end-to-end. Tambahkan test integrasi untuk invariants lintas modul.

## 10. Checklist perubahan arsitektur

- [ ] Tenant context benar pada semua query.
- [ ] Koneksi DB dan transaksi dipahami.
- [ ] Lock order tidak berkonflik dengan service lain.
- [ ] Source document, stock ledger, cash, dan journal konsisten.
- [ ] Status transition dan reversal jelas.
- [ ] Retry/idempotency aman.
- [ ] Migration target dan urutan benar.
- [ ] Tests mencakup success, rejection, rollback, duplicate, concurrency.
- [ ] Dokumen modul dan integration map diperbarui.
