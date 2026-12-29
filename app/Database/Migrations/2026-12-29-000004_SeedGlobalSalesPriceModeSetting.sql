-- Run against database: cakra
-- Companion to 2026-12-29-000004_SeedGlobalSalesPriceModeSetting.php
SET @setting_now = NOW();
SET @price_options = '[{"label":"Nonaktif","value":"off"},{"label":"Peringatan","value":"warn"},{"label":"Wajib sesuai harga referensi","value":"enforce"}]';

UPDATE settings SET type='string',field_input='select',field_label='Mode validasi harga',
 field_options=@price_options,field_rows=NULL,field_placeholder=NULL,field_multiple=0,
 field_description='Menentukan apakah perbedaan harga jual dengan harga referensi diabaikan, diperingatkan, atau wajib dipatuhi.',
 updated_at=@setting_now
WHERE class='Sales' AND `key`='price_mode' AND context IS NULL;

INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Sales','price_mode','enforce',NULL,'string',@setting_now,@setting_now,
 'select','Mode validasi harga',@price_options,NULL,NULL,0,
 'Menentukan apakah perbedaan harga jual dengan harga referensi diabaikan, diperingatkan, atau wajib dipatuhi.'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Sales' AND `key`='price_mode' AND context IS NULL);
