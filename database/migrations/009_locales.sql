-- 009: idiomes (F7 bis). Idioma de cada usuari i motiu de la proposta també en castellà.
-- MySQL 8 no té ADD COLUMN IF NOT EXISTS: es comprova abans a information_schema (migració idempotent).

SET @has_locale = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'locale');
SET @sql = IF(@has_locale = 0,
    'ALTER TABLE users ADD COLUMN locale ENUM(''ca'', ''es'') NOT NULL DEFAULT ''ca'' AFTER name',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_reason_es = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proposals' AND COLUMN_NAME = 'reason_es');
SET @sql = IF(@has_reason_es = 0,
    'ALTER TABLE proposals ADD COLUMN reason_es VARCHAR(300) NULL AFTER reason',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
