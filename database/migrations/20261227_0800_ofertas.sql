-- Para quem cada corrida foi oferecida. Linha sem entregador: a corrida foi aberta para todos os disponíveis da cidade.
CREATE TABLE courier_offers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  courier_id INT UNSIGNED DEFAULT NULL,
  offered_at DATETIME NOT NULL,
  KEY idx_offers_order (order_id, id),
  CONSTRAINT fk_offer_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_offer_courier FOREIGN KEY (courier_id) REFERENCES couriers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
