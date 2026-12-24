# Modul RouteRegistry

## Tanggung jawab
RouteRegistry menyediakan discovery/registry route modul. Service utama:
- `ModuleScannerService`
- `RouteRegistryService`

Terdapat Controllers, Repositories, Routers, Views, Config.

## Hubungan dengan runtime
`app/Config/Routes.php` membangun manifest modul dari folder `modules`, memeriksa router module, membentuk prefix kebab-case, dan mendaftarkan web/API routes. Production menggunakan cached manifest. Route modul diarahkan ke DynamicRouter atau ApiRouter.

RouteRegistry service dipakai oleh migration/permission registration dan tooling yang mengelola route registry; jangan menganggap seluruh routing dilakukan oleh database registry saja.

## Aturan
- Nama modul harus valid dan prefix tidak boleh reserved/collision.
- Route API baru wajib punya filter/permission.
- Auto-routing tetap nonaktif.
- Perubahan route path perlu sinkronisasi controller, router, permission, frontend contract, dan docs.
- Setelah perubahan module router/manifest, clear/regenerate cache sesuai deployment process dan test route list.
