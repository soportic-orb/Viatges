-- 0.18.0: reserves d'hotels i vols amb Nuitee (LiteAPI). El pagament el fa la persona al formulari de Nuitee;
-- aquí només es desa la reserva (historial de la família).
--   status: pending_payment (prebook fet, falta pagar), confirmed, cancelled, cancelled_with_charges, failed.
--   details: JSON amb el que cal mostrar (hotel, habitació, règim, vols, noms dels viatgers, polítiques de
--            cancel·lació). Mai document, data de naixement ni dades de pagament.
--   payment_secret: secretKey del prebook xifrat (SecretBox); s'esborra en confirmar o anul·lar la reserva.
CREATE TABLE IF NOT EXISTS bookings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_id BIGINT UNSIGNED NOT NULL,
    proposal_id BIGINT UNSIGNED NULL,
    kind ENUM('hotel', 'flight') NOT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'pending_payment',
    title VARCHAR(190) NOT NULL,
    starts_on DATE NOT NULL,
    ends_on DATE NULL,
    provider VARCHAR(20) NOT NULL DEFAULT 'nuitee',
    sandbox TINYINT(1) NOT NULL DEFAULT 0,
    prebook_id VARCHAR(80) NULL,
    transaction_id VARCHAR(120) NULL,
    payment_secret TEXT NULL,
    provider_booking_id VARCHAR(80) NULL,
    confirmation_code VARCHAR(80) NULL,
    amount_cents INT UNSIGNED NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    refund_cents INT UNSIGNED NULL,
    cancel_fee_cents INT UNSIGNED NULL,
    free_cancel_until DATETIME NULL,
    details JSON NULL,
    error VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NULL,
    confirmed_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY bookings_family (family_id, starts_on),
    KEY bookings_proposal (proposal_id),
    UNIQUE KEY bookings_transaction (transaction_id),
    CONSTRAINT bookings_family_fk FOREIGN KEY (family_id) REFERENCES families (id) ON DELETE CASCADE,
    CONSTRAINT bookings_proposal_fk FOREIGN KEY (proposal_id) REFERENCES proposals (id) ON DELETE SET NULL,
    CONSTRAINT bookings_user_fk FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Dades de viatge de cada viatger per reservar (nom complet, data de naixement, sexe, nacionalitat, document,
-- correu i telèfon), xifrades amb SecretBox. Decisió de l'usuari de 0.18.0.
ALTER TABLE travelers
    ADD COLUMN travel_doc TEXT NULL AFTER birth_year;

