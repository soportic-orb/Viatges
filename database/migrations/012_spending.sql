-- 012: control de la despesa dels serveis externs (Claude i API de pagament).
-- Per servei: quota fixa mensual del pla, preu per crida real i pressupost mensual opcional.
-- Els imports es desen en microeuros (1 € = 1.000.000) per poder expressar preus per crida petits.
-- alerted_month / alerted_level eviten repetir l'avís del 80 % i del 100 % dins el mateix mes.
-- Migració idempotent.

CREATE TABLE IF NOT EXISTS spend_budgets (
    provider VARCHAR(40) NOT NULL PRIMARY KEY,
    monthly_fee_micro BIGINT UNSIGNED NOT NULL DEFAULT 0,
    price_per_call_micro BIGINT UNSIGNED NOT NULL DEFAULT 0,
    budget_micro BIGINT UNSIGNED NULL,
    alerted_month CHAR(7) NULL,
    alerted_level TINYINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Un registre per a cada servei amb quota; sense cost fins que l'administrador l'indiqui.
INSERT IGNORE INTO spend_budgets (provider) SELECT provider FROM api_quotas;
