# Modul Return

## Tanggung jawab
Return mengelola purchase return dan sales return. Ia menghubungkan barang yang dikembalikan dengan dokumen sumber, inventory effects, invoice credits/settlement, dan accounting reversal/posting.

## Service
- `ReturnsService`: create/post purchase return, create/post sales return, list/detail.
- `PurchaseReturnSettlement`: settlement purchase return dengan rows, user, dan tenant.
- `Support`: helper domain return.

## Purchase return
Format source yang terlihat mengacu pada goods receipt dan goods receipt item, termasuk batch dan quantity. Service mengunci PO, PO items, GR untuk menjaga lock order bersama receipt/invoice posting. Purchase return dapat mengurangi kuantitas yang belum ditagihkan dan/atau membentuk invoice credit/settlement berdasarkan prosesnya.

## Sales return
Sales return mengacu pada sale dan item sumber. Posting return berdampak pada stok (sesuai kondisi barang dan aturan) serta accounting sales-return.

## Integrasi
- Procurement: source PO/GR/receipt item dan purchase invoice.
- Inventory: stock movement/receipt or issue effect.
- Finance: posted purchase return credit memengaruhi supplier outstanding.
- Accounting: purchase return, settlement, sales return.
- Master: product/unit.
- Core: tenant and actor.

## Invariants
- Return harus merujuk source document/item yang valid dan tenant-matched.
- Returned quantity tidak boleh melebihi quantity eligible yang belum diretur.
- Batch/lot identity harus dipertahankan bila diperlukan.
- Draft/void return tidak boleh dihitung sebagai posted payable credit.
- Posting/reversal harus idempotent dan tidak menggandakan stock/accounting effect.
- Lock order purchase order -> PO items -> goods receipt dipertahankan bila service menggunakannya.

## Test
Return quantity/credit math, partial returns, multiple returns, return before/after invoice, posted/void credit behavior, stock identity, cross-tenant references, concurrent return vs invoice/payment, journal reconciliation.
