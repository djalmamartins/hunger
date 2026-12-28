-- Entrega na portaria, problema na entrega, entrega não concluída e nota que o entregador dá ao cliente.
ALTER TABLE customer_addresses ADD COLUMN at_door TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'precisa receber na porta';
ALTER TABLE orders
  ADD COLUMN at_door TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'copiado do endereço; só o entregador da corrida vê' AFTER lng,
  ADD COLUMN arrived_at DATETIME DEFAULT NULL COMMENT 'o entregador tocou em Cheguei' AFTER delivering_at,
  ADD COLUMN coming_at DATETIME DEFAULT NULL COMMENT 'o cliente tocou em Estou descendo' AFTER arrived_at;

CREATE TABLE delivery_issues (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  courier_id INT UNSIGNED DEFAULT NULL,
  reason VARCHAR(20) NOT NULL COMMENT 'Delivery\\Issues::REASONS',
  status ENUM('open','resolved','failed') NOT NULL DEFAULT 'open' COMMENT 'failed: a entrega não se concluiu',
  distance_m INT UNSIGNED DEFAULT NULL COMMENT 'do entregador ao endereço, ao abrir; nulo sem os dois pontos',
  calls TINYINT UNSIGNED NOT NULL DEFAULT 0,
  wait_until DATETIME DEFAULT NULL,
  opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  closed_at DATETIME DEFAULT NULL,
  closed_by INT UNSIGNED DEFAULT NULL,
  fault ENUM('customer','store','courier') DEFAULT NULL,
  earning DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'do entregador do Hunger',
  paid_by ENUM('hunger','store') DEFAULT NULL COMMENT 'quem paga o ganho',
  store_cover DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'o que o Hunger cobre da loja quando o erro é do entregador',
  goods ENUM('pending','return','returned','discard') DEFAULT NULL,
  return_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'paga pela loja quando o pedido volta',
  dismissed_at DATETIME DEFAULT NULL,
  customer_hold TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'pagamento na entrega suspenso até a equipe liberar',
  reviewed_at DATETIME DEFAULT NULL,
  reviewed_by INT UNSIGNED DEFAULT NULL,
  review_note VARCHAR(255) DEFAULT NULL,
  updated_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  KEY idx_issue_order (order_id, status),
  KEY idx_issue_store (tenant_id, store_id, status, goods),
  KEY idx_issue_courier (courier_id, status, closed_at),
  KEY idx_issue_review (status, reviewed_at),
  CONSTRAINT fk_issue_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_issue_courier FOREIGN KEY (courier_id) REFERENCES couriers (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customer_ratings (
  order_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  courier_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED DEFAULT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  reason VARCHAR(20) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_customer_rating (user_id, created_at),
  CONSTRAINT fk_crating_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_crating_courier FOREIGN KEY (courier_id) REFERENCES couriers (id) ON DELETE CASCADE,
  CONSTRAINT fk_crating_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customer_talks (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  note VARCHAR(255) NOT NULL,
  created_by INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_talk_user (user_id, created_at),
  CONSTRAINT fk_talk_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
