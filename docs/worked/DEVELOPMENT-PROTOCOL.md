# Protokol Pengembangan Backend

Panduan wajib untuk developer dan AI agent yang mengubah backend.

## 1. Sebelum coding

- Baca `docs/ENGINE-IDENTITY.md`.
- Baca `ARCHITECTURE.md`, dokumen modul pemilik fitur, dan `INTEGRATION-MAP.md`.
- Telusuri controller -> service -> model/repository -> migration -> test.
- Pastikan branch/commit yang sedang dikerjakan benar-benar `main` atau branch kerja yang ditargetkan.
- Cari seluruh pemanggil method yang akan diubah; jangan mengandalkan nama method saja.

## 2. Pemilik domain

| Konsep | Pemilik |
|---|---|
| Login, token, session, user identity | Auth |
| Group/permission mapping | Rbac |
| Organization, membership, unit, tenant settings/context | Core |
| Product, unit, pricing, product metadata | Master |
| Stock ledger, balance, location, lot/serial, issue policy | Inventory |
| PO, approval, GR, purchase invoice | Procurement |
| Supplier/customer payments, expense, cash transfer | Finance |
| Journal, COA, mapping, GL, trial balance, accounting period | Accounting |
| POS sale, cashier shift, sales lifecycle | Sales |
| Purchase/sales return lifecycle | Return |
| Prescription, pharmacy modes and controls | Pharmacy |
| Distribution order | Distribution |
| Delivery fulfillment | Logistic |
| Navigation and integration API administration | Backend |
| Route discovery | RouteRegistry |

Jangan memindahkan ownership karena dua domain memakai tabel atau UI yang sama.

## 3. Invariants wajib

### Tenant
- Tenant context harus didapat dari authenticated context, bukan dipercaya mentah dari body.
- Query, join, subquery, aggregate, update, delete, and locking read harus tenant-scoped.
- Untuk shared master data, validasi aturan shared visibility.

### Transactions and locks
- Gunakan satu koneksi untuk operasi yang harus atomic.
- Pertahankan lock order yang telah ada.
- Lock source document sebelum membuat keputusan berdasarkan saldo/outstanding.
- Hindari check-then-write yang tidak dilindungi constraint atau lock.
- Pastikan rollback mencakup seluruh efek bisnis.

### Money, quantity, stock
- Gunakan decimal strings/BCMath untuk uang dan kuantitas presisi.
- Bedakan quantity in display unit dan base unit.
- Inventory issue strategy dan valuation costing adalah dua dimensi berbeda.
- Jangan update balance tanpa ledger/layer sesuai policy.
- Jangan mengizinkan negative stock kecuali policy mengizinkan dan semua jalur menghormatinya.

### Lifecycle
- Bedakan draft, submitted, approved, posted, void/cancelled sesuai status nyata.
- Setelah posting, jangan mengedit sumber secara langsung jika harus dilakukan reversal.
- Reversal harus tenant-safe, idempotent, dan menghasilkan audit trail.
- Idempotency key harus terikat pada tenant dan payload; same key dengan payload berbeda harus ditolak.

### Accounting
- Modul sumber memanggil AccountingService; jangan menulis journal line sendiri.
- Gunakan account mapping dan validate posting account.
- Jangan memodifikasi journal posted secara langsung.
- Pastikan debit = credit dan source journal idempotency terjaga.

## 4. Migration discipline

- Tentukan database target (`cakra` atau `cakra_apps`) dari konfigurasi dan migrator yang menjalankannya.
- Buat migration forward-safe, mempertimbangkan existing client data.
- Jangan menambahkan migration duplikat atau mengubah migration yang sudah dirilis tanpa strategi.
- Sertakan index/unique constraints untuk invariants concurrency.
- Sertakan rollback yang aman; jika rollback destruktif, dokumentasikan.
- Verifikasi urutan migration dan schema dump.

## 5. API discipline

- API module berada di bawah `/api/v1/{module}`.
- Ikuti controller dan router module yang ada.
- Gunakan response/error convention yang sudah dipakai controller terkait.
- Jangan mengandalkan auto-routing.
- Permission harus ditambahkan melalui pola RBAC/route registry/migration yang berlaku.
- Jangan expose internal database ids atau tenant context tanpa authorization check.

## 6. Test strategy

Setiap perubahan minimal diuji pada level yang sesuai:
- unit test untuk resolver/validator/calculation;
- integration test untuk transaksi DB dan tenant scope;
- lifecycle test untuk status transitions;
- concurrency/replay test untuk lock/idempotency;
- regression test untuk existing clients/schema;
- UAT untuk skenario multi-role dan multi-device.

Jangan mengklaim siap produksi hanya dari PHPUnit/CI hijau.

## 7. Definition of done

- [ ] Domain ownership tidak dilanggar.
- [ ] Source, inventory, finance, journal konsisten.
- [ ] Tenant scope teruji untuk positive dan cross-tenant negative case.
- [ ] Atomicity dan rollback diuji.
- [ ] Duplicate/retry/concurrency diuji jika relevan.
- [ ] API permission dan migration siap.
- [ ] Existing workflows tidak rusak.
- [ ] Dokumentasi modul dan integration map diperbarui.
- [ ] Hasil CI dan keterbatasan UAT dilaporkan dengan jujur.
