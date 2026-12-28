-- Os adicionais ficam, sem as regras dos grupos.
ALTER TABLE product_options DROP FOREIGN KEY fk_options_group;
ALTER TABLE product_options DROP COLUMN group_id, DROP COLUMN position;
DROP TABLE option_groups;
UPDATE order_items SET options_text = LEFT(options_text, 500) WHERE CHAR_LENGTH(options_text) > 500;
ALTER TABLE order_items MODIFY options_text VARCHAR(500) DEFAULT NULL;
