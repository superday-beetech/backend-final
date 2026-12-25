# ACN Procurement-to-Payment Production Playbook

Status: **Baseline and execution contract**  
Work branch: `release/production-procurement-payments`  
Base branch: `main`  
Scope: Purchase Request/Order through Goods Receipt, supplier invoice, supplier payment, returns, accounting journals, and operational UX integration.

> This document is the durable project memory for this workstream. Update it in the same commit as every material business-rule, API, schema, or workflow change. Do not mark a control complete from code inspection alone.

## 1. Mission and definition of done

Deliver one coherent, tenant-safe, auditable procurement-to-payment process that operators can use without developer intervention. The target is production readiness, not merely passing unit tests or removing visible errors.

A workflow is complete only when:
- its business rule, state transition, authorization, API contract, persistence, and UI action agree;
- success and failure paths are deterministic and recoverable;
- partial quantities and partial amounts are represented correctly;
- retries and concurrent requests cannot create duplicate stock, liabilities, payments, or journals;
- all displayed totals reconcile to persisted source transactions;
- organization and unit boundaries are enforced server-side;
- operational scenarios have been exercised with realistic users and data.

## 2. Target business lifecycle

1. Request / draft PO: operator selects supplier, unit, items, quantities, prices, tax/discount and delivery terms.
2. Review: authorized reviewer checks completeness, supplier, price, budget/policy, and stock context.
3. Approval: authorized approver approves or rejects with actor, timestamp and reason. Separation of duties is policy-driven; requester must not silently approve their own request where policy forbids it.
4. Order issuance: approved PO receives immutable business number and is sent/printed/exported as needed.
5. Goods receipt: warehouse operator receives against PO; allow partial receipts, over/under receipt policy, damaged/rejected quantities, multiple receipts, lot/expiry/serial requirements, and traceability to PO lines.
6. Supplier invoice: finance records invoice against received/ordered quantities according to policy; duplicate supplier invoice detection and invoice-vs-PO-vs-GR variance controls are mandatory.
7. Supplier payment: finance allocates payment to one or more invoices; support partial, full, advance/on-account and overpayment only where explicitly modeled. Record payment method, cash/bank account, reference, date, actor and evidence.
8. Return / debit adjustment: returns reference the original receipt/invoice, restore or reduce stock correctly, adjust payable balance, and preserve the original audit trail.
9. Accounting: post balanced journals exactly once at the correct business event; reverse through compensating entries, never by silently rewriting posted history.
10. Reconciliation and reporting: PO ordered vs received, invoice vs receipt, payable aging, payments vs allocations, stock ledger, and journal totals reconcile.

## 3. Non-negotiable invariants

### Tenant and authorization
- Resolve organization and active unit from authenticated server context; never trust client-supplied tenant IDs without authorization checks.
- Scope every read, update, delete, approval, receipt, invoice, payment, return and attachment to the authorized organization/unit.
- Enforce permission at API/service boundary, not only by hiding frontend buttons.
- Support delegated multi-operator workflow with actor attribution and separation-of-duty rules.

### State and audit
- Use explicit state machines; reject illegal transitions with stable domain errors.
- Preserve actor, timestamp, reason, source reference and before/after state for material transitions.
- Posted/paid/received records are not casually editable. Corrections use controlled reversal, adjustment or cancellation workflows.
- Never report a transition as successful until the database transaction commits.

### Quantity and money
- Use decimal-safe monetary arithmetic and explicit currency/rounding rules.
- Track ordered, received, accepted, rejected, invoiced, returned, paid and outstanding quantities/amounts separately.
- Prevent receiving or invoicing beyond policy limits; make tolerances explicit and auditable.
- Payment allocation totals must equal the allocated portion of the payment and must not exceed invoice outstanding unless a modeled credit/advance exists.
- Derive outstanding balances from durable allocations/ledger entries; do not rely on stale UI totals.

### Concurrency and idempotency
- Lock the relevant PO/receipt/invoice/payment rows or use equivalent optimistic concurrency controls during state-changing operations.
- Enforce unique business keys and idempotency keys at database level where appropriate.
- Recheck balances and state inside the transaction immediately before writing.
- Duplicate submissions, network retries and double-clicks must not duplicate GR items, stock movements, payable postings, payments or journals.
- Use a documented lock order to reduce deadlocks; retry only known transient failures safely.

### Inventory and accounting
- A posted accepted receipt updates stock once, using the configured tracking and costing policies.
- Rejected/damaged goods do not become available stock.
- A supplier invoice creates or updates liability only under the agreed invoice-posting rule; invoice posting and payment posting are distinct events.
- Payment reduces payable through allocations and posts cash/bank counterpart once.
- Returns and reversals produce compensating stock and accounting effects linked to original transactions.
- Journal lines must balance; posted journals are immutable and source-event posting is idempotent.

## 4. Repository architecture observations (initial baseline)

