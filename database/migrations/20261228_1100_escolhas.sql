-- Escolhas do produto em grupos com regra: tamanho obrigatório, "escolha até 3" e meio a meio.
-- Os adicionais que já existem viram um grupo livre por produto e continuam com o mesmo id.
CREATE TABLE option_groups (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  min_choices TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = opcional',
  max_choices TINYINT UNSIGNED DEFAULT NULL COMMENT 'nulo = sem limite',
  pricing VARCHAR(10) NOT NULL DEFAULT 'sum' COMMENT 'sum soma as escolhas; average e highest dividem o item (meio a meio)',
  position SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  KEY idx_option_groups_store (store_id, product_id, position),
  CONSTRAINT fk_option_groups_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO option_groups (tenant_id, store_id, product_id, name)
SELECT DISTINCT tenant_id, store_id, product_id, 'Adicionais' FROM product_options;

ALTER TABLE product_options
  ADD COLUMN group_id INT UNSIGNED DEFAULT NULL AFTER product_id,
  ADD COLUMN position SMALLINT UNSIGNED NOT NULL DEFAULT 0;

UPDATE product_options o JOIN option_groups g ON g.product_id = o.product_id SET o.group_id = g.id;

ALTER TABLE product_options
  MODIFY group_id INT UNSIGNED NOT NULL,
  ADD CONSTRAINT fk_options_group FOREIGN KEY (group_id) REFERENCES option_groups (id) ON DELETE CASCADE;

ALTER TABLE order_items MODIFY options_text TEXT DEFAULT NULL;
