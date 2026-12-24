# Modul Procurement

## Tanggung jawab
Procurement mengelola siklus pembelian dari Purchase Order hingga Goods Receipt dan Purchase Invoice. PO dan invoice memiliki lifecycle terpisah tetapi saling terhubung melalui receipt allocations.

## Service utama
- `ProcurementService`: PO, approval workflow, Goods Receipt.
- `PurchaseInvoiceService`: invoice, receipt linking, verify/post/void, supplier payment allocation helpers, payable queries.
- API controllers: `PurchaseApiController`, `GoodsReceiptApiController`, `PurchaseInvoiceApiController`.

## Purchase Order lifecycle
Method yang ditemukan: create/update, submit, approve, reject, cancel, delete, get PO for receipt. Approval workflow mendukung step-based permission, expected step id, dan event recording. Karena itu approval tidak boleh diperlakukan sebagai satu tombol approve tanpa memeriksa step aktif.

## Goods Receipt
GR adalah dokumen penerimaan aktual yang terkait PO. GR draft dibuat dan dikelola oleh ProcurementService. Posting GR pada API dilakukan oleh `GoodsReceiptApiController`, yang mendelegasikan ke `InventoryService::postGoodsReceipt()` lalu ke `GoodsReceiptPostingService`. Posting tersebut menerima batch/serial breakdown, memanggil `InventoryBalanceService::receiveInventory()`, dan memanggil AccountingService untuk posting GR. Jadi, kepemilikan dokumen GR berada di Procurement, sedangkan orkestrasi efek stok saat posting berada pada Inventory. Service Procurement juga melakukan transaction/locking pada PO dan item untuk melindungi kuantitas/order state. Goods receipt dapat parsial atau berulang sesuai validasi quantity dan source.

## Purchase Invoice
`PurchaseInvoiceService` menyediakan:
- create invoice berbasis receipt atau expense/non-stock;
- available receipts dan invoice receipt linking;
- verify, post, void;
- invoice/payment allocation, supplier payables;
- validation invoice quantity against receipt quantity;
- lock dependencies pada invoice/receipt.

Receipt-based invoice harus mengikat kuantitas item invoice pada GR items yang benar. Validasi relasi meliputi tenant, supplier, dan purchase order sumber; jangan hanya mencocokkan ID tanpa scope.

## Integrasi
- Master: supplier, product, unit.
- Core: organization/unit, numbering, settings.
- Inventory: GR posting menerima stock.
- Finance: payment allocation dan outstanding payable.
- Accounting: GRNI/receipt, invoice liability/expense, supplier payment, return settlement.
- Return: purchase return berdasarkan receipt.
- RBAC: workflow permission per step.

## Invariants
- PO, PO item, GR, GR item, invoice, invoice item, allocation harus tenant-consistent.
- Invoice tidak boleh menagih quantity melebihi eligible received quantity.
- Supplier dan PO source harus cocok antara receipt dan invoice.
- Draft/unposted return tidak boleh mengurangi outstanding invoice.
- Hanya payment dengan status yang benar (posted) boleh mengurangi payable.
- Void/reversal harus membalik dampak finansial secara terkontrol.
- Approval event harus merekam actor, step, outcome, dan timestamp.
- Lock order antar PO/receipt/invoice/return harus dipertahankan untuk menghindari deadlock.

## Risiko dan test
E2E wajib: PO multi-step dengan actor berbeda, reject/revise, multiple partial GR, invoice lintas receipt, non-stock invoice, verify/post/void, supplier payment, posted return credit, duplicate request, concurrency, cross-tenant reference rejection, journal reconciliation. CI unit/integration yang ada belum menggantikan UAT workflow multi-user.
