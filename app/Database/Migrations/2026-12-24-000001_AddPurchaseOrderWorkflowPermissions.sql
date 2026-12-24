-- Run this script against the cakra database.
-- Idempotent companion to 2026-12-24-000001_AddPurchaseOrderWorkflowPermissions.php.
SET @po_rbac_now = NOW();

INSERT INTO auth_permissions (id, name, description, created_at, updated_at)
SELECT (SELECT COALESCE(MAX(id), 0) + 1 FROM auth_permissions),
       'procurement.purchase-api.submit',
       'Mengajukan Purchase Order untuk workflow persetujuan.',
       @po_rbac_now, @po_rbac_now
WHERE NOT EXISTS (SELECT 1 FROM auth_permissions WHERE name = 'procurement.purchase-api.submit');

INSERT INTO auth_permissions (id, name, description, created_at, updated_at)
SELECT (SELECT COALESCE(MAX(id), 0) + 1 FROM auth_permissions),
       'procurement.purchase-api.approve',
       'Memproses tahap persetujuan Purchase Order.',
       @po_rbac_now, @po_rbac_now
WHERE NOT EXISTS (SELECT 1 FROM auth_permissions WHERE name = 'procurement.purchase-api.approve');

INSERT INTO auth_permissions (id, name, description, created_at, updated_at)
SELECT (SELECT COALESCE(MAX(id), 0) + 1 FROM auth_permissions),
       'procurement.purchase-api.reject',
       'Menolak Purchase Order pada tahap aktif.',
       @po_rbac_now, @po_rbac_now
WHERE NOT EXISTS (SELECT 1 FROM auth_permissions WHERE name = 'procurement.purchase-api.reject');

INSERT INTO auth_permissions (id, name, description, created_at, updated_at)
SELECT (SELECT COALESCE(MAX(id), 0) + 1 FROM auth_permissions),
       'procurement.purchase-api.cancel',
       'Membatalkan Purchase Order.',
       @po_rbac_now, @po_rbac_now
WHERE NOT EXISTS (SELECT 1 FROM auth_permissions WHERE name = 'procurement.purchase-api.cancel');

INSERT INTO auth_permissions (id, name, description, created_at, updated_at)
SELECT (SELECT COALESCE(MAX(id), 0) + 1 FROM auth_permissions),
       'procurement.purchase-api.review',
       'Memproses tahap review Purchase Order.',
       @po_rbac_now, @po_rbac_now
WHERE NOT EXISTS (SELECT 1 FROM auth_permissions WHERE name = 'procurement.purchase-api.review');

INSERT INTO auth_permissions (id, name, description, created_at, updated_at)
SELECT (SELECT COALESCE(MAX(id), 0) + 1 FROM auth_permissions),
       'procurement.purchase-api.final-approve',
       'Memproses persetujuan akhir Purchase Order.',
       @po_rbac_now, @po_rbac_now
WHERE NOT EXISTS (SELECT 1 FROM auth_permissions WHERE name = 'procurement.purchase-api.final-approve');

INSERT INTO auth_permissions (id, name, description, created_at, updated_at)
SELECT (SELECT COALESCE(MAX(id), 0) + 1 FROM auth_permissions),
       'procurement.workflow.manage',
       'Mengelola konfigurasi workflow Purchase Order per unit.',
       @po_rbac_now, @po_rbac_now
WHERE NOT EXISTS (SELECT 1 FROM auth_permissions WHERE name = 'procurement.workflow.manage');

-- The following endpoints must be enabled in Route Registry; each request is
-- still checked by the permission override in Config\\Rbac and by service RBAC.
UPDATE route_registry
SET is_discovered = 1, is_routable = 1, is_allowed = 1,
    scan_status = 'synced', last_scanned_at = @po_rbac_now, updated_at = @po_rbac_now
WHERE module = 'Procurement'
  AND endpoint IN (
    'PurchaseApiController::workflowConfigView',
    'PurchaseApiController::workflowConfigAction',
    'PurchaseApiController::approve',
    'PurchaseApiController::submit',
    'PurchaseApiController::reject',
    'PurchaseApiController::cancel'
  );

INSERT INTO route_registry
(id, module, controller, method, endpoint, url_route, namespace, is_discovered, is_routable, is_allowed, scan_status, last_scanned_at, created_at, updated_at)
SELECT (SELECT COALESCE(MAX(id), 0) + 1 FROM route_registry),
       'Procurement', 'PurchaseApiController', 'workflowConfigView',
       'PurchaseApiController::workflowConfigView',
       'api/v1/procurement/purchase-api/workflowConfig',
       'Modules\\Procurement\\Controllers\\API\\V1\\PurchaseApiController',
       1, 1, 1, 'synced', @po_rbac_now, @po_rbac_now, @po_rbac_now
WHERE NOT EXISTS (SELECT 1 FROM route_registry WHERE module = 'Procurement' AND endpoint = 'PurchaseApiController::workflowConfigView');

