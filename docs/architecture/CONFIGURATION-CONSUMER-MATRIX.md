# Configuration Key–Consumer Matrix — ACN ERP

Tanggal pemeriksaan: 1 Januari 2027  
Branch acuan: `main`  
Status: **matriks berjalan — kandidat prioritas yang sudah dibaca langsung; bukan klaim seluruh 142 backend / 73 frontend selesai.**  
Batas tahap: pemeriksaan statis dan dokumentasi saja. Tidak ada perubahan runtime.

## 1. Aturan pembacaan

- **Global**: baseline platform pada tabel `settings`; metadata definisi global dapat memakai kolom `field_*`.
- **Organization / Unit**: override tenant pada `tbl_settings`; effective precedence mengikuti Registry + Resolver.
- **Domain table**: konfigurasi yang sudah punya tabel domain tetap dikelola oleh tabel tersebut; jangan diduplikasi ke key-value settings.
- **Code invariant**: validasi keselamatan, authorization, tenant isolation, transaction/locking, idempotency, lifecycle dan integritas transaksi tetap ditegakkan kode.
- Frontend types adalah kontrak compile-time. Union type tidak otomatis berarti daftar pilihan runtime; pilihan yang dapat berubah harus disuplai metadata/API dari backend atau master-data API.

## 2. Key matrix — backend registry yang sudah diverifikasi

| Key | Type | Scope | Default | Validator / options | Storage & precedence | Backend definition / resolver | Backend consumers | Frontend consumer | Status / catatan |
|---|---|---|---|---|---|---|---|---|---|
| `inventory.tracking_method` | string | unit | `lot` | `none`, `lot`, `serial` | `settings` baseline → `tbl_settings` organization → unit → product override | `InventoryPolicyConfiguration`; `InventoryPolicyService`; `ConfigurationRegistry` + `ConfigurationResolver` | `InventoryPolicyService::resolve()`; downstream inventory posting/issue/stock services consume resolved policy | `modules/inventory/types/inventory.ts`; Inventory policy UI/API consumer; product inventory policy | Registry-backed. Product override remains in `product_inventory_settings`. |
| `inventory.issue_strategy` | string | unit | `fifo` | `fifo`, `fefo`, `manual` | Same inventory precedence | Same | `InventoryPolicyService::resolve()`; stock issue/allocator consumers | `modules/inventory/types/inventory.ts` | FEFO is issue/picking strategy, not costing. |
| `inventory.costing_method` | string | unit | `fifo` | `fifo`, `weighted_average` | Same inventory precedence | Same | Inventory valuation consumers through resolved policy | `modules/inventory/types/inventory.ts` | Backend accepts FIFO / weighted average only. Do not add other costing options based on labels alone. |
| `inventory.requires_expiry` | boolean | unit | `false` | strict boolean | Same inventory precedence | Same | `InventoryPolicyService::resolve()`; batch/expiry validation consumers | `modules/inventory/types/inventory.ts` | Combination guard rejects expiry-required with tracking `none`. |
| `inventory.allow_negative_stock` | boolean | unit | `false` | strict boolean | Same inventory precedence | Same | Inventory posting / balance / issue guards through resolved policy | `modules/inventory/types/inventory.ts` | Policy value cannot bypass transaction integrity checks. |
| `inventory.stock_managed` | boolean | unit | `true` | strict boolean | Same inventory precedence | Same | Inventory policy and product-level inventory consumers | `modules/inventory/types/inventory.ts` | Product override is separate domain data. |
| `sales.price_mode` | string | unit | `enforce` | `off`, `warn`, `enforce` | `settings` baseline → `tbl_settings` organization → unit | `SalesPolicyConfiguration`; `SalesPolicyConfigurationService` | `SalesServiceFactory` resolves policy; `PricePolicyApplier` receives policy | Sales policy screen and sales policy response contract; `modules/sales/types/sales.ts` contains transaction contract, not this policy enum | Registry-backed. Verify all price-mode consumers during remaining Sales Services sweep. |
| `sales.max_item_discount_percent` | float | unit | 100 | 0–100 | Same Sales precedence | Same | `SalesServiceFactory` → item preparation / `DiscountPolicy` via policy; server validates transaction | Sales policy view/API; Sales form discount controls must not be authority | Registry-backed. 100 preserves legacy behavior; not a recommended operational ceiling. |
| `sales.max_header_discount_percent` | float | unit | 100 | 0–100 | Same Sales precedence | Same | `SalesServiceFactory` → draft creation/update via `DiscountPolicy` | Sales policy view/API; Sales form | Registry-backed. Server-side validation remains authoritative. |
| `sales.tax_mode` | string | unit | `client` | `client`, `server` | Same Sales precedence | Same | `SalesServiceFactory` → `TaxResolver` | Sales transaction types expose tax amount; policy UI/API exposes mode | **Risk / decision required**: client mode accepts client-supplied tax after numeric/non-negative validation. Must not be treated as safe merely because configurable. |
| `sales.tax_rate_percent` | float | unit | 0 | 0–100 | Same Sales precedence | Same | `SalesServiceFactory` → `TaxResolver` when server mode | Sales policy view/API | Registry-backed; effective tax calculation must remain server-authoritative for server mode. |
| `sales.sale_date_max_age_hours` | integer | unit | 24 | 0–168 | Same Sales precedence | Same | `SalesServiceFactory` → `DateNormalizer` | Sales policy view/API; offline sync date payload contract | Registry-backed. Must not be conflated with idempotency retention or reservation TTL. |
| `procurement.max_item_discount_percent` | float | unit | 100 | 0–100 | `settings` baseline → `tbl_settings` organization → unit | `ProcurementPolicyConfiguration`; `ProcurementPolicyConfigurationService` | `ProcurementService::buildLines()` on PO create/update through `ProcurementDiscountPolicy` | Procurement policy view/API; `modules/procurement/types/purchaseOrderForm.ts` has form contract | Registry-backed; default preserves current behavior. |
| `procurement.max_header_discount_percent` | float | unit | 100 | 0–100 | Same Procurement precedence | Same | `ProcurementService::buildLines()` through `ProcurementDiscountPolicy` | Procurement policy view/API; PO form | Registry-backed; server-side validation authoritative. |

