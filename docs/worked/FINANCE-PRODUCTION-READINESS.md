# Finance & Accounting Production Readiness

> Audit basis: repository source on `main`, inspected 2027-01-02. This document distinguishes implemented code surfaces from runtime-verified behavior. No database or local application runtime was available during this repository pass.

## Ownership

- **Finance** owns operational cash settlement: supplier/customer payments, allocations, supplier advances, expenses, cash transactions and cash transfers.
- **Accounting** owns chart of accounts, account mappings, journal posting, general ledger and accounting reports.
- Finance and Accounting must remain separate modules; business source documents remain owned by Procurement, Sales, Returns, Inventory and Distribution.

## Existing implementation confirmed in source

### Finance backend

- Supplier payment creation: unallocated supplier advance, single purchase-invoice allocation, multi-invoice allocation, and remainder retained as advance.
- Supplier payment void lifecycle with reason and accounting reversal call.
- Customer payment and cash/advance handling.
- Expense recording.
- Cash/bank transfer with optional transfer fee.
- Cash transaction listing and outstanding lookup.
- CSV, Excel and PDF exports for supplier payments, customer payments, expenses, cash transfers and cash transactions.
- Tenant context is resolved from the authenticated user and active organization/unit. Finance list queries filter both organization and unit.
- Supplier payment code includes tenant-scoped idempotency, decimal arithmetic, allocation/outstanding validation, transaction boundary and Accounting posting integration.

### Accounting backend

- Chart of accounts and account mappings.
- Journal entries and journal detail.
- Trial balance and general ledger.
- Journal reconciliation and tax summary.
- Accounting period close.
- Backfill endpoints for purchase and sales cycles.
- Posting methods exist for sales, customer payment/advance, goods receipt, purchase invoice, supplier payment/allocation/reversal, expense, cash transfer, returns, distribution delivery and stock/inventory adjustment.
- Accounting migrations create the double-entry core and journal immutability/account-type guards.

### Frontend surfaces

- Finance: supplier payments, supplier payment void modal, customer payments, expenses, cash transactions, cash transfers, cashflow report and export actions.
- Accounting: journal view and reports view, including reconciliation and tax summary.
- Finance and Accounting have separate service and type layers.

## Confirmed defects / cleanup

1. **Cash transfer amount validation regex** in `modules/finance/views/CashTransferView.vue` contained a double-escaped decimal point. It has been corrected on the working branch so valid decimal amounts such as `1250.50` can pass the intended validation.
2. Backend contains `modules/Finance/Services/financeServiceBuatanSayaCobaCek.php`, which declares another class named `Modules\\Finance\\Services\\FinanceService`. It appears to be a legacy/experimental duplicate. It is not safe to delete until autoload references and deployment behavior are checked; it should be removed or archived after confirming it is not referenced.
3. Finance permission migrations covered payment, expense, cash transaction, outstanding, export and cash transfer routes, but supplier-payment void was missing. A dedicated void permission migration has now been added. Accounting route permissions were also missing; a granular Accounting permission migration has now been added for setup, COA, mappings, journals, reports, period close and backfill. These changes still require migration execution and RBAC tests.
4. The Finance UI currently models payment methods as labels such as cash/transfer/debit/credit/QRIS. This is not yet equivalent to a managed cash/bank account master with opening balances, account ownership, active status and reconciliation metadata.
5. `PermissionHealthCheckService` checked `permissionsByRoute` before loading route-permission mappings, creating false `route_without_permission` findings. The premature check was removed; the definitive check remains after mappings are loaded.

## Gaps to complete before production sign-off

These are not confirmed as implemented end-to-end in the inspected source:

