-- Organization RBAC navigation seed.
-- Idempotent MySQL 8.0+ companion for SeedOrganizationRbacNavigation.php.

UPDATE menus
SET title = 'Role & Permission Organisasi',
    url = '/core/organization/roles',
    icon = 'shield-check',
    component_key = 'core/organization/views/OrganizationRolesView',
    parent_id = NULL,
    is_active = 1,
    updated_at = CURRENT_TIMESTAMP
WHERE position = 'sidebar'
  AND section = 'frontend'
  AND slug = 'organization-rbac';

INSERT INTO menus
    (title, slug, url, icon, component_key, parent_id, position, section, is_active, sequence, created_at, updated_at)
SELECT
    'Role & Permission Organisasi',
    'organization-rbac',
    '/core/organization/roles',
    'shield-check',
    'core/organization/views/OrganizationRolesView',
    NULL,
    'sidebar',
    'frontend',
    1,
    COALESCE((
        SELECT MAX(m2.sequence) + 1
        FROM menus m2
        WHERE m2.position = 'sidebar' AND m2.section = 'frontend'
    ), 1),
    CURRENT_TIMESTAMP,
    CURRENT_TIMESTAMP
WHERE NOT EXISTS (
    SELECT 1
    FROM menus m
    WHERE m.position = 'sidebar'
      AND m.section = 'frontend'
      AND m.slug = 'organization-rbac'
);

INSERT INTO menu_groups (menu_id, group_name)
SELECT m.id, g.name
FROM menus m
CROSS JOIN auth_groups g
WHERE m.position = 'sidebar'
  AND m.section = 'frontend'
  AND m.slug = 'organization-rbac'
  AND NOT EXISTS (
      SELECT 1
      FROM menu_groups mg
      WHERE mg.menu_id = m.id AND mg.group_name = g.name
  );
