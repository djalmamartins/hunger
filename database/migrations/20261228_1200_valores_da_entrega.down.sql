ALTER TABLE orders DROP COLUMN commission, DROP COLUMN free_delivery, MODIFY COLUMN courier_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'taxa da área, mesmo com frete grátis para o cliente';
ALTER TABLE delivery_areas DROP COLUMN store_gain;
