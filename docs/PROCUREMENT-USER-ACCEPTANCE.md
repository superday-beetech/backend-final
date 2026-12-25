# ACN Procurement-to-Payment — User Acceptance Runbook

Document status: **Ready for controlled staging/UAT execution**  
Related design contract: [PROCUREMENT-PRODUCTION-PLAYBOOK.md](./PROCUREMENT-PRODUCTION-PLAYBOOK.md)  
Audience: procurement requester, reviewer, approver, warehouse operator, finance operator, accounting reviewer, and business owner.

This runbook is an execution guide, not evidence that a scenario has already passed. Record the actual operator, environment, transaction references, screenshots/export references, and result for every scenario.

## 1. Test environment and safety

- Execute only in a dedicated staging/UAT organization and database. Never use live cash/bank or production stock for these tests.
- Confirm a recent backup and a tested restore point before testing migrations or reversal workflows.
- Use a dedicated test supplier and clearly identifiable test SKUs. Do not reuse active production invoice numbers.
- Use an open accounting period and verified account mappings.
- Keep the test data isolated by organization and active unit.
- Do not delete posted records manually. Use the supported reversal, return, or cancellation workflow.
- Do not run destructive migration/integration tests against `cakra_apps`; the automated integration suite requires a dedicated database ending in `_test`.

## 2. Required test actors and access

| Actor | Responsibility | Minimum access to validate |
|---|---|---|
| A — Requester | Create/edit PO and submit | PO view/create/edit/submit |
| B — Reviewer | Review the submitted request | PO view and configured review-stage permission |
| C — Final approver | Final approval | PO view and final approval-stage permission |
| D — Warehouse | Create and post GR | GR view/create/post; inventory receipt permissions |
| E — Finance | Create/verify/post supplier invoice and payment | Invoice view/create/verify/post; supplier payment create/void |
| F — Accounting reviewer | Reconcile journals and balances | Accounting journal/ledger/report read |

Use distinct user accounts for A, B, and C. If the organization uses a one-person approval process, test the default unconfigured workflow separately; do not configure a multi-stage workflow and then share all stage permissions with one operator.

## 3. Pre-flight checklist

Record the environment, organization, unit, and user IDs in the UAT evidence log (do not paste passwords or tokens).

- [ ] Test organization and active unit are correct.
- [ ] Supplier is active and belongs to the test organization.
- [ ] Test products are active, purchasable, and have correct base/purchase units and conversion factors.
- [ ] At least one stock-managed product exists for each tracking mode being tested: none, lot, and serial (where applicable).
- [ ] Active inventory receiving location exists for the test unit.
- [ ] Product inventory policies, costing method, expiry requirements, and negative-stock policy are confirmed.
- [ ] Required chart-of-account mappings exist: inventory asset, GRNI, accounts payable, supplier advance, expense/tax, and cash/bank account for the selected payment method.
- [ ] Accounting period is open for all test document dates.
- [ ] PO workflow configuration is saved and the required permissions are assigned to separate roles.
- [ ] The operator accounts have the intended permissions and no unintended superadmin bypass is used.
- [ ] The test supplier has no conflicting invoice number from an earlier test.

## 4. Scenario A — Segregated PO approval

1. Sign in as A and create a PO with at least two product lines, quantities, prices, expected date, and notes.
2. Save as draft. Confirm the PO number is generated once and remains stable.
3. Edit the draft. Confirm header totals and line totals recalculate consistently.
4. Submit the PO. Confirm status changes to pending and the configured workflow round is visible.
5. As A, attempt to process an approval/rejection step. Expected: forbidden response; no status or approval ledger change.
6. As B, process the review step. Confirm actor, timestamp, and stage status are recorded.
7. As B, attempt to process the next stage. Expected: forbidden response because a prior stage was already processed by B.
8. As C, process final approval. Confirm PO becomes approved and approval history retains both B and C.
9. Open the PO as a read-only user. Confirm there are no executable actions outside that user's permissions.