## 3. Domain configuration outside the generic Registry

| Configuration | Existing source of truth | Consumer observed | Classification | Decision |
|---|---|---|---|---|
| Pharmacy `default_mode` | `pharmacy_operating_settings` per organization + unit | `PharmacyOperatingModeService::getSettings/saveSettings/normalize`; frontend `operatingSettingsService.ts` | Domain table + runtime options metadata | Keep existing domain table. Remove duplicated runtime option/label source only after an API/metadata contract is confirmed. |
| Pharmacy `patient_service_enabled` | `pharmacy_operating_settings` | Same service; pharmacy workflow consumers to be traced | Domain table | Keep domain-specific persistence. |
| Pharmacy `distribution_enabled` | `pharmacy_operating_settings` | Same service; distribution workflow consumers to be traced | Domain table | Keep domain-specific persistence. |
| Pharmacy `require_pharmacist_review` | `pharmacy_operating_settings` | Same service; prescription/dispensing consumers to be traced | Domain table + safety workflow | Keep domain table; review requirement must be enforced in backend lifecycle, not only UI. |
| Procurement workflow steps / permission | Existing procurement workflow configuration and RBAC permission data | Workflow API/service + frontend `WorkflowConfigModal.vue` | Workflow domain data + code invariants | Do not flatten to generic settings. Backend must enforce step structure, final approval, permission, separation of duties, and one-operator supported path. |
| Platform runtime policy | `platform.runtimePolicy` tenant setting response, cached by frontend | `shared/platform/platform-policy.service.ts`; `shared/platform/platform-configuration.ts` | Tenant setting + runtime capability contract | Backend owns scope and policy validation. Browser cache is last-known optimization only; runtime capability/deny behavior remains code-owned. |

## 4. Frontend type and service findings

| File | Definition observed | Classification | Consumer / boundary |
|---|---|---|---|
| `modules/inventory/types/inventory.ts` | Tracking, costing, issue strategy unions; expiry policy; location type; record/movement statuses | Mixed metadata + code contract | Keep unions for compile-time safety. Runtime policy options must match backend Registry; statuses and movement types remain API lifecycle contracts. |
| `modules/procurement/types/purchaseOrder.ts` | PO status, approval event status, workflow step status | Code/API lifecycle contract | Do not expose as freely configurable options. |
| `modules/procurement/types/purchaseOrderForm.ts` | `NumberMode = auto|manual`; discount mode imported from shared composable | Form contract / policy | Number mode is request behavior; validate against backend contract. |
| `modules/sales/types/sales.ts` | Sale/payment statuses, payment method, discount/tax/settlement modes, additional charge types | Mixed master/configuration + lifecycle contract | Payment methods and additional charge choices need authoritative payment/charge source; statuses and settlement lifecycle remain backend-owned. |
| `modules/pharmacy/settings/services/operatingSettingsService.ts` | Pharmacy mode union, flags, `available_modes`, `mode_labels` | Domain API contract | Service consumes API response. Runtime options/labels should come from backend response; retain union as compile-time guard. |
| `modules/procurement/components/WorkflowConfigModal.vue` | Local `WorkflowStep` shape; hardcoded step keys/labels/default permission; max 20 steps; final step rules | Mixed workflow metadata + invariant | Step keys and structural rules must be supplied/validated by backend. RBAC permission list is already props/API-driven. Max-step must be server-validated and published as metadata if configurable. |
| `shared/platform/platform-configuration.ts` | `DEFAULT_POLICY`, fallback enabled runtime `web`, runtime policy normalization | Platform capability contract + fallback | Do not make implemented capabilities user-configurable; only safe policy overrides may be tenant settings. |
| `shared/platform/platform-policy.service.ts` | Key `platform.runtimePolicy`, org/unit scope key, localStorage cache | Tenant setting consumer + cache | Scope comes from active context/server. Cache is not a source of truth and must not override another org/unit. |
| `modules/backend/types/setting-fields.ts` | Fallback mapping from data type to input type | Rendering fallback | Not a business configuration source; retain safe fallback when metadata is absent. |
| `modules/core/settings/composables/useSettingsData.ts` | Setting type options/count derived from loaded API data | API-derived UI state | No duplicate static category list found in reviewed file. |

