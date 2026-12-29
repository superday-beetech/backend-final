# Inventaris Kandidat Konfigurasi — Backend ACN ERP

Tanggal inventaris: 29 Desember 2026  
Branch acuan: `main`  
Repository: `superday-beetech/backend-final`

## 1. Tujuan dan batas pemeriksaan

Dokumen ini memetakan lokasi yang berpotensi menyimpan nilai bisnis, pilihan, default, batas, atau kebijakan yang saat ini ditulis di Config/Service/Model/Controller dan berpotensi perlu dikelola melalui pengaturan.

**Ini inventaris tahap awal, bukan klaim audit semantik 100% untuk seluruh 142 file Service/Types yang terdeteksi.** Pemeriksaan dilakukan melalui tree repository dan pembacaan langsung file prioritas yang disebut pada bagian 3. File lain masuk daftar pemeriksaan lanjutan dan belum dinyatakan mengandung hardcode yang harus dipindah.

Kriteria:
- **G — Global `settings`:** perilaku platform yang seragam lintas organisasi.
- **O/U — `tbl_settings`:** kebijakan operasional yang dapat berbeda per organisasi/unit.
- **M — Master/transaction data:** data yang dikelola sebagai master atau konfigurasi transaksi khusus, bukan key-value setting generik.
- **C — Code invariant:** keamanan, otorisasi, integritas data/keuangan/stok, algoritma, batas keselamatan, dan kontrak teknis yang harus tetap ditegakkan kode.
- **R — Registry metadata:** definisi key, tipe, scope yang diizinkan, default, validasi, opsi dan label; metadata resmi tetap berada di backend, sedangkan nilai runtime berada di storage yang tepat.

## 2. Temuan arsitektur penyimpanan saat ini

1. `modules/Backend/Controllers/API/V1/SettingApiController.php` mengakses tabel global `settings`; nilai tetap disimpan pada `value`, sedangkan metadata UI global kini disimpan pada kolom `field_*` di baris definisi yang sama.
2. `modules/Backend/Models/SettingAppModel.php` kini menjadi alias kompatibilitas terhadap `App\Models\SettingModel`; keduanya tetap menunjuk ke `tbl_settings`. Model ini bukan penyimpanan global.
3. `modules/Core/Services/OrganizationSettingsService.php` memakai `ConfigurationRegistry` untuk scope tenant dan input type; whitelist metadata serta validasi konteks/ownership tetap ditegakkan backend.
4. `app/Libraries/SettingLibrary.php` adalah facade kompatibilitas untuk custom settings `tbl_settings`, termasuk fallback global custom dan override organisasi/unit.
5. `modules/Core/Database/Migrations/2026-12-04-000003_HardenOrganizationSettings.php` secara eksplisit menolak baris global di `tbl_settings`. Ini menguatkan pemisahan global dan tenant; jangan mengembalikan global setting ke `tbl_settings`.
6. `ConfigurationRegistry.php` dan `ConfigurationResolver.php` menyediakan kontrak definisi serta resolusi; `ConfigurationStorageAdapter.php` kini menyatukan pembacaan typed untuk Inventory, Sales, dan Procurement. Domain lain masih perlu migrasi bertahap.

## 3. File prioritas yang sudah dibaca langsung

