-- 010: operació (F8). Quota de Claude (fins ara sense límit) i índexs per a les neteges periòdiques.
-- Migració idempotent: els índexs es comproven abans a information_schema.

-- Claude compta crides reals com els altres proveïdors. Els valors es poden canviar al panell.
INSERT IGNORE INTO api_quotas (provider, monthly_limit, daily_limit, hourly_limit, alert_reserve, default_family_limit) VALUES
    ('claude', NULL, 1500, 300, 0, 400);

SET @has_idx = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'login_attempts' AND INDEX_NAME = 'login_attempts_time');
SET @sql = IF(@has_idx = 0, 'ALTER TABLE login_attempts ADD KEY login_attempts_time (attempted_at)', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_idx = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jobs' AND INDEX_NAME = 'jobs_type');
SET @sql = IF(@has_idx = 0, 'ALTER TABLE jobs ADD KEY jobs_type (type, status)', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
