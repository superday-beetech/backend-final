-- Run against database: cakra
-- Companion to 2026-12-29-000001_AddGlobalSettingFieldMetadata.php
-- Adds ACN presentation metadata to the existing CodeIgniter Settings table.
-- Execute once on MySQL versions that do not support ADD COLUMN IF NOT EXISTS.

ALTER TABLE settings
    ADD COLUMN field_input VARCHAR(32) NULL,
    ADD COLUMN field_label VARCHAR(128) NULL,
    ADD COLUMN field_options TEXT NULL,
    ADD COLUMN field_rows SMALLINT UNSIGNED NULL,
    ADD COLUMN field_placeholder VARCHAR(255) NULL,
    ADD COLUMN field_multiple TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN field_description TEXT NULL;

SET @setting_now = NOW();

-- Theme and Platform definitions. Existing values are retained; only editor metadata is updated.
UPDATE settings SET type='string', field_input='radio', field_label='Mode tampilan',
 field_options='[{"label":"Ikuti sistem","value":"system"},{"label":"Terang","value":"light"},{"label":"Gelap","value":"dark"}]',
 field_rows=NULL, field_placeholder=NULL, field_multiple=0, field_description=NULL, updated_at=@setting_now
WHERE class='Theme' AND `key`='mode' AND context IS NULL;

INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Theme','mode','system',NULL,'string',@setting_now,@setting_now,'radio','Mode tampilan',
 '[{"label":"Ikuti sistem","value":"system"},{"label":"Terang","value":"light"},{"label":"Gelap","value":"dark"}]',NULL,NULL,0,NULL
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Theme' AND `key`='mode' AND context IS NULL);

UPDATE settings SET type='string', field_input='radio', field_label='Warna utama',
 field_options='[{"label":"Biru (legacy)","value":"Blue_Theme","color":"#2563eb"},{"label":"Biru","value":"blue","color":"#2563eb"},{"label":"Indigo","value":"indigo","color":"#4f46e5"},{"label":"Violet","value":"violet","color":"#7c3aed"},{"label":"Emerald","value":"emerald","color":"#059669"},{"label":"Teal","value":"teal","color":"#0d9488"},{"label":"Amber","value":"amber","color":"#d97706"},{"label":"Rose","value":"rose","color":"#e11d48"},{"label":"Slate","value":"slate","color":"#475569"}]',
 field_rows=NULL, field_placeholder=NULL, field_multiple=0, field_description=NULL, updated_at=@setting_now
WHERE class='Theme' AND `key`='color' AND context IS NULL;
INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Theme','color','blue',NULL,'string',@setting_now,@setting_now,'radio','Warna utama',
 '[{"label":"Biru (legacy)","value":"Blue_Theme","color":"#2563eb"},{"label":"Biru","value":"blue","color":"#2563eb"},{"label":"Indigo","value":"indigo","color":"#4f46e5"},{"label":"Violet","value":"violet","color":"#7c3aed"},{"label":"Emerald","value":"emerald","color":"#059669"},{"label":"Teal","value":"teal","color":"#0d9488"},{"label":"Amber","value":"amber","color":"#d97706"},{"label":"Rose","value":"rose","color":"#e11d48"},{"label":"Slate","value":"slate","color":"#475569"}]',NULL,NULL,0,NULL
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Theme' AND `key`='color' AND context IS NULL);

UPDATE settings SET type='string', field_input='select', field_label='Kepadatan tampilan',
 field_options='[{"label":"Nyaman","value":"comfortable"},{"label":"Ringkas","value":"compact"}]',
 field_rows=NULL, field_placeholder=NULL, field_multiple=0, field_description=NULL, updated_at=@setting_now
WHERE class='Theme' AND `key`='density' AND context IS NULL;
INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Theme','density','comfortable',NULL,'string',@setting_now,@setting_now,'select','Kepadatan tampilan',
 '[{"label":"Nyaman","value":"comfortable"},{"label":"Ringkas","value":"compact"}]',NULL,NULL,0,NULL
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Theme' AND `key`='density' AND context IS NULL);

UPDATE settings SET type='boolean', field_input='switch', field_label='Efek gerakan',
 field_options='[{"label":"Aktif","value":true},{"label":"Kurangi animasi","value":false}]',
 field_rows=NULL, field_placeholder=NULL, field_multiple=0, field_description=NULL, updated_at=@setting_now
