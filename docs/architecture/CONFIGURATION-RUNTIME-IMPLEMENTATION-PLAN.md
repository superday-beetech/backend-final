# Configuration Runtime Implementation Plan — ACN ERP

Tanggal: 1 Januari 2027
Branch acuan: `main`
Status: **targeted call-path trace dimulai; runtime belum diubah.**

Dokumen ini mengubah inventory/matrix menjadi urutan implementasi yang dapat diuji. Tujuannya bukan memindahkan setiap konstanta ke Settings, tetapi memastikan konfigurasi yang memang merupakan kebijakan bisnis mempunyai satu sumber kebenaran dan ditegakkan pada semua jalur transaksi.

## 1. Prinsip implementasi

1. Settings mengendalikan pilihan bisnis yang sah; tidak dapat mematikan tenant isolation, authorization, transaksi database, idempotency, validasi saldo, atau integritas jurnal.
2. Backend menjadi otoritas. Frontend hanya menampilkan metadata dan membantu validasi awal.
3. Satu kebijakan harus berlaku di seluruh jalur yang menghasilkan transaksi yang sama.
4. Data transaksi yang sudah tersimpan tidak boleh berubah ketika metadata/pilihan dinonaktifkan atau diganti.
5. Jangan menambah key generik jika sumber yang tepat adalah master data atau tabel domain.
6. Perubahan runtime dilakukan per irisan vertikal: migration bila perlu, backend, API contract, frontend, test, lalu verifikasi workflow.

## 2. Priority 0 — Sales policy enforcement (highest risk)

### 2.1 Verified current call paths

| Flow | Observed implementation | Gap |
|---|---|---|
| Direct POS / direct sale | `SalesServiceFactory` resolves `SalesPolicy`; draft creator/updater, item preparation, price policy and discount policy receive the policy. `TaxResolver` applies server tax when `tax_mode=server`, otherwise accepts client tax amount after numeric/non-negative validation. | Client tax mode is not authoritative; policy enforcement exists only in this direct path. |
| Sales Order create | `SalesOrderService::create()` constructs its own DB connection and validates submitted `unit_price`, item discount, header discount and `tax_amount`. It does not resolve/inject `SalesPolicyConfigurationService`, `PricePolicyApplier`, `DiscountPolicy`, or `TaxResolver`. | `price_mode`, discount ceilings, tax mode/rate and sale-date policy are not enforced on SO creation. |
| SO fulfillment + invoice | `SalesFulfillmentService::create()` reads persisted SO prices and discounts, allocates discounts and derives invoice tax from the SO tax ratio / remaining tax. It does not resolve Sales policy. Fulfillment and invoice are created in the same transaction. | It faithfully carries forward untrusted SO monetary inputs; it does not repair missing policy enforcement at SO creation. |
| Sales invoice read | `SalesInvoiceService` is a read/service boundary; invoice is created by fulfillment flow. | Policy must be applied before SO monetary values are persisted, not retroactively on invoice reads. |

### 2.2 Controller/API boundary confirmation

The API controllers instantiate these services directly: `SalesOrderApiController` creates `SalesOrderService`, and `SalesFulfillmentApiController` creates `SalesFulfillmentService`. Neither controller injects or applies a Sales policy. This confirms the gap is below the HTTP form layer and must be fixed in service boundaries; adding frontend validation alone cannot close it.

`ProductPriceResolver` is an existing Master service backed by `ProductPriceRepository::findEffective()`. It is the first candidate for authoritative price resolution, but the implementation still needs to inspect its full input contract (customer type, quantity, date, organization/unit) and confirm the product fallback behavior before wiring it into Sales Order.

### 2.3 Price resolver contract and implementation blockers

The existing Master `ProductPriceResolver::resolve()` contract is:

`resolve(productId, unitId, quantity, customerType, at)`.

It resolves a row from `product_prices` using the effective date window, minimum quantity, and customer-specific price before general price. The repository returns `null` when no effective price exists. Important consequences for Sales integration:

