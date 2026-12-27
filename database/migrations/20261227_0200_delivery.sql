-- Hunger: cardápio, clientes, pedidos, entrega, cupons e avaliações.
-- Todo dado de loja tem tenant_id e store_id. Pedido guarda cópia de nome e preço: mudar o cardápio não muda pedido feito.
CREATE TABLE cuisines (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(40) NOT NULL UNIQUE,
  name VARCHAR(60) NOT NULL,
  image VARCHAR(255) DEFAULT NULL,
  position SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO cuisines (slug, name, image, position) VALUES
 ('hamburguer','Hambúrguer','img/categorias/hamburguer.webp',1), ('pizza','Pizza','img/categorias/pizza.webp',2),
 ('japonesa','Japonesa','img/categorias/japonesa.webp',3), ('saudavel','Saudável','img/categorias/saudavel.webp',4),
 ('massas','Massas','img/categorias/massas.webp',5), ('churrasco','Churrasco','img/categorias/churrasco.webp',6),
 ('doces','Doces','img/categorias/doces.webp',7), ('cafe','Café','img/categorias/cafe.webp',8),
 ('mercado','Mercado','img/categorias/mercado.webp',9);

ALTER TABLE stores ADD CONSTRAINT fk_stores_cuisine FOREIGN KEY (cuisine_id) REFERENCES cuisines (id);

CREATE TABLE store_hours (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  weekday TINYINT UNSIGNED NOT NULL COMMENT '0 domingo a 6 sábado',
  opens TIME NOT NULL,
  closes TIME NOT NULL COMMENT 'menor ou igual à abertura = fecha no dia seguinte',
  KEY idx_hours_store (store_id, weekday),
  CONSTRAINT fk_hours_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE delivery_areas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  district VARCHAR(80) NOT NULL,
  district_key VARCHAR(80) NOT NULL,
  fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  free_over DECIMAL(10,2) DEFAULT NULL,
  eta_min SMALLINT UNSIGNED NOT NULL DEFAULT 25,
  eta_max SMALLINT UNSIGNED NOT NULL DEFAULT 40,
  active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_area (store_id, district_key),
  CONSTRAINT fk_area_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE menu_categories (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  position SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  KEY idx_menucat_store (store_id, position),
  CONSTRAINT fk_menucat_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE products (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL UNIQUE,
  tenant_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  description VARCHAR(255) DEFAULT NULL,
  image VARCHAR(255) DEFAULT NULL,
  price DECIMAL(10,2) NOT NULL,
  promo_price DECIMAL(10,2) DEFAULT NULL,
  available TINYINT(1) NOT NULL DEFAULT 1,
  position SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  deleted_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_products_store (store_id, category_id, position),
  CONSTRAINT fk_products_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE,
  CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES menu_categories (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_options (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  available TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_options_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customer_addresses (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  label VARCHAR(40) NOT NULL DEFAULT 'Casa',
  street VARCHAR(160) NOT NULL,
  number VARCHAR(20) NOT NULL,
  complement VARCHAR(80) DEFAULT NULL,
  district VARCHAR(80) NOT NULL,
  city VARCHAR(80) NOT NULL,
  state CHAR(2) NOT NULL,
  zipcode CHAR(8) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_address_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE favorites (
  user_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, store_id),
  CONSTRAINT fk_fav_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_fav_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE coupons (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  code VARCHAR(30) NOT NULL,
  type VARCHAR(10) NOT NULL COMMENT 'percent, fixed ou shipping',
  value DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  min_order DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  max_uses INT UNSIGNED DEFAULT NULL,
  expires_on DATE DEFAULT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_coupon (store_id, code),
  CONSTRAINT fk_coupon_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE couriers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  vehicle VARCHAR(20) NOT NULL DEFAULT 'moto',
  city VARCHAR(80) DEFAULT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending, approved ou blocked',
  is_online TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_courier_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL UNIQUE,
  tenant_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  number INT UNSIGNED NOT NULL,
  request_key CHAR(36) DEFAULT NULL COMMENT 'repetir o envio do mesmo carrinho não cria outro pedido',
  user_id INT UNSIGNED DEFAULT NULL,
  type VARCHAR(10) NOT NULL COMMENT 'delivery, pickup ou counter',
  channel VARCHAR(10) NOT NULL DEFAULT 'site' COMMENT 'site, app ou painel',
  status VARCHAR(12) NOT NULL DEFAULT 'new',
  customer_name VARCHAR(160) NOT NULL,
  customer_phone VARCHAR(20) DEFAULT NULL,
  street VARCHAR(160) DEFAULT NULL,
  address_number VARCHAR(20) DEFAULT NULL,
  complement VARCHAR(80) DEFAULT NULL,
  district VARCHAR(80) DEFAULT NULL,
  city VARCHAR(80) DEFAULT NULL,
  state CHAR(2) DEFAULT NULL,
  zipcode CHAR(8) DEFAULT NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  courier_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'taxa da área, mesmo com frete grátis para o cliente',
  discount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total DECIMAL(10,2) NOT NULL,
  coupon_id INT UNSIGNED DEFAULT NULL,
  payment_method VARCHAR(20) NOT NULL,
  payment_status VARCHAR(10) NOT NULL DEFAULT 'pending',
  change_for DECIMAL(10,2) DEFAULT NULL,
  notes VARCHAR(255) DEFAULT NULL,
  cancel_reason VARCHAR(255) DEFAULT NULL,
  eta_min SMALLINT UNSIGNED NOT NULL DEFAULT 25,
  eta_max SMALLINT UNSIGNED NOT NULL DEFAULT 40,
  courier_id INT UNSIGNED DEFAULT NULL,
  courier_called_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confirmed_at DATETIME DEFAULT NULL,
  preparing_at DATETIME DEFAULT NULL,
  ready_at DATETIME DEFAULT NULL,
  delivering_at DATETIME DEFAULT NULL,
  completed_at DATETIME DEFAULT NULL,
  cancelled_at DATETIME DEFAULT NULL,
  updated_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_order_number (store_id, number),
  UNIQUE KEY uq_order_request (store_id, request_key),
  KEY idx_order_store (tenant_id, store_id, status, created_at),
  KEY idx_order_user (user_id, created_at),
  KEY idx_order_courier (courier_id, status),
  KEY idx_order_called (status, courier_called_at),
  CONSTRAINT fk_order_store FOREIGN KEY (store_id) REFERENCES stores (id),
  CONSTRAINT fk_order_user FOREIGN KEY (user_id) REFERENCES users (id),
  CONSTRAINT fk_order_coupon FOREIGN KEY (coupon_id) REFERENCES coupons (id),
  CONSTRAINT fk_order_courier FOREIGN KEY (courier_id) REFERENCES couriers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  product_id INT UNSIGNED DEFAULT NULL,
  name VARCHAR(120) NOT NULL,
  options_text VARCHAR(500) DEFAULT NULL,
  image VARCHAR(255) DEFAULT NULL,
  quantity SMALLINT UNSIGNED NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  total DECIMAL(10,2) NOT NULL,
  KEY idx_items_product (store_id, product_id),
  CONSTRAINT fk_items_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(20) NOT NULL,
  note VARCHAR(255) DEFAULT NULL,
  user_id INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_events_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE courier_refusals (
  courier_id INT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (courier_id, order_id),
  CONSTRAINT fk_refusal_courier FOREIGN KEY (courier_id) REFERENCES couriers (id) ON DELETE CASCADE,
  CONSTRAINT fk_refusal_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reviews (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL UNIQUE,
  user_id INT UNSIGNED DEFAULT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  comment VARCHAR(500) DEFAULT NULL,
  reply VARCHAR(500) DEFAULT NULL,
  replied_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_reviews_store (store_id, created_at),
  CONSTRAINT fk_reviews_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leads (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(20) NOT NULL COMMENT 'store, courier, newsletter ou plus',
  name VARCHAR(160) DEFAULT NULL,
  email VARCHAR(160) NOT NULL,
  phone VARCHAR(20) DEFAULT NULL,
  detail VARCHAR(255) DEFAULT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'new',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_lead (kind, email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE site_settings (
  name VARCHAR(60) NOT NULL PRIMARY KEY,
  value TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE testimonials (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  text VARCHAR(255) NOT NULL,
  photo VARCHAR(255) DEFAULT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
