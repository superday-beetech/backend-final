# Modul Pharmacy

## Tanggung jawab
Pharmacy adalah domain vertikal farmasi, bukan nama lain untuk Inventory atau Finance. Ia mendukung mode layanan pasien/resep dan distribusi grosir.

## Service yang ditemukan
- `PharmacyOperatingModeService`
- `PrescriptionService`
- `DashboardService`
- `PharmacyInventoryAnalysisService`
- `PharmacyReplenishmentService`
- `ReportService`
- Controllers, Libraries, Models, Routers, Views.

## Mode operasi
`PharmacyOperatingModeService` menyimpan setting per organization/unit dengan:
- `distribution`
- `patient`
- `hybrid`
- patient_service_enabled
- distribution_enabled
- require_pharmacist_review

Mode hanya valid jika layanan terkait diaktifkan. `PrescriptionService` menolak operasi resep ketika patient service belum aktif.

## Prescription workflow
`PrescriptionService` menyediakan list/detail dan event recording. `prescription_events` merekam prescription_id, tenant, event_type, from_status, to_status, sale_id, actor_id, notes, metadata, timestamp. Ini adalah timeline/audit lifecycle; jangan menghapus event lama ketika status berubah.

## Integrasi
- Master: katalog produk dan data produk.
- Inventory: analisis stok, replenishment, batch/expiry.
- Sales: prescription dapat dikaitkan dengan sale_id untuk penyerahan/penjualan pasien.
- Core: unit-specific pharmacy settings and tenant context.
- RBAC: kontrol akses tenaga/role farmasi.
- Distribution: Pharmacy mempunyai distribution mode, tetapi domain Distribution tetap pemilik distribution order umum.

## Batas
- Aturan resep, review apoteker, prescription status, dan event timeline milik Pharmacy.
- Stock ledger dan saldo tetap milik Inventory.
- Penjualan/receipt pembayaran mengikuti domain Sales/Finance yang terintegrasi.
- Jangan menaruh Finance di bawah Pharmacy.
- Jangan menganggap seluruh interaksi obat, clinical decision support, atau regulatory validation sudah lengkap hanya dari adanya prescription workflow.

## Test
Mode patient/distribution/hybrid, toggle service enablement, prescription create/verify/dispense/cancel transitions, event timeline, sale link, pharmacist review, tenant isolation, batch/expiry and replenishment.
