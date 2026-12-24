# Modul Auth

## Tanggung jawab
Auth mengelola autentikasi dan identitas pengguna. Ini bukan pemilik role/permission bisnis atau organization membership.

## Struktur yang ditemukan
- `modules/Auth/Services/AuthService.php`
- `AuthenticationService.php`
- `TokenAuthenticationService.php`
- `WebAuthenticationService.php`
- `UserService.php`
- Controllers API V1: `AuthController`, `AuthTokenController`, `RestrictController`
- Models, Repositories, Routers, Views.

Backend memakai CodeIgniter Shield `^1.4`. Service Auth menyediakan jalur web/session dan token; `OrganizationContextResolver` membaca metode autentikasi dari `authResolver`.

## Integrasi
- Menjadi sumber authenticated user untuk Core tenant context.
- RBAC/filter memakai identitas yang sudah terautentikasi untuk menentukan izin.
- Domain service mengambil actor id untuk created_by/updated_by/event/audit.
- Token request harus membawa organization context melalui header yang divalidasi Core.

## Aturan pengembangan
- Jangan menerima user_id/actor_id dari request sebagai bukti identitas.
- Jangan mencampur token authentication dengan organization membership.
- Perubahan session/token harus diuji terhadap route filter dan tenant resolver.
- Jangan mengasumsikan token otomatis membawa organisasi aktif; resolver mengharuskan konteks request yang valid.

## Verifikasi
Periksa konfigurasi Shield, auth resolver, filters, dan route middleware sebelum mengubah perilaku autentikasi. Dokumen ini tidak menyatakan semua mode login/refresh/revocation sudah diuji end-to-end.