## 5. Code-owned invariants explicitly excluded from ordinary settings

- Tenant ownership checks, organization/unit context resolution, RBAC authorization and separation of duties.
- Database transaction boundaries, row locks, isolation level, idempotency and retry safety.
- Stock ledger, stock availability, costing arithmetic and posting integrity.
- Journal balance, period locks, payment allocation and settlement integrity.
- Workflow lifecycle transitions, required final approval and immutable transaction history.
- Secret values, credentials, tokens, private keys and server-only integration settings.
- Document sequence serialization and database uniqueness constraints.
- Numeric precision scales, safe parsing and payload-size protections.

A configurable policy may influence an allowed business choice, but cannot disable these guards.

## 6. Known risks / questions to resolve before runtime changes

1. **Sales tax authority**: `sales.tax_mode=client` currently lets client-supplied tax amount be used after basic numeric/non-negative validation. Decide whether production policy should force server calculation or introduce authoritative tax-code/rate resolution. Do not silently change existing transaction semantics in this inventory stage.
2. **Discount 100% defaults**: technically valid and preserves behavior, but must be an explicit business decision per tenant. A future hard ceiling must not be overridable by setting.
3. **Sales payment methods and additional charges**: frontend unions are not proof of the authoritative active methods. Trace backend payment-account/channel and charge master data before creating keys.
4. **Workflow max steps**: frontend currently caps at 20. Find backend validation and persisted schema before deciding whether this is a contract invariant or editable workflow metadata.
5. **Pharmacy operating mode**: backend service currently returns hardcoded `available_modes` and `mode_labels` while persisting values in a domain table. Verify every backend consumer and endpoint contract before consolidating metadata.
6. **Platform runtime policy**: inspect backend registry/endpoint and all runtime consumers; do not expose capability IDs unsupported by the running adapter.
7. **Remaining file coverage**: continue reading all listed backend Service files and frontend Types/Services. Do not mark a file complete from filename or grep result alone.

## 7. Next audit queue

### Backend
Continue through the 142-file inventory in domain batches: Core/Backend settings and platform; Master; Procurement/Inventory remainder; Sales remainder; Finance/Accounting; Pharmacy; Logistics/Returns/Distribution; Auth/RBAC/RouteRegistry; Storage/notifications and generic API helpers. For each file record: literals/arrays/defaults/thresholds, call sites, database/master/API source, whether user-editable, and code invariant classification.

### Frontend
Continue through the 73-file inventory in domain batches. Trace each type/service to its consuming views/composables and API endpoint. Record static arrays and defaults separately from response-derived values. Keep POS files read-only in this stage; no runtime edits.

### Completion gate
Only after every candidate file has a recorded disposition (configuration key, domain/master source, code invariant, presentation-only constant, or no configuration candidate) may this matrix be declared complete and runtime implementation planned.


## 8. Lanjutan pembacaan Service backend — batch Core/Backend, Master, Sales, Finance

Pembacaan langsung batch berikut dilakukan pada `main`. Catatan ini memperluas disposition file; tidak otomatis menambah key Registry.

