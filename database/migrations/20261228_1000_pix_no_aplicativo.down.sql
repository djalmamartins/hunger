DROP TABLE order_payments;
UPDATE orders SET received_method = 'pix' WHERE received_method = 'pix_online';
UPDATE orders SET payment_method = 'pix' WHERE payment_method = 'pix_online';
ALTER TABLE orders MODIFY received_method ENUM('pix','card','cash') DEFAULT NULL;
ALTER TABLE stores DROP COLUMN pix_key_type, DROP COLUMN pix_key, DROP COLUMN pix_name;
