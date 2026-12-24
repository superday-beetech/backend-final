# Modul Inventory

## Tanggung jawab
Inventory adalah pemilik stock ledger, balance, location, batch/lot/serial identity, receipt/issue, stock adjustment, stock opname, transfer, valuation, dan policy stok.

## Service yang ditemukan
- `InventoryService`, `InventoryBalanceService`, `InventoryPolicyService`, `InventoryScopeService`.
- Subdomain: `Receipt/`, `Adjustment/`, `Opname/`, `Transfer/`, `Location/`, `Query/`, `Support/`.
- Operasi inti balance: `receiveInventory()`, `consumeInventory()`, `reverseReceiptLayer()`, `syncBatchBalance()`.
- `SalesServiceFactory` membangun `InventoryBalanceService` untuk Sales.
- `DeliveryService` membangun InventoryBalanceService menggunakan koneksi DB yang sama.

## Policy
`InventoryPolicyService` menggabungkan default policy, resolved settings, dan product override. Field yang terlihat:
- `tracking_method`: identitas stok (contoh lot/serial/none sesuai validasi domain).
- `issue_strategy`: urutan pemilihan stok saat issue, misalnya FIFO/FEFO/manual.
- `costing_method`: metode valuasi biaya (misalnya FIFO/weighted average sesuai implementasi).
- `requires_expiry`
- `allow_negative_stock`
- `stock_managed`

**Jangan menyamakan issue strategy dengan costing method.** FEFO mengatur batch mana yang dikeluarkan berdasarkan expiry; FEFO bukan metode valuasi akuntansi. FIFO dapat muncul pada kedua dimensi dengan arti berbeda. Weighted Average adalah metode valuasi, bukan aturan expiry rotation.

## Konsep data
- Product dan base unit berasal dari Master.
- Stock location berada dalam organization/unit.
- Stock identity dapat melibatkan batch/lot atau serial.
- Inventory ledger/movement dan balance/layers adalah sumber kebenaran stok; jangan mengganti dengan update quantity pada product master.
- Transfer memindahkan stok antar lokasi/unit sesuai status dan receipt process.
- Stock adjustment/opname adalah proses koreksi terkontrol dengan audit.

## Integrasi
- Procurement Goods Receipt: receive stock.
- Sales/POS: consume stock saat penjualan diposting.
- Logistic delivery: consume stock untuk pemenuhan order distribusi.
- Return: stock masuk/keluar sesuai arah retur.
- Accounting: adjustment dan peristiwa stok tertentu dapat menghasilkan jurnal.
- Master: product/unit/tracking settings.

## Invariants
1. Tenant organization/unit harus cocok untuk product, location, batch, movement, receipt, transfer.
2. Batch nullable harus tetap nullable; jangan gunakan 0 sebagai sentinel.
3. Negative stock harus mengikuti policy dan tidak boleh lolos di jalur alternatif.
4. Quantity harus dikonversi ke base unit sebelum balance/layer mutation.
5. Issue strategy harus memilih layer yang tepat; costing method menentukan biaya.
6. Movement, layer, balance dan sumber dokumen harus atomik.
7. Reversal tidak boleh membuat layer/balance negatif atau menggandakan stok.
8. Transfer harus membedakan source, destination, in_transit, received, cancelled sesuai state yang dipakai.

## Pengembangan dan test
Test yang terlihat saat penelaahan: issue strategy resolver dan transfer payload. Perlu integration test untuk receipt/issue, lot/serial, FEFO/FIFO selection, FIFO/weighted-average costing, negative-stock guard, transfer antar-unit, adjustment/opname, reversal, dan concurrent issue. Jangan mengklaim seluruh matrix costing sudah teruji hanya dari resolver test.