| File | Literal / default / kebijakan yang ditemukan | Consumer / sumber aktual | Klasifikasi dan keputusan |
|---|---|---|---|
| `modules/Backend/Services/EmailSettingsService.php` | Default protocol `smtp`, port `465`, crypto `ssl`, mail type `html`, charset `UTF-8`, timeout `5`, keepalive `0`; field mail host/user/pass/from/reply-to | Membaca kelompok `email` melalui `Services::app_settings()`; menyusun config untuk CI Email; `getPublicConfig()` menghapus SMTP password | Sebagian besar transport/default adalah platform setting yang memang sudah tersimpan. SMTP password adalah secret: jangan dipublikasikan atau diperlakukan sebagai field biasa. Perlu audit endpoint read/write dan masking sebelum menyimpulkan keamanan penuh. |
| `modules/Backend/Services/NavigationManagementService.php` | Allowed position/section; menu ordering/sequence | Navigation API, NavigationModel, menu/business-type tables | Position/section adalah kontrak navigasi; daftar business type bersumber dari tabel. Sequence dan validasi scope tetap kode. Bukan kandidat business setting generik. |
| `modules/Master/Services/MasterCodeGeneratorService.php` | Prefix `SUP` untuk supplier dan `CUS` untuk customer; format prefix + organization code + zero-padded sequence | Generator kode supplier/customer dan counter table; validasi uniqueness dilakukan pada tabel master | Kandidat format/prefix master yang mungkin dapat dikonfigurasi, tetapi perlu memeriksa existing codes, UI master dan counter migration sebelum key dibuat. Jangan mengganti prefix tanpa strategi kompatibilitas. |
| `modules/Master/Services/ProductPriceResolver.php` | Aturan pemilihan harga: customer type, minimum quantity, valid-from; tie-break quantity terbesar lalu tanggal terbaru | Product price repository/master price data | Aturan resolusi dan urutan prioritas adalah algoritma bisnis yang harus konsisten. Nilai harga, customer type, minimum quantity, dan validity adalah master data, bukan global settings. |
| `modules/Master/Services/ProductPriceService.php` | Decimal precision 18 dan validasi tanggal/angka; replace-all behavior | Product price master persistence | Precision, parsing dan integritas harga adalah invariant. Harga dan rentang berlakunya adalah master data. |
| `modules/Sales/Services/SaleNumberService.php` | Allocation attempts 20, reserve attempts 3, max number length 50; reservation statuses dan expiry cutoff | Sale number reservation table, locking, retry/deadlock handling | Batas retry/locking/format safety adalah invariant teknis. Retention/abandonment duration perlu dicatat sebagai kandidat hanya jika benar-benar kebijakan operasional; jangan campur dengan `sales.sale_date_max_age_hours`. |
| `modules/Sales/Services/CashierShiftService.php` | Shift open/closed, expected cash arithmetic, rounding 2 decimals | Cashier shift records, posted cash transactions, payment methods | Lifecycle dan rekonsiliasi kas adalah invariant. Metode pembayaran perlu sumber master/payment channel; tidak ada dasar untuk mengubahnya menjadi setting dari file ini. |
| `modules/Sales/Services/SalesOrderService.php` | SO status/date/quantity/price/discount validation and calculations | Sales order records and transaction lines | Nilai transaksi dan lifecycle bukan konfigurasi. Perlu memastikan policy discount/tax pada SO sama dengan jalur Sales invoice/fulfillment sebelum menganggap Sales Registry mencakup seluruh Sales domain. |
| `modules/Finance/Services/FinanceService.php` | Payment status, allocation, date parsing, cash transfer/expense flows | Payment, invoice, sale, supplier payment and cash transaction tables | Transaction lifecycle and allocation invariants. Payment channel/account options should originate from master finance data; no generic policy key inferred from these constants. |
| `modules/Accounting/Services/AccountingService.php` | Money scale 2; system account types; default mapping keys such as output tax/input tax to account codes; default chart setup | Existing `account_types`, organization chart of accounts, mapping persistence and journal posting | Precision and debit-credit/journal invariants remain code. Default account mappings are bootstrap defaults that seed/resolve organization-owned chart data; account selection itself must remain master data. Verify mapping persistence and tenant overrides before considering a configurable mapping key. |
| `modules/Logistic/Services/DeliveryService.php` | Delivery status transitions, batch allocation, stock decrement and revenue/tax/COGS posting | Delivery, delivery items, distribution order, inventory and accounting services | Transaction lifecycle, batch allocation and atomic posting are invariants. Carrier/method options, if present, should be master/API data; not a key-value setting without further evidence. |
| `modules/Return/Services/ReturnsService.php` | Return lifecycle, source document checks, batch validation, prorated discount/tax and settlement | Posted GR/delivery, return lines, inventory movement, PurchaseReturnSettlement, AccountingService | Return reason/options may be master data. Eligibility, quantities, prorating and inventory/finance posting are code invariants. |
| `modules/Pharmacy/Services/PharmacyOperatingModeService.php` | Modes `distribution`, `patient`, `hybrid`; default mode distribution; patient service false; distribution true; pharmacist review true; labels | `pharmacy_operating_settings` per organization/unit; frontend operating settings API service | Existing domain table remains source of truth. Hardcoded mode options/labels are duplicated metadata and should eventually be API-driven. Review flag must be proven to gate actual prescription/dispensing workflow, not merely saved and returned. |

### 8A. Consumer gap requiring targeted follow-up

- Sales policy currently wires through `SalesServiceFactory` into draft pricing/date collaborators. The separate `SalesOrderService` path was inspected and has its own input calculations; verify whether SO policy is enforced by its controller/service or downstream conversion before claiming discount/tax policy is uniform across all Sales paths.
- Pharmacy operating settings persistence is verified, but the complete list of consumers for `patient_service_enabled`, `distribution_enabled`, and `require_pharmacist_review` is not yet proven by this service alone.
- Email configuration reads from platform settings, but secret protection must be verified at controller serialization, write validation, logging and storage permissions.
- Accounting default account mapping is code-seeded into organization chart data; the matrix must not imply that account codes are safe global settings.
- Master code prefix values are hardcoded in a generator and are a genuine configuration candidate, but the schema and historical code compatibility must be checked before defining keys.