WHERE class='Theme' AND `key`='motion' AND context IS NULL;
INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Theme','motion','1',NULL,'boolean',@setting_now,@setting_now,'switch','Efek gerakan',
 '[{"label":"Aktif","value":true},{"label":"Kurangi animasi","value":false}]',NULL,NULL,0,NULL
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Theme' AND `key`='motion' AND context IS NULL);

UPDATE settings SET type='string', field_input='radio', field_label='Tampilan kasir (POS)',
 field_options='[{"label":"Modern","value":"modern"},{"label":"POS Jadul / Klasik","value":"classic"}]',
 field_rows=NULL, field_placeholder=NULL, field_multiple=0, field_description=NULL, updated_at=@setting_now
WHERE class='Theme' AND `key`='posStyle' AND context IS NULL;
INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Theme','posStyle','modern',NULL,'string',@setting_now,@setting_now,'radio','Tampilan kasir (POS)',
 '[{"label":"Modern","value":"modern"},{"label":"POS Jadul / Klasik","value":"classic"}]',NULL,NULL,0,NULL
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Theme' AND `key`='posStyle' AND context IS NULL);

UPDATE settings SET type='string', field_input='radio', field_label='Skin aplikasi',
 field_options='[{"label":"Default","value":"default","color":"#2563eb"},{"label":"Sakura","value":"sakura","color":"#ec4899"},{"label":"Ramadan","value":"ramadan","color":"#0f766e"},{"label":"Neon","value":"neon","color":"#a3e635"},{"label":"Natal","value":"natal","color":"#b91c1c"},{"label":"Naruto","value":"naruto","color":"#f97316"},{"label":"Terminal","value":"terminal","color":"#22c55e"},{"label":"Blueprint","value":"blueprint","color":"#38bdf8"},{"label":"Paper","value":"paper","color":"#a16207"},{"label":"Windows 98","value":"win98","color":"#008080"},{"label":"Windows 2000","value":"win2000","color":"#316ac5"},{"label":"Linux","value":"linux","color":"#d97706"},{"label":"Android","value":"android","color":"#3ddc84"},{"label":"Retro Enterprise (Delphi Classic)","value":"retro-enterprise","color":"#7c8794"}]',
 field_rows=NULL, field_placeholder=NULL, field_multiple=0, field_description=NULL, updated_at=@setting_now
WHERE class='Theme' AND `key`='appSkin' AND context IS NULL;
INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Theme','appSkin','default',NULL,'string',@setting_now,@setting_now,'radio','Skin aplikasi',
 '[{"label":"Default","value":"default","color":"#2563eb"},{"label":"Sakura","value":"sakura","color":"#ec4899"},{"label":"Ramadan","value":"ramadan","color":"#0f766e"},{"label":"Neon","value":"neon","color":"#a3e635"},{"label":"Natal","value":"natal","color":"#b91c1c"},{"label":"Naruto","value":"naruto","color":"#f97316"},{"label":"Terminal","value":"terminal","color":"#22c55e"},{"label":"Blueprint","value":"blueprint","color":"#38bdf8"},{"label":"Paper","value":"paper","color":"#a16207"},{"label":"Windows 98","value":"win98","color":"#008080"},{"label":"Windows 2000","value":"win2000","color":"#316ac5"},{"label":"Linux","value":"linux","color":"#d97706"},{"label":"Android","value":"android","color":"#3ddc84"},{"label":"Retro Enterprise (Delphi Classic)","value":"retro-enterprise","color":"#7c8794"}]',NULL,NULL,0,NULL
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Theme' AND `key`='appSkin' AND context IS NULL);

SET @runtime_policy = '{"enabledRuntimeIds":["web"],"defaultPrinterAdapterId":"browser","disabledCapabilities":[],"requiredCapabilities":[]}';
UPDATE settings SET type='json', field_input='json', field_label='Kebijakan runtime dan capability',
 field_options=NULL, field_rows=12, field_placeholder=NULL, field_multiple=0, field_description=NULL, updated_at=@setting_now
WHERE class='Platform' AND `key`='runtimePolicy' AND context IS NULL;
INSERT INTO settings (id,class,`key`,value,context,type,created_at,updated_at,field_input,field_label,field_options,field_rows,field_placeholder,field_multiple,field_description)
SELECT (SELECT COALESCE(MAX(id),0)+1 FROM settings),'Platform','runtimePolicy',@runtime_policy,NULL,'json',@setting_now,@setting_now,'json','Kebijakan runtime dan capability',
 NULL,12,NULL,0,NULL
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE class='Platform' AND `key`='runtimePolicy' AND context IS NULL);
