-- 003: configuració de cada família (viatgers, preferències, perfils de transport,
-- calendari de disponibilitat) i festius (globals de Catalunya + locals per família).

CREATE TABLE IF NOT EXISTS travelers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_id BIGINT UNSIGNED NOT NULL,
    kind ENUM('adult', 'child') NOT NULL,
    display_name VARCHAR(60) NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    birth_month TINYINT UNSIGNED NULL,
    birth_year SMALLINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY travelers_family (family_id),
    KEY travelers_user (user_id),
    CONSTRAINT travelers_family_fk FOREIGN KEY (family_id) REFERENCES families (id) ON DELETE CASCADE,
    CONSTRAINT travelers_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT travelers_child_birth CHECK (kind = 'adult' OR (birth_month BETWEEN 1 AND 12 AND birth_year IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS preferences (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_id BIGINT UNSIGNED NOT NULL,
    origin_airports JSON NULL,
    origin_station VARCHAR(120) NULL,
    origin_place VARCHAR(190) NULL,
    origin_lat DECIMAL(9,6) NULL,
    origin_lon DECIMAL(9,6) NULL,
    budget_per_night_cents INT UNSIGNED NULL,
    getaway_max_cents INT UNSIGNED NULL,
    trip_max_travel_minutes SMALLINT UNSIGNED NULL,
    getaway_max_travel_minutes SMALLINT UNSIGNED NULL,
    trip_types JSON NULL,
    lodging_types JSON NULL,
    transport_modes JSON NULL,
    child_effort_level ENUM('low', 'medium', 'high') NULL,
    child_effort_max_minutes SMALLINT UNSIGNED NULL,
    child_interests JSON NULL,
    getaway_scope JSON NULL,
    getaway_weekly_email TINYINT(1) NOT NULL DEFAULT 0,
    score_weights JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY preferences_family (family_id),
    CONSTRAINT preferences_family_fk FOREIGN KEY (family_id) REFERENCES families (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS transport_profiles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_id BIGINT UNSIGNED NOT NULL,
    kind ENUM('car', 'campervan') NOT NULL,
    name VARCHAR(80) NOT NULL,
    consumption_l_100km DECIMAL(4,1) NOT NULL,
    fuel_type ENUM('gasoline_95', 'gasoline_98', 'diesel', 'lpg') NOT NULL,
    max_km_day SMALLINT UNSIGNED NULL,
    height_m DECIMAL(3,2) NULL,
    avoid_tolls TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY transport_profiles_family (family_id),
    CONSTRAINT transport_profiles_family_fk FOREIGN KEY (family_id) REFERENCES families (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS availability_windows (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_id BIGINT UNSIGNED NOT NULL,
    starts_on DATE NOT NULL,
    ends_on DATE NOT NULL,
    kind ENUM('trip', 'getaway') NOT NULL,
    trip_type VARCHAR(30) NULL,
    transport_modes JSON NULL,
    note VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY availability_windows_family (family_id, starts_on),
    CONSTRAINT availability_windows_family_fk FOREIGN KEY (family_id) REFERENCES families (id) ON DELETE CASCADE,
    CONSTRAINT availability_windows_user_fk FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT availability_windows_dates CHECK (ends_on >= starts_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Festius generals (dades de referència, editables pel superadmin).
CREATE TABLE IF NOT EXISTS holidays (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    region VARCHAR(10) NOT NULL DEFAULT 'CT',
    date DATE NOT NULL,
    name VARCHAR(120) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY holidays_region_date (region, date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Festius locals de cada família (p. ex. la festa major del seu municipi).
CREATE TABLE IF NOT EXISTS family_holidays (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_id BIGINT UNSIGNED NOT NULL,
    date DATE NOT NULL,
    name VARCHAR(120) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY family_holidays_family_date (family_id, date),
    CONSTRAINT family_holidays_family_fk FOREIGN KEY (family_id) REFERENCES families (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Festes laborals generals de Catalunya.
-- 2026: calendari oficial (Generalitat, publicat el 2025).
-- 2027: Ordre EMT/52/2026, de 25 de març (DOGC núm. 9637, 1-4-2026).
INSERT IGNORE INTO holidays (region, date, name) VALUES
    ('CT', '2026-01-01', 'Cap d''Any'),
    ('CT', '2026-01-06', 'Reis'),
    ('CT', '2026-04-03', 'Divendres Sant'),
    ('CT', '2026-04-06', 'Dilluns de Pasqua'),
    ('CT', '2026-05-01', 'Festa del Treball'),
    ('CT', '2026-06-24', 'Sant Joan'),
    ('CT', '2026-08-15', 'L''Assumpció'),
    ('CT', '2026-09-11', 'Diada Nacional de Catalunya'),
    ('CT', '2026-10-12', 'Festa Nacional d''Espanya'),
    ('CT', '2026-12-08', 'La Puríssima'),
    ('CT', '2026-12-25', 'Nadal'),
    ('CT', '2026-12-26', 'Sant Esteve'),
    ('CT', '2027-01-01', 'Cap d''Any'),
    ('CT', '2027-01-06', 'Reis'),
    ('CT', '2027-03-26', 'Divendres Sant'),
    ('CT', '2027-03-29', 'Dilluns de Pasqua'),
    ('CT', '2027-05-01', 'Festa del Treball'),
    ('CT', '2027-06-24', 'Sant Joan'),
    ('CT', '2027-09-11', 'Diada Nacional de Catalunya'),
    ('CT', '2027-10-12', 'Festa Nacional d''Espanya'),
    ('CT', '2027-11-01', 'Tots Sants'),
    ('CT', '2027-12-06', 'Dia de la Constitució'),
    ('CT', '2027-12-08', 'La Puríssima'),
    ('CT', '2027-12-25', 'Nadal');