## 9. Disposition lanjutan — seluruh 142 kandidat Service backend

Setiap path pada daftar cakupan 142 file di `CONFIGURATION-INVENTORY.md` telah dibuka dari `main` dan diberi disposition awal. Disposition berarti klasifikasi atas implementasi yang terlihat; bukan berarti seluruh pemanggil eksternal dan semua jalur runtime sudah diuji.

### 9A. Platform, Auth, RBAC, RouteRegistry, API, Recovery

| File / kelompok | Temuan dan consumer | Disposition |
|---|---|---|
| `app/Config/Services.php`, `modules/Auth/Config/Services.php` | Dependency/service factories, repository wiring, config binding | Wiring teknis; code-owned. |
| `app/Services/Api/ApiDataFilter.php`, `ApiPagination.php`, `ApiQueryBuilder.php`, `ApiQueryParams.php`, `ApiRequest.php`, `ApiResource.php`, `ApiTransaction.php`, `ApiValidator.php` | Pagination default (page/per-page), allowed sort/filter, parsing, response shape, transaction wrapper | API contract dan safety limits. Pagination defaults boleh menjadi platform-level API preference hanya bila ada kebutuhan lintas modul; tidak menjadi setting domain. Allowlist/validation/transaction tetap kode. |
| `app/Services/AccessControlService.php`, `AuthorizationService.php` | Permission checks; development/testing relaxable environments; permission cache | Authorization dan environment safety invariants; jangan konfigurasi tenant. |
| `DeveloperRecoveryAuditService.php`, `DeveloperRecoveryService.php`, `DeveloperRecoverySessionService.php`, `DeveloperRecoveryTotpService.php` | Allowed audit event/outcome, recovery duration 30 menit, TOTP/session/revocation | Recovery security controls. Durasi recovery adalah security policy, bukan tenant preference; perubahan harus melalui security review, bukan Settings UI. |
| `MenuRouteBridge.php`, `PermissionHealthCheckService.php`, `RouteRegistryAccessService.php`, `ModuleScannerService.php`, `RouteRegistryService.php` | Menu-route mapping, route allowed/routable flags, permission discovery and registry status | DB route/permission registry + authorization invariant. Module scan/permission allowlist tidak boleh menjadi user-editable general setting. |
| `AuthService.php`, `AuthenticationService.php`, `TokenAuthenticationService.php`, `WebAuthenticationService.php`, `UserService.php` | Authentication/token lifecycle, auth actions from Shield setting, device label, profile formatting | Authentication and token security remain code/config owned; profile/device data is user/device data. Do not infer configurable session TTL without checking Shield config and token schema. |
| `GroupPermissionService.php`, `GroupService.php`, `PermissionService.php`, `PermissionSyncService.php`, `RbacService.php`, `UserGroupService.php`, `UserPermissionService.php` | Group/permission CRUD, superadmin protected role, permission sync and membership | RBAC master data and protected invariants. Permission catalog must be API/DB driven; no static generic settings. |
| `IntegrationApiKeyService.php`, `IntegrationApiLogService.php`, `IntegrationApiScopeService.php` | API key prefix `acn_live_`, random bytes, client/scope/log persistence | Prefix/entropy and key secrecy are security invariants; clients and scopes are DB/RBAC master data. Log retention is not established by the inspected service and needs migration/cleanup consumer tracing before any key. |
| `AuditLogService.php` (Backend/Core) | Audit event persistence | Audit integrity and retention policy need database/cleanup job evidence; no setting inferred from logger service. |

### 9B. Core, Storage, Notifications, Master, Pharmacy