- Sales Order must pass the actual **sale unit ID** and quantity in that unit; passing base unit ID or stock-converted quantity would select the wrong tier.
- The resolver requires a canonical customer type string. Sales Order currently loads the customer row but the service path does not normalize or pass a customer type to a price resolver. The customer schema/enum and normalization contract must be confirmed before wiring it in.
- A missing effective price must be a deliberate policy outcome (reject under enforce, warn and retain client price under warn, retain legacy behavior under off); it must never silently become zero or an arbitrary product base price.
- Price effective time should be the transaction/order date-time under an explicitly documented timezone rule, not a client-controlled arbitrary timestamp. The current SO order date is date-only, so the service needs a stable end-of-day/current-time convention approved for scheduled price boundaries.
- The resolver signature does not accept organization ID. Before relying on it for SO, verify that product/unit IDs are tenant-scoped and cannot resolve a cross-tenant price row through manipulated IDs. The SO service currently validates product active state and sale-unit association but its product lookup is not visibly tenant-scoped; this must be closed as part of the same security review, not papered over by Settings.

### 2.4 Tax and discount decision gate

The current Sales policy defaults are `tax_mode=client` and `tax_rate_percent=0`; therefore switching tax mode to server without an authoritative tax configuration/account mapping would produce zero tax for existing tenants. Do not change the default or auto-migrate tenants to server mode until tax treatment, tax-inclusive/exclusive pricing, tax account mapping, and invoice journal posting are confirmed.

The Sales Order create path currently accepts `tax_amount` and persists it without recording the rate, tax code, tax basis or calculation source. Fulfillment later allocates the stored order tax proportionally. This is insufficient provenance for a future tax-policy change. New transactions should eventually persist a server-derived tax snapshot (code/rate/basis/amount/source) or a referenced immutable tax version; the exact schema depends on the existing Accounting tax model. Existing transactions must remain readable and unchanged.

Discount enforcement can be shared immediately in principle, but first confirm whether `max_item_discount_percent` is calculated against gross line value and `max_header_discount_percent` against post-item-discount subtotal. The current direct POS helper and SO calculation must use the same basis and rounding; avoid applying both limits against the same base by assumption.

### 2.5 Required target design

**One shared server-side policy application boundary** must be used by both direct sale and Sales Order creation. The policy service should resolve the active organization/unit once per transaction request and provide:

- Price policy: resolve the applicable product/customer/unit price from the existing Master price source. (continued) Under `enforce`, submitted unit price is a display/reference value only and must match or be replaced by the authoritative resolved price. Under `warn`, preserve the accepted value but return a structured warning and record the resolved reference; under `off`, retain legacy behavior. Do not let a client select the mode.
- Discount policy: validate each line discount and header discount against the same configured ceilings and the same rounding convention as direct sale. Apply at SO create/update and any other path that accepts new monetary input. Fulfillment must only allocate the already-approved persisted discount; it must not re-authorize or recalculate it.
- Tax policy: production-safe default should be server-calculated from a server-owned tax basis/rate. Client-supplied tax must not be trusted merely because `tax_mode=client` is configured. Before changing existing behavior, inspect current tax master/accounting requirements and provide an explicit compatibility path for existing transactions. Never silently rewrite posted history.
- Date policy: determine whether `sale_date_max_age_hours` is a direct-sale/offline synchronization rule only or also applies to SO order date. Do not apply a sale-date limit to requested delivery date.

### 2.6 Proposed service boundary

Introduce a small shared policy application component (name to be finalized against existing namespaces) that accepts normalized transaction input and resolved product/customer context, then returns normalized price, discount and tax values plus warnings. It must not open/commit transactions and must not persist records. Callers own their existing transaction boundaries.

Avoid copying policy logic into `SalesOrderService`. Reuse the existing `DiscountPolicy`, `TaxResolver` where semantics fit, and existing Master price resolver rather than building parallel algorithms. If the existing price applier is tightly coupled to POS draft DTOs, extract a shared pure policy service and keep a compatibility adapter for POS.