| Lokasi | Isi yang ditemukan | Klasifikasi awal | Arah |
|---|---|---|---|
| `modules/Sales/Config/SalesPolicy.php` | `priceMode`, toleransi harga, kebijakan akses transaksi, batas reservasi/TTL, retention sync, scope baca, diskon maksimum, mode/persentase pajak, umur tanggal penjualan; juga isolation level | Campuran O/U dan C | Nilai komersial/operasional dapat menjadi O/U dengan batas aman. Isolation level, integritas akses, dan kontrol transaksi tetap C/ops config terkontrol. |
| `modules/Inventory/Services/InventoryPolicyService.php` | Default tracking `lot`, issue `fifo`, costing `fifo`, expiry, negative stock, stock managed; daftar key dan enum validasi | O/U + R + C | Kebijakan inventori menjadi O/U atau product policy; enum/validasi dan larangan kombinasi invalid tetap kode. Perlu rekonsiliasi dukungan `weighted_average` vs kebutuhan costing yang sudah disepakati. |
| `modules/Procurement/Services/PurchaseOrderWorkflowDutyPolicy.php` | Pemisahan tugas pembuat PO dan aktor tiap tahap | C | Jangan dibuat toggle global yang dapat melemahkan kontrol. Konfigurasi workflow boleh menentukan tahap/permission; guard SoD tetap kode. |
| `modules/Core/Services/DocumentNumberService.php` | Batas sequence 999999, validasi tipe/kode, prefix dari `document_number_types`, counter dengan row lock dan transaksi aktif | M + C | Prefix/format per jenis dokumen dikelola master `document_number_types`; counter/locking/validasi tetap kode. Jangan simpan nomor berikutnya di settings key-value. |
| `modules/Core/Services/OrganizationSettingsService.php` | Scope, metadata whitelist, input type, resolusi konteks organisasi/unit, file setting | R + C | Pindahkan definisi metadata ke registry; konteks tenant, whitelist, file authorization dan validasi tetap backend. |
| `modules/Pharmacy/Services/PharmacyOperatingModeService.php` | Mode distribution/patient/hybrid, layanan pasien/distribusi, review apoteker, label dan opsi mode | O/U + R | Nilai operasional disimpan per unit; enum dan aturan kombinasi valid tetap kode; label/opsi dipublikasikan dari metadata. |
| `modules/Backend/Models/SettingAppModel.php` | Alias kompatibilitas ke `App\Models\SettingModel`; penyimpanan tenant `tbl_settings` | Legacy O/U | Pertahankan hanya untuk call site lama; bukan jalur global `settings`. |
| `modules/Backend/Controllers/API/V1/SettingApiController.php` | Storage global `settings`, tipe kanonis, parser, metadata field `field_input/label/options/rows/placeholder/multiple/description` | G + R + C | Nilai dan metadata global dikelola pada satu tabel; validasi tipe dan payload tetap backend. |

### Catatan penting

- `SalesPolicy::$taxMode = 'client'` adalah temuan risiko yang harus ditinjau terpisah. Memindahkannya menjadi setting tidak otomatis membuatnya aman; penghitungan pajak dan nominal transaksi harus authoritative di server sebelum produksi.
- `maxItemDiscountPercent = 100` dan `maxHeaderDiscountPercent = 100` tidak boleh menjadi batas tanpa pagar. Registry harus menetapkan hard ceiling yang tidak dapat dilampaui nilai konfigurasi.
- `InventoryPolicyService` saat ini memvalidasi costing `fifo|weighted_average`, sementara tipe frontend dan kebutuhan produk pernah mencakup opsi lain. Jangan menambahkan opsi UI sebelum seluruh jalur costing backend benar-benar mendukungnya.
- `available_modes` dan `mode_labels` di Pharmacy service merupakan metadata yang diduplikasi dengan frontend; sumber kebenaran perlu backend registry/API.


## 3A. Implementasi konfigurasi global yang sudah diterapkan

- `ConfigurationRegistry` menjadi sumber kontrak tipe data, scope, input type, normalisasi alias tipe lama, dan parsing nilai.
- `SettingApiController` memakai registry untuk parsing dan mempublikasikan metadata field dari kolom `settings.field_*`.
- Migration `app/Database/Migrations/2026-12-29-000001_AddGlobalSettingFieldMetadata.php` menambahkan metadata pada tabel `settings` yang sudah ada dan melakukan seed definisi Theme/Platform. Nilai yang sudah ada tidak ditimpa.
- `OrganizationSettingsService` menggunakan daftar scope/input dari registry. Data tenant tetap di `tbl_settings`.
- `ConfigurationResolver` memiliki unit test untuk prioritas global/organisasi/unit. `ConfigurationStorageAdapter` kini menjadi adapter pembaca database untuk tiga domain yang telah dimigrasikan.
- Pengujian CI terakhir yang teramati untuk registry/resolver dan metadata global harus tetap dibedakan dari pengujian lokal aplikasi.

