-- 0.17.0: llista de vols de la proposta (Google Flights via SerpApi).
-- Objecte JSON: offers (fins a 10, ordenades per preu), search_url, origins, airport, consulted_at i is_estimate.
-- Es desa en generar les propostes en avió (sense cerques noves) i, a la resta, quan la família prem «Busca vols».
ALTER TABLE proposals
    ADD COLUMN flights JSON NULL AFTER total_is_estimate;
