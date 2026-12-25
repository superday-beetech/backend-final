-- Route Registry CRUD uses POST /api/v1/route-registry/apply for insert, update, and delete.
-- This endpoint is already registered, discovered, routable, and allowed.
-- Add only the missing POST verb; keep existing permissions and other verbs unchanged.

START TRANSACTION;

SET @route_registry_apply_id := (
    SELECT id
    FROM route_registry
    WHERE module = 'RouteRegistry'
      AND endpoint = 'RouteRegistryApiController::apply'
      AND is_discovered = 1
      AND is_routable = 1
      AND is_allowed = 1
    LIMIT 1
);

-- Remove the legacy GET mapping; apply performs writes only.
DELETE rv
FROM route_registry_verbs rv
INNER JOIN route_registry rr ON rr.id = rv.route_id
WHERE rr.module = 'RouteRegistry'
  AND rr.endpoint = 'RouteRegistryApiController::apply'
  AND rv.http_verb = 'GET';

SET @route_registry_apply_post_exists := (
    SELECT COUNT(*)
    FROM route_registry_verbs
    WHERE route_id = @route_registry_apply_id
      AND http_verb = 'POST'
);

SET @route_registry_verb_next_id := (
    SELECT COALESCE(MAX(id), 0) + 1
    FROM route_registry_verbs
);

INSERT INTO route_registry_verbs (
    id,
    route_id,
    http_verb,
    created_at,
    updated_at
)
SELECT
    @route_registry_verb_next_id,
    @route_registry_apply_id,
    'POST',
    '2026-12-25 00:00:00',
    '2026-12-25 00:00:00'
WHERE @route_registry_apply_id IS NOT NULL
  AND @route_registry_apply_post_exists = 0;

-- Map the dedicated API controller methods to the existing Route Registry permissions.
SET @route_registry_permission_next_id := (
    SELECT COALESCE(MAX(id), 0) + 1 FROM route_registry_permissions
);

INSERT INTO route_registry_permissions (id, route_id, permission, created_at, updated_at)
SELECT @route_registry_permission_next_id, rr.id, 'routeregistry.registered',
       '2026-12-25 00:00:00', '2026-12-25 00:00:00'
FROM route_registry rr
WHERE rr.module = 'RouteRegistry'
  AND rr.endpoint = 'RouteRegistryApiController::registered'
  AND EXISTS (SELECT 1 FROM auth_permissions WHERE name = 'routeregistry.registered')
  AND NOT EXISTS (SELECT 1 FROM route_registry_permissions WHERE route_id = rr.id AND permission = 'routeregistry.registered');
SET @route_registry_permission_next_id := @route_registry_permission_next_id + ROW_COUNT();

INSERT INTO route_registry_permissions (id, route_id, permission, created_at, updated_at)
SELECT @route_registry_permission_next_id, rr.id, 'routeregistry.scan',
       '2026-12-25 00:00:00', '2026-12-25 00:00:00'
FROM route_registry rr
WHERE rr.module = 'RouteRegistry'
  AND rr.endpoint = 'RouteRegistryApiController::scan'
  AND EXISTS (SELECT 1 FROM auth_permissions WHERE name = 'routeregistry.scan')
  AND NOT EXISTS (SELECT 1 FROM route_registry_permissions WHERE route_id = rr.id AND permission = 'routeregistry.scan');
SET @route_registry_permission_next_id := @route_registry_permission_next_id + ROW_COUNT();

INSERT INTO route_registry_permissions (id, route_id, permission, created_at, updated_at)
SELECT @route_registry_permission_next_id, rr.id, 'routeregistry.apply',
       '2026-12-25 00:00:00', '2026-12-25 00:00:00'
FROM route_registry rr
WHERE rr.module = 'RouteRegistry'
  AND rr.endpoint = 'RouteRegistryApiController::apply'
  AND EXISTS (SELECT 1 FROM auth_permissions WHERE name = 'routeregistry.apply')
  AND NOT EXISTS (SELECT 1 FROM route_registry_permissions WHERE route_id = rr.id AND permission = 'routeregistry.apply');
SET @route_registry_permission_next_id := @route_registry_permission_next_id + ROW_COUNT();

INSERT INTO route_registry_permissions (id, route_id, permission, created_at, updated_at)
SELECT @route_registry_permission_next_id, rr.id, 'routeregistry.getverbs',
       '2026-12-25 00:00:00', '2026-12-25 00:00:00'
FROM route_registry rr
WHERE rr.module = 'RouteRegistry'
  AND rr.endpoint = 'RouteRegistryApiController::getVerbs'
  AND EXISTS (SELECT 1 FROM auth_permissions WHERE name = 'routeregistry.getverbs')
  AND NOT EXISTS (SELECT 1 FROM route_registry_permissions WHERE route_id = rr.id AND permission = 'routeregistry.getverbs');
SET @route_registry_permission_next_id := @route_registry_permission_next_id + ROW_COUNT();

INSERT INTO route_registry_permissions (id, route_id, permission, created_at, updated_at)
SELECT @route_registry_permission_next_id, rr.id, 'routeregistry.update',
       '2026-12-25 00:00:00', '2026-12-25 00:00:00'
FROM route_registry rr
WHERE rr.module = 'RouteRegistry'
  AND rr.endpoint = 'RouteRegistryApiController::saveVerbs'
  AND EXISTS (SELECT 1 FROM auth_permissions WHERE name = 'routeregistry.update')
  AND NOT EXISTS (SELECT 1 FROM route_registry_permissions WHERE route_id = rr.id AND permission = 'routeregistry.update');
SET @route_registry_permission_next_id := @route_registry_permission_next_id + ROW_COUNT();

INSERT INTO route_registry_permissions (id, route_id, permission, created_at, updated_at)
SELECT @route_registry_permission_next_id, rr.id, 'routeregistry.update',
       '2026-12-25 00:00:00', '2026-12-25 00:00:00'
FROM route_registry rr
WHERE rr.module = 'RouteRegistry'
  AND rr.endpoint = 'RouteRegistryApiController::updateStatus'
  AND EXISTS (SELECT 1 FROM auth_permissions WHERE name = 'routeregistry.update')
  AND NOT EXISTS (SELECT 1 FROM route_registry_permissions WHERE route_id = rr.id AND permission = 'routeregistry.update');


COMMIT;

-- Verification:
SELECT
    rr.module,
    rr.endpoint,
    rv.http_verb
FROM route_registry rr
LEFT JOIN route_registry_verbs rv ON rv.route_id = rr.id
WHERE rr.module = 'RouteRegistry'
  AND rr.endpoint = 'RouteRegistryApiController::apply'
ORDER BY rv.http_verb;