## 4. Peta kandidat backend berdasarkan domain

| Domain | File kandidat utama | Kandidat untuk dipetakan |
|---|---|---|
| Platform / Backend | `app/Config/Feature.php`, `app/Config/Rbac.php`, `app/Config/Routes.php`, `modules/Backend/Services/EmailSettingsService.php`, `NavigationManagementService.php` | Pisahkan konfigurasi tampilan/fitur yang aman dari route, auth, RBAC, email secret, dan keamanan teknis. |
| Core / Settings | `app/Libraries/SettingLibrary.php`, `app/Models/SettingModel.php`, `modules/Core/Services/OrganizationSettingsService.php`, `DocumentNumberService.php` | Resolver, metadata registry, prefix dokumen, default global dan override tenant. |
| Inventory | `InventoryPolicyService.php`, `InventoryScopeService.php`, `InventoryIssueStrategyResolver.php`, `InventoryValidationHelpers.php`, `InventoryLocationService.php` | Tracking, issue strategy, costing, expiry, negative stock, lokasi; scope/stock invariant tetap kode. |
| Procurement | `ProcurementService.php`, `PurchaseInvoiceService.php`, `PurchaseOrderWorkflowDutyPolicy.php` | Workflow, toleransi komersial, purchase mode, approval; pemisahan tugas dan posting tetap kode. |
| Sales | `SalesPolicy.php`, `DiscountPolicy.php`, `TaxResolver.php`, `SaleNumberService.php`, `CashierShiftService.php`, `SalesOrderService.php` | Diskon, pajak, akses baca, reservasi, tanggal transaksi, nomor dokumen, shift; posting/settlement/integritas tetap kode. |
| Pharmacy | `PharmacyOperatingModeService.php`, `PharmacyReplenishmentService.php`, `PrescriptionService.php` | Mode layanan, review, replenishment; aturan resep/interaksi/dispensing aman tetap kode. |
| Master | `MasterCodeGeneratorService.php`, `ProductPriceResolver.php`, `ProductPriceService.php`, `ProductUnitService.php` | Pola kode, price policy, toleransi; identitas dan validasi master tetap kode. |
| Finance / Accounting | `FinanceService.php`, `AccountingService.php` | Mapping akun/default periode/kebijakan operasional; journal posting, debit-kredit balance, period lock tetap C. |
| Logistics / Returns / Distribution | `DeliveryService.php`, `SalesFulfillmentDeliveryService.php`, `ReturnsService.php`, `PurchaseReturnSettlement.php`, `DistributionService.php` | Pilihan fulfilment, carrier/status, toleransi retur; stok dan settlement invariant tetap C. |

Peta ini adalah prioritas penelusuran, bukan pernyataan bahwa semua nilai di file tersebut layak dipindah.

## 5. Daftar file Service/Types hasil pemindaian repository

Tree `main` menemukan **142 file backend** di jalur bernama `Services`/interface terkait. Tidak semua berisi konfigurasi. Daftar ini menjadi cakupan kerja lanjutan.

### Backend — daftar file

