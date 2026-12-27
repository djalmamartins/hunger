-- Ponto do endereço no mapa e última posição do entregador. Só existe uma posição por entregador, apagada quando a entrega termina.
ALTER TABLE customer_addresses ADD COLUMN lat DECIMAL(9,6) DEFAULT NULL AFTER zipcode, ADD COLUMN lng DECIMAL(9,6) DEFAULT NULL AFTER lat;
ALTER TABLE orders ADD COLUMN lat DECIMAL(9,6) DEFAULT NULL AFTER zipcode, ADD COLUMN lng DECIMAL(9,6) DEFAULT NULL AFTER lat;

CREATE TABLE courier_positions (
  courier_id INT UNSIGNED NOT NULL PRIMARY KEY,
  lat DECIMAL(9,6) NOT NULL,
  lng DECIMAL(9,6) NOT NULL,
  accuracy SMALLINT UNSIGNED DEFAULT NULL COMMENT 'margem de erro do GPS, em metros',
  recorded_at DATETIME NOT NULL,
  CONSTRAINT fk_position_courier FOREIGN KEY (courier_id) REFERENCES couriers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
