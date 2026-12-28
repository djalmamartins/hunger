<?php

/**
 * Dados fictícios para o laboratório: as lojas do desenho original, com cardápio, pedidos, avaliações e contas de cada ambiente.
 *   php service/commands/lab-seed.php
 * Só roda fora de produção e em banco sem empresas. As senhas são sorteadas e ficam em storage/private/lab-credentials.txt.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Source\Core\Connect;
use Source\Orders\Checkout;
use Source\Services\Accounts;

if (CONF_APP_ENV === 'production') {
    fwrite(STDERR, "Este comando não roda em produção.\n");
    exit(1);
}
$db = Connect::getInstance();
if ((int)$db->query('SELECT COUNT(*) FROM tenants')->fetchColumn() > 0) {
    fwrite(STDERR, "O banco já tem empresas. Nada foi alterado.\n");
    exit(1);
}
mt_srand(2024); // mesma demonstração em toda máquina

$insert = static function (string $table, array $row) use ($db): int {
    $cols = array_keys($row);
    $db->prepare("INSERT INTO {$table} (" . implode(',', $cols) . ') VALUES (:' . implode(',:', $cols) . ')')->execute($row);
    return (int)$db->lastInsertId();
};
$uuid = static fn(): string => (string)$db->query('SELECT UUID()')->fetchColumn();
$passwords = [];
$account = static function (string $label, string $name, string $email, string $phone = '') use (&$passwords): object {
    $password = 'Hg-' . bin2hex(random_bytes(5)) . '7';
    $passwords[] = str_pad($label, 34) . str_pad($email, 32) . $password;
    return Accounts::create($name, $email, $phone, $password);
};

$cuisines = $db->query('SELECT slug, id FROM cuisines')->fetchAll(PDO::FETCH_KEY_PAIR);
$plan = (int)$db->query("SELECT id FROM plans WHERE code = 'completo'")->fetchColumn();
$roles = $db->query('SELECT slug, id FROM access_roles WHERE tenant_id IS NULL')->fetchAll(PDO::FETCH_KEY_PAIR);
$img = static fn(string $n): string => 'img/pratos/' . $n . '.webp';

// nome, categoria, foto, nota, tempo, faixa de preço, tipo, cardápio
$stores = [
    ['Burger House', 'hamburguer', 'burger-house', 4.8, 30, 40, 2, 'restaurant', [
        'Mais pedidos' => [['Smash Burger', 'Pão brioche, 2 carnes, cheddar, bacon e molho especial', 32.90, 'smash'], ['X-Bacon', 'Carne 180g, queijo, bacon crocante, alface e tomate', 34.90, 'x-bacon'], ['Cheddar Lovers', 'Carne 180g, cheddar cremoso e cebola caramelizada', 36.90, 'cheddar'], ['Chicken Crispy', 'Frango crocante, queijo, alface e maionese da casa', 31.90, 'chicken'], ['X-Salada', 'Carne 150g, queijo, alface, tomate e maionese', 28.90, 'burger-house']],
        'Acompanhamentos' => [['Batata Média', 'Batata frita crocante', 12.90, 'batata'], ['Batata Grande', 'Porção para dividir', 18.90, 'batata']],
        'Bebidas' => [['Coca-Cola 350ml', 'Lata', 7.10, 'coca'], ['Guaraná 350ml', 'Lata', 6.50, null], ['Água 500ml', 'Sem gás', 4.00, null]]]],
    ['Esobor da Massa', 'massas', 'massa', 4.7, 25, 35, 2, 'restaurant', ['Massas' => [['Espaguete ao sugo', 'Molho de tomate e manjericão', 34.90, 'massa'], ['Penne à bolonhesa', 'Carne moída e parmesão', 38.90, 'massa']]]],
    ['Sushi Time', 'japonesa', 'sushi', 4.9, 30, 45, 3, 'restaurant', ['Combinados' => [['Combo Especial', '20 peças variadas', 69.90, 'sushi-prime'], ['Combo Salmão', '12 peças de salmão', 54.90, 'sushi']]]],
    ['Natural Fit', 'saudavel', 'natural', 4.6, 30, 45, 2, 'restaurant', ['Bowls e saladas' => [['Bowl da casa', 'Arroz integral, frango, abacate e legumes', 33.90, 'bowl'], ['Salada Caesar', 'Alface, frango, croutons e parmesão', 29.90, 'natural']]]],
    ['Doce Vida', 'doces', 'doce', 4.6, 20, 30, 2, 'restaurant', ['Doces' => [['Fatia de bolo', 'Chocolate com morango', 16.90, 'doce']]]],
    ['Café Urbano', 'cafe', 'cafe', 4.7, 15, 25, 1, 'restaurant', ['Cafés' => [['Cappuccino', 'Café, leite vaporizado e cacau', 12.90, 'cafe'], ['Café coado', '200 ml', 7.90, 'cafe']]]],
    ['Pizza Bella', 'pizza', 'pizza', 4.7, 35, 50, 2, 'restaurant', ['Pizzas' => [['Margherita', 'Molho, muçarela e manjericão', 49.90, 'pizza'], ['Calabresa', 'Calabresa, cebola e azeitona', 52.90, 'pizza']]]],
    ['Mercado Bom Preço', 'mercado', null, 4.5, 30, 50, 1, 'market', ['Hortifruti' => [['Banana prata 1 kg', 'Preço por quilo', 6.99, null], ['Tomate 1 kg', 'Preço por quilo', 8.49, null]], 'Mercearia' => [['Arroz 5 kg', 'Tipo 1', 27.90, null], ['Café torrado 500 g', 'Moído', 18.90, null]]]],
];
$people = ['Mariana Alves', 'Diego Santos', 'Larissa Melo', 'Felipe Rocha', 'Patrícia Gomes', 'Rafael Lima', 'Camila Souza', 'Bruno Almeida', 'Aline Martins', 'Tiago Ferreira'];
$said = ['Comida incrível! Chegou super rápido.', 'Melhor da região!', 'Muito bom, só poderia ser um pouco mais rápido.', 'Sempre uma ótima experiência!', 'Qualidade e sabor impecáveis. Recomendo!', 'Chegou quentinho.', 'Pedido certinho.', 'Muito gostoso.', 'Voltarei a pedir.', 'Atendimento excelente.'];
$starred = [2, 6, 8, 5, 7]; // posições que levam nota 4, até a média do desenho

$order = static function (object $s, array $items, array $o) use ($insert, $uuid, $db): int {
    $subtotal = array_sum(array_map(static fn(array $i): int => cents($i[0]->price) * $i[1], $items));
    $fee = $o['type'] === 'delivery' ? 600 : 0;
    $s->number++;
    $at = $o['at'];
    unset($o['at']);
    $flow = ['confirmed' => 2, 'preparing' => 4, 'ready' => 20, 'delivering' => 26, 'completed' => 42];
    $stamps = [];
    foreach ($flow as $status => $minutes) {
        if (array_search($status, array_keys($flow), true) <= array_search($o['status'], array_keys($flow), true) && $o['status'] !== 'new') {
            $stamps[$status . '_at'] = date('Y-m-d H:i:s', min(time(), $at + $minutes * 60));
        }
    }
    $address = $o['type'] === 'delivery' ? ['street' => 'Rua das Flores', 'address_number' => (string)mt_rand(20, 900), 'district' => 'Centro', 'city' => $s->city, 'state' => $s->state] : [];
    $id = $insert('orders', $o + $stamps + $address + ['uuid' => $uuid(), 'tenant_id' => $s->tenant_id, 'store_id' => $s->id, 'number' => $s->number, 'subtotal' => decimal($subtotal), 'delivery_fee' => decimal($fee), 'courier_fee' => decimal($fee),
        'total' => decimal($subtotal + $fee), 'payment_method' => ['pix', 'card', 'cash'][mt_rand(0, 2)], 'payment_status' => $o['status'] === 'completed' ? 'paid' : 'pending', 'created_at' => date('Y-m-d H:i:s', $at)]);
    foreach ($items as [$p, $q]) {
        $insert('order_items', ['tenant_id' => $s->tenant_id, 'store_id' => $s->id, 'order_id' => $id, 'product_id' => $p->id, 'name' => $p->name, 'image' => $p->image, 'quantity' => $q, 'unit_price' => $p->price, 'total' => decimal(cents($p->price) * $q)]);
    }
    $insert('order_events', ['order_id' => $id, 'status' => 'new', 'created_at' => date('Y-m-d H:i:s', $at)]);
    foreach ($stamps as $k => $when) {
        $insert('order_events', ['order_id' => $id, 'status' => substr($k, 0, -3), 'created_at' => $when]);
    }
    return $id;
};

$db->beginTransaction();
$made = [];
foreach ($stores as $n => [$name, $cuisine, $photo, $rating, $min, $max, $level, $kind, $menu]) {
    $slug = str_slug($name);
    $tenant = $insert('tenants', ['uuid' => $uuid(), 'slug' => $slug, 'legal_name' => $name . ' (demonstração)', 'trade_name' => $name, 'plan_id' => $plan, 'status' => 'active']);
    $image = $photo ? $img($photo) : 'img/banner-mercado.webp';
    $s = (object)['tenant_id' => $tenant, 'number' => $n === 0 ? 2000 : 100, 'city' => 'Conselheiro Lafaiete', 'state' => 'MG'];
    $s->id = $insert('stores', ['uuid' => $uuid(), 'tenant_id' => $tenant, 'slug' => $slug, 'name' => $name, 'phone' => '3100000000', 'kind' => $kind, 'cuisine_id' => $cuisines[$cuisine], 'logo' => $image, 'cover' => $image, 'price_level' => $level,
        'prep_minutes' => $min - 10, 'is_featured' => (int)($n < 6), 'street' => 'Rua das Flores', 'number' => (string)(123 + $n), 'district' => 'Centro', 'city' => $s->city, 'state' => $s->state]);
    $base = ['tenant_id' => $tenant, 'store_id' => $s->id];
    for ($w = 0; $w < 7; $w++) {
        $insert('store_hours', $base + ['weekday' => $w, 'opens' => '00:00', 'closes' => '00:00']); // sempre aberta, para testar a qualquer hora
    }
    foreach ([['Centro', 6], ['São Sebastião', 8], ['Campo Alegre', 9]] as [$district, $fee]) {
        $insert('delivery_areas', $base + ['district' => $district, 'district_key' => Checkout::districtKey($district), 'fee' => $fee, 'eta_min' => $min, 'eta_max' => $max]);
    }
    $products = [];
    foreach (array_keys($menu) as $pos => $category) {
        $cat = $insert('menu_categories', $base + ['name' => $category, 'position' => $pos + 1]);
        foreach ($menu[$category] as $i => [$pname, $desc, $price, $pic]) {
            $row = ['uuid' => $uuid(), 'category_id' => $cat, 'name' => $pname, 'description' => $desc, 'price' => decimal(cents($price)), 'image' => $pic ? $img($pic) : null, 'position' => $i];
            $products[$pname] = (object)($row + ['id' => $insert('products', $base + $row)]);
        }
    }
    $fours = (int)round((5 - $rating) * 10);
    foreach ($people as $i => $person) {
        $id = $order($s, [[array_values($products)[$i % count($products)], 1]], ['type' => 'delivery', 'status' => 'completed', 'customer_name' => $person, 'customer_phone' => '3190000' . str_pad((string)$i, 4, '0', STR_PAD_LEFT), 'at' => time() - 86400 * (9 - $i) - 7200 * 5]);
        $ago = [0, 60, 180, 300, 360, 1500, 3000, 6000, 9000, 12000][$i];
        $insert('reviews', $base + ['order_id' => $id, 'rating' => in_array($i, array_slice($starred, 0, $fours), true) ? 4 : 5, 'comment' => $said[$i], 'created_at' => date('Y-m-d H:i:s', time() - $ago * 60)]);
    }
    $s->products = $products;
    $made[$n] = $s;
}

// Burger House: movimento de 14 dias e o quadro do desenho.
$bh = $made[0];
$p = $bh->products;
$db->prepare('UPDATE products SET promo_price = 27.90 WHERE id = ?')->execute([$p['Cheddar Lovers']->id]);
$db->prepare('UPDATE products SET promo_price = 14.90 WHERE id = ?')->execute([$p['Batata Grande']->id]);
// Escolhas: adicionais livres nos lanches, pizza meio a meio e açaí com tamanho obrigatório.
$choices = static function (object $s, int $product, array $groups) use ($insert): void {
    foreach ($groups as $i => [$name, $min, $max, $pricing, $options]) {
        $base = ['tenant_id' => $s->tenant_id, 'store_id' => $s->id, 'product_id' => $product, 'position' => $i];
        $group = $insert('option_groups', $base + ['name' => $name, 'min_choices' => $min, 'max_choices' => $max, 'pricing' => $pricing]);
        foreach (array_keys($options) as $n => $option) {
            $insert('product_options', ['position' => $n] + $base + ['group_id' => $group, 'name' => $option, 'price' => $options[$option]]);
        }
    }
};
$extra = static function (object $s, string $name, string $description, string $image) use ($insert, $uuid, $db): int {
    $category = (int)$db->query('SELECT MIN(id) FROM menu_categories WHERE store_id = ' . (int)$s->id)->fetchColumn();
    return $insert('products', ['uuid' => $uuid(), 'tenant_id' => $s->tenant_id, 'store_id' => $s->id, 'category_id' => $category, 'name' => $name, 'description' => $description, 'price' => 0, 'image' => $image, 'position' => 9]);
};
foreach (['Smash Burger', 'X-Bacon', 'Cheddar Lovers'] as $burger) {
    $choices($bh, (int)$p[$burger]->id, [['Adicionais', 0, null, 'sum', ['Bacon extra' => 6, 'Cheddar extra' => 5, 'Sem cebola' => 0]]]);
}
$choices($made[6], $extra($made[6], 'Pizza grande', '8 fatias, inteira ou meio a meio', $img('pizza')), [
    ['Sabores', 1, 2, 'average', ['Margherita' => 49.90, 'Calabresa' => 52.90, 'Quatro queijos' => 59.90, 'Camarão' => 79.90]],
    ['Borda', 0, 1, 'sum', ['Catupiry' => 9, 'Cheddar' => 9]],
]);
$choices($made[4], $extra($made[4], 'Açaí', 'Monte do seu jeito', $img('doce')), [
    ['Tamanho', 1, 1, 'sum', ['300 ml' => 14.90, '500 ml' => 19.90, '700 ml' => 25.90]],
    ['Acompanhamentos', 0, 3, 'sum', ['Banana' => 0, 'Morango' => 0, 'Granola' => 0, 'Leite em pó' => 0, 'Leite condensado' => 0]],
    ['Extras', 0, null, 'sum', ['Creme de avelã' => 5, 'Paçoca' => 2]],
]);
$insert('coupons', ['tenant_id' => $bh->tenant_id, 'store_id' => $bh->id, 'code' => 'BEMVINDO10', 'type' => 'percent', 'value' => 10, 'min_order' => 30]);
$curve = [6 => 1, 2, 3, 5, 4, 6, 9, 11, 12, 9, 7, 8, 9, 12, 13, 10, 6];
for ($d = 13; $d >= 0; $d--) {
    foreach ($curve as $hour => $count) {
        $count = max(1, (int)round($count * ($d === 0 ? 1 : 0.9) * 0.7));
        for ($i = 0; $i < $count; $i++) {
            $at = strtotime(date('Y-m-d', strtotime("-{$d} days")) . sprintf(' %02d:%02d:00', $hour, mt_rand(0, 59)));
            if ($at > time() - 3000) {
                continue;
            }
            $main = [$p['Smash Burger'], $p['Smash Burger'], $p['Smash Burger'], $p['X-Bacon'], $p['X-Bacon'], $p['X-Salada'], $p['Chicken Crispy']][mt_rand(0, 6)];
            $items = [[$main, 1]];
            mt_rand(0, 1) && $items[] = [mt_rand(0, 2) ? $p['Batata Grande'] : $p['Batata Média'], 1];
            mt_rand(0, 3) || $items[] = [$p['Coca-Cola 350ml'], 1];
            $who = mt_rand(0, 9);
            $order($bh, $items, ['type' => mt_rand(0, 4) ? 'delivery' : 'pickup', 'status' => 'completed', 'customer_name' => $people[$who], 'customer_phone' => '319000000' . $who . '0', 'at' => $at]);
        }
    }
}
$bh->number = max($bh->number, 2838);
$board = [
    ['Henrique Souza', 'delivery', 'delivering', 32, ['X-Salada' => 1, 'Batata Média' => 1, 'Guaraná 350ml' => 1]], ['Patrícia Gomes', 'pickup', 'ready', 28, ['X-Salada' => 1, 'Água 500ml' => 1]],
    ['Tiago Ferreira', 'delivery', 'ready', 25, ['X-Bacon' => 1, 'Batata Grande' => 1, 'Coca-Cola 350ml' => 1]], ['Aline Martins', 'pickup', 'preparing', 20, ['Smash Burger' => 1, 'Batata Média' => 1]],
    ['Bruno Almeida', 'delivery', 'preparing', 18, ['Cheddar Lovers' => 1, 'Batata Grande' => 1, 'Coca-Cola 350ml' => 1]], ['Camila Souza', 'delivery', 'confirmed', 15, ['Chicken Crispy' => 1, 'Batata Média' => 1, 'Coca-Cola 350ml' => 1]],
    ['Rafael Lima', 'pickup', 'confirmed', 12, ['Smash Burger' => 2, 'Batata Grande' => 1]], ['Juliana Costa', 'delivery', 'confirmed', 8, ['X-Salada' => 1, 'Batata Grande' => 1, 'Guaraná 350ml' => 1]],
    ['Fernanda Lima', 'counter', 'new', 9, ['X-Salada' => 1]], ['Carlos Alberto', 'delivery', 'new', 7, ['X-Salada' => 1, 'Batata Grande' => 1, 'Guaraná 350ml' => 1]],
    ['Mariana Silva', 'pickup', 'new', 5, ['X-Bacon' => 2, 'Coca-Cola 350ml' => 1]], ['Lucas Pereira', 'delivery', 'new', 2, ['Smash Burger' => 1, 'Batata Média' => 1, 'Coca-Cola 350ml' => 1]],
];
foreach ($board as [$who, $type, $status, $ago, $items]) {
    $order($bh, array_map(static fn(string $k, int $q): array => [$p[$k], $q], array_keys($items), $items), ['type' => $type, 'status' => $status, 'customer_name' => $who, 'customer_phone' => '31900001234', 'at' => time() - $ago * 60,
        'notes' => $who === 'Lucas Pereira' ? 'Sem cebola, por favor. Obrigado! 🙏' : null, 'channel' => $type === 'counter' ? 'painel' : 'site']);
}
foreach ($made as $s) {
    $db->prepare('UPDATE stores SET last_order_number = ? WHERE id = ?')->execute([$s->number, $s->id]);
}
foreach ([['Juliana S.', 'Praticidade e ótimas opções! O Hunger facilitou muito minha rotina.', 'juliana'], ['Carlos M.', 'Comida sempre chega no tempo certo e bem quentinha. Recomendo demais!', 'carlos'], ['Fernanda L.', 'Além dos restaurantes, o mercado é incrível. Tudo em um só app!', 'fernanda']] as [$who, $text, $pic]) {
    $insert('testimonials', ['name' => $who, 'text' => $text, 'photo' => "img/pessoas/{$pic}.webp"]);
}
foreach (['stat_stores' => '+1.500', 'stat_rating' => '4,9', 'stat_time' => '25 min'] as $k => $v) {
    $insert('site_settings', ['name' => $k, 'value' => $v]);
}
$db->commit();

$admin = $account('CMS (cms.)', 'Equipe Hunger', 'equipe@hunger.lab');
$db->prepare('UPDATE users SET is_platform_admin = 1 WHERE id = ?')->execute([$admin->id]);
$owner = $account('Painel, administrador (painel.)', 'Bruno Ribeiro', 'bruno@hunger.lab');
$insert('memberships', ['user_id' => $owner->id, 'tenant_id' => $bh->tenant_id, 'role_id' => $roles['dono']]);
$cook = $account('Painel, cozinha (painel.)', 'Ana Cozinha', 'cozinha@hunger.lab');
$insert('memberships', ['user_id' => $cook->id, 'tenant_id' => $bh->tenant_id, 'store_id' => $bh->id, 'role_id' => $roles['cozinha']]);
$courier = $account('Entregador (entregador.)', 'Carlos Silva', 'carlos@hunger.lab', '31900005678');
$courierId = $insert('couriers', ['user_id' => $courier->id, 'city' => 'Conselheiro Lafaiete', 'status' => 'approved', 'is_online' => 1]);
$db->prepare("UPDATE orders SET courier_id = ? WHERE store_id = ? AND type = 'delivery' AND status IN ('completed','delivering') AND id % 9 = 0")->execute([$courierId, $bh->id]);
$db->prepare("UPDATE orders SET courier_id = ? WHERE store_id = ? AND status = 'delivering'")->execute([$courierId, $bh->id]);
$customer = $account('Cliente (www.)', 'Lucas Pereira', 'lucas@hunger.lab', '31900001234');
$insert('customer_addresses', ['user_id' => $customer->id, 'street' => 'Rua das Flores', 'number' => '123', 'district' => 'Centro', 'city' => 'Conselheiro Lafaiete', 'state' => 'MG']);

$file = CONF_ROOT . '/storage/private/lab-credentials.txt';
is_dir(dirname($file)) || mkdir(dirname($file), 0700, true);
file_put_contents($file, "Contas de demonstração do laboratório. Não usar em produção.\n\n" . implode("\n", $passwords) . "\n");
chmod($file, 0600);
echo "Demonstração criada: " . count($stores) . " lojas. Contas em storage/private/lab-credentials.txt\n";
