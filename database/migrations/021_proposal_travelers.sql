-- 0.19.0: viatgers que van a cada proposta («Qui hi va»). Llista JSON d'ids de travelers de la mateixa
-- família; NULL vol dir tota la família (com fins ara). Les cerques de vols i hotels, la vigilància de preus i
-- les reserves fan servir només aquests viatgers; el pressupost estimat per l'IA no es recalcula.
ALTER TABLE proposals
    ADD COLUMN traveler_ids JSON NULL AFTER flights;
