# Modul Rbac

## Tanggung jawab
Rbac adalah pemilik struktur group, permission, assignment user/group, dan sinkronisasi permission. Ia mengontrol tindakan; bukan pemilik autentikasi atau organization data.

## Struktur yang ditemukan
- Services: `RbacService`, `GroupService`, `PermissionService`, `GroupPermissionService`, `UserGroupService`, `UserPermissionService`, `PermissionSyncService`.
- Repositories, Models, Controllers, Routers, Views.
- Route modul dalam `app/Config/Routes.php` memakai filter `rbac`.

## Integrasi
- Auth memasok user yang sedang aktif.
- Route/filter dan controller menggunakan permission untuk allow/deny.
- Backend navigation dan permission/menu administration berkaitan dengan RBAC.
- Migration aplikasi menambahkan permission yang dibutuhkan fitur, misalnya finance/cashier shift/PO workflow.

## Prinsip
- Default deny untuk route modul; jangan menambah endpoint tanpa permission mapping yang sesuai.
- Permission key harus konsisten antara controller/service, route, migration, dan UI menu.
- Menu tersembunyi bukan kontrol keamanan; backend tetap wajib memeriksa permission.
- Hindari membuat permission dengan ejaan/namespace yang berbeda untuk aksi yang sama.
- Perubahan group/permission sync harus aman diulang dan tidak menghapus assignment yang tidak terkait.

## Periksa sebelum mengubah
Cari key permission di service/controller, migration, route filter, dan navigation seed/sync. Uji user allowed, denied, superadmin behavior, dan scope tenant jika permission dibatasi organisasi.