```text
app/Config/Services.php
app/Services/AccessControlService.php
app/Services/Api/ApiDataFilter.php
app/Services/Api/ApiPagination.php
app/Services/Api/ApiQueryBuilder.php
app/Services/Api/ApiQueryParams.php
app/Services/Api/ApiRequest.php
app/Services/Api/ApiResource.php
app/Services/Api/ApiTransaction.php
app/Services/Api/ApiValidator.php
app/Services/AuthorizationService.php
app/Services/DeveloperRecoveryAuditService.php
app/Services/DeveloperRecoveryService.php
app/Services/DeveloperRecoverySessionService.php
app/Services/DeveloperRecoveryTotpService.php
app/Services/MenuRouteBridge.php
app/Services/PermissionHealthCheckService.php
app/Services/RouteRegistryAccessService.php
app/Services/Storage/Contracts/StorageDriverInterface.php
app/Services/Storage/Drivers/LocalStorageDriver.php
app/Services/Storage/Drivers/PublicStorageDriver.php
app/Services/Storage/FileHandler.php
app/Services/Storage/ImageHandler.php
app/Services/Storage/Images/ImageVariantService.php
app/Services/Storage/StorageFacade.php
app/Services/Storage/StorageFileMetadata.php
app/Services/Storage/StorageFileRelation.php
app/Services/Storage/StorageManager.php
app/Services/Storage/StorageMetadataService.php
app/Services/Storage/StorageService.php
app/Services/Storage/StorageValidationService.php
app/Services/Storage/UserProfilePhotoService.php
app/Services/TabulatorQueryService.php
modules/Accounting/Services/AccountingService.php
modules/Auth/Config/Services.php
modules/Auth/Services/AuthService.php
modules/Auth/Services/AuthenticationService.php
modules/Auth/Services/TokenAuthenticationService.php
modules/Auth/Services/UserService.php
modules/Auth/Services/WebAuthenticationService.php
modules/Backend/Services/AuditLogService.php
modules/Backend/Services/EmailSettingsService.php
modules/Backend/Services/EmailTemplateService.php
modules/Backend/Services/IntegrationApiKeyService.php
modules/Backend/Services/IntegrationApiLogService.php
modules/Backend/Services/IntegrationApiScopeService.php
modules/Backend/Services/NavigationManagementService.php
modules/Core/Services/Audit/AuditLogService.php
modules/Core/Services/DocumentNumberService.php
modules/Core/Services/Notifications/NotificationService.php
modules/Core/Services/OrganizationContextResolver.php
modules/Core/Services/OrganizationContextService.php
modules/Core/Services/OrganizationMembershipService.php
modules/Core/Services/OrganizationService.php
modules/Core/Services/OrganizationSettingsService.php
modules/Core/Services/OrganizationUnitTypeService.php
modules/Distribution/Services/DistributionService.php
modules/Finance/Services/FinanceService.php
modules/Finance/Services/financeServiceBuatanSayaCobaCek.php
modules/Inventory/Services/Adjustment/InventoryAdjustmentService.php
modules/Inventory/Services/InventoryBalanceService.php
modules/Inventory/Services/InventoryPolicyService.php
modules/Inventory/Services/InventoryScopeService.php
modules/Inventory/Services/InventoryService.php
modules/Inventory/Services/InventoryServiceRefactor.php
modules/Inventory/Services/Location/InventoryLocationService.php
modules/Inventory/Services/Opname/StockOpnameService.php
modules/Inventory/Services/ProductRecallService.php
modules/Inventory/Services/Query/InventoryMovementQueryService.php
modules/Inventory/Services/Query/InventoryQueryService.php
modules/Inventory/Services/Receipt/GoodsReceiptPostingService.php
modules/Inventory/Services/Support/InventoryIssueStrategyResolver.php
modules/Inventory/Services/Support/InventoryTenantContext.php
modules/Inventory/Services/Support/InventoryValidationHelpers.php
modules/Inventory/Services/Transfer/InventoryTransferService.php
modules/Logistic/Services/DeliveryService.php
modules/Logistic/Services/SalesFulfillmentDeliveryService.php
modules/Master/Services/DashboardService.php
modules/Master/Services/MasterCodeGeneratorService.php
modules/Master/Services/ProductAttributeService.php
modules/Master/Services/ProductCatalogService.php
modules/Master/Services/ProductImageService.php
modules/Master/Services/ProductPriceResolver.php
modules/Master/Services/ProductPriceService.php
modules/Master/Services/ProductUnitService.php
modules/Pharmacy/Services/DashboardService.php
modules/Pharmacy/Services/PharmacyInventoryAnalysisService.php
modules/Pharmacy/Services/PharmacyOperatingModeService.php
modules/Pharmacy/Services/PharmacyReplenishmentService.php
modules/Pharmacy/Services/PrescriptionService.php
modules/Pharmacy/Services/ReportService.php
modules/Procurement/Services/ProcurementService.php
modules/Procurement/Services/PurchaseInvoiceService.php
modules/Procurement/Services/PurchaseOrderWorkflowDutyPolicy.php
modules/Rbac/Services/GroupPermissionService.php
modules/Rbac/Services/GroupService.php
modules/Rbac/Services/PermissionService.php
modules/Rbac/Services/PermissionSyncService.php
modules/Rbac/Services/RbacService.php
modules/Rbac/Services/UserGroupService.php
modules/Rbac/Services/UserPermissionService.php
modules/Return/Services/PurchaseReturnSettlement.php
modules/Return/Services/ReturnsService.php
modules/RouteRegistry/Services/ModuleScannerService.php
modules/RouteRegistry/Services/RouteRegistryService.php
modules/Sales/Services/CashierShiftService.php
modules/Sales/Services/Charges/AdditionalChargeService.php
modules/Sales/Services/Customer/CustomerResolver.php
modules/Sales/Services/Draft/DraftCreator.php
modules/Sales/Services/Draft/DraftUpdater.php
modules/Sales/Services/Draft/SaleHeaderLocker.php
modules/Sales/Services/Items/PricePolicyApplier.php
modules/Sales/Services/Items/SaleItemPersister.php
modules/Sales/Services/Items/SaleItemPreparer.php
modules/Sales/Services/Items/SaleUnitLoader.php
modules/Sales/Services/Lifecycle/SaleStatusTransitioner.php
modules/Sales/Services/Maintenance/SaleMaintenanceService.php
modules/Sales/Services/Posting/PaymentRecorder.php
modules/Sales/Services/Posting/PaymentStatusResolver.php
modules/Sales/Services/Posting/PostingIntegrityChecker.php
modules/Sales/Services/Posting/SalePoster.php
modules/Sales/Services/Posting/SettlementResolver.php
modules/Sales/Services/Pricing/DiscountPolicy.php
modules/Sales/Services/Pricing/TaxResolver.php
modules/Sales/Services/Query/SaleDetailQuery.php
modules/Sales/Services/Query/SaleListQuery.php
modules/Sales/Services/SaleNumberService.php
modules/Sales/Services/SalesFulfillmentService.php
modules/Sales/Services/SalesInvoiceService.php
modules/Sales/Services/SalesOrderService.php
modules/Sales/Services/SalesService.php
modules/Sales/Services/SalesServiceFactory.php
modules/Sales/Services/Stock/StockAllocator.php
modules/Sales/Services/Support/BranchContextResolver.php
modules/Sales/Services/Support/DateNormalizer.php
modules/Sales/Services/Support/IdempotencyService.php
modules/Sales/Services/Support/NumberGenerator.php
modules/Sales/Services/Support/SaleClock.php
modules/Sales/Services/Support/SaleHashNormalizer.php
modules/Sales/Services/Support/SaleLogger.php
modules/Sales/Services/Support/SaleValidator.php
modules/Sales/Services/Support/TransactionManager.php
```

