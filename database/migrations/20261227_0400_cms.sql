-- CMS: loja em preparação, condições comerciais da empresa, categorias administráveis e acompanhamento de contatos.
-- stores.status: draft (em preparação), active (no ar) ou inactive (fora do ar).
ALTER TABLE tenants
  ADD COLUMN contact_name VARCHAR(160) DEFAULT NULL AFTER trade_name,
  ADD COLUMN commission_percent DECIMAL(5,2) DEFAULT NULL COMMENT 'nulo = vale o plano' AFTER plan_id,
  ADD COLUMN monthly_price DECIMAL(10,2) DEFAULT NULL COMMENT 'nulo = vale o plano' AFTER commission_percent,
  ADD COLUMN notes VARCHAR(1000) DEFAULT NULL COMMENT 'só a equipe Hunger vê';

ALTER TABLE stores
  ADD COLUMN published_at DATETIME DEFAULT NULL AFTER status,
  ADD COLUMN status_note VARCHAR(255) DEFAULT NULL COMMENT 'por que saiu do ar' AFTER published_at;
UPDATE stores SET published_at = created_at WHERE status = 'active';

ALTER TABLE cuisines ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1;

-- leads.status: new, contacted, converted ou discarded.
ALTER TABLE leads
  ADD COLUMN notes VARCHAR(500) DEFAULT NULL AFTER status,
  ADD COLUMN tenant_id INT UNSIGNED DEFAULT NULL AFTER notes,
  ADD COLUMN updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  ADD CONSTRAINT fk_leads_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE SET NULL;
