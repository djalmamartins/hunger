-- Aplicativos: login por token e inscrição do entregador com documentos.
-- O token nunca é gravado: só o SHA-256 dele. kind 'challenge' é o passo entre a senha e o código do 2FA.
CREATE TABLE api_tokens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  kind VARCHAR(10) NOT NULL DEFAULT 'session' COMMENT 'session ou challenge',
  token_hash CHAR(64) NOT NULL UNIQUE,
  device VARCHAR(120) DEFAULT NULL,
  created_ms BIGINT UNSIGNED NOT NULL COMMENT 'comparado com user_session_revocations',
  last_used_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  KEY idx_tokens_user (user_id),
  KEY idx_tokens_expires (expires_at),
  CONSTRAINT fk_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE couriers
  MODIFY status VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'draft (incompleta), pending (em análise), approved, rejected ou blocked',
  ADD document CHAR(11) DEFAULT NULL COMMENT 'CPF' AFTER city,
  ADD birth_date DATE DEFAULT NULL AFTER document,
  ADD plate VARCHAR(8) DEFAULT NULL AFTER birth_date,
  ADD license_number VARCHAR(20) DEFAULT NULL COMMENT 'CNH; só moto e carro' AFTER plate,
  ADD license_expires_on DATE DEFAULT NULL AFTER license_number,
  ADD pix_key VARCHAR(120) DEFAULT NULL AFTER license_expires_on,
  ADD applied_at DATETIME DEFAULT NULL,
  ADD reviewed_at DATETIME DEFAULT NULL,
  ADD reviewed_by INT UNSIGNED DEFAULT NULL,
  ADD review_note VARCHAR(255) DEFAULT NULL COMMENT 'motivo da recusa, mostrado ao entregador',
  ADD UNIQUE KEY uq_courier_document (document),
  ADD KEY idx_courier_status (status, applied_at),
  ADD CONSTRAINT fk_courier_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL;

-- Fotos em storage/private/couriers, fora da pasta pública. Só a equipe do CMS vê.
CREATE TABLE courier_documents (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  courier_id INT UNSIGNED NOT NULL,
  kind VARCHAR(10) NOT NULL COMMENT 'selfie, license ou vehicle',
  file VARCHAR(60) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_courier_kind (courier_id, kind),
  CONSTRAINT fk_courierdoc_courier FOREIGN KEY (courier_id) REFERENCES couriers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
