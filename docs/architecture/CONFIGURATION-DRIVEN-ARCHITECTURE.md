# ACN ERP — Configuration-Driven Architecture & Production Refactoring Plan

Status: architecture baseline / implementation not yet complete  
Target repositories: backend-final and frontend-final, branch main  
Purpose: remove scattered, tenant-unsafe business hardcoding without turning security or transaction invariants into editable settings.

## 1. Production objective

A business rule that legitimately varies by company, unit, product class, workflow, or deployment must be changeable through an authorized configuration interface without editing PHP, TypeScript, or Vue source. The backend remains the authority. Frontend configuration is presentation and interaction metadata, never the authority for business validation.

This is not a requirement to eliminate all constants. Protocols, identifiers, type contracts, security invariants, database constraints, and algorithmic rules remain code-owned.

## 2. Initial repository observations

The initial source inspection confirms these existing foundations:

- `app/Contracts/ConfigurationInterface.php` provides get/set/getAll/clearCache.
- `app/Libraries/SettingLibrary.php` resolves settings using organization context and caches scoped values.
- `app/Models/SettingModel.php` currently resolves global, organization, and unit rows from `tbl_settings`.
- `app/Config/Rbac.php` contains public route patterns, bypass groups, path overrides, and limits in PHP.
- `app/Config/Routes.php` contains route-generation and filter policy in source.
- Frontend already has global and organization settings surfaces, documented in `docs/PLATFORM-CONFIGURATION.md`.
- Frontend `core/config/env.ts` centralizes Vite environment access.
- Frontend `modules/backend/types/setting-fields.ts` still defines setting option catalogs in source.

These observations are evidence of existing foundations and likely refactoring seams, not a claim that every source file has been line-by-line audited. A complete hardcode inventory must be generated and reviewed before bulk changes.

## 3. Classification policy

### Code-owned (not editable as business settings)
- Authentication and authorization enforcement algorithms.
- CSRF, session integrity, cryptographic operations, input sanitization and SQL safety.
- API contracts, class names, enum identifiers used as stable machine values, database constraints.
- Transaction atomicity, idempotency, concurrency locks, accounting posting invariants.
- Permission checks and tenant isolation enforcement.
- Safe upper bounds and validation that protect integrity.

### Configuration-owned (editable under explicit authorization)
- Document number prefixes, formats and reset periods.
- Business approval stages, thresholds, eligible approver roles and delegation rules.
- Discount/price bands and commercial tolerances.
- Inventory tracking/costing policy where supported by the domain and migration-safe.
- Receipt, return, payment and fulfilment business tolerances.
- Product/customer/supplier categories and configurable lookup options.
- Feature availability, module presentation, dashboard widgets and navigation visibility.
- Labels, display order, date/currency presentation and user preferences.
- Organization and unit operational defaults.

### Hybrid
Some policies have a code-defined safe envelope and configurable values inside it. Example: a discount ceiling may be configured by an authorized organization administrator, but cannot exceed a hard safety cap and still requires server-side permission and transaction validation.

## 4. Target architecture

Introduce a shared Configuration Management domain while preserving compatibility with existing settings during migration.

Core components:
- ConfigurationDefinitionRegistry: stable key, type, description, default, allowed scopes, override rules, validation schema, sensitivity, cache policy and owning domain.
- ConfigurationResolver: resolves effective values and provenance.
- ConfigurationValidator: validates type, schema, cross-field rules and safe bounds.
- ConfigurationRepository: persistence adapter for existing and future storage.
- ConfigurationCache: scoped cache with deterministic invalidation.
- ConfigurationVersionService: version and optimistic concurrency control.
- ConfigurationAuditService: actor, tenant, scope, old/new values, reason and timestamp.
- Configuration API: definitions, effective values, update, validation preview and history.

Do not immediately replace or delete `SettingLibrary`, `settings`, or `tbl_settings`. First wrap and characterize current behavior, then migrate key families incrementally.

## 5. Scope and resolution

Proposed precedence:
1. Code-owned safe default.
2. Global platform configuration.
3. Organization configuration.
4. Organization-unit configuration.
5. User preference (only for explicitly user-scoped keys).
6. Device preference (only for explicitly device-scoped keys).

A definition must declare its allowed scopes. A lower scope may only override a key when explicitly permitted. A child scope must not weaken a parent security or financial policy. Backend derives tenant context from authenticated context; never trust organization_id/unit_id submitted by browser as authorization.

