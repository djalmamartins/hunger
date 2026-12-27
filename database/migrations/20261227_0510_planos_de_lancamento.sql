-- Planos do lançamento, aprovados em 27/12/2026. Tudo continua editável no CMS e nada é cobrado pelo sistema.
-- As empresas que já usam o plano Completo ficam nele; ele só deixa de ser oferecido a empresas novas.
INSERT IGNORE INTO plans (code, name, description, commission_percent, monthly_price, modules_json) VALUES
 ('essencial', 'Essencial', 'Para a loja que está começando. Sem mensalidade.', 12.00, 0.00, '["pedidos","cardapio","entrega","avaliacoes","clientes","financeiro"]'),
 ('profissional', 'Profissional', 'Para a loja que já vende bem e quer pagar menos por pedido.', 8.00, 99.90, '["pedidos","cardapio","entrega","balcao","cupons","promocoes","avaliacoes","clientes","relatorios","financeiro"]');
UPDATE plans SET active = 0 WHERE code = 'completo';
