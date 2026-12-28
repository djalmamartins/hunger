DROP TABLE customer_talks;
DROP TABLE customer_ratings;
DROP TABLE delivery_issues;
ALTER TABLE orders DROP COLUMN at_door, DROP COLUMN arrived_at, DROP COLUMN coming_at;
ALTER TABLE customer_addresses DROP COLUMN at_door;
