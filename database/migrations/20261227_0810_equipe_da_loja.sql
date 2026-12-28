-- Entregador próprio da loja: usa o aplicativo de graça para os pedidos dela, sem depender da aprovação do Hunger.
ALTER TABLE stores ADD COLUMN own_delivery TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'pedido pronto chama a equipe da loja sozinho';
ALTER TABLE orders ADD COLUMN courier_pool ENUM('hunger','store') NOT NULL DEFAULT 'hunger' COMMENT 'quem pode levar: entregadores do Hunger ou a equipe da loja' AFTER courier_called_at;
ALTER TABLE couriers ADD COLUMN other_stores TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'aprovado que também é da equipe de uma loja escolhe se recebe corrida das outras';

CREATE TABLE store_couriers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  courier_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_store_courier (store_id, courier_id),
  KEY idx_team_courier (courier_id),
  CONSTRAINT fk_team_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE,
  CONSTRAINT fk_team_courier FOREIGN KEY (courier_id) REFERENCES couriers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE store_courier_invites (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  code_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME DEFAULT NULL,
  created_by INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_invite_code (code_hash),
  KEY idx_invite_store (store_id, used_at),
  CONSTRAINT fk_invite_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
