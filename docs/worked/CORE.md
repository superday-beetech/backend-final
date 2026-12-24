# Modul Core

## Tanggung jawab
Core menyediakan fondasi organisasi dan konteks operasional lintas domain: organization, membership, organization units, context resolver, organization settings, unit type, audit/notifications support, dan document numbering.

## Struktur dan implementasi yang ditemukan
- `OrganizationContextResolver`: resolve session context atau token context.
- `OrganizationContextService`: daftar organization/unit yang terhubung ke membership, pilihan konteks aktif.
- `OrganizationContextService`, `OrganizationService`, `OrganizationMembershipService`, `OrganizationUnitTypeService`.
- `OrganizationSettingsService`, `OrganizationSettingModel`.
- `DocumentNumberService`, audit, notifications.
- Migration Core mencakup organization tables, tenant boundaries, settings hardening, inventory/accounting schema, pharmacy, cashier shift, offline sync, procurement/payment lifecycle, approval workflow, dan managed devices. Sebagian migration domain berada di Core migration folder karena lokasi schema, bukan berarti Core memiliki aturan bisnis semua domain tersebut.

## Tenant resolution
- Session context tersimpan server-side.
- Token context memakai `X-Organization-Id` dan opsional `X-Organization-Unit-Id`.
- Pilihan harus berasal dari membership aktif dan organisasi/unit aktif.
- Service domain umumnya menuntut organization dan unit yang valid.
- Shared product bukan tenant context; shared visibility divalidasi terpisah.

## Settings precedence
InventoryPolicyService menunjukkan resolusi settings global -> organization -> unit -> product override. Jangan generalisasi urutan precedence ke semua settings tanpa membaca `OrganizationSettingModel`/service yang dipakai.

## Document numbering
DocumentNumberService dan migration document number menyediakan penomoran lintas domain. Gunakan service tersebut atau service khusus yang sudah ada; jangan membuat nomor dokumen hanya dengan SELECT MAX + 1.

## Integrasi
Core menjadi fondasi Auth/RBAC dan semua domain operasional. Tenant context memengaruhi setiap query dan transaksi. Document numbering digunakan Procurement/Sales/Finance dan domain lain sesuai registrasi.

## Aturan
- Jangan percaya tenant id dari request body.
- Setiap query lintas tabel harus memastikan tenant pair cocok.
- Pastikan transaction connection tidak berubah ketika memanggil subservice.
- Settings update harus menghormati scope global/organization/unit dan audit.
- Periksa target DB sebelum migration karena Core context/config menggunakan lebih dari satu database group pada implementasi.
