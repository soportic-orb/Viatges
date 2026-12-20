-- 011: fils de comentaris privats per família (F8). En una compartició amb totes les famílies, cada
-- família destinatària conversa només amb la propietària: `thread_family_id` és la família no
-- propietària de la conversa. Migració idempotent.

SET @has_col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comments' AND COLUMN_NAME = 'thread_family_id');
SET @sql = IF(@has_col = 0,
    'ALTER TABLE comments ADD COLUMN thread_family_id BIGINT UNSIGNED NULL AFTER share_id,
        ADD KEY comments_share_thread (share_id, thread_family_id, created_at),
        ADD CONSTRAINT comments_thread_family_fk FOREIGN KEY (thread_family_id) REFERENCES families (id) ON DELETE CASCADE',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Comentaris existents: els de les famílies destinatàries són de la seva conversa; els de la propietària
-- en una compartició dirigida, de la conversa amb la destinatària. Els de la propietària en una
-- compartició amb totes les famílies es queden sense família (es continuen mostrant a totes, com abans).
UPDATE comments c JOIN shares s ON s.id = c.share_id
SET c.thread_family_id = IF(c.family_id <> s.family_id, c.family_id, s.target_family_id)
WHERE c.share_id IS NOT NULL AND c.thread_family_id IS NULL;
