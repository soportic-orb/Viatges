-- 016: activitats útils (0.11.0).
--
-- 1. activities: etiquetes d'OpenStreetMap que fins ara es descartaven (Wikidata, Viquipèdia, població,
--    descripció i accessibilitat). Les zones es tornen a carregar soles (versió de dades 2).
-- 2. activity_details (catàleg global, comú a totes les famílies): població, resum de la Viquipèdia,
--    descripció de Wikidata, foto de Wikimedia Commons amb atribució i la guia per a famílies redactada
--    per Claude (Haiku) a partir d'aquests textos, en català i castellà.
-- 3. activity_plans (per família): activitats agendades per a un dia, que surten al calendari.
-- 4. Quotes de Wikidata/Viquipèdia i de Nominatim. Migració idempotent.

SET @has_col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'activities' AND COLUMN_NAME = 'wikidata');
SET @sql = IF(@has_col = 0,
    'ALTER TABLE activities
        ADD COLUMN wikidata VARCHAR(20) NULL AFTER attribution,
        ADD COLUMN wikipedia VARCHAR(190) NULL AFTER wikidata,
        ADD COLUMN locality VARCHAR(120) NULL AFTER wikipedia,
        ADD COLUMN osm_description VARCHAR(500) NULL AFTER locality,
        ADD COLUMN wheelchair VARCHAR(10) NULL AFTER osm_description,
        ADD KEY activities_wikidata (wikidata)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Les activitats carregades abans d'aquesta versió no tenen les etiquetes noves: es marquen com a antigues
-- perquè les zones «prop de casa» i dels destins es tornin a consultar (una sola vegada, amb memòria cau).
UPDATE activities SET fetched_at = '2000-01-01 00:00:00'
    WHERE wikidata IS NULL AND locality IS NULL AND osm_description IS NULL AND fetched_at > '2000-01-01 00:00:00';

CREATE TABLE IF NOT EXISTS activity_details (
    activity_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    -- Població (de Wikidata o de Nominatim) quan OSM no la dona.
    municipality VARCHAR(120) NULL,
    municipality_source VARCHAR(20) NULL,
    description_ca VARCHAR(300) NULL,
    description_es VARCHAR(300) NULL,
    summary_ca TEXT NULL,
    summary_es TEXT NULL,
    summary_url_ca VARCHAR(500) NULL,
    summary_url_es VARCHAR(500) NULL,
    photo_url VARCHAR(700) NULL,
    photo_page_url VARCHAR(700) NULL,
    photo_title VARCHAR(255) NULL,
    photo_author VARCHAR(255) NULL,
    photo_license VARCHAR(80) NULL,
    photo_license_url VARCHAR(255) NULL,
    photo_source VARCHAR(20) NULL,
    -- {ca: {what, why, tip}, es: {...}} redactat per Claude només a partir dels textos anteriors.
    guide JSON NULL,
    guide_model VARCHAR(60) NULL,
    guide_at DATETIME NULL,
    wiki_checked_at DATETIME NULL,
    locality_checked_at DATETIME NULL,
    photo_checked_at DATETIME NULL,
    guide_checked_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT activity_details_activity_fk FOREIGN KEY (activity_id) REFERENCES activities (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS activity_plans (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_id BIGINT UNSIGNED NOT NULL,
    activity_id BIGINT UNSIGNED NULL,
    custom_id BIGINT UNSIGNED NULL,
    planned_on DATE NOT NULL,
    starts_at TIME NULL,
    note VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY activity_plans_family_date (family_id, planned_on),
    KEY activity_plans_activity (activity_id),
    CONSTRAINT activity_plans_family_fk FOREIGN KEY (family_id) REFERENCES families (id) ON DELETE CASCADE,
    CONSTRAINT activity_plans_activity_fk FOREIGN KEY (activity_id) REFERENCES activities (id) ON DELETE CASCADE,
    CONSTRAINT activity_plans_custom_fk FOREIGN KEY (custom_id) REFERENCES activities_custom (id) ON DELETE CASCADE,
    CONSTRAINT activity_plans_user_fk FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT activity_plans_target CHECK ((activity_id IS NULL) <> (custom_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Nominatim: com a màxim 1 consulta per segon (política d'ús); aquí, molt per sota.
INSERT IGNORE INTO api_quotas (provider, monthly_limit, daily_limit, hourly_limit, alert_reserve, default_family_limit) VALUES
    ('wikimedia', NULL, NULL, 600, 0, NULL),
    ('nominatim', NULL, 1500, 300, 0, NULL);
INSERT IGNORE INTO spend_budgets (provider) VALUES ('wikimedia'), ('nominatim');
