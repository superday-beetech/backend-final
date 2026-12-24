# Modul Master

## Tanggung jawab
Master mengelola data referensi bisnis yang digunakan oleh transaksi: product catalog, product attributes, product units, product pricing, price resolution, product images, customer types, product recall, dashboard, dan code generation.

## Service yang ditemukan
- `ProductCatalogService`
- `ProductAttributeService`
- `ProductUnitService`
- `ProductPriceService` dan `ProductPriceResolver`
- `ProductImageService`
- `ProductRecallService`
- `MasterCodeGeneratorService`
- `DashboardService`
- Repositories, Transformers, Libraries, Models, Controllers, Routers.

## Integrasi
- Procurement memakai product dan unit untuk PO/GR/invoice.
- Inventory memakai product identity, base unit, tracking, expiry, dan product inventory settings.
- Sales memakai product, unit conversion, price resolution, attributes, dan customer.
- Distribution memakai customer/product/price untuk order.
- Pharmacy menggunakan katalog produk yang sama dengan domain operasional, ditambah klasifikasi dan aturan farmasi di modul Pharmacy.
- Product dapat bersifat organization-owned atau shared (organization_id NULL) jika service visibility mengizinkan.

## Aturan penting
- Product master bukan saldo stok. Saldo dan movement adalah milik Inventory.
- Harga jual bukan biaya persediaan. Price resolver/master pricing tidak boleh menjadi sumber HPP/valuation.
- Unit transaksi harus dikonversi ke base unit secara konsisten.
- Validasi product visibility sebelum membaca product milik tenant lain.
- Recall/atribut produk tidak boleh dijadikan pengganti status batch/lot atau prescription control.

## Sebelum mengubah
Periksa seluruh consumer product_id, unit_id/base_unit_id, price resolver, inventory settings, dan migration. Perubahan product contract harus diuji di Procurement, Inventory, Sales, Distribution, dan Pharmacy yang relevan.