### 2.7 Compatibility and data safety

- Existing posted Sales and invoices are immutable historical facts.
- Draft SOs created before rollout need an explicit rule: preserve stored amounts, or require a user-triggered reprice/revalidation before approval. Do not silently mutate them during read/list.
- Approved/partially fulfilled SOs must not be repriced automatically; changes require a controlled revision workflow and audit event.
- Repricing must revalidate stock reservation and fulfillment totals only where the user explicitly revises an eligible draft.
- A policy change must not cause a retry to create duplicate invoices or payment allocations.

### 2.8 Acceptance tests (must be covered before declaring this slice complete)

1. Direct sale and SO with the same product/customer/unit resolve the same effective price under `enforce`.
2. A client changes `unit_price` after loading the form: server rejects or replaces it according to policy; no client bypass.
3. Item and header discounts just below/at/above configured ceiling behave identically on direct sale and SO.
4. Client changes `tax_amount`: server mode ignores/rejects the submitted amount and calculates from authoritative basis.
5. Tax rounding is stable across partial fulfillment: sum of invoice tax allocations equals the approved SO tax exactly to currency precision, with final remainder allocation.
6. Partial fulfillment across multiple invoices does not duplicate or lose item/header discount or tax.
7. Existing draft, approved, partially fulfilled and posted records follow explicit compatibility rules.
8. Tenant A policy cannot affect Tenant B or another unit; no global/tenant precedence leakage.
9. Concurrent SO create/update/fulfillment and idempotent retries preserve totals and do not duplicate financial documents.
10. Frontend warning/error responses are typed and actionable; server validation remains authoritative.

## 3. Priority 1 — Pharmacy operating flags

Existing source of truth is `pharmacy_operating_settings` by organization/unit. Do not copy these values into generic `settings` or `tbl_settings`.

Trace each persisted flag to its real endpoint and service boundary:

| Flag | Required behavior |
|---|---|
| `patient_service_enabled` | Patient-service create/fulfillment actions must be blocked when disabled; read-only history remains available. |
| `distribution_enabled` | Pharmacy distribution actions must be blocked when disabled; do not block unrelated Sales delivery. |
| `require_pharmacist_review` | Prescription dispensing/link-to-sale must require reviewed status when enabled. If disabled, the permitted bypass must still be explicit, authorized, and auditable. |
| `default_mode` | Must determine which capabilities are available, not merely label the UI. Hybrid must expose both supported modes. |

Acceptance: each flag is tested at the backend mutation endpoint, including direct API calls, not only hidden buttons. Existing records remain readable. Organization/unit scope must be enforced.

### 3.1 Controller-level findings

`PharmacyApiController` exposes operating-settings GET/POST separately from prescription list/create/review/dispense endpoints. Those prescription endpoints instantiate `PrescriptionService` directly. In the inspected `PrescriptionService::review()` and `attachPostedSale()` paths, review is mandatory for dispensing/linking; the service does not load `require_pharmacist_review`. Therefore the flag is not an effective runtime switch for the disabled case. The other two flags also require tracing the actual patient-service and distribution mutation controllers; the settings endpoint itself only persists/returns values and is not proof of enforcement.

### 3.2 Required endpoint behavior

- `require_pharmacist_review=true`: preserve mandatory pharmacist review.
- `require_pharmacist_review=false`: allow the documented bypass only to an authorized actor and record who bypassed, when and why; do not silently mark a prescription reviewed.
- `patient_service_enabled=false` and `distribution_enabled=false`: reject new matching business mutations server-side while keeping history and read endpoints available.
- Resolve settings from the same active organization/unit context used by the mutation, within the operation boundary; do not trust organization IDs from request payload.

## 4. Priority 2 — Finance payment methods and Sales additional charges

Do not create `sales.payment_methods` as a generic settings key.