Expected result: only the distinct authorized actors can progress the configured workflow; the requester cannot approve their own PO; no stage can be processed twice.

## 5. Scenario B — Rejection and resubmission

1. Create and submit a new PO as A.
2. As B or the designated reviewer, reject with a meaningful reason.
3. Confirm PO status is rejected and the rejection reason/actor/time appear in history.
4. As A, edit the rejected PO and resubmit.
5. Confirm a new workflow round is created; the prior round remains immutable.
6. Process the new round with distinct authorized actors.

Expected result: resubmission does not overwrite the first decision history or reuse a completed stage.

## 6. Scenario C — Partial and multiple goods receipts

1. Approve and issue a PO for 10 units of a stock-managed SKU.
2. As D, create a GR for 6 units. Save as draft.
3. Confirm draft GR reserves 6 units against the PO but does not increase on-hand stock.
4. Attempt to create another draft GR that would make total posted plus draft receipt quantity exceed 10. Expected: conflict and no extra reservation.
5. Post the first GR. For lot/serial-tracked products, supply valid unique batch/serial detail and expiry data required by policy.
6. Confirm accepted quantity is reflected in stock once, and PO status is partial.
7. Create and post a second GR for the remaining 4 units.
8. Confirm PO status becomes received and total received quantity is 10.
9. Retry the same post request or double-click the post action. Expected: no duplicate stock movement, batch, inventory layer, or journal.

Expected result: draft reservations prevent over-receipt; posted receipts affect stock exactly once; multiple partial receipts reconcile to PO quantities.

## 7. Scenario D — Invoice validation and posting

1. Create a stock invoice linked to the intended posted receipt lines.
2. Confirm allocated receipt quantities cannot exceed remaining un-invoiced receipt quantities.
3. Attempt to link a receipt from another organization/unit. Expected: not found/forbidden; no allocation is written.
4. Enter the supplier's original invoice number and verify.
5. Create another invoice for the same supplier with the same normalized supplier invoice number. Expected: conflict; the duplicate cannot be verified.
6. Post the verified invoice.
7. Confirm invoice status is posted, source receipt allocations remain traceable, and the journal is balanced.
8. Verify the invoice's AP balance and the receipt's GRNI clearing against the actual accounting policy and price/tax variances.
9. Repeat with an expense invoice, confirming expense lines do not require GR allocations.

Expected result: duplicate supplier invoices and incomplete/overlapping receipt allocations are blocked; posting is atomic and balanced.

## 8. Scenario E — Partial, full, and multi-invoice supplier payments

1. Create a supplier payment against a posted invoice for less than its outstanding balance.
2. Confirm payment amount, invoice allocation, cash/bank outflow, and journal are committed together.
3. Confirm invoice remains partially paid and outstanding equals the original payable less active allocations and posted return credits.
4. Create a second payment for the remaining outstanding amount. Confirm invoice becomes fully paid.
5. Create two more posted invoices for the same supplier.
6. Create one payment and allocate it across both invoices. Confirm each allocation is traceable and the combined allocated amount does not exceed payment amount or invoice outstanding.
7. If payment exceeds selected invoice balances, confirm only the explicitly displayed remainder becomes supplier advance.
8. Replay the exact same idempotency key and payload. Expected: the existing payment is returned, with no duplicate cash transaction, allocation, or journal.
9. Reuse the same idempotency key with a different payload. Expected: conflict/validation error.
10. Attempt an allocation to another supplier's invoice or an invoice from another unit. Expected: blocked.

Expected result: partial/full/multi-invoice allocations reconcile; excess funds are explicit supplier advance; retry is safe and cross-supplier allocation is blocked.

## 9. Scenario F — Supplier returns and credits

1. Create a supplier return from the source posted GR and identify whether the quantity has already been invoiced.
2. Validate returned quantities against accepted receipt quantity less previous returns.
3. Post the return and confirm inventory is reduced once.
4. If the return is linked to a posted invoice, confirm the credit reduces invoice outstanding only after return posting.
5. If the invoice is unpaid, confirm payable outstanding is reduced by the posted credit.
6. If the invoice is already paid, validate the supported credit/advance/refund settlement path. Do not assume an automatic cash refund unless a supported settlement transaction is explicitly recorded.
7. Attempt to void the original invoice while active payment allocations or posted return credits exist. Expected: blocked until dependent records are correctly reversed/settled.

