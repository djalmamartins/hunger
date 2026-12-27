-- Módulos: preço avulso de cada um e texto do plano. O catálogo (o que existe e funciona) fica no código, em Platform\Modules.
ALTER TABLE plans ADD COLUMN description VARCHAR(255) DEFAULT NULL AFTER name;

CREATE TABLE module_prices (
  module VARCHAR(40) NOT NULL,
  monthly_price DECIMAL(10,2) NOT NULL COMMENT 'cobrado por mês quando o módulo é incluído fora do plano',
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (module)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
