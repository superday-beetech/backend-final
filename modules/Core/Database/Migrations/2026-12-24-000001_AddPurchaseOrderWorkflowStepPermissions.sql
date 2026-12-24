-- Run against cakra_apps. Safe to rerun.
ALTER TABLE purchase_order_workflow_steps
    ADD COLUMN IF NOT EXISTS required_permission VARCHAR(190) NULL AFTER step_label;

UPDATE purchase_order_workflow_steps
SET required_permission = 'procurement.purchase-api.approve'
WHERE required_permission IS NULL OR required_permission = '';