| File / kelompok | Temuan dan consumer | Disposition |
|---|---|---|
| `OrganizationContextResolver.php`, `OrganizationContextService.php`, `OrganizationMembershipService.php`, `OrganizationService.php`, `OrganizationUnitTypeService.php` | Tenant context headers/session/token, active memberships, default org/unit, unit type status | Tenant ownership and context isolation are invariants; organization/unit/type are master data. Header names are API contract, not user settings. |
| `OrganizationSettingsService.php` | Registry-backed metadata whitelist, scope and field validation | Registry contract and authorization invariant. Existing `tbl_settings` storage remains tenant override; do not duplicate global values here. |
| `DocumentNumberService.php` | Prefix/format from `document_number_types`, counter row lock, max sequence 999999 | Prefix/format is document-number master data; counter/locking/uniqueness are code + DB invariants. |
| `NotificationService.php` | Pagination and notification read/unread behavior | API default and notification data; no business setting candidate from this service. Delivery channel/preferences require separate notification configuration model if later needed. |
| Storage drivers, `StorageManager.php`, `StorageFacade.php`, `StorageService.php` | Default driver `local`, local/public adapters, storage purpose and visibility | Driver and disk/root belong deployment configuration, not tenant settings. Public/private is per-file data/security. |
| `FileHandler.php`, `ImageHandler.php`, `ImageVariantService.php`, `StorageValidationService.php`, `StorageMetadataService.php`, `StorageFileMetadata.php`, `StorageFileRelation.php`, `UserProfilePhotoService.php` | MIME allowlists, image max 10 MiB, 40 MP, product image max 2 MiB (Master service), output variants, metadata/purpose | MIME/pixel/file size limits are security/resource-safety invariants; only expose if a separately reviewed deployment-level upload policy is required. File purpose/visibility are domain data. |
| `MasterCodeGeneratorService.php` | Supplier/customer prefix `SUP`/`CUS`, organization code and sequence | Candidate for a master code pattern UI only if backed by master code schema and compatibility rules; not yet promoted to key. |
| `ProductPriceResolver.php`, `ProductPriceService.php`, `ProductUnitService.php`, `ProductAttributeService.php`, `ProductCatalogService.php` | Price resolution by customer/quantity/validity; quantity conversion; attributes/categories/units | Price and unit rules/data are master data; precision, validation and deterministic price priority are code invariants. |
| `ProductImageService.php` | 2 MiB and JPEG/PNG/WebP restrictions | Upload safety invariants; align with shared storage upload validation only after confirming actual route path. |
| Master/Pharmacy `DashboardService.php`, `PharmacyInventoryAnalysisService.php`, `ReportService.php` | Reporting date/status filters, query pagination, SQL-derived measures | Report filters and aggregates are query/API behavior; not configuration keys. |
| `PharmacyOperatingModeService.php` | Domain table stores mode/service/review flags; mode options and labels hardcoded in normalize | Domain configuration remains in `pharmacy_operating_settings`; options/labels should be metadata/API contract. Verify review flag is enforced by actual prescription/dispensing consumers. |
| `PharmacyReplenishmentService.php` | Default lead time 7 days, target cover 30 days, clamped ranges 0–180 and 1–365 | Operational replenishment planning candidate; establish whether persisted replenishment settings exist and whether these defaults are per unit before defining keys. |
| `PrescriptionService.php` | Prescription lifecycle, event statuses and validation | Clinical/workflow lifecycle is code-owned; statuses are not free settings. Review policy flag enforcement remains an open consumer trace. |

### 9C. Inventory, Procurement, Distribution, Returns, Finance, Accounting

| File / kelompok | Temuan dan consumer | Disposition |
|---|---|---|
| Inventory `InventoryAdjustmentService.php`, `InventoryBalanceService.php`, `InventoryScopeService.php`, `InventoryService.php`, `InventoryServiceRefactor.php`, `InventoryLocationService.php`, `StockOpnameService.php`, `ProductRecallService.php`, `InventoryMovementQueryService.php`, `InventoryQueryService.php`, `GoodsReceiptPostingService.php`, `InventoryIssueStrategyResolver.php`, `InventoryTenantContext.php`, `InventoryValidationHelpers.php`, `InventoryTransferService.php` | Consumers of resolved inventory policy, batch/location scopes, stock movements, expiry, recall, FIFO/FEFO/weighted-average, quantity precision | Existing Inventory Registry keys are the policy source. Scope, posting, stock ledger, transaction locking, arithmetic and lifecycle remain invariants. Location/batch/recall are domain data. |
| `ProcurementService.php`, `PurchaseInvoiceService.php` | PO/GR/PI workflows, discount policy, quantity/money scale 3/2, max invoice items 200, invoice source and posting | Existing Procurement discount keys cover only discount limits. Precision, line-count safety, GR eligibility, AP/GRNI, posting and approval lifecycle remain code invariants. Purchase mode/workflow steps require persisted workflow/domain contract, not assumed keys. |
| `PurchaseOrderWorkflowDutyPolicy.php` | Requester/approver/reviewer separation for configured workflows | Non-bypassable SoD invariant; workflow stages/permission assignments are workflow domain data. |
| `DistributionService.php`, `DeliveryService.php`, `SalesFulfillmentDeliveryService.php` | Distribution order number mode, delivery/fulfillment status, inventory/accounting integration boundaries | Number mode is request contract; statuses/lifecycle/posting remain code. Carrier/transport options, if required, should be master data. |
| `ReturnsService.php`, `PurchaseReturnSettlement.php` | Return source eligibility, posted quantities, GRNI/AP settlement, inventory and finance effects | Return reason is potential master data; eligibility, prorating, stock and settlement are transaction invariants. |
| `FinanceService.php`, `financeServiceBuatanSayaCobaCek.php` | Payment, cash transfer, expense, allocations, status and account references | Active file is `FinanceService.php`; legacy/experimental duplicate `financeServiceBuatanSayaCobaCek.php` must be treated as cleanup candidate, not as a second policy source. Payment methods/accounts are finance master data. Allocation/ledger/status remain invariants. |
| `AccountingService.php` | Account types/default mapping seeds, money scale 2, journal and trial balance | Chart of accounts/mappings are organization accounting data; default mappings are bootstrap seed only. Debit-credit balance, period locks and journal posting remain code invariants. |