- Identify the canonical Finance payment channel/account model and the methods accepted by all payment entry points (POS, customer payments, supplier payments, cash transactions).
- If payment method is an account/channel, reference the canonical record ID and derive display labels from API metadata. Preserve the historical string/value on existing rows or provide a safe migration with mapping and rollback.
- Additional charge types are currently duplicated between backend allowlist and frontend union: `donation`, `shipping`, `packaging`, `service`, `other`. Determine whether these are a fixed semantic enum or configurable charge master. If configurable, persist a stable code and active flag; historical rows must remain renderable after deactivation.
- The maximum 20 charges remains a server-side input/resource guard, not an ordinary tenant setting.

## 5. Priority 3 — Pharmacy replenishment defaults

`PharmacyReplenishmentService` already reads per-product/org/unit `lead_time_days` and `target_cover_days` from `pharmacy_replenishment_settings`, with fallback defaults 7 and 30. Keep product-level values as the specific override. Only introduce a unit-level default if the schema, settings UI, API and precedence are designed together:

`unit default → product override → request-only preview override`.

Request preview values must not be persisted implicitly. Preserve current bounds and validate server-side.

## 6. Implementation sequence

1. Finish controller/API call-path trace for Sales and Pharmacy; confirm all entry points and route guards.
2. Inspect existing Master price resolver contract, tax master/account mapping, and draft SO update/revision flow.
3. Implement shared Sales policy application at direct sale and SO create/update boundaries.
4. Ensure fulfillment only allocates approved persisted monetary values and has deterministic remainder handling.
5. Update API response metadata/types and frontend forms; remove duplicate client authority, not validation feedback.
6. Add focused integration tests for the acceptance criteria above.
7. Run migrations only if the chosen tax/payment/charge source requires them; include backfill and rollback plan.
8. Verify actual user workflows in local environment before production readiness claims.

## 7. Explicit non-goals

- Do not change POS layout/workflow as part of this configuration slice.
- Do not turn security limits, retry counts, precision, stock/journal integrity or authorization into tenant-editable settings.
- Do not bulk-rewrite historical transactions.
- Do not call this production-ready based on static code review or unit tests alone.

## 8. Current completion state

- Configuration file-level inventory: backend 142/142 and frontend 73/73 inspected (see the two consumer matrices).
- Sales policy call-path: direct POS, SO create, fulfillment/invoice creation and Sales API controller construction traced; cross-path gap confirmed.
- Pharmacy operating-settings API and prescription endpoints traced: `require_pharmacist_review` is always enforced for dispense/link in the inspected service path, but the persisted false setting is not consumed there. Patient-service and distribution mutation endpoints remain to be traced.
- Runtime source, migration and API behavior: **not yet changed in this stage**.
- Next coding gate: confirm Master price/tax source and SO revision behavior, then implement shared policy boundary in a vertical slice.

## Update — Sales Order discount enforcement

Implemented on `main`:

- `SalesOrderService::create()` now loads `SalesPolicy` and applies the shared `DiscountPolicy` to every item discount using the gross item base (`quantity × unit_price`).
- Header discount is checked against the subtotal after item discounts.
- Limits are read from `maxItemDiscountPercent` and `maxHeaderDiscountPercent`; the policy's existing 100% defaults preserve current behavior until configured.
- Tax handling is unchanged.

Still open before price enforcement and tenant-isolation closure:

- `ProductPriceResolver` and `ProductPriceRepository::findEffective()` resolve by product/unit/quantity/customer type/time, but do not accept organization or unit scope. Do not call them from Sales Order until product-price ownership is made tenant-safe or an authoritative shared-catalog contract is confirmed.
- Sales Order product and product-unit lookups currently use global IDs without an organization ownership predicate. The product/catalog ownership model and the authoritative organization-product mapping must be established before adding a tenant predicate; guessing a column or table would risk rejecting valid shared catalog products.
- Customer type field/value contract and price-effective timestamp semantics (order date vs creation time, timezone) remain unverified. Price enforcement remains unimplemented.
- Add integration tests for item/header discount boundaries, tenant-crossing product IDs, customer-specific/general price fallback, and no-effective-price modes before enabling runtime price enforcement.

