-- Run against database: cakra
-- Companion to 2026-12-29-000005_SeedGlobalProcurementPolicySettings.php
SET @setting_now = NOW();

INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Procurement','max_item_discount_percent','100',NULL,'float',@setting_now,@setting_now,'number','Batas diskon per item PO (%)',NULL,NULL,NULL,0,
 'Batas diskon maksimum pada nilai satu item Purchase Order.'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Procurement' AND `key`='max_item_discount_percent' AND context IS NULL);
UPDATE settings SET type='float',field_input='number',field_label='Batas diskon per item PO (%)',field_description='Batas diskon maksimum pada nilai satu item Purchase Order.',updated_at=@setting_now
WHERE class='Procurement' AND `key`='max_item_discount_percent' AND context IS NULL;

INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Procurement','max_header_discount_percent','100',NULL,'float',@setting_now,@setting_now,'number','Batas diskon total PO (%)',NULL,NULL,NULL,0,
 'Batas diskon maksimum pada subtotal Purchase Order setelah diskon item.'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Procurement' AND `key`='max_header_discount_percent' AND context IS NULL);
UPDATE settings SET type='float',field_input='number',field_label='Batas diskon total PO (%)',field_description='Batas diskon maksimum pada subtotal Purchase Order setelah diskon item.',updated_at=@setting_now
WHERE class='Procurement' AND `key`='max_header_discount_percent' AND context IS NULL;
