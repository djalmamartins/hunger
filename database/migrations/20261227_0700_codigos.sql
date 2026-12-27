-- Códigos de retirada (entregador na loja) e de entrega (cliente). Ficam fora de orders para nunca saírem junto com o pedido,
-- e são apagados quando ele termina. received_method é como o pagamento foi recebido de fato.
CREATE TABLE order_codes (
  order_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  pickup_code CHAR(4) NOT NULL,
  pickup_tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
  customer_code CHAR(4) NOT NULL,
  customer_tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT fk_code_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE orders ADD COLUMN received_method ENUM('pix','card','cash') DEFAULT NULL AFTER payment_status;
