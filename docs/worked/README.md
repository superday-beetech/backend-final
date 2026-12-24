# Backend Worked Documentation

Dokumentasi ini adalah peta kerja teknis untuk developer dan AI yang mengembangkan `backend-final`. Isinya diturunkan dari kode pada branch `main`; bukan README pemasaran dan bukan pengganti source code.

## Mulai dari sini

1. [`docs/ENGINE-IDENTITY.md`](../ENGINE-IDENTITY.md) — identitas sistem berdasarkan bukti implementasi.
2. `ARCHITECTURE.md` — struktur aplikasi, runtime, database, tenant, routing, dan pola pengembangan.
3. `INTEGRATION-MAP.md` — hubungan antarmodul dan siklus transaksi.
4. Dokumen domain — kontrak, tanggung jawab, integrasi, batas, dan catatan pengembangan tiap modul.
5. `DEVELOPMENT-PROTOCOL.md` — prosedur perubahan aman untuk developer/AI.

## Peta modul

| Dokumen | Domain | Tanggung jawab utama yang ditemukan |
|---|---|---|
| `AUTH.md` | Auth | Identitas, autentikasi session/token, user |
| `RBAC.md` | Rbac | Group, permission, assignment, permission sync |
| `CORE.md` | Core | Organisasi, membership, unit, tenant context, settings, audit, document number |
| `BACKEND.md` | Backend | Navigasi, audit log, integrasi API key/log/scope, email settings/template |
| `ROUTE-REGISTRY.md` | RouteRegistry | Pemindaian modul dan registry route |
| `MASTER.md` | Master | Produk, unit, harga, atribut, customer types, product recall |
| `INVENTORY.md` | Inventory | Ledger/saldo stok, lokasi, lot/serial, receipt/issue, adjustment, opname, transfer |
| `PROCUREMENT.md` | Procurement | Purchase order, workflow approval, goods receipt, purchase invoice |
| `FINANCE.md` | Finance | Pembayaran supplier/customer, alokasi, cash transfer, expense, void |
| `ACCOUNTING.md` | Accounting | Chart of accounts, journal posting, ledger, reports, period close |
| `SALES.md` | Sales | Penjualan/POS, pricing, draft, posting, payment, cashier shift, offline support |
| `RETURN.md` | Return | Purchase return dan sales return, stock/settlement reversal |
| `PHARMACY.md` | Pharmacy | Mode layanan farmasi, prescription, event timeline, replenishment, analysis |
| `DISTRIBUTION.md` | Distribution | Pesanan distribusi B2B dan proses penjualan distribusi |
| `LOGISTIC.md` | Logistic | Dokumen delivery dan pemenuhan order distribusi |

## Konvensi bukti

Setiap dokumen membedakan:

- **Terlihat di kode**: file, class, method, atau migration yang benar-benar ada.
- **Hubungan terkonfirmasi**: ada pemanggilan service, data source, atau kontrak yang dapat ditelusuri.
- **Perlu verifikasi**: belum dibuktikan oleh test end-to-end atau memerlukan pemeriksaan controller/schema/runtime.
- **Jangan diasumsikan**: ide atau kapabilitas yang tidak boleh dianggap sudah tersedia hanya karena nama modul mengisyaratkannya.

Dokumen ini bukan klaim bahwa semua domain telah mencapai production readiness. Status operasional harus ditentukan oleh pengujian integrasi dan UAT.

## Aturan untuk AI coding agent

Sebelum mengubah kode:

1. Baca `ENGINE-IDENTITY.md`, `ARCHITECTURE.md`, dokumen domain terkait, dan `INTEGRATION-MAP.md`.
2. Cari implementasi aktual di branch kerja; jangan menjadikan dokumentasi sebagai pengganti source.
3. Ikuti pemilik data dan pemilik aturan bisnis. Jangan membuat duplikasi ledger/status di modul lain.
4. Pertahankan tenant boundary `organization_id + organization_unit_id` kecuali kontrak domain secara eksplisit menyatakan data shared.
5. Pertahankan transaksi dan urutan locking lintas tabel. Jangan memecah service ke koneksi DB berbeda jika atomicity diperlukan.
6. Jangan mengubah status dokumen, saldo stok, pembayaran, atau jurnal hanya di satu sisi.
7. Tambahkan/ubah tests yang menguji invariants dan failure cases; CI hijau bukan bukti UAT.
8. Perbarui dokumentasi jika struktur, alur, status, tabel, atau kontrak berubah.

## Daftar dokumen

- [Arsitektur](ARCHITECTURE.md)
- [Peta integrasi](INTEGRATION-MAP.md)
- [Protokol pengembangan](DEVELOPMENT-PROTOCOL.md)
- [Auth](AUTH.md) · [RBAC](RBAC.md) · [Core](CORE.md)
- [Backend](BACKEND.md) · [Route Registry](ROUTE-REGISTRY.md) · [Master](MASTER.md)
- [Inventory](INVENTORY.md) · [Procurement](PROCUREMENT.md) · [Finance](FINANCE.md) · [Accounting](ACCOUNTING.md)
- [Sales/POS](SALES.md) · [Return](RETURN.md) · [Pharmacy](PHARMACY.md)
- [Distribution](DISTRIBUTION.md) · [Logistic](LOGISTIC.md)

## Source of truth

- Source code: repository branch yang sedang dikerjakan.
- Database schema: migrations dan schema SQL yang sesuai dengan deployment.
- Runtime behavior: integration tests dan UAT yang dapat direproduksi.
- Dokumen: peta penjelas dan kontrak kerja; jika ada konflik, verifikasi source dan migration, lalu perbarui dokumen.
