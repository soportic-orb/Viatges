-- 0.16.0: motiu de descartar una proposta.
-- been: ja hi hem estat (no es torna a proposar mai); dislike: no ens agrada (no es torna a proposar);
-- later: per més endavant (no per a aquestes dates, però sí en un altre moment).
-- Les descartades d'abans no tenen motiu i es tracten com a «no ens agrada» (el comportament d'abans).
ALTER TABLE proposals
    ADD COLUMN discard_reason VARCHAR(16) NULL AFTER status;
