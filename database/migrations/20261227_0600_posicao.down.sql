DROP TABLE IF EXISTS courier_positions;
ALTER TABLE orders DROP COLUMN lat, DROP COLUMN lng;
ALTER TABLE customer_addresses DROP COLUMN lat, DROP COLUMN lng;