## 6. Keputusan awal: mana yang masuk ke mana

| Jenis nilai | Penyimpanan/definisi yang disarankan |
|---|---|
| Pengaturan platform yang seragam (locale default, platform feature availability, default tampilan) | Nilai di `settings`; definisi di Registry |
| Kebijakan bisnis yang dapat berbeda antar organisasi/unit (discount ceiling dalam safe cap, inventory tracking/costing, pharmacy operating mode, approval workflow options) | Nilai di `tbl_settings` atau tabel domain khusus yang sudah ada; definisi di Registry |
| Prefix/jenis dokumen | Master domain `document_number_types`, bukan duplikasi key generik |
| Workflow yang memiliki tahapan, aktor, histori, dan status | Tabel domain workflow khusus; Registry hanya mendefinisikan metadata dan batas |
| Pilihan yang berasal dari master data (supplier, payment account, location, unit, tax code) | API master data, bukan options statis di Types |
| Enum kontrak API dan validasi invariant | Kode backend; frontend hanya merefleksikan metadata/API |
| Rahasia, credential, token, private key | Secret store/secure server config; jangan dikirim ke browser atau disimpan sebagai setting biasa |
| Algoritma transaksi, RBAC, tenant isolation, locking, idempotency, journal guards | Kode dan constraint database |

