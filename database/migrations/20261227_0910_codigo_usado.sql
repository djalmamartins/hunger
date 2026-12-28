-- O código que o cliente falou fica no histórico da entrega, para o entregador conferir depois. O cliente não o vê mais.
ALTER TABLE orders ADD COLUMN used_code CHAR(4) DEFAULT NULL COMMENT 'código digitado pelo entregador ao concluir' AFTER received_method;
