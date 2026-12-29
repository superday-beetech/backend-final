-- Run against database: cakra
-- Companion to 2026-12-29-000002_SeedGlobalInventoryPolicySettings.php
SET @setting_now = NOW();

INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Inventory','tracking_method','lot',NULL,'string',@setting_now,@setting_now,'select','Metode tracking default',
 '[{"label":"Tanpa pelacakan","value":"none"},{"label":"Lot / Batch","value":"lot"},{"label":"Nomor serial","value":"serial"}]',NULL,NULL,0,
 'Metode pelacakan default persediaan untuk organisasi/unit yang tidak memiliki override.'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Inventory' AND `key`='tracking_method' AND context IS NULL);
UPDATE settings SET type='string',field_input='select',field_label='Metode tracking default',
 field_options='[{"label":"Tanpa pelacakan","value":"none"},{"label":"Lot / Batch","value":"lot"},{"label":"Nomor serial","value":"serial"}]',
 field_description='Metode pelacakan default persediaan untuk organisasi/unit yang tidak memiliki override.',updated_at=@setting_now
WHERE class='Inventory' AND `key`='tracking_method' AND context IS NULL;

INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Inventory','issue_strategy','fifo',NULL,'string',@setting_now,@setting_now,'select','Strategi pengeluaran default',
 '[{"label":"FIFO","value":"fifo"},{"label":"FEFO","value":"fefo"},{"label":"Manual","value":"manual"}]',NULL,NULL,0,
 'Urutan pemilihan stok. FEFO mengutamakan tanggal kedaluwarsa.'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Inventory' AND `key`='issue_strategy' AND context IS NULL);
UPDATE settings SET type='string',field_input='select',field_label='Strategi pengeluaran default',
 field_options='[{"label":"FIFO","value":"fifo"},{"label":"FEFO","value":"fefo"},{"label":"Manual","value":"manual"}]',
 field_description='Urutan pemilihan stok. FEFO mengutamakan tanggal kedaluwarsa.',updated_at=@setting_now
WHERE class='Inventory' AND `key`='issue_strategy' AND context IS NULL;

INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Inventory','costing_method','fifo',NULL,'string',@setting_now,@setting_now,'select','Metode costing default',
 '[{"label":"FIFO","value":"fifo"},{"label":"Rata-rata tertimbang","value":"weighted_average"}]',NULL,NULL,0,
 'Metode penilaian biaya persediaan.'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Inventory' AND `key`='costing_method' AND context IS NULL);
UPDATE settings SET type='string',field_input='select',field_label='Metode costing default',
 field_options='[{"label":"FIFO","value":"fifo"},{"label":"Rata-rata tertimbang","value":"weighted_average"}]',
 field_description='Metode penilaian biaya persediaan.',updated_at=@setting_now
WHERE class='Inventory' AND `key`='costing_method' AND context IS NULL;

INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Inventory','requires_expiry','0',NULL,'boolean',@setting_now,@setting_now,'switch','Wajib tanggal kedaluwarsa',NULL,NULL,NULL,0,
 'Default kewajiban mencatat tanggal kedaluwarsa.'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Inventory' AND `key`='requires_expiry' AND context IS NULL);
UPDATE settings SET type='boolean',field_input='switch',field_label='Wajib tanggal kedaluwarsa',field_description='Default kewajiban mencatat tanggal kedaluwarsa.',updated_at=@setting_now
WHERE class='Inventory' AND `key`='requires_expiry' AND context IS NULL;

INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Inventory','allow_negative_stock','0',NULL,'boolean',@setting_now,@setting_now,'switch','Izinkan stok negatif',NULL,NULL,NULL,0,
 'Default izin transaksi dengan saldo persediaan negatif.'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Inventory' AND `key`='allow_negative_stock' AND context IS NULL);
UPDATE settings SET type='boolean',field_input='switch',field_label='Izinkan stok negatif',field_description='Default izin transaksi dengan saldo persediaan negatif.',updated_at=@setting_now
WHERE class='Inventory' AND `key`='allow_negative_stock' AND context IS NULL;

INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Inventory','stock_managed','1',NULL,'boolean',@setting_now,@setting_now,'switch','Kelola kuantitas stok',NULL,NULL,NULL,0,
 'Default pengelolaan saldo persediaan produk.'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Inventory' AND `key`='stock_managed' AND context IS NULL);
UPDATE settings SET type='boolean',field_input='switch',field_label='Kelola kuantitas stok',field_description='Default pengelolaan saldo persediaan produk.',updated_at=@setting_now
WHERE class='Inventory' AND `key`='stock_managed' AND context IS NULL;
