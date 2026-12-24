# Modul Distribution

## Tanggung jawab
Distribution mengelola pesanan distribusi/penjualan grosir berbasis customer dan item. Ini berbeda dari POS cashier sale dan berbeda dari Logistic delivery fulfillment.

## Service
`DistributionService` memiliki `createDistributionOrder()` dan domain order validation. Router/controller API V1 menggunakan `DistributionApiController`.

## Data flow
- Customer dan product dipilih dari master data.
- Distribution order menyimpan header, items, harga, diskon, dan total.
- Logistic membuat delivery yang merujuk distribution order.
- Return/Accounting menangani dampak retur dan delivery.

## Integrasi
- Master: customer/product/units/prices.
- Core: tenant, numbering, settings.
- Logistic: pemenuhan distribution order.
- Inventory: delivery mengonsumsi stok melalui Logistic.
- Accounting: Distribution delivery/return journal melalui AccountingService.
- Return: distribution/sales return jika sumber dokumen mendukung.

## Batas
- Distribution order adalah order komersial; bukan bukti barang telah dikirim.
- Delivery document berada di Logistic.
- Stock movement berada di Inventory.
- Journal berada di Accounting.
- Jangan menambahkan status delivery pada order jika delivery service menjadi pemiliknya tanpa kontrak eksplisit.

## Catatan implementasi
Service yang ditelaah menggunakan tenant context, transaksi, customer/product validation, dan perhitungan subtotal/discount. Ada perhitungan float di sebagian service; saat mengubah nilai uang/quantity, migrasikan ke decimal/BCMath dan verifikasi schema precision. Jangan menyalin pola float sebagai standar.

## Test
Order creation/update/status, price/discount boundary, customer/product tenant visibility, partial delivery, cancelled order/delivery, stock deduction, accounting delivery/return and reconciliation.
