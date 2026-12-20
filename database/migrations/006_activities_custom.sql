-- 006: personalització de les activitats per família (preferides, amagades i pròpies).

CREATE TABLE IF NOT EXISTS activities_custom (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_id BIGINT UNSIGNED NOT NULL,
    activity_id BIGINT UNSIGNED NULL,
    name VARCHAR(190) NULL,
    kind ENUM('cultural', 'sport') NULL,
    min_age TINYINT UNSIGNED NULL,
    max_age TINYINT UNSIGNED NULL,
    lat DECIMAL(9,6) NULL,
    lon DECIMAL(9,6) NULL,
    zone_label VARCHAR(160) NULL,
    url VARCHAR(500) NULL,
    note VARCHAR(255) NULL,
    is_hidden TINYINT(1) NOT NULL DEFAULT 0,
    is_favorite TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY activities_custom_activity (family_id, activity_id),
    KEY activities_custom_family (family_id, is_hidden),
    CONSTRAINT activities_custom_family_fk FOREIGN KEY (family_id) REFERENCES families (id) ON DELETE CASCADE,
    CONSTRAINT activities_custom_activity_fk FOREIGN KEY (activity_id) REFERENCES activities (id) ON DELETE CASCADE,
    CONSTRAINT activities_custom_user_fk FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT activities_custom_own CHECK (activity_id IS NOT NULL OR (name IS NOT NULL AND kind IS NOT NULL AND lat IS NOT NULL AND lon IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
