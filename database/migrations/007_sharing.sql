-- 007: compartició de propostes entre famílies i comentaris.
-- `shares.family_id` és la família propietària; `target_family_id` NULL vol dir «totes les famílies».
-- Només s'hi accedeix a través de App\Services\Sharing (projecció pública, mai dades privades).

CREATE TABLE IF NOT EXISTS shares (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_id BIGINT UNSIGNED NOT NULL,
    resource_type ENUM('proposal') NOT NULL DEFAULT 'proposal',
    proposal_id BIGINT UNSIGNED NOT NULL,
    target_family_id BIGINT UNSIGNED NULL,
    can_view TINYINT(1) NOT NULL DEFAULT 1,
    can_clone TINYINT(1) NOT NULL DEFAULT 1,
    can_comment TINYINT(1) NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at DATETIME NULL,
    revoked_by BIGINT UNSIGNED NULL,
    KEY shares_family (family_id, revoked_at),
    KEY shares_target (target_family_id, revoked_at),
    KEY shares_proposal (proposal_id, revoked_at),
    CONSTRAINT shares_family_fk FOREIGN KEY (family_id) REFERENCES families (id) ON DELETE CASCADE,
    CONSTRAINT shares_proposal_fk FOREIGN KEY (proposal_id) REFERENCES proposals (id) ON DELETE CASCADE,
    CONSTRAINT shares_target_fk FOREIGN KEY (target_family_id) REFERENCES families (id) ON DELETE CASCADE,
    CONSTRAINT shares_created_by_fk FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT shares_revoked_by_fk FOREIGN KEY (revoked_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- `comments.family_id` és la família de l'autor. `share_id` és el fil: NULL = comentari intern de la
-- família propietària; amb valor = conversa d'aquella compartició (la veuen la propietària i la destinatària).
CREATE TABLE IF NOT EXISTS comments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_id BIGINT UNSIGNED NOT NULL,
    proposal_id BIGINT UNSIGNED NOT NULL,
    share_id BIGINT UNSIGNED NULL,
    user_id BIGINT UNSIGNED NULL,
    body VARCHAR(2000) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY comments_family (family_id),
    KEY comments_thread (proposal_id, share_id, created_at),
    CONSTRAINT comments_family_fk FOREIGN KEY (family_id) REFERENCES families (id) ON DELETE CASCADE,
    CONSTRAINT comments_proposal_fk FOREIGN KEY (proposal_id) REFERENCES proposals (id) ON DELETE CASCADE,
    CONSTRAINT comments_share_fk FOREIGN KEY (share_id) REFERENCES shares (id) ON DELETE CASCADE,
    CONSTRAINT comments_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
