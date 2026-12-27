-- Hunger — Fase 0: plataforma SaaS, marca, identidade, acesso, auditoria e logs.
-- Estruturas de autenticação, 2FA, throttle, auditoria e logs vêm do Connect ERP (database/base/schema.sql,
-- commit cc69327b), com tenant_id/store_id no lugar de corporations_id/condominium_id (ADR 0002).

CREATE TABLE plans (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(40) NOT NULL,
  name VARCHAR(80) NOT NULL,
  commission_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  modules_json LONGTEXT NOT NULL,
  monthly_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_plans_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenants (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  uuid CHAR(36) NOT NULL,
  slug VARCHAR(60) NOT NULL,
  legal_name VARCHAR(160) NOT NULL,
  trade_name VARCHAR(160) NOT NULL,
  cnpj CHAR(14) DEFAULT NULL,
  email VARCHAR(160) DEFAULT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  plan_id INT UNSIGNED DEFAULT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'trial',
  trial_ends_on DATE DEFAULT NULL,
  custom_domain VARCHAR(190) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tenants_uuid (uuid),
  UNIQUE KEY uq_tenants_slug (slug),
  UNIQUE KEY uq_tenants_domain (custom_domain),
  KEY idx_tenants_status (status),
  CONSTRAINT fk_tenants_plan FOREIGN KEY (plan_id) REFERENCES plans (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_modules (
  tenant_id INT UNSIGNED NOT NULL,
  module VARCHAR(40) NOT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  limits_json LONGTEXT DEFAULT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (tenant_id, module),
  CONSTRAINT fk_tenant_modules_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stores (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  uuid CHAR(36) NOT NULL,
  tenant_id INT UNSIGNED NOT NULL,
  slug VARCHAR(60) NOT NULL,
  name VARCHAR(160) NOT NULL,
  legal_name VARCHAR(160) DEFAULT NULL,
  cnpj CHAR(14) DEFAULT NULL,
  email VARCHAR(160) DEFAULT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  kind VARCHAR(20) NOT NULL DEFAULT 'restaurant',
  cuisine_id INT UNSIGNED DEFAULT NULL,
  description VARCHAR(255) DEFAULT NULL,
  logo VARCHAR(255) DEFAULT NULL,
  cover VARCHAR(255) DEFAULT NULL,
  price_level TINYINT UNSIGNED NOT NULL DEFAULT 2,
  prep_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 25,
  min_order DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  accepts_pickup TINYINT(1) NOT NULL DEFAULT 1,
  is_paused TINYINT(1) NOT NULL DEFAULT 0,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  last_order_number INT UNSIGNED NOT NULL DEFAULT 0,
  lat DECIMAL(10,7) DEFAULT NULL,
  lng DECIMAL(10,7) DEFAULT NULL,
  street VARCHAR(160) DEFAULT NULL,
  number VARCHAR(20) DEFAULT NULL,
  district VARCHAR(80) DEFAULT NULL,
  city VARCHAR(80) DEFAULT NULL,
  state CHAR(2) DEFAULT NULL,
  zipcode CHAR(8) DEFAULT NULL,
  timezone VARCHAR(40) NOT NULL DEFAULT 'America/Sao_Paulo',
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stores_uuid (uuid),
  UNIQUE KEY uq_stores_slug (slug),
  KEY idx_stores_tenant (tenant_id, status),
  CONSTRAINT fk_stores_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Usuário é global (um login); os vínculos com clientes e lojas ficam em memberships.
CREATE TABLE users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  uuid CHAR(36) NOT NULL,
  name VARCHAR(160) NOT NULL,
  email VARCHAR(160) NOT NULL,
  phone VARCHAR(20) DEFAULT NULL,
  password VARCHAR(255) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  is_platform_admin TINYINT(1) NOT NULL DEFAULT 0,
  last_login_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_uuid (uuid),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Papéis: tenant_id NULL = papel padrão do sistema; com tenant_id = papel personalizado do cliente.
CREATE TABLE access_roles (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED DEFAULT NULL,
  slug VARCHAR(60) NOT NULL,
  name VARCHAR(100) NOT NULL,
  scope VARCHAR(20) NOT NULL DEFAULT 'store',
  description VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_access_roles (tenant_id, slug),
  CONSTRAINT fk_access_roles_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE access_permissions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(100) NOT NULL,
  module VARCHAR(40) NOT NULL,
  name VARCHAR(160) NOT NULL,
  is_sensitive TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_access_permissions_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE access_role_permissions (
  role_id INT UNSIGNED NOT NULL,
  permission_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  CONSTRAINT fk_arp_role FOREIGN KEY (role_id) REFERENCES access_roles (id) ON DELETE CASCADE,
  CONSTRAINT fk_arp_permission FOREIGN KEY (permission_id) REFERENCES access_permissions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vínculo usuário ↔ cliente ↔ loja com papel (adaptação de access_user_roles + user_condominium_access do Connect).
-- store_id NULL = todas as lojas do cliente (mantenedora).
CREATE TABLE memberships (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  tenant_id INT UNSIGNED NOT NULL,
  store_id INT UNSIGNED DEFAULT NULL,
  role_id INT UNSIGNED NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  starts_on DATE DEFAULT NULL,
  ends_on DATE DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_memberships (user_id, tenant_id, store_id, role_id),
  KEY idx_memberships_tenant (tenant_id, store_id, status),
  CONSTRAINT fk_memberships_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_memberships_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
  CONSTRAINT fk_memberships_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE,
  CONSTRAINT fk_memberships_role FOREIGN KEY (role_id) REFERENCES access_roles (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE access_user_overrides (
  user_id INT UNSIGNED NOT NULL,
  tenant_id INT UNSIGNED NOT NULL,
  permission_id INT UNSIGNED NOT NULL,
  effect VARCHAR(5) NOT NULL,
  reason VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, tenant_id, permission_id),
  CONSTRAINT fk_auo_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_auo_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
  CONSTRAINT fk_auo_permission FOREIGN KEY (permission_id) REFERENCES access_permissions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_two_factor (
  user_id INT UNSIGNED NOT NULL,
  secret_encrypted VARBINARY(255) NOT NULL,
  confirmed_at DATETIME DEFAULT NULL,
  last_used_step BIGINT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  CONSTRAINT fk_user_two_factor_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_recovery_codes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  used_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_user_recovery_codes_user (user_id, used_at),
  CONSTRAINT fk_user_recovery_codes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_password_resets (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME DEFAULT NULL,
  requested_ip VARCHAR(45) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_password_resets_token (token_hash),
  KEY idx_user_password_resets_user (user_id, used_at),
  CONSTRAINT fk_user_password_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_session_revocations (
  user_id INT UNSIGNED NOT NULL,
  revoked_at BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE auth_throttle_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  scope VARCHAR(16) NOT NULL,
  subject_hash CHAR(64) NOT NULL,
  created_at INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  KEY idx_auth_throttle_subject (scope, subject_hash, created_at),
  KEY idx_auth_throttle_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE system_audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED DEFAULT NULL,
  store_id INT UNSIGNED DEFAULT NULL,
  users_id INT UNSIGNED DEFAULT NULL,
  action VARCHAR(30) NOT NULL,
  entity VARCHAR(100) NOT NULL,
  entity_id VARCHAR(50) DEFAULT NULL,
  description VARCHAR(255) NOT NULL,
  context_json LONGTEXT DEFAULT NULL,
  severity VARCHAR(20) NOT NULL DEFAULT 'info',
  ip VARCHAR(45) DEFAULT NULL,
  user_agent VARCHAR(255) DEFAULT NULL,
  url VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_tenant (tenant_id, store_id, created_at),
  KEY idx_audit_entity (entity, entity_id),
  KEY idx_audit_user (users_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  incident_id VARCHAR(32) DEFAULT NULL,
  request_id VARCHAR(32) DEFAULT NULL,
  tenant_id INT UNSIGNED DEFAULT NULL,
  store_id INT UNSIGNED DEFAULT NULL,
  users_id INT UNSIGNED DEFAULT NULL,
  level ENUM('debug','info','notice','warning','error','critical','alert','emergency') NOT NULL DEFAULT 'info',
  channel VARCHAR(80) NOT NULL DEFAULT 'application',
  event_type VARCHAR(100) DEFAULT NULL,
  code VARCHAR(100) DEFAULT NULL,
  ip VARCHAR(45) DEFAULT NULL,
  msg TEXT NOT NULL,
  exception_class VARCHAR(255) DEFAULT NULL,
  file VARCHAR(500) DEFAULT NULL,
  line INT UNSIGNED DEFAULT NULL,
  url VARCHAR(500) DEFAULT NULL,
  context_json LONGTEXT DEFAULT NULL,
  trace LONGTEXT DEFAULT NULL,
  user_agent VARCHAR(500) DEFAULT NULL,
  fingerprint CHAR(64) DEFAULT NULL,
  occurrences INT UNSIGNED NOT NULL DEFAULT 1,
  status ENUM('open','resolved','ignored') NOT NULL DEFAULT 'open',
  first_seen_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_by INT UNSIGNED DEFAULT NULL,
  resolved_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_app_log_fingerprint (fingerprint, status, last_seen_at),
  KEY idx_app_log_tenant (tenant_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Papéis e permissões. Preço de plano e comissão ficam zerados até a definição comercial.
INSERT INTO plans (code, name, modules_json) VALUES
 ('completo', 'Completo', '["pedidos","cardapio","entrega","cupons","promocoes","avaliacoes","clientes","relatorios","financeiro","balcao"]');

INSERT INTO access_roles (tenant_id, slug, name, scope, description) VALUES
 (NULL, 'dono', 'Administrador', 'tenant', 'Todas as lojas da empresa'),
 (NULL, 'gerente', 'Gerente', 'store', 'Gestão completa de uma loja'),
 (NULL, 'atendente', 'Atendente', 'store', 'Pedidos, clientes e avaliações'),
 (NULL, 'cozinha', 'Cozinha', 'store', 'Preparo dos pedidos');

INSERT INTO access_permissions (slug, module, name, is_sensitive) VALUES
 ('store.panel.view', 'core', 'Entrar no painel da loja', 0),
 ('store.orders.view', 'pedidos', 'Ver pedidos', 0),
 ('store.orders.manage', 'pedidos', 'Confirmar, recusar e avançar pedidos', 0),
 ('store.menu.manage', 'cardapio', 'Alterar o cardápio', 0),
 ('store.finance.view', 'financeiro', 'Ver financeiro e relatórios', 1),
 ('store.customers.view', 'clientes', 'Ver clientes', 1),
 ('store.reviews.manage', 'avaliacoes', 'Ver e responder avaliações', 0),
 ('store.marketing.manage', 'cupons', 'Criar cupons e promoções', 0),
 ('store.settings.manage', 'core', 'Alterar dados, horários e área de entrega', 0),
 ('security.team.manage', 'core', 'Gerenciar a equipe', 1);

INSERT INTO access_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM access_roles r JOIN access_permissions p
WHERE r.tenant_id IS NULL AND (
  r.slug IN ('dono', 'gerente') OR
  (r.slug = 'atendente' AND p.slug IN ('store.panel.view','store.orders.view','store.orders.manage','store.customers.view','store.reviews.manage')) OR
  (r.slug = 'cozinha' AND p.slug IN ('store.panel.view','store.orders.view','store.orders.manage'))
);