## 7. Tahapan inventarisasi berikutnya

1. Baca semua Service kandidat domain secara bertahap dan tandai setiap literal/array/threshold beserta pemakai dan dampaknya.
2. Telusuri Controller/Model/Config/Database migrations untuk membuktikan sumber nilai dan storage yang sudah ada.
3. Bandingkan definisi backend dengan tipe, option list, composable, dan service frontend.
4. Buat matriks key final: `key | description | data_type | allowed_scope | default | validator | options_source | consumers | migration`.
5. Baru implementasikan Registry dan resolver setelah daftar key disepakati secara teknis; tidak perlu mengubah seluruh domain sekaligus.

## 8. Prinsip migrasi

- Tidak menghapus atau mengganti `settings` dan `tbl_settings` secara massal.
- Jangan menduplikasi pengaturan framework/platform `settings` ke `tbl_settings`. `tbl_settings` boleh memiliki custom global fallback (`organization_id=NULL`, `unit_id=NULL`) serta override organisasi/unit.
- Jangan memindahkan invariants ke database settings.
- Setiap key harus punya pemilik, tipe, scope, default, validator, dan consumer yang jelas.
- Perubahan harus additive, kompatibel dengan data existing, dapat diaudit, dan diuji untuk tenant isolation.
- UI tidak boleh menentukan authorization, harga final, pajak final, stok tersedia, atau status transaksi secara otoritatif.


## 9. Database connection boundary for settings

- Both `settings` and `tbl_settings` are stored in the primary `cakra` database and use the `default` connection.
- `settings` is the platform/framework settings table. It follows the CodeIgniter Settings `class/key/value/type/context` convention.
- `tbl_settings` is the ACN custom settings table. It supports custom global fallback rows plus organization/unit overrides using `organization_id` / `unit_id`.
- `PlatformSettingModel` owns reads from `settings`; `SettingModel` and `OrganizationSettingModel` own reads/writes to `tbl_settings`. All three use `DBGroup = default`.
- `SettingAppModel` remains a backward-compatible alias of `SettingModel`.
- `OrganizationSettingsService` file-upload transactions use the same `default` connection as the setting model.
- `cakra_apps` remains the operational database for business tables; it is not the storage location for either settings table.
- `tbl_settings` supports global custom fallback rows (`organization_id=NULL`, `unit_id=NULL`) and organization/unit overrides. A unit row must always have a valid organization. Platform/framework baselines belong in `settings`.

## 9A. Canonical settings storage implementation

- `PlatformSettingModel` centralizes access to the existing `cakra.settings` table and optional ACN field metadata.
- `SettingModel` and `OrganizationSettingModel` centralize access to `cakra.tbl_settings` and its organization/unit scopes.
- `ConfigurationStorageAdapter` is the shared typed reader used by Inventory, Sales, and Procurement. It validates persisted values through `ConfigurationRegistry` and filters each tenant scope exactly.
- `settings` and `tbl_settings` are in the same database, so operations that genuinely need both can use one local transaction on the `default` connection. Do not involve `cakra_apps` for settings persistence.

## 10. Inventory policy registry integration

The inventory policy values now have one backend definition source in `Modules\\Inventory\\Config\\InventoryPolicyConfiguration`:

| Key | Scope | Default | Allowed values |
|---|---|---|---|
| `inventory.tracking_method` | Unit (with organization/global fallback) | `lot` | `none`, `lot`, `serial` |
| `inventory.issue_strategy` | Unit (with organization/global fallback) | `fifo` | `fifo`, `fefo`, `manual` |
| `inventory.costing_method` | Unit (with organization/global fallback) | `fifo` | `fifo`, `weighted_average` |
| `inventory.requires_expiry` | Unit | `false` | Boolean |
| `inventory.allow_negative_stock` | Unit | `false` | Boolean |
| `inventory.stock_managed` | Unit | `true` | Boolean |

