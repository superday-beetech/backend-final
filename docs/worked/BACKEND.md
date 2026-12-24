# Modul Backend

## Tanggung jawab
Backend adalah modul administrasi platform, bukan domain transaksi barang/uang. Kode yang ditemukan mencakup navigation management, audit log, email settings/template, serta administrasi integration API key, scope, dan log.

## Struktur yang ditemukan
- `NavigationManagementService`
- `AuditLogService`
- `EmailSettingsService`, `EmailTemplateService`
- `IntegrationApiKeyService`, `IntegrationApiLogService`, `IntegrationApiScopeService`
- Controllers, Models, Repositories, Helpers, Routers, Views.

## Integrasi
- Navigation berkaitan dengan menu dan RBAC; visibilitas menu tidak menggantikan authorization.
- AuditLog mendukung traceability tindakan.
- Integration API key/scope/log menyediakan dasar pengelolaan integrasi eksternal.
- Email settings/template mendukung notifikasi/transaksional bila dipanggil domain lain.

## Batas
Jangan menaruh perhitungan inventory, supplier payable, sales posting, atau jurnal di modul Backend. Itu milik domain transaksi masing-masing. Jangan menganggap keberadaan API key manager membuktikan semua external API integration sudah terimplementasi.
