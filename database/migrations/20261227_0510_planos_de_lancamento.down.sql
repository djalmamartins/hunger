UPDATE plans SET active = 1 WHERE code = 'completo';
DELETE FROM plans WHERE code IN ('essencial', 'profissional') AND id NOT IN (SELECT plan_id FROM tenants WHERE plan_id IS NOT NULL);
