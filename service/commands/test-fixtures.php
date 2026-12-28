<?php

/** Dados mínimos dos testes: duas empresas, para provar que uma não enxerga a outra. Só roda no banco de testes. */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if (CONF_APP_ENV !== 'testing') {
    fwrite(STDERR, "Só no ambiente de testes.\n");
    exit(1);
}
$db = Source\Core\Connect::getInstance();
foreach (['a', 'b'] as $i => $k) {
    $id = $i + 1;
    $db->exec("INSERT INTO tenants (id, uuid, slug, legal_name, trade_name, plan_id, status) VALUES ({$id}, UUID(), 'empresa-{$k}', 'Empresa {$k}', 'Empresa {$k}', 1, 'active')");
    $db->exec("INSERT INTO stores (id, uuid, tenant_id, slug, name, city, state, min_order) VALUES ({$id}, UUID(), {$id}, 'loja-{$k}', 'Loja {$k}', 'Lafaiete', 'MG', 20)");
    for ($w = 0; $w < 7; $w++) {
        $db->exec("INSERT INTO store_hours (tenant_id, store_id, weekday, opens, closes) VALUES ({$id}, {$id}, {$w}, '00:00', '00:00')");
    }
    $db->exec("INSERT INTO delivery_areas (tenant_id, store_id, district, district_key, fee, eta_min, eta_max) VALUES ({$id}, {$id}, 'Centro', 'centro', 6, 30, 40)");
    $db->exec("INSERT INTO menu_categories (id, tenant_id, store_id, name) VALUES ({$id}, {$id}, {$id}, 'Lanches')");
    $db->exec("INSERT INTO products (id, uuid, tenant_id, store_id, category_id, name, price, promo_price) VALUES ({$id}, '0000000{$id}-0000-4000-8000-000000000000', {$id}, {$id}, {$id}, 'Lanche {$k}', 30, " . ($k === 'a' ? '25' : 'NULL') . ')');
    $db->exec("INSERT INTO option_groups (id, tenant_id, store_id, product_id, name) VALUES ({$id}, {$id}, {$id}, {$id}, 'Adicionais')");
    $db->exec("INSERT INTO product_options (id, tenant_id, store_id, product_id, group_id, name, price) VALUES ({$id}, {$id}, {$id}, {$id}, {$id}, 'Bacon', 5)");
    $db->exec("INSERT INTO coupons (tenant_id, store_id, code, type, value, max_uses) VALUES ({$id}, {$id}, 'DEZ', 'percent', 10, 1)");
}
$user = static fn(int $id, string $name): int => $db->exec("INSERT INTO users (id, uuid, name, email, password, status) VALUES ({$id}, UUID(), '{$name}', 'u{$id}@teste.lab', 'x', 'active')");
foreach ([1 => 'Dono A', 2 => 'Dono B', 3 => 'Cozinha A', 4 => 'Entregador 1', 5 => 'Entregador 2', 6 => 'Cliente'] as $id => $name) {
    $user($id, $name);
}
$db->exec("INSERT INTO memberships (user_id, tenant_id, store_id, role_id) SELECT 1, 1, NULL, id FROM access_roles WHERE slug = 'dono'");
$db->exec("INSERT INTO memberships (user_id, tenant_id, store_id, role_id) SELECT 2, 2, NULL, id FROM access_roles WHERE slug = 'dono'");
$db->exec("INSERT INTO memberships (user_id, tenant_id, store_id, role_id) SELECT 3, 1, 1, id FROM access_roles WHERE slug = 'cozinha'");
$db->exec("INSERT INTO couriers (id, user_id, city, status, is_online) VALUES (1, 4, 'Lafaiete', 'approved', 1), (2, 5, 'Lafaiete', 'approved', 1)");