Backend repository: `superday-beetech/backend-final`
- Framework baseline from `composer.json`: PHP ^8.2, CodeIgniter ^4.7, Shield ^1.4, PHPUnit ^10.5.
- A dedicated `modules/Procurement` module exists.
- Procurement module tree includes `PurchaseApiController.php`, `GoodsReceiptApiController.php`, `PurchaseInvoiceApiController.php`, purchase-order and goods-receipt models, `ProcurementService.php`, and `PurchaseInvoiceService.php`.
- Separate `modules/Finance`, `modules/Inventory`, `modules/Accounting`, and `modules/Return` modules exist.
- Backend root README is currently only a placeholder. This playbook is the starting durable workflow specification.

Frontend repository: `superday-beetech/frontend-final`
- Vue 3 + TypeScript + Vue Router + Pinia + Axios + Tailwind CSS 4 + `@lucide/vue`.
- Existing procurement-related entry points include `dashboard/views/ProcurementDashboardView.vue`; finance has `SupplierPaymentView.vue` and `SupplierPaymentFormModal.vue`.
- Frontend package scripts include typecheck, lint, build, and Vitest. These are quality gates, not substitutes for operator acceptance.
- The initial module inventory did not show a top-level `modules/procurement` directory. Verify the actual PO/GR/invoice screens and route ownership before restructuring; do not create a parallel workflow or duplicate existing business logic.

These are repository-structure observations only. They do not prove the workflows are correct or complete.

## 5. Required implementation work packages

| ID | Work package | Required outcome |
|---|---|---|
| P2P-01 | Domain and state audit | Map entities, statuses, transitions, constraints and ownership end-to-end |
| P2P-02 | API contract | Stable request/response/error contracts; tenant context and permission rules |
| P2P-03 | PO lifecycle | Draft, edit, submit, review, approve/reject, issue, cancel and revision rules |
| P2P-04 | Receiving | Partial/multiple GR, accepted/rejected/damaged quantities, stock integration |
| P2P-05 | Invoice | Supplier invoice capture, duplicate detection, variance validation and posting |
| P2P-06 | Payment | Partial/full payment, multi-invoice allocation, payment reversal and reconciliation |
| P2P-07 | Returns | PO/GR/invoice-linked return and payable/stock/accounting correction |
| P2P-08 | Accounting | Idempotent balanced journals, posting guards, reversal and reconciliation |
| P2P-09 | RBAC and delegation | Realistic requester/reviewer/approver/warehouse/finance roles and separation of duties |
| P2P-10 | Frontend workflow | Task-oriented navigation, status timeline, contextual actions, validation and error recovery |
| P2P-11 | Quality and security | Regression, tenant isolation, concurrency, idempotency and permission tests |
| P2P-12 | Operational acceptance | Execute realistic end-to-end scenarios with user roles and record evidence |

## 6. Required operator scenarios

At minimum, acceptance must cover:
- one operator creates and submits; another reviews; a distinct approver approves;
- rejection with reason, correction and resubmission;
- PO with multiple lines and multiple partial receipts;
- accepted, rejected and damaged goods in one receipt;
- invoice quantity/price mismatch and policy-based resolution;
- duplicate supplier invoice attempt;
- partial invoice payment followed by remaining balance payment;
- one payment allocated across multiple invoices;
- failed payment attempt and safe retry;
- return after receipt and after invoice posting;
- cancellation before and after downstream events, with correct restrictions;
- two users acting concurrently on the same PO/invoice/payment;
- cross-organization and cross-unit access attempts;
- repeated API submission and double-click from UI;
- reconciliation from PO through stock, payable, payment and journal.

## 7. UX acceptance contract

- Every visible action must have a real business effect or be clearly disabled with an explanation.
- Every action must show loading, prevent duplicate submission, report success/failure and refresh the authoritative state.
- Detail screens must show status, responsible actor, timestamps, linked documents, quantities and financial balances.
- Present the next permitted action based on state and permission; do not expose impossible actions.
- Provide contextual navigation between PO, GR, invoice, payment, return and journal.
- Preserve filters, pagination, active row/context and scroll position where appropriate.
- Confirm irreversible actions and explain their downstream effects.
- Empty, loading, validation, permission-denied, conflict, network-error and partial-success states must be designed, not left as raw exceptions.
- Responsive layout must support desktop operations and practical tablet/mobile review.

## 8. Change and documentation discipline

For every material change, append an entry to the work log below and update:
1. affected business rule and state transition;
2. backend file/API/schema references;
3. frontend file/route/action references;
4. migration and rollback considerations;
5. tests executed and their actual result;
6. manual/operator scenario and evidence;
7. known risks and follow-up.

Do not write "passed" unless the command/scenario was actually run. Record exact command, environment, date, result and limitations. Do not use tests that mock away the behavior being claimed as end-to-end proof.

## 9. Work log

