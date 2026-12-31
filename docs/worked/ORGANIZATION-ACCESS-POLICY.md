# Organization Access Policy

## Purpose

OrganizationAccessPolicy is the shared tenant-context enforcement service for Core and business modules. It complements RBAC; it does not replace permission checks.

## Enforcement contract

1. Resolve the authenticated user through authResolver.
2. Resolve the active organization through organizationContext, which revalidates active membership against the database.
3. Never trust organization_id or organization_unit_id from a request as authorization evidence.
4. Compare any requested organization with the resolved active organization.
5. Compare any requested unit with the active unit and the membership's available units.
6. Apply organization predicates to every tenant-owned query.
7. Apply strict unit predicates to unit-owned operational transactions. Shared master/reference rows may opt into includeShared=true only where the data model explicitly permits null unit ownership.
8. Perform RBAC permission checks independently before the business action.

## Service API

- requireCurrentContext(bool $requireUnit = false) returns a fresh, membership-validated context or throws an access-denied exception.
- assertOrganization(array $context, int $organizationId) rejects cross-organization requests.
- assertUnit(array $context, int $unitId) rejects units outside the current membership/selection.
- applyOrganizationScope($builder, $alias, $organizationId) adds a mandatory organization predicate.
- applyUnitScope($builder, $alias, $organizationId, $unitId, $includeShared = false) adds organization and unit predicates.

## Unit ownership policy

Use strict unit scope for transactions whose ownership is operationally unit-specific (sales, purchase/receiving, stock movements, payments where unit-attributed, cash shifts, delivery execution). Use shared scope only for explicitly shared master/reference data. Do not silently fall back to an arbitrary unit.

## Group and permission assignment

The current Shield group and permission tables are global (auth_groups_users, auth_groups_permissions, and direct user permission tables). They must remain global until an explicit organization-scoped RBAC schema and migration are designed. Do not simulate tenant-scoped groups by filtering global assignments in application code. Membership/organization authorization must still be enforced at the endpoint and service boundary.

## Verification still required

A complete rollout requires module-by-module query/mutation adoption and integration tests against two organizations and multiple units. The existence of this policy alone does not prove all business tables are isolated. The CI suite must include cross-tenant read, update, delete, post, nested-resource, forged-ID, membership-revocation, and token-header cases.

## Current adoption

The shared policy is registered in the application service container and is now used by:

- Core API organization-context filter.
- Inventory tenant context and product-recall/refactor service context.
- Procurement service context resolution.
- Finance service context resolution.
- Sales branch, sales-order, sales-invoice, and fulfillment context resolution.
- Pharmacy prescription, inventory analysis, dashboard, operating mode, replenishment, and reporting context resolution.

Each use resolves the context for the authenticated request user. Services that receive a user ID also pass it as an expected identity, preventing an internal caller from resolving another user's tenant context.

## Important data ownership boundaries

- Operational transaction tables must use both organization and unit ownership in every lookup, update, delete, post, and child-row query.
- Product batches can be shared between units inside the same organization only where the batch policy explicitly permits null unit ownership.
- Global master/reference records are not automatically organization-owned. The current schema contains shared/global semantics (for example nullable organization ownership on customers). These semantics must not be changed by a blanket migration.
- Shield group and permission assignment tables are global. They are not organization-scoped today. Organization-scoped role assignment requires a dedicated schema and a coordinated change to permission resolution, assignment APIs, UI, migrations, and revocation tests. Do not represent the existing global assignments as tenant-scoped.

## Release gate

This PR establishes and adopts a common context policy; it does not certify full tenant isolation. Release approval requires a successful CI run and database-backed tests proving cross-organization and cross-unit denial for read, update, delete, posting, nested resources, membership revocation, and token context headers. Any module that cannot demonstrate these cases remains outside the production tenant-isolation sign-off.