### 9D. Sales — all service layers

| File / kelompok | Temuan dan consumer | Disposition |
|---|---|---|
| `SalesServiceFactory.php`, `DraftCreator.php`, `DraftUpdater.php`, `SaleItemPreparer.php`, `PricePolicyApplier.php`, `DiscountPolicy.php` | Sales policy is injected for price mode and discount limits; draft item limit 200 and quantity bounds | Existing Sales Registry keys are consumed in draft pricing/discount. Item count/quantity bounds are safety invariants unless product requirements justify a separately bounded policy. |
| `SaleHeaderLocker.php`, `SaleDetailQuery.php`, `SaleListQuery.php` | Read scope and cashier/unit access filtering | Read scope may be an operational policy; permission, cashier isolation and tenant ownership remain authorization invariants. |
| `TaxResolver.php` | `client` accepts client tax amount; `server` computes from configured rate | High-risk current behavior. Registry key exists but client-supplied tax is not server-authoritative. Requires separate policy/implementation decision before production; not changed in inventory. |
| `SalePoster.php`, `PaymentRecorder.php`, `PaymentStatusResolver.php`, `SettlementResolver.php`, `PostingIntegrityChecker.php` | Payment method allowlists, settlement modes, payment allocation, stock and accounting checks | Payment method should be active finance/payment master data; settlement states and posting guards are lifecycle/integrity invariants. |
| `AdditionalChargeService.php` | Max 20 charges and type allowlist (donation/shipping/packaging/service/other) | Charge type candidate for charge master/API metadata; max count is resource/input safety bound. Do not create a key until backend and frontend consumers use a single authoritative list. |
| `SaleNumberService.php`, `SaleMaintenanceService.php`, `NumberGenerator.php` | Reservation max attempts 20/3, number max length 50, policy TTL and cleanup batches | Reservation TTL is existing Sales policy; retries, uniqueness, locking and number safety remain code. |
| `DateNormalizer.php`, `SaleClock.php`, `SaleValidator.php`, `SaleHashNormalizer.php`, `IdempotencyService.php`, `TransactionManager.php`, `SaleLogger.php` | Date formats/horizon, numeric bounds, hash normalization, tenant-scoped idempotency, transaction handling | Technical contract and integrity invariants; retention/sync policy only when explicitly exposed by existing Sales policy and cleanup path. |
| `CashierShiftService.php` | Shift state, expected cash and reconciliation | Shift lifecycle and cash arithmetic remain invariants; payment accounts/methods are master data. |
| `SalesOrderService.php`, `SalesFulfillmentService.php`, `SalesInvoiceService.php`, `SalesService.php` | Separate SO, fulfillment, invoice and direct sale flows | Must verify policy propagation across indirect SO/fulfillment/invoice path before claiming the six Sales keys govern every Sales flow. This remains a specific coverage gap, not a new key. |
| `StockAllocator.php` | Inventory policy and batch locking/chunk size 20 | Issue strategy is inherited from Inventory policy; lock chunk/epsilon are code-level technical constants. |
| `CustomerResolver.php`, `SaleItemPersister.php`, `SaleUnitLoader.php`, `BranchContextResolver.php` | Customer resolution, persistence, units and tenant/branch context | Master data and context/transaction contracts; no generic setting inferred. |

### 9E. Additional candidates not promoted to keys

| Candidate | Current hardcoded/data source | Required evidence before adding a key |
|---|---|---|
| API page-size default | API helper defaults | Product-level UX requirement, global endpoint compatibility, server maximum and consumer impact. |
| Developer recovery duration | 30 minutes in recovery service | Security threat model and security owner approval; not tenant-editable. |
| Replenishment lead time / cover days | Defaults 7 / 30 and bounded request filters | Existing persistence, per-unit ownership, UI/API and actual replenishment consumers. |
| Supplier/customer code prefixes | `SUP` / `CUS` | Master code pattern storage, historical code collision/immutability and preview/sequence behavior. |
| Additional charge types | Backend allowlist and frontend union | Single master/API list, migration of existing transaction values and validation on all sales paths. |
| Upload file/image limits | Storage and product image services | Shared upload contract, deployment policy and security review; do not weaken limits through tenant setting. |
| Email transport settings | Global `settings` rows; password secret | Verify secret masking, encryption/storage access, controller responses and logging before exposing editor. |

