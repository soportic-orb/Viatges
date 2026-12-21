-- 013: nom del lloc on s'ha localitzat la població de sortida (per mostrar-lo a les preferències).
-- Fins a la 0.7.1 la població es geocodificava sense límit de país i «La Granada», per exemple, podia
-- acabar a Granada o fora d'Espanya: s'esborren les coordenades perquè es tornin a localitzar (ara
-- només a Espanya) a la propera proposta o en desar les preferències. Migració idempotent.

SET @has_col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'preferences' AND COLUMN_NAME = 'origin_label');
SET @sql = IF(@has_col = 0,
    'ALTER TABLE preferences ADD COLUMN origin_label VARCHAR(190) NULL AFTER origin_place',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE preferences SET origin_lat = NULL, origin_lon = NULL
WHERE origin_place IS NOT NULL AND origin_label IS NULL;
