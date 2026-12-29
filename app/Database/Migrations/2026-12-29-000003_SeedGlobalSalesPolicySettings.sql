-- Run against database: cakra
-- Companion to 2026-12-29-000003_SeedGlobalSalesPolicySettings.php
SET @setting_now = NOW();

INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Sales','max_item_discount_percent','100',NULL,'float',@setting_now,@setting_now,'number','Batas diskon per item (%)',NULL,NULL,NULL,0,
 'Batas diskon maksimum yang dapat diterapkan pada satu item.'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Sales' AND `key`='max_item_discount_percent' AND context IS NULL);
UPDATE settings SET type='float',field_input='number',field_label='Batas diskon per item (%)',field_description='Batas diskon maksimum yang dapat diterapkan pada satu item.',updated_at=@setting_now
WHERE class='Sales' AND `key`='max_item_discount_percent' AND context IS NULL;

INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Sales','max_header_discount_percent','100',NULL,'float',@setting_now,@setting_now,'number','Batas diskon transaksi (%)',NULL,NULL,NULL,0,
 'Batas diskon maksimum pada total transaksi.'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Sales' AND `key`='max_header_discount_percent' AND context IS NULL);
UPDATE settings SET type='float',field_input='number',field_label='Batas diskon transaksi (%)',field_description='Batas diskon maksimum pada total transaksi.',updated_at=@setting_now
WHERE class='Sales' AND `key`='max_header_discount_percent' AND context IS NULL;

INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Sales','tax_mode','client',NULL,'string',@setting_now,@setting_now,'select','Mode perhitungan pajak',
 '[{"label":"Dari payload transaksi (legacy)","value":"client"},{"label":"Hitung oleh server","value":"server"}]',NULL,NULL,0,
 'Client mempertahankan perilaku lama; Server menghitung pajak dari subtotal setelah diskon.'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Sales' AND `key`='tax_mode' AND context IS NULL);
UPDATE settings SET type='string',field_input='select',field_label='Mode perhitungan pajak',
 field_options='[{"label":"Dari payload transaksi (legacy)","value":"client"},{"label":"Hitung oleh server","value":"server"}]',
 field_description='Client mempertahankan perilaku lama; Server menghitung pajak dari subtotal setelah diskon.',updated_at=@setting_now
WHERE class='Sales' AND `key`='tax_mode' AND context IS NULL;

INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Sales','tax_rate_percent','0',NULL,'float',@setting_now,@setting_now,'number','Tarif pajak default (%)',NULL,NULL,NULL,0,
 'Tarif pajak ketika mode perhitungan server digunakan.'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Sales' AND `key`='tax_rate_percent' AND context IS NULL);
UPDATE settings SET type='float',field_input='number',field_label='Tarif pajak default (%)',field_description='Tarif pajak ketika mode perhitungan server digunakan.',updated_at=@setting_now
WHERE class='Sales' AND `key`='tax_rate_percent' AND context IS NULL;

INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Sales','sale_date_max_age_hours','24',NULL,'integer',@setting_now,@setting_now,'number','Batas umur tanggal penjualan (jam)',NULL,NULL,NULL,0,
 'Batas tanggal transaksi ke belakang untuk mendukung sinkronisasi offline.'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Sales' AND `key`='sale_date_max_age_hours' AND context IS NULL);
UPDATE settings SET type='integer',field_input='number',field_label='Batas umur tanggal penjualan (jam)',field_description='Batas tanggal transaksi ke belakang untuk mendukung sinkronisasi offline.',updated_at=@setting_now
WHERE class='Sales' AND `key`='sale_date_max_age_hours' AND context IS NULL;