## 10. Coverage declaration

- Backend: all 142 paths in the current inventory list were fetched and inspected at least once. Findings are recorded in Sections 2, 3, 8 and 9. This is a static file-level disposition, not end-to-end proof that every consumer call path is covered.
- Known unresolved consumer traces: Pharmacy pharmacist-review and service-enable flags; Sales policy propagation into indirect Sales Orders/fulfillment/invoice; email secret lifecycle; payment-method/charge master source; replenishment settings persistence.
- No runtime source file, migration or API behavior was modified during this continuation.


## 11. Focused consumer verification — confirmed gaps

A targeted follow-up read of the full Sales Order, Sales Fulfillment and Sales Invoice service paths, Pharmacy operating/prescription/replenishment services, and Sales payment/charge collaborators confirms these items:

| Key / candidate | Concrete consumer evidence | Current disposition |
|---|---|---|
| `sales.max_item_discount_percent`, `sales.max_header_discount_percent` | Direct POS/draft path: `SalesServiceFactory` injects `SalesPolicy` into `DraftCreator`, `DraftUpdater`, `SaleItemPreparer`, `DiscountPolicy`. Separate `SalesOrderService::create()` validates discounts only against line subtotal and header subtotal; the service does not inject or resolve `SalesPolicyConfigurationService`. | **Coverage gap confirmed.** Current Sales keys do not govern Sales Order create. Do not claim policy consistency across direct and indirect Sales. |
| `sales.tax_mode`, `sales.tax_rate_percent` | Direct POS path uses `TaxResolver`; client mode accepts a client-provided tax amount. Separate `SalesOrderService::create()` accepts payload `tax_amount` and only checks numeric/non-negative/not above subtotal; `SalesFulfillmentService` posts the fulfillment invoice from SO data. | **High-risk coverage gap confirmed.** Client-provided tax is not authoritative; indirect SO route has no visible shared tax policy injection. Must be decided and fixed in a later runtime stage, not by adding another key. |
| `sales.price_mode` | Direct POS/draft path uses `PricePolicyApplier`; `SalesOrderService::create()` accepts client `unit_price` and calculates line totals without visible price-policy resolver. | **Coverage gap confirmed.** SO price source/price policy is not proven consistent with direct Sales. |
| `sales.sale_date_max_age_hours` | Registry/service resolves Sales date policy and direct Sales uses `DateNormalizer`; Sales Order path validates date format/order only in the inspected create method. | **Coverage gap confirmed.** Determine whether SO date should share offline sale date policy or a distinct SO date contract. |
| Payment method options | `PaymentRecorder::PAYMENT_METHODS` and `SettlementResolver::PAYMENT_METHODS` contain static method lists; frontend `PaymentMethod` union mirrors those values. Finance payment APIs expose string method fields. | No authoritative active payment-method master/config source proven. Avoid key creation until one backend source and every payment path is identified. |
| Additional charge type | `AdditionalChargeService::ALLOWED_TYPES` and frontend `AdditionalChargeType` union contain the same five values. | Static contract duplicated across backend/frontend. Candidate for a backend metadata/master list, but existing transactions must remain valid if a type is later disabled/renamed. |
| Pharmacy service flags | `PharmacyOperatingModeService::saveSettings()` validates mode/flags and writes `pharmacy_operating_settings`; `getSettings()` returns them. The inspected PrescriptionService and PharmacyReplenishmentService do not show an injected operating-settings service in their constructors. | **Consumer enforcement not proven.** The flag values may be persisted/displayed without gating every relevant endpoint. Must trace controller/service call graph before treating flags as effective runtime policy. |
| Pharmacy replenishment defaults | `PharmacyReplenishmentService::getRecommendations()` reads `lead_time_days` and `target_cover_days` from `pharmacy_replenishment_settings` per product/org/unit, with fallback 7/30 and request clamps. | Product/unit domain settings are the source; 7/30 are fallback defaults. Do not duplicate as generic tenant keys unless a dedicated unit-level default source and write flow are designed. |

### 11A. Consumer coverage gate before runtime implementation

The next implementation stage must first close the above gaps in design and acceptance criteria:

1. Decide one authoritative price/discount/tax policy for both direct POS and indirect SO → fulfillment → invoice paths. The implementation must validate at server-side transaction boundaries, not only forms.
2. Decide payment method source of truth (Finance payment account/channel/master) and charge type metadata. Do not merely replace arrays with a settings dropdown.
3. Trace Pharmacy setting endpoints to all prescription/dispensing, patient-service and distribution endpoints. Each flag must demonstrably gate the matching business action or be removed/renamed as informational.
4. Preserve existing transaction values and historical records when options become API/master driven.
5. Add consumer references and API contract tests only after the authoritative source is selected.

No runtime code was changed by this focused verification.