INSERT INTO route_registry
(id, module, controller, method, endpoint, url_route, namespace, is_discovered, is_routable, is_allowed, scan_status, last_scanned_at, created_at, updated_at)
SELECT (SELECT COALESCE(MAX(id), 0) + 1 FROM route_registry),
       'Procurement', 'PurchaseApiController', 'workflowConfigAction',
       'PurchaseApiController::workflowConfigAction',
       'api/v1/procurement/purchase-api/workflowConfig',
       'Modules\\Procurement\\Controllers\\API\\V1\\PurchaseApiController',
       1, 1, 1, 'synced', @po_rbac_now, @po_rbac_now, @po_rbac_now
WHERE NOT EXISTS (SELECT 1 FROM route_registry WHERE module = 'Procurement' AND endpoint = 'PurchaseApiController::workflowConfigAction');

INSERT INTO route_registry
(id, module, controller, method, endpoint, url_route, namespace, is_discovered, is_routable, is_allowed, scan_status, last_scanned_at, created_at, updated_at)
SELECT (SELECT COALESCE(MAX(id), 0) + 1 FROM route_registry),
       'Procurement', 'PurchaseApiController', 'approve',
       'PurchaseApiController::approve', 'api/v1/procurement/purchase-api/approve/*',
       'Modules\\Procurement\\Controllers\\API\\V1\\PurchaseApiController',
       1, 1, 1, 'synced', @po_rbac_now, @po_rbac_now, @po_rbac_now
WHERE NOT EXISTS (SELECT 1 FROM route_registry WHERE module = 'Procurement' AND endpoint = 'PurchaseApiController::approve');

INSERT INTO route_registry
(id, module, controller, method, endpoint, url_route, namespace, is_discovered, is_routable, is_allowed, scan_status, last_scanned_at, created_at, updated_at)
SELECT (SELECT COALESCE(MAX(id), 0) + 1 FROM route_registry),
       'Procurement', 'PurchaseApiController', 'submit',
       'PurchaseApiController::submit', 'api/v1/procurement/purchase-api/submit/*',
       'Modules\\Procurement\\Controllers\\API\\V1\\PurchaseApiController',
       1, 1, 1, 'synced', @po_rbac_now, @po_rbac_now, @po_rbac_now
WHERE NOT EXISTS (SELECT 1 FROM route_registry WHERE module = 'Procurement' AND endpoint = 'PurchaseApiController::submit');

INSERT INTO route_registry
(id, module, controller, method, endpoint, url_route, namespace, is_discovered, is_routable, is_allowed, scan_status, last_scanned_at, created_at, updated_at)
SELECT (SELECT COALESCE(MAX(id), 0) + 1 FROM route_registry),
       'Procurement', 'PurchaseApiController', 'reject',
       'PurchaseApiController::reject', 'api/v1/procurement/purchase-api/reject/*',
       'Modules\\Procurement\\Controllers\\API\\V1\\PurchaseApiController',
       1, 1, 1, 'synced', @po_rbac_now, @po_rbac_now, @po_rbac_now
WHERE NOT EXISTS (SELECT 1 FROM route_registry WHERE module = 'Procurement' AND endpoint = 'PurchaseApiController::reject');

INSERT INTO route_registry
(id, module, controller, method, endpoint, url_route, namespace, is_discovered, is_routable, is_allowed, scan_status, last_scanned_at, created_at, updated_at)
SELECT (SELECT COALESCE(MAX(id), 0) + 1 FROM route_registry),
       'Procurement', 'PurchaseApiController', 'cancel',
       'PurchaseApiController::cancel', 'api/v1/procurement/purchase-api/cancel/*',
       'Modules\\Procurement\\Controllers\\API\\V1\\PurchaseApiController',
       1, 1, 1, 'synced', @po_rbac_now, @po_rbac_now, @po_rbac_now
WHERE NOT EXISTS (SELECT 1 FROM route_registry WHERE module = 'Procurement' AND endpoint = 'PurchaseApiController::cancel');

-- Register HTTP verbs after route rows exist.
SET @po_verb_id = (SELECT COALESCE(MAX(id), 0) FROM route_registry_verbs);

INSERT INTO route_registry_verbs (id, route_id, http_verb, created_at, updated_at)
SELECT (@po_verb_id := @po_verb_id + 1), rr.id, v.http_verb, @po_rbac_now, @po_rbac_now
FROM route_registry rr
JOIN (
    SELECT 'PurchaseApiController::workflowConfigView' AS endpoint, 'GET' AS http_verb
    UNION ALL SELECT 'PurchaseApiController::workflowConfigAction', 'POST'
    UNION ALL SELECT 'PurchaseApiController::approve', 'POST'
    UNION ALL SELECT 'PurchaseApiController::submit', 'POST'
    UNION ALL SELECT 'PurchaseApiController::reject', 'POST'
    UNION ALL SELECT 'PurchaseApiController::cancel', 'POST'
) v ON v.endpoint = rr.endpoint
WHERE rr.module = 'Procurement'
  AND NOT EXISTS (
      SELECT 1 FROM route_registry_verbs rrv
      WHERE rrv.route_id = rr.id AND rrv.http_verb = v.http_verb
  );
