-- 0.15.0: viatges i escapades per Europa i propostes segons l'època de l'any.
-- «Per què ara»: per què la destinació val la pena en aquella època (català i castellà).
ALTER TABLE proposals
    ADD COLUMN why_now VARCHAR(300) NULL AFTER reason_es,
    ADD COLUMN why_now_es VARCHAR(300) NULL AFTER why_now;

-- Nou àmbit d'escapades «Europa amb vol directe», activat per defecte també a les famílies existents
-- (decisió de l'usuari). Es pot desactivar a les preferències.
UPDATE preferences
SET getaway_scope = JSON_ARRAY_APPEND(getaway_scope, '$', 'europe_flights')
WHERE getaway_scope IS NOT NULL
  AND JSON_TYPE(getaway_scope) = 'ARRAY'
  AND NOT JSON_CONTAINS(getaway_scope, '"europe_flights"');