## 6. Data and API requirements

Before adding tables, map current `settings` and `tbl_settings` schemas and all consumers. Prefer additive migrations and adapters.

Candidate logical records:
- Definitions (may initially live in a code registry; database definitions only if safe governance exists).
- Scoped values with unique key + scope identity.
- Immutable audit/version records.
- Optional assignment/rollout records for staged activation.

API responses should include effective value, type, definition metadata, scope provenance, version and whether the caller can edit. Never expose secrets to browser clients. Updates require permission, tenant context, schema validation, expected version and an audit reason for sensitive policy changes.

## 7. Frontend contract

Frontend consumes backend-provided metadata for configurable fields and options. It must not duplicate business rules or trust client validation. A shared configuration client/store should provide:
- typed effective values and provenance;
- reactive updates on organization/unit context change;
- stale-response protection;
- version-aware cache invalidation;
- dynamic options and form schema;
- explicit unavailable/invalid configuration states.

Existing `SETTING_FIELDS` can remain as presentation fallbacks for technical settings, but business option catalogs should migrate to backend-owned definitions or master data. Do not execute arbitrary code or expressions from settings.

## 8. Domain ownership

- Core: tenant context, organization/unit preferences and shared master configuration.
- Auth/RBAC: authorization policy remains backend-enforced; editable grants and role assignments are governed data with audit.
- Master: business classifications and lookup catalogs.
- Inventory: tracking, costing, expiry and stock policies; inventory algorithms remain code-owned.
- Procurement: PO approval, receipt tolerances, document numbering and purchasing policy.
- Sales: price/discount, order approval and payment terms.
- POS: cashier/shift/device preferences and supported offline capability; checkout invariants remain backend-owned.
- Logistics: delivery methods, assignment and fulfilment policy.
- Finance: payment authorization, allocation and cash controls.
- Accounting: period policy and account mappings; posting invariants remain code-owned.
- Pharmacy: patient-service, dispensing and replenishment policies.
- Reporting/Dashboard: report presets, widgets and presentation.

No module may import another module's private configuration implementation. Cross-domain consumption uses public contracts/services.

## 9. Hardcode audit deliverable

For every source occurrence, record:
- repository, path, line and symbol;
- literal/rule and current behavior;
- classification (code-owned/configuration-owned/hybrid);
- scope and owning domain;
- current consumers and duplication;
- proposed key/schema/default;
- migration and compatibility risk;
- tests and acceptance evidence.

Search targets include literal business thresholds, arrays of business options, status maps, prefixes, date/number formats, feature toggles, workflow transitions, permission maps, route policies, environment fallbacks, and duplicated validators. Exclude generated/vendor/build artifacts and classify before changing.

## 10. Implementation sequence and release gates

1. Inventory and baseline: full source scan, current DB schema, call-site map, characterization tests.
2. Foundation: registry, resolver, validation, scoped persistence adapter, audit/version, API, cache invalidation.
3. Frontend engine: typed client, reactive store, metadata-driven controls, context switching and error states.
4. Pilot migrations: settings and one low-risk domain, then document numbering and procurement/inventory policies.
5. Domain migration: migrate remaining domains in dependency order; remove duplicate definitions only after compatibility proof.
6. Production verification: migration rollback rehearsal, tenant-isolation tests, permission matrix, stale-cache/concurrency tests, end-to-end operator workflows, build/typecheck and deployment smoke tests.

Release is blocked by missing tenant isolation, missing audit, invalid fallback behavior, stale cache, non-idempotent writes, or any change that alters posted/historical transactions.

## 11. Immediate production guardrails

- Do not bulk-replace constants or `throw new Error()` without semantic classification.
- Do not store executable PHP/JS/SQL or arbitrary expressions in settings.
- Do not move secrets to Vite/browser configuration.
- Do not make RBAC, authentication, CSRF, accounting posting or stock integrity user-editable.
- Do not introduce a second configuration store before mapping current settings consumers.
- Every migration must be additive, reversible where possible, and preserve existing organization/unit values.
- A configuration change must be auditable and must not silently rewrite historical transactions.

## 12. Current status

This document establishes the target contract and release gates. The repository inspection performed before this document is an initial structural review, not a completed 100% hardcode inventory and not production certification. Implementation must proceed only after the audit inventory and existing settings/database consumers are mapped.
