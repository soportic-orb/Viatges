-- 004: proveïdors externs. Memòria cau compartida (sense family_id), quotes, registre de consum,
-- preus de carburant, peatges estimats, destinacions i fotografies.

-- Memòria cau compartida entre famílies: mateix esquema per a tots els àmbits.
-- Les entrades caducades no s'esborren de seguida: serveixen per al mode estimat.
CREATE TABLE IF NOT EXISTS cache_flights (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source VARCHAR(40) NOT NULL,
    query_hash CHAR(64) NOT NULL,
    query JSON NOT NULL,
    response JSON NOT NULL,
    min_price_cents INT NULL,
    fetched_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    UNIQUE KEY cache_flights_key (source, query_hash),
    KEY cache_flights_fetched (fetched_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS cache_hotels (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source VARCHAR(40) NOT NULL,
    query_hash CHAR(64) NOT NULL,
    query JSON NOT NULL,
    response JSON NOT NULL,
    min_price_cents INT NULL,
    fetched_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    UNIQUE KEY cache_hotels_key (source, query_hash),
    KEY cache_hotels_fetched (fetched_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS cache_routes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source VARCHAR(40) NOT NULL,
    query_hash CHAR(64) NOT NULL,
    query JSON NOT NULL,
    response JSON NOT NULL,
    min_price_cents INT NULL,
    fetched_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    UNIQUE KEY cache_routes_key (source, query_hash),
    KEY cache_routes_fetched (fetched_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS cache_places (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source VARCHAR(40) NOT NULL,
    query_hash CHAR(64) NOT NULL,
    query JSON NOT NULL,
    response JSON NOT NULL,
    min_price_cents INT NULL,
    fetched_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    UNIQUE KEY cache_places_key (source, query_hash),
    KEY cache_places_fetched (fetched_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Quotes per proveïdor. Els límits NULL vol dir «sense límit» en aquell període.
CREATE TABLE IF NOT EXISTS api_quotas (
    provider VARCHAR(40) NOT NULL PRIMARY KEY,
    monthly_limit INT NULL,
    daily_limit INT NULL,
    hourly_limit INT NULL,
    alert_reserve INT NOT NULL DEFAULT 0,
    default_family_limit INT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS api_quota_overrides (
    provider VARCHAR(40) NOT NULL,
    family_id BIGINT UNSIGNED NOT NULL,
    monthly_limit INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (provider, family_id),
    CONSTRAINT api_quota_overrides_family_fk FOREIGN KEY (family_id) REFERENCES families (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Una fila per crida (real o servida des de la memòria cau). Només les reals (cache_hit = 0,
-- status = 'ok' o 'error') compten per a la quota. Cost en micro-USD per poder sumar crides petites.
CREATE TABLE IF NOT EXISTS api_usage (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider VARCHAR(40) NOT NULL,
    endpoint VARCHAR(80) NOT NULL,
    family_id BIGINT UNSIGNED NULL,
    purpose VARCHAR(30) NOT NULL DEFAULT 'proposal',
    cache_hit TINYINT(1) NOT NULL DEFAULT 0,
    model VARCHAR(60) NULL,
    input_tokens INT NULL,
    output_tokens INT NULL,
    cache_read_tokens INT NULL,
    cache_write_tokens INT NULL,
    cost_micro_usd BIGINT NOT NULL DEFAULT 0,
    duration_ms INT NOT NULL DEFAULT 0,
    status ENUM('ok', 'error', 'quota', 'estimate') NOT NULL DEFAULT 'ok',
    error VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY api_usage_provider (provider, created_at),
    KEY api_usage_family (family_id, provider, created_at),
    CONSTRAINT api_usage_family_fk FOREIGN KEY (family_id) REFERENCES families (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT IGNORE INTO api_quotas (provider, monthly_limit, daily_limit, hourly_limit, alert_reserve, default_family_limit) VALUES
    ('serpapi', 250, NULL, 50, 50, 40),
    ('liteapi', NULL, NULL, 600, 0, NULL),
    ('ors', NULL, 2000, NULL, 0, NULL),
    ('ors_geocode', NULL, 1000, NULL, 0, NULL),
    ('overpass', NULL, 1000, NULL, 0, NULL),
    ('wikivoyage', NULL, NULL, 500, 0, NULL),
    ('unsplash', NULL, NULL, 50, 0, NULL),
    ('openverse', NULL, NULL, 100, 0, NULL),
    ('commons', NULL, NULL, 200, 0, NULL),
    ('fuel', NULL, 20, NULL, 0, NULL);

-- Preu mitjà del carburant per país (mil·lèsimes d'euro per litre).
CREATE TABLE IF NOT EXISTS fuel_prices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    country CHAR(2) NOT NULL,
    fuel_type ENUM('gasoline_95', 'gasoline_98', 'diesel', 'lpg') NOT NULL,
    price_milli INT NOT NULL,
    date DATE NOT NULL,
    source VARCHAR(40) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY fuel_prices_day (country, fuel_type, date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Valors de referència (estimats) perquè el càlcul funcioni abans de la primera actualització.
INSERT IGNORE INTO fuel_prices (country, fuel_type, price_milli, date, source) VALUES
    ('ES', 'gasoline_95', 1550, '2026-12-01', 'reference'),
    ('ES', 'gasoline_98', 1700, '2026-12-01', 'reference'),
    ('ES', 'diesel', 1500, '2026-12-01', 'reference'),
    ('ES', 'lpg', 950, '2026-12-01', 'reference'),
    ('FR', 'gasoline_95', 1960, '2026-12-01', 'reference'),
    ('FR', 'gasoline_98', 2000, '2026-12-01', 'reference'),
    ('FR', 'diesel', 1940, '2026-12-01', 'reference'),
    ('FR', 'lpg', 1080, '2026-12-01', 'reference');

-- Peatges estimats en cèntims per km de trajecte (configurable pel superadmin).
CREATE TABLE IF NOT EXISTS toll_rates (
    country CHAR(2) NOT NULL,
    vehicle_class ENUM('car', 'campervan') NOT NULL,
    cents_per_km DECIMAL(5,2) NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (country, vehicle_class)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT IGNORE INTO toll_rates (country, vehicle_class, cents_per_km) VALUES
    ('ES', 'car', 2.00), ('ES', 'campervan', 3.50),
    ('FR', 'car', 9.50), ('FR', 'campervan', 14.50),
    ('PT', 'car', 7.00), ('PT', 'campervan', 12.00),
    ('IT', 'car', 7.50), ('IT', 'campervan', 11.00),
    ('AD', 'car', 0.00), ('AD', 'campervan', 0.00);

-- Destinacions conegudes (compartides).
CREATE TABLE IF NOT EXISTS destinations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    destination_key VARCHAR(120) NOT NULL,
    name VARCHAR(160) NOT NULL,
    country CHAR(2) NOT NULL,
    lat DECIMAL(9,6) NULL,
    lon DECIMAL(9,6) NULL,
    airport_iata CHAR(3) NULL,
    station VARCHAR(120) NULL,
    landmark_query VARCHAR(190) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY destinations_key (destination_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Fotos de destinació (compartides). Unsplash: només URL (hotlinking). Openverse i Commons: còpia local.
CREATE TABLE IF NOT EXISTS destination_photos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    destination_key VARCHAR(120) NOT NULL,
    provider VARCHAR(20) NOT NULL,
    provider_photo_id VARCHAR(120) NOT NULL,
    url VARCHAR(500) NULL,
    local_path VARCHAR(255) NULL,
    width INT NOT NULL,
    height INT NOT NULL,
    author VARCHAR(190) NULL,
    author_url VARCHAR(500) NULL,
    license VARCHAR(60) NULL,
    license_url VARCHAR(500) NULL,
    source_url VARCHAR(500) NULL,
    download_location VARCHAR(500) NULL,
    alt VARCHAR(255) NOT NULL,
    is_pinned TINYINT(1) NOT NULL DEFAULT 0,
    fetched_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    UNIQUE KEY destination_photos_provider (destination_key, provider, provider_photo_id),
    KEY destination_photos_key (destination_key, is_pinned)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Foto fixada per una família per a una destinació (Q7).
CREATE TABLE IF NOT EXISTS family_photo_pins (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_id BIGINT UNSIGNED NOT NULL,
    destination_key VARCHAR(120) NOT NULL,
    destination_photo_id BIGINT UNSIGNED NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY family_photo_pins_key (family_id, destination_key),
    KEY family_photo_pins_family (family_id),
    CONSTRAINT family_photo_pins_family_fk FOREIGN KEY (family_id) REFERENCES families (id) ON DELETE CASCADE,
    CONSTRAINT family_photo_pins_photo_fk FOREIGN KEY (destination_photo_id) REFERENCES destination_photos (id) ON DELETE CASCADE,
    CONSTRAINT family_photo_pins_user_fk FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
