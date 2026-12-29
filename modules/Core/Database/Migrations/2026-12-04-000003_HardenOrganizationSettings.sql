-- Run against database: cakra.
-- MySQL/phpMyAdmin companion to 2026-12-04-000003_HardenOrganizationSettings.php.
-- Global custom settings (organization_id/unit_id NULL) are valid.
-- Stop if any preflight query returns a non-zero count.

SELECT COUNT(*) AS unit_without_organization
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

SELECT COALESCE(organization_id, 0) AS organization_scope,
       COALESCE(unit_id, 0) AS unit_scope,
       name,
       COUNT(*) AS duplicate_count
FROM tbl_settings
WHERE deleted = 0
GROUP BY COALESCE(organization_id, 0), COALESCE(unit_id, 0), name
HAVING COUNT(*) > 1;

SELECT COUNT(*) AS negative_scope_ids
FROM tbl_settings
WHERE organization_id < 0 OR unit_id < 0;

ALTER TABLE tbl_settings
    MODIFY organization_id BIGINT UNSIGNED NULL,
    MODIFY unit_id BIGINT UNSIGNED NULL;

-- Normalized generated scope keys make NULL/NULL global settings unique too.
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

-- Remove legacy indexes when present.
SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tbl_settings'
       AND INDEX_NAME = 'uniq_settings_scope_name') > 0,
    'ALTER TABLE tbl_settings DROP INDEX uniq_settings_scope_name',
    'SELECT 1'
);
PREPARE settings_stmt FROM @ddl;
EXECUTE settings_stmt;
DEALLOCATE PREPARE settings_stmt;

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tbl_settings'
       AND INDEX_NAME = 'idx_settings_scope') > 0,
    'ALTER TABLE tbl_settings DROP INDEX idx_settings_scope',
    'SELECT 1'
);
PREPARE settings_stmt FROM @ddl;
EXECUTE settings_stmt;
DEALLOCATE PREPARE settings_stmt;

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tbl_settings'
       AND INDEX_NAME = 'uq_settings_org_unit_name') = 0,
    'ALTER TABLE tbl_settings ADD UNIQUE KEY uq_settings_org_unit_name (organization_scope_id, unit_scope_id, name)',
    'SELECT 1'
);
PREPARE settings_stmt FROM @ddl;
EXECUTE settings_stmt;
DEALLOCATE PREPARE settings_stmt;

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tbl_settings'
       AND INDEX_NAME = 'idx_settings_org_type') = 0,
    'ALTER TABLE tbl_settings ADD KEY idx_settings_org_type (organization_id, type, deleted)',
    'SELECT 1'
);
PREPARE settings_stmt FROM @ddl;
EXECUTE settings_stmt;
DEALLOCATE PREPARE settings_stmt;

-- Foreign keys are conditional so this companion can be used on a database
-- where the constraints were already installed by an earlier deployment.
SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE()
       AND CONSTRAINT_NAME IN ('fk_settings_organization', 'fk_tbl_settings_org')) = 0,
    'ALTER TABLE tbl_settings ADD CONSTRAINT fk_settings_organization FOREIGN KEY (organization_id) REFERENCES core_organizations (id) ON DELETE RESTRICT ON UPDATE CASCADE',
    'SELECT 1'
);
PREPARE settings_stmt FROM @ddl;
EXECUTE settings_stmt;
DEALLOCATE PREPARE settings_stmt;

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE()
       AND CONSTRAINT_NAME IN ('fk_settings_unit_organization', 'fk_tbl_settings_unit_org')) = 0,
    'ALTER TABLE tbl_settings ADD CONSTRAINT fk_settings_unit_organization FOREIGN KEY (organization_id, unit_id) REFERENCES core_organization_units (organization_id, id) ON DELETE RESTRICT ON UPDATE CASCADE',
    'SELECT 1'
);
PREPARE settings_stmt FROM @ddl;
EXECUTE settings_stmt;
DEALLOCATE PREPARE settings_stmt;

-- Global custom defaults are preserved. Unit rows must belong to an organization.
