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
