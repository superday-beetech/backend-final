# Organization-scoped RBAC

## Scope

Organization roles are owned by one organization. A role assignment is attached to a
specific active row in `core_organization_memberships`; its permissions are resolved
only while that membership is the validated active organization context.

Shield's existing `auth_groups_users`, `auth_groups_permissions`, and
`auth_permissions_users` remain platform/global assignments for backward
compatibility. They are **not copied** into organization role assignments. A
platform superadmin remains a platform-level bypass according to the existing RBAC
policy. This compatibility means legacy global permissions still apply globally;
organizations should migrate business access to organization roles only after
route policies and existing global assignments have been deliberately reviewed.

## Schema

Migration:

- `modules/Core/Database/Migrations/2027-01-01-000001_CreateOrganizationScopedRbac.php`
- MySQL equivalent: `modules/Core/Database/Migrations/2027-01-01-000001_CreateOrganizationScopedRbac.sql`

Tables:

- `core_organization_roles`: organization-owned role definitions.
- `core_organization_role_permissions`: permission IDs granted by an organization role.
- `core_organization_membership_roles`: role assignments to an organization membership.

Composite foreign keys include `organization_id` to prevent cross-organization role
and membership references. Deleting a role cascades its assignments and permission
rows; organizations are restricted from deletion while roles exist. Membership
deactivation is checked on every permission resolution, so stale assignments do not
grant access. The migration does not backfill global Shield groups.

Rollback drops only the three newly introduced RBAC tables. It does not alter existing
membership or Shield data.

## API

All endpoints require an authenticated user and a validated active organization
context. The organization ID is taken from that context, never trusted from request
payloads. Management is restricted to membership roles `owner` or `admin`, or a
platform superadmin; a regular membership cannot assign itself elevated permissions.

| Endpoint | Method | Action |
|---|---|---|
| `organization-roles` | GET | List roles and their permission IDs |
| `organization-roles/permissions` | GET | List available Shield permission definitions |
| `organization-roles` | POST | Create an organization role |
| `organization-roles/update-permissions/{id}` | PUT/PATCH | Replace a role's permission IDs |
| `organization-roles/assign-membership/{id}` | PUT/PATCH | Replace roles assigned to a membership |

The API uses the existing membership administration permission gates:
`core.organization-memberships.view`, `.create`, and `.update`. This avoids
introducing an unseeded permission namespace. The endpoint is additionally constrained
to the current organization.

## Permission resolution

`AccessControlService::getEffectivePermissions()` combines:
1. Existing direct and group Shield permissions.
2. Organization role permissions for the validated current membership.

The effective-permission cache key includes user, organization, and membership IDs.
Organization permissions are queried from the database per request/service lifecycle;
membership status and role status are included in the query. A missing/invalid
organization context contributes no organization permissions. Organization role
lookup errors are logged and fail closed for organization grants.

## Operational requirements before production rollout

- Run the PHP migration or the matching SQL file once against a backup-tested MySQL
  database; do not run both as independent migrations.
- Review existing global Shield grants and route-registry permissions before relying
  on organization roles for business access.
- Seed/assign organization roles deliberately; no global roles are auto-copied.
- Verify two-organization and two-unit isolation with database-backed integration
  tests in the deployment database.
- Verify revocation, organization switching, API token context selection, and
  route-registry permission behavior.
- The existing dynamic route registry must discover and register the new controller
  methods before the endpoints are available.
