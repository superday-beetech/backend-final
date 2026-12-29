-- Run against database: cakra.
-- Companion to 2026-12-29-000006_AllowGlobalCustomSettings.php.
-- This keeps legacy custom global rows (organization_id/unit_id NULL) valid.
-- Run the preflight query first; it must return zero rows.

SELECT COALESCE(organization_id, 0) AS organization_scope,
       COALESCE(unit_id, 0) AS unit_scope,
       name,
       COUNT(*) AS duplicate_count
FROM tbl_settings
WHERE deleted = 0
GROUP BY COALESCE(organization_id, 0), COALESCE(unit_id, 0), name
HAVING COUNT(*) > 1;

SELECT COUNT(*) AS invalid_unit_without_organization
FROM tbl_settings
WHERE organization_id IS NULL AND unit_id IS NOT NULL;

SELECT COUNT(*) AS invalid_organization
FROM tbl_settings s
LEFT JOIN core_organizations o ON o.id = s.organization_id
WHERE s.organization_id IS NOT NULL AND o.id IS NULL;

SELECT COUNT(*) AS invalid_unit
FROM tbl_settings s
LEFT JOIN core_organization_units u
  ON u.id = s.unit_id AND u.organization_id = s.organization_id
WHERE s.unit_id IS NOT NULL AND u.id IS NULL;

-- Make both scope identifiers nullable. Global custom rows are valid.
ALTER TABLE tbl_settings
    MODIFY organization_id BIGINT UNSIGNED NULL,
    MODIFY unit_id BIGINT UNSIGNED NULL;

-- Add normalized scope columns only when missing.
SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'tbl_settings'
       AND COLUMN_NAME = 'organization_scope_id') = 0,
    'ALTER TABLE tbl_settings ADD COLUMN organization_scope_id BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted = 0 THEN IFNULL(organization_id, 0) ELSE NULL END) STORED',
    'SELECT 1'
);
PREPARE settings_stmt FROM @ddl;
EXECUTE settings_stmt;
DEALLOCATE PREPARE settings_stmt;

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'tbl_settings'
       AND COLUMN_NAME = 'unit_scope_id') = 0,
    'ALTER TABLE tbl_settings ADD COLUMN unit_scope_id BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted = 0 THEN IFNULL(unit_id, 0) ELSE NULL END) STORED',
    'SELECT 1'
);
PREPARE settings_stmt FROM @ddl;
EXECUTE settings_stmt;
DEALLOCATE PREPARE settings_stmt;

-- Replace the old unique index that did not protect NULL organization scopes.
SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'tbl_settings'
       AND INDEX_NAME = 'uq_settings_org_unit_name') > 0,
    'ALTER TABLE tbl_settings DROP INDEX uq_settings_org_unit_name',
    'SELECT 1'
);
PREPARE settings_stmt FROM @ddl;
EXECUTE settings_stmt;
DEALLOCATE PREPARE settings_stmt;

ALTER TABLE tbl_settings
    ADD UNIQUE KEY uq_settings_org_unit_name
        (organization_scope_id, unit_scope_id, name);

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'tbl_settings'
       AND INDEX_NAME = 'idx_settings_org_type') = 0,
    'ALTER TABLE tbl_settings ADD KEY idx_settings_org_type (organization_id, type, deleted)',
    'SELECT 1'
);
PREPARE settings_stmt FROM @ddl;
EXECUTE settings_stmt;
DEALLOCATE PREPARE settings_stmt;

-- Global rows are retained; they are custom ACN defaults and fallbacks.
-- No values are deleted or rewritten.