Expected result: return quantity, stock, invoice credit, AP, and accounting entries reconcile without rewriting posted source records.

## 10. Scenario G — Cancellation, reversal, and retry

- Cancel a draft PO with no downstream documents; confirm status and reason.
- Attempt to cancel a PO with draft GR reservations; expected: blocked until reservations are released.
- Attempt to cancel/void a posted GR whose stock layers have been consumed or whose receipt is linked to an active invoice/posted return; expected: blocked with an actionable reason.
- Void an eligible posted GR; confirm stock and journal reversal are linked to the original source.
- Void an eligible supplier payment; confirm payment, allocations, allocation journals, cash/bank movement, and payment journal are reversed exactly once.
- Retry each reversal. Expected: deterministic conflict or idempotent existing reversal; never duplicate reversal journals or cash transactions.

## 11. Scenario H — Concurrent and tenant-isolation checks

Use two browser sessions and distinct users.

- Submit the same PO approval action from both sessions. Exactly one transition may succeed.
- Attempt two GR drafts concurrently against the same remaining PO quantity. Combined reservations must not exceed the ordered quantity.
- Submit the same payment payload twice with the same idempotency key. Exactly one payment/cash/journal set may exist.
- Attempt two different payments concurrently against the same invoice outstanding. Combined allocations must not exceed outstanding.
- Switch active unit/organization and try to open prior tenant document IDs directly. No foreign tenant data may be returned or changed.
- Retry after a simulated network timeout. Confirm the UI recovers the committed document instead of creating another transaction.

Expected result: row locks, state checks, tenant scoping, and idempotency prevent over-receipt, overpayment, duplicate journals, and cross-tenant access.

## 12. Reconciliation worksheet

For every test PO, record these totals from authoritative reports/ledgers:

| Reconciliation | Expected equation |
|---|---|
| PO received | Sum of posted accepted GR quantities by PO line |
| PO remaining | Ordered quantity − posted received quantity − cancelled remainder |
| Inventory movement | Posted accepted GR base quantity − posted returns/adjustments |
| Invoice allocation | Sum of receipt allocation base quantities per invoice line |
| Invoice outstanding | Posted invoice total − active posted payment allocations − posted return credits |
| Payment remaining | Posted payment amount − active payment allocations |
| Supplier advance | Payment amount − allocated amount (where explicitly supported) |
| Journal | Total debits = total credits per posted journal |
| Source-to-ledger | PO/GR/invoice/payment/return references map to the expected journal and stock records |

A mismatch is a release blocker. Capture the source document IDs and the corresponding stock, AP, cash/bank, and journal references.

## 13. Evidence record template

For each scenario, record:
- Scenario ID and date/time (include timezone)
- Environment, organization and unit
- User role/account label (never password/token)
- PO, GR, invoice, payment, return and journal document numbers/IDs
- Steps performed and actual result
- Expected vs actual quantity and amount
- Screenshot/export/log reference
- Pass/fail/blocked
- Defect ticket/reference and reproduction steps
- Tester sign-off

## 14. Exit criteria

UAT is accepted only when:
- all scenarios marked mandatory have passed with evidence;
- there are no unresolved critical/high severity defects;
- quantity, payable, cash/bank, return-credit and journal reconciliations match;
- role separation and tenant isolation pass using real user accounts;
- operators can recover from validation errors, conflicts, retries, and partial transactions;
- finance and warehouse operators sign off on the resulting ledgers;
- the business owner accepts the workflow and the release/deployment/rollback notes are current.

Do not mark the system production-ready solely because GitHub CI or PHPUnit passes. CI validates automated technical checks; this runbook validates the actual business process with user-operated accounts and controlled staging data.