### 2026-12-25 — Workstream initialized
- Created the paired work branch from `main`: `release/production-procurement-payments`.
- Confirmed backend and frontend repository access and branch existence.
- Inspected repository manifests and initial module trees.
- Confirmed backend Procurement module and separate Finance, Inventory, Accounting and Return modules.
- Confirmed frontend procurement dashboard and supplier payment UI entry points.
- Added this production playbook as the shared backend-side business contract.
- No application code, database migration, API behavior, UI behavior, automated test or operator workflow has yet been changed or executed in this initialization entry.
- Next: inspect PO, GR, invoice, payment, inventory and accounting implementations together; map each state transition and API contract before making coordinated fixes.

## 10. Release gate

Do not merge to `main` until:
- all P2P work packages are implemented or explicitly accepted as out of scope;
- migrations are reviewed for existing-data safety and rollback strategy;
- automated checks are green and their outputs are recorded;
- multi-tenant, permission, concurrency and idempotency scenarios are verified;
- operator acceptance scenarios are completed with evidence;
- frontend has no dead links/actions or misleading status indicators;
- reconciliation proves PO, receipt, inventory, invoice, payable, payment and journal totals agree;
- release notes, deployment steps, backup/restore and rollback instructions are current.

### 2026-12-25 — Source mapping and first transaction review
- Mapped the actual backend service surface: PO draft/update/submit/approve/reject/cancel; GR draft/delete; supplier invoice create/verify/post/void/payment allocation; and supplier payable queries.
- Confirmed PO approval workflow snapshots stage permissions and enforces the active stage permission in the service. This is a code observation, not proof of multi-user acceptance.
- Confirmed supplier invoice verification checks supplier invoice-number duplicates under a supplier-row lock and validates receipt allocations before changing status.
- Confirmed invoice posting invokes AccountingService for expense or stock invoices and is guarded by verified status plus dependency locks.
- Confirmed supplier payment allocation locks payment and invoice rows, calculates remaining payment/invoice balances, considers posted return credits, and requires source payment/invoice journals.
- Review warning: invoice allocation can update an existing allocation cumulatively while invoking the accounting allocation-posting method with both the new increment and cumulative amount. This must be traced into AccountingService and the journal schema before declaring the behavior correct; no speculative code change was made.
- Review warning: frontend PO/GR/invoice screens are located under `modules/pharmacy/procurement`, while backend has a top-level generic `modules/Procurement`. Do not relocate or duplicate this area until menu ownership, API consumers and pharmacy-vs-generic scope are mapped.
- No tests or live transactions were run. Findings are source-level observations only.
- Next: trace accounting allocation posting, supplier payment creation/void, GR stock posting, route permission filters, migrations/constraints, and existing test coverage.

### 2026-12-25 — Delegated approval duty separation
- Implemented `PurchaseOrderWorkflowDutyPolicy` for explicitly configured PO workflows.
- Configured workflows now reject approval or rejection by the PO requester and reject a later stage action by an actor who already approved an earlier stage in the same workflow round.
- The policy is enforced inside `ProcurementService` for both approval and rejection; frontend permission hiding is not the security boundary.
- Legacy/default workflows without a workflow configuration snapshot remain backward compatible for the existing single-operator path.
- Added `tests/Procurement/PurchaseOrderWorkflowDutyPolicyTest.php` covering default compatibility, requester self-approval denial, same-actor multi-stage denial, and distinct-actor success.
- Executed PHP syntax checks for the policy and test source in a temporary PHP 8.4 runtime: both reported no syntax errors.
- Executed a 4-case PHP smoke test against the policy logic: all 4 cases passed.
- Not yet executed: repository PHPUnit suite, CI, PHP 8.2 runtime check, database integration test, or real multi-user PO workflow. The temporary smoke test is not a substitute for those checks.
- Operational rule: configure an explicit workflow when multiple operators are expected; assign stage permissions to the responsible roles. The default unconfigured workflow remains the backward-compatible single-operator mode.

### 2026-12-25 — Controlled CI and operator acceptance handoff
- Backend GitHub Actions run `51779723666` completed successfully: Composer validation, full PHP syntax scan, MySQL 8.4 migration/integrity scripts (including PO approval/RBAC, inventory, returns, accounting guards), and PHPUnit all passed.
- Frontend GitHub Actions run `51779726446` completed successfully: npm install, Vue/TypeScript typecheck, production build, production dependency audit, and unit tests all passed.
- Added `docs/PROCUREMENT-USER-ACCEPTANCE.md` as the staging execution runbook for segregated roles, PO approval/rejection, partial GR, invoice verification/posting, partial/full/multi-invoice payments, returns, reversals, concurrency, tenant isolation, and ledger reconciliation.
- These CI results are not proof of real operator acceptance. The runbook must be executed against a controlled staging database with distinct requester/reviewer/approver/warehouse/finance accounts before any production-readiness claim.
- Both work branches have been synchronized with the then-current `main` commit; they are ahead of main with no behind commits.
- Draft PRs are open for review and CI; they have not been merged.