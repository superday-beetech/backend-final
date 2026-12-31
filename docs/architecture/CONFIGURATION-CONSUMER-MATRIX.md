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

