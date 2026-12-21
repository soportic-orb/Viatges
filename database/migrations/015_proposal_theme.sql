-- 015: tema diferencial de les propostes i «Genial, ho farem!» (0.10.0).
--
-- Una mateixa destinació només es proposa en un període de disponibilitat; només es pot tornar a
-- proposar en un altre període si el pla és molt diferent (p. ex. «Tarragona · Tarraco romana» i
-- «Tarragona · Platges i Port Aventura»). proposals.theme / theme_es: l'activitat diferencial, en català i
-- en castellà, que es mostra al títol. NULL: proposta general de la destinació. Migració idempotent.

SET @has_col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proposals' AND COLUMN_NAME = 'theme');
SET @sql = IF(@has_col = 0,
    'ALTER TABLE proposals ADD COLUMN theme VARCHAR(120) NULL AFTER destination_name, ADD COLUMN theme_es VARCHAR(120) NULL AFTER theme',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- «Genial, ho farem!»: la família es compromet a fer la proposta (implica guardar-la). Aquesta destinació,
-- igual que les dels viatges fets, ja no es torna a proposar en cap altre període, ni amb un altre tema:
-- la plataforma ha de servir per descobrir llocs nous.
SET @has_col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proposals' AND COLUMN_NAME = 'planned_at');
SET @sql = IF(@has_col = 0,
    'ALTER TABLE proposals ADD COLUMN planned_at DATETIME NULL AFTER status, ADD COLUMN planned_by BIGINT UNSIGNED NULL AFTER planned_at',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
