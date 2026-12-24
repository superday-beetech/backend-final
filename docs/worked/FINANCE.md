# Modul Finance

## Tanggung jawab
Finance mengelola transaksi kas dan settlement operasional, bukan chart of accounts atau general ledger. Accounting adalah pemilik journal/ledger.

## Service utama
`FinanceService` menyediakan:
- supplier payment (termasuk multi-invoice allocation dan advance);
- payment allocation terhadap purchase invoice;
- void supplier payment;
- customer payment;
- cash transfer;
- expense;
- outstanding/payable validation;
- cash transaction creation.

## Supplier payment
Flow pembayaran supplier mengikat payment header, allocation rows, invoice outstanding, posted return credits, cash transaction, dan Accounting posting. Idempotency key dipakai untuk retry-safe behavior; same key dengan payload berbeda harus ditolak. Void payment harus membalik allocation/outstanding dan accounting effect sesuai lifecycle, bukan menghapus jejak transaksi.

## Customer payment
Finance menyediakan customer payment/advance yang terhubung ke sale dan Accounting. Jangan menganggap semua sale harus lunas pada saat posting; periksa status payment dan outstanding semantics pada Sales/Finance service.

## Cash transfer dan expense
Cash transfer memindahkan saldo antar akun kas/bank melalui workflow dan accounting posting. Expense dapat mensyaratkan cashier shift aktif pada konteks tertentu. Shift locking harus memakai koneksi DB transaksi yang sama agar close shift tidak race terhadap pencatatan expense.

## Integrasi
- Procurement invoice: supplier payable/outstanding.
- Return: posted purchase return credits mengurangi payable sesuai settlement rules.
- Sales: customer payment/advance dan sale reference.
- Accounting: supplier/customer payment, expense, cash transfer, reversal.
- Cashier shift: kasir dan cash operations.
- Core: tenant, actor, numbering.

## Invariants
- Outstanding harus menghitung payment/allocation yang statusnya posted dan return credit yang posted.
- Void payments tidak boleh mengurangi payable.
- Return draft/void tidak boleh menjadi credit.
- Payment allocation tidak boleh melebihi outstanding setelah credit yang sah.
- Idempotency key tenant-scoped dan payload-bound.
- Semua money math memakai decimal/BCMath; hindari float.
- Cash transaction, payment, allocation, dan journal harus konsisten.
- Payment void/reversal harus aman terhadap duplicate/retry.

## Catatan kualitas
Finance service berisi transaksi yang langsung memengaruhi uang sungguhan. Test wajib mencakup multi-invoice, partial/full/advance, void, return credits, same-key concurrent retry, different-key overpayment race, cash ledger, journal balance, and tenant isolation. Keberadaan CI umum tidak membuktikan seluruh skenario ini.
