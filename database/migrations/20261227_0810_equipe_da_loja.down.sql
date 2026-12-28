DROP TABLE store_courier_invites;
DROP TABLE store_couriers;
ALTER TABLE couriers DROP COLUMN other_stores;
ALTER TABLE orders DROP COLUMN courier_pool;
ALTER TABLE stores DROP COLUMN own_delivery;
