-- Run this script against the cakra_apps database.
-- Idempotent companion to 2026-12-23-000006_CreatePurchaseOrderWorkflowSteps.php.

CREATE TABLE IF NOT EXISTS purchase_order_workflow_configs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    organization_unit_id BIGINT UNSIGNED NOT NULL,
    workflow_name VARCHAR(120) NOT NULL DEFAULT 'Default Purchase Order',
    steps_json JSON NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_po_workflow_config_tenant (organization_id, organization_unit_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_order_workflow_steps (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    purchase_order_id BIGINT UNSIGNED NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    organization_unit_id BIGINT UNSIGNED NOT NULL,
    workflow_config_id BIGINT UNSIGNED NULL,
    workflow_round SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    step_order SMALLINT UNSIGNED NOT NULL,
    step_key VARCHAR(40) NOT NULL,
    step_label VARCHAR(120) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'waiting',
    actor_id BIGINT UNSIGNED NULL,
    acted_at DATETIME NULL,
    reason TEXT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_po_workflow_step_order (
        organization_id, organization_unit_id, purchase_order_id, workflow_round, step_order
    ),
    KEY idx_po_workflow_step_current (purchase_order_id, status, step_order),
    CONSTRAINT fk_po_workflow_step_order
        FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
