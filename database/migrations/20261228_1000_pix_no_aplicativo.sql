-- Pix pago no aplicativo do cliente antes do preparo, direto na chave da loja. O código fica guardado: trocar a chave não muda pedido já feito.
ALTER TABLE stores
  ADD COLUMN pix_key_type VARCHAR(10) DEFAULT NULL COMMENT 'Orders\\PixCode::TYPES',
  ADD COLUMN pix_key VARCHAR(77) DEFAULT NULL COMMENT 'nula: a loja não recebe Pix pelo aplicativo',
  ADD COLUMN pix_name VARCHAR(25) DEFAULT NULL COMMENT 'quem recebe, como aparece no banco';
ALTER TABLE orders MODIFY received_method ENUM('pix','card','cash','pix_online') DEFAULT NULL;

CREATE TABLE order_payments (
  order_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  provider VARCHAR(20) NOT NULL DEFAULT 'store_key' COMMENT 'store_key: chave da loja, conferida por ela',
  amount DECIMAL(10,2) NOT NULL,
  code VARCHAR(512) NOT NULL COMMENT 'Pix copia e cola',
  reference VARCHAR(25) NOT NULL COMMENT 'identificação que vai dentro do código',
  receiver VARCHAR(25) NOT NULL,
  expires_at DATETIME NOT NULL,
  claimed_at DATETIME DEFAULT NULL COMMENT 'o cliente disse que pagou; não vale como pagamento',
  paid_at DATETIME DEFAULT NULL,
  confirmed_by INT UNSIGNED DEFAULT NULL,
  refund ENUM('check','not_found','review','due','done','denied') DEFAULT NULL COMMENT 'só em pedido cancelado; Orders\\PixPayments',
  refund_amount DECIMAL(10,2) DEFAULT NULL COMMENT 'quanto volta: tudo, ou sem a taxa de entrega quando a falha foi do cliente',
  refund_note VARCHAR(255) DEFAULT NULL,
  refund_by INT UNSIGNED DEFAULT NULL,
  refund_at DATETIME DEFAULT NULL,
  updated_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  KEY idx_payment_store (tenant_id, store_id, refund),
  CONSTRAINT fk_payment_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