This change is a scoped runtime improvement, not a production-readiness sign-off. It has not yet been executed against the local database or user workflows.

## Update — Sales Order price policy and tenant boundary

Implemented on `main` in commit `9c329436ca60de58d6e99c13c83936e892f707b9`:

- Sales Order now resolves the effective Sales policy through `SalesPolicyConfigurationService::resolveCurrent()`, so global, organization, and unit settings apply to the active context. Discount limits and price mode no longer rely only on the static config defaults.
- Sales Order uses `ProductPriceResolver` for the selected product, selling unit, entered quantity, customer type, and order date.
- Customer type resolution uses the customer's canonical `customer_type_id` relationship when present, validates that the type is active and either global or owned by the customer record's organization (a global customer can only reference a global type), and retains the legacy customer type label for matching existing `product_prices.customer_type` values. Legacy customer type text remains a compatibility fallback.
- `price_mode=off`: do not resolve or compare reference prices.
- `price_mode=warn`: accept the submitted price but log missing/mismatched reference prices.
- `price_mode=enforce`: reject missing effective prices and submitted prices outside `price_tolerance`.
- Effective price is evaluated at the actual creation timestamp when `order_date` is today. For a backdated or future date, the current date-only Sales Order contract uses `order_date 23:59:59` as the end-of-day convention. Quantity is evaluated in the selected selling unit. This is a compatibility convention; an explicit order timestamp is still preferable for exact historical/future price selection. Tax behavior is unchanged.

Tenant boundary verified from the current model:

- Sales Order, item, approval, customer, location, and inventory balance/reservation records are scoped to the authenticated organization and active organization unit.
- The Master `products`, `product_units`, and `product_prices` repositories do not carry organization ownership columns. They currently function as shared catalog/master data, not tenant-owned records. Therefore the correct boundary is to validate operational customer/location and stock against the active tenant, while treating product/unit/price identity as shared master data. Adding a fabricated `organization_id` predicate to these tables would be incorrect.
- Stock reservation is tenant-scoped by organization, organization unit, location, and product, and locks balance rows before allocation.

Remaining verification before release:

- Execute local integration scenarios for global and organization-specific customer types, customer-specific price fallback to general price, quantity tiers, effective-date boundaries, off/warn/enforce modes, and both discount limits.
- Confirm the deployment's `product_prices.customer_type` values match the preserved customer type labels for historical price rows. If historical rows use codes instead of labels, add a controlled compatibility mapping; do not rewrite price history implicitly.
- Confirm the intended business timezone for `order_date 00:00:00` against the configured organization timezone and stored `valid_from` convention.
- Verify the configured price tolerance and discount settings in the actual settings database. No local database or user workflow execution has been performed in this session.

This closes the code integration for current shared-catalog semantics, but is not a production-readiness sign-off. Tax remains deliberately unchanged.


## Runtime integration update — pharmacy prescription controls

Implemented on `main`:

- Prescription read/list/detail operations remain available when patient service is disabled. This preserves historical visibility and reporting while blocking new patient-service mutations.
- Prescription creation, review, and dispensing still require patient service to be enabled for the active organization unit.
- `require_pharmacist_review` is now consumed by the dispensing path:
  - enabled: only a `reviewed` prescription can be attached to a posted POS sale;
  - disabled: `pending` or `reviewed` prescriptions can be attached, while rejected/dispensed states remain ineligible;
  - the dispensing event records the prior status and the effective review-required setting for traceability.
- The prescription-to-sale link remains tenant/unit scoped and retry-safe for the same posted sale.

Validation boundary:
- GitHub Actions for the latest commit is queued/running; do not treat it as passed until the run completes.
- No live MySQL transaction or user-operated pharmacy workflow has been executed in this environment.
- Generic `modules/Distribution` is not gated by Pharmacy operating settings: it is a separate business module and must not be coupled to Pharmacy unit toggles without a confirmed product rule.