- Cash/bank account master and per-account ledger balance, opening balance, account status and statement identifiers (P1 implementation still required).
- Bank statement import/matching and a complete bank reconciliation workflow (statement lines, matching rules, unmatched/duplicate handling, approval and closing).
- Cash book / bank book with auditable running balance and drill-through to source documents.
- AP aging, supplier statement, due-date schedule, overdue monitoring and collection/payment workbench.
- AR aging endpoint is now implemented with tenant scope, invoice allocations and an as-of cutoff. Customer statement, credit exposure/limit, aging UI, overdue monitoring and collection workbench remain.
- Formal financial statements: profit & loss, balance sheet and cash flow statement with period comparison and drill-down.
- Expense categories/account mapping governance, expense approval policy, petty cash fund/settlement and cash opname.
- Explicit multi-operator approval/review controls for financial transactions, including separation of duties where configured.
- Complete audit trail for edits, approvals, rejections, reversals, exports and reconciliation actions.

## Required verification matrix

| Area | Required evidence before sign-off |
|---|---|
| Tenant isolation | Cross-organization and cross-unit negative tests for every Finance and Accounting endpoint, including IDs supplied in URL/body |
| Supplier payments | Partial/full/multi-invoice/advance, returns credit, duplicate retry, same-key different-payload rejection, concurrent overpayment, void/reversal |
| Customer payments | Partial/full/advance, invoice and sale references, allocation integrity, duplicate retry, concurrent overpayment, tenant isolation |
| Cash transfer | Source/destination account validation, fee posting, balance invariance, duplicate submission and journal balance |
| Expense | Valid category/account mapping, shift constraint where relevant, approval and posting, duplicate submission |
| Accounting | Balanced journals, mapping scope, closed period rejection, immutable posted journal, reversal, trial balance/GL reconciliation |
| Reports | Reconcile totals to source ledgers and journal lines; date boundaries and tenant filters |
| Authorization | View/create/void/export permissions tested independently for each route and role |
| Frontend | Build, typecheck, validation, loading/error/empty states, double-submit prevention and cross-tenant session switching |

## Delivery order

1. Complete route/permission/tenant audit and close any cross-tenant access. (Accounting and supplier-payment-void plus AP/AR aging route permission mappings have been added; execution and negative authorization tests remain.)
2. Run and extend integration tests for payment, allocation, cash and journal atomicity/concurrency.
3. Fix Finance UI/service defects and remove duplicate/legacy implementation safely. Cash-transfer submission now accepts a tenant-scoped idempotency key backed by a unique index; same-key/same-payload retries return the existing transfer and same-key/different-payload retries are rejected.
4. Implement managed Cash & Bank accounts and bank reconciliation.
5. Implement AP/AR aging, statements and collection workbenches.
6. Implement financial statements and period-close controls.
7. Run backend tests, frontend typecheck/build and end-to-end workflows on a real local database before production sign-off.

## P1 delivery status (2027-01-02)

| P1 workstream | Current implementation status |
|---|---|
| Cash & Bank Management | Existing transfer/cash transaction flows remain. Tenant-scoped cash-transfer idempotency is added. Managed cash/bank accounts, opening balances and account-level running ledger are not yet implemented. |
| AR/AP Aging and Statements | Tenant-scoped AR/AP aging endpoints are added with date cutoffs and payment allocation handling. Statement documents, aging UI/workbench, credit exposure and collection workflow remain. |
| Bank Reconciliation | Not implemented end-to-end. |
| Financial Statements | Formal P&L and balance sheet endpoints plus a frontend summary view are now added from posted journal lines. Cash-flow statement, comparative periods, account-level drill-down and report print/export remain. |
| Expense Approval and Petty Cash | Not implemented end-to-end; expenses currently post cash movement and accounting immediately. Approval workflow must be introduced without breaking existing posted transactions. |

Migration versions for the new Accounting/Finance permission migrations were moved to unique versions to avoid colliding with the existing organization RBAC navigation migration.

## Status

**Not yet production-certified.** The core settlement and double-entry posting foundations exist in source, but repository inspection alone does not prove migrations are applied, routes are registered correctly, tenant isolation is complete, or the business workflows pass against the live schema.