`InventoryPolicyService` now parses persisted organization/unit values and product overrides through `ConfigurationRegistry`, so invalid options and malformed boolean values fail validation instead of silently entering the stock engine. Existing storage and precedence remain unchanged in this stage.

Important domain distinction: FEFO is an issue/picking strategy based on expiry date, not a valuation costing algorithm. The current valuation contract remains FIFO or moving weighted average (`weighted_average`). Do not add FEFO to the costing options unless the stock valuation engine is deliberately redesigned; the two policies are independent.


The Inventory baseline values are seeded in `cakra.settings` under class `Inventory` by `2026-12-29-000002_SeedGlobalInventoryPolicySettings`. Runtime resolution now follows:

1. Registry default.
2. Platform baseline from `settings` (`class=Inventory`, `context IS NULL`).
3. Organization override from `cakra.tbl_settings`.
4. Unit override from `cakra.tbl_settings`.
5. Product override from `product_inventory_settings`, after verifying product visibility.

The configuration adapter reads platform baselines from `cakra.settings` and exact organization/unit overrides from `cakra.tbl_settings`. The legacy `SettingLibrary` continues to resolve custom global fallback rows from `tbl_settings`.


The inventory policy configuration endpoint (`GET /api/v1/inventory/inventory-api/policy-configuration`) now exposes the registry-backed field metadata and scope-specific values to the Inventory UI. The page no longer owns the policy labels/options/defaults in its Vue component. The endpoint reads global metadata from `settings` and exact organization/unit overrides from `tbl_settings`; it returns separate effective values for organization and unit so switching scope does not accidentally display a unit override while editing the organization.


## 12. Sales business policy registry

The Sales module now defines configurable business policies in `Modules\\Sales\\Config\\SalesPolicyConfiguration` and resolves them through the shared `ConfigurationResolver`:

| Key | Scope | Default | Validation |
|---|---|---:|---|
| `sales.price_mode` | Unit | `enforce` | `off` / `warn` / `enforce` |
| `sales.max_item_discount_percent` | Unit | 100% | 0–100 |
| `sales.max_header_discount_percent` | Unit | 100% | 0–100 |
| `sales.tax_mode` | Unit | `client` | `client` / `server` |
| `sales.tax_rate_percent` | Unit | 0% | 0–100 |
| `sales.sale_date_max_age_hours` | Unit | 24 | 0–168 |

Global baselines are seeded under class `Sales` in `cakra.settings`; organization and unit overrides use `cakra.tbl_settings`. `SalesServiceFactory` resolves these values before constructing the pricing/date collaborators. Existing technical controls such as DB isolation, reservation limits/TTL, idempotency retention, access policy, and stock-assignment transition flags remain in code and are not exposed as ordinary business settings.


The Sales policy endpoint (`GET /api/v1/sales/sales-api/policy-configuration`) returns the registry-backed field metadata plus distinct global, organization, and unit values. The corresponding frontend component is `modules/sales/views/SalesPolicyView.vue`; it is ready to be attached to the Sales Settings navigation entry. The backend remains authoritative for range validation when a transaction is created or posted.


## 13. Procurement business policies

Procurement now uses `Modules\\Procurement\\Config\\ProcurementPolicyConfiguration` and the shared `ConfigurationResolver` for purchasing discount limits:

| Key | Scope | Default | Validation |
|---|---|---:|---|
| `procurement.max_item_discount_percent` | Unit | 100% | 0–100 |
| `procurement.max_header_discount_percent` | Unit | 100% | 0–100 |

Global baselines are seeded in `cakra.settings` under class `Procurement`; organization and unit overrides are stored in `cakra.tbl_settings`. `ProcurementService::buildLines()` enforces the limits for both initial PO creation and PO updates. The default of 100% deliberately preserves existing behavior until the organization configures a stricter limit.

The following values remain technical invariants and must not become ordinary business settings: BCMath precision scales, transaction/locking behavior, tenant scoping, document-number serialization, and the maximum request payload line count. Approval stages and actor separation are already workflow data/policies, not duplicate static settings.
