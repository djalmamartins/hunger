-- A loja define quanto paga ao entregador e quanto quer ganhar com a entrega; delivery_areas.fee continua sendo a soma, o que o cliente paga.
ALTER TABLE delivery_areas ADD COLUMN store_gain DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'parte da taxa que fica com a loja; o resto é do entregador' AFTER fee;
ALTER TABLE orders
  MODIFY COLUMN courier_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'parte do entregador, mesmo com frete grátis para o cliente',
  ADD COLUMN commission DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'comissão do Hunger com a condição do dia do pedido' AFTER total,
  ADD COLUMN free_delivery TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'o cliente não pagou a entrega: grátis pelo valor ou por cupom' AFTER courier_fee;
-- Pedidos antigos ficam com a condição de hoje, a mesma que o Financeiro já mostrava. updated_at não muda.
UPDATE orders o JOIN tenants t ON t.id = o.tenant_id LEFT JOIN plans p ON p.id = t.plan_id
  SET o.updated_at = o.updated_at,
      o.free_delivery = o.type = 'delivery' AND o.courier_fee > 0 AND (o.delivery_fee = 0 OR EXISTS (SELECT 1 FROM coupons k WHERE k.id = o.coupon_id AND k.type = 'shipping')),
      o.commission = ROUND(IF(o.type = 'counter', 0, o.subtotal - IF(EXISTS (SELECT 1 FROM coupons k WHERE k.id = o.coupon_id AND k.type = 'shipping'), 0, o.discount)) * COALESCE(t.commission_percent, p.commission_percent, 0) / 100, 2);
