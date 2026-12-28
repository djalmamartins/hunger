<?php

/**
 * Hunger — ponto de entrada único (raiz pública: public/). O código e os arquivos privados ficam fora dela.
 * Mesma ordem do Connect ERP e do Cartilha: logger → HTTPS → sessão → cabeçalhos → rotas do ambiente.
 */

declare(strict_types=1);

if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

ob_start();
require dirname(__DIR__) . '/vendor/autoload.php';

use Source\Core\Router;
use Source\Core\Session;
use Source\Support\Surface;

\Source\Support\ErrorDisplay::apply(CONF_APP_DEBUG);
\Source\Support\AppLogger::bootstrap();
\Source\Support\HttpsRedirect::handle();
$path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
// A API não usa sessão nem cookie: o login dela é por token.
if (!str_starts_with($path, '/api/')) {
    new Session();
}
\Source\Support\SecurityHeaders::send(is_local_host());

// Fotos enviadas pelas lojas: ficam fora da pasta pública e só saem com nome gerado pelo sistema.
if (preg_match('~^/assets/foto/([0-9a-f]{32}\.webp)$~', $path, $m)) {
    $file = CONF_ROOT . '/storage/uploads/' . $m[1];
    if (is_file($file)) {
        header('Content-Type: image/webp');
        header('Cache-Control: public, max-age=31536000, immutable');
        readfile($file);
        exit;
    }
}

$route = new Router(url(), ':');
$route->namespace('Source\Controllers\Api\V1');
$route->group('/api/v1');
$route->get('/health', 'Api:health');
$route->get('/stores', 'Api:stores');
$route->get('/stores/{slug}', 'Api:store');
$route->get('/cuisines', 'Api:cuisines');
$route->get('/promotions', 'Api:promotions');
$route->get('/cities', 'Api:cities');
$route->get('/zipcode/{zipcode}', 'Api:zipcode');
$route->post('/auth/register', 'Account:register');
$route->post('/auth/login', 'Account:login');
$route->post('/auth/two-factor', 'Account:twoFactor');
$route->post('/auth/logout', 'Account:logout');
$route->get('/me', 'Account:show');
$route->post('/me/close', 'Account:close');
$route->post('/quote', 'Customer:quote');
$route->get('/orders', 'Customer:orders');
$route->post('/orders', 'Customer:place');
$route->get('/orders/{id}', 'Customer:show');
$route->post('/orders/{id}/cancel', 'Customer:cancel');
$route->post('/orders/{id}/coming', 'Customer:coming');
$route->post('/orders/{id}/paid', 'Customer:paid');
$route->post('/orders/{id}/review', 'Customer:review');
$route->get('/addresses', 'Customer:addresses');
$route->post('/addresses', 'Customer:addAddress');
$route->post('/addresses/{id}', 'Customer:editAddress');
$route->post('/addresses/{id}/remove', 'Customer:removeAddress');
$route->get('/favorites', 'Customer:favorites');
$route->post('/favorites', 'Customer:favorite');
$route->get('/courier', 'Courier:show');
$route->post('/courier/signup', 'Courier:signup');
$route->post('/courier/documents/{kind}', 'Courier:document');
$route->post('/courier/submit', 'Courier:submit');
$route->post('/courier/online', 'Courier:online');
$route->post('/courier/other-stores', 'Courier:otherStores');
$route->post('/courier/teams', 'Courier:join');
$route->post('/courier/teams/{id}/leave', 'Courier:leave');
$route->post('/courier/position', 'Courier:position');
$route->post('/courier/directions', 'Courier:directions');
$route->get('/courier/rides', 'Courier:rides');
$route->get('/courier/rides/done', 'Courier:done');
$route->post('/courier/rides/{id}/{action}', 'Courier:act');
$route->group(null);

$login = static function (string $c) use ($route): void {
    $route->get('/entrar', "{$c}:loginForm");
    $route->post('/entrar', "{$c}:login");
    $route->get('/entrar/codigo', "{$c}:codeForm");
    $route->post('/entrar/codigo', "{$c}:code");
    $route->post('/sair', "{$c}:logout");
    $route->get('/acesso/{token}', "{$c}:accessForm");
    $route->post('/acesso/{token}', "{$c}:access");
};

switch (Surface::current()) {
    case Surface::PAINEL:
        $route->namespace('Source\Controllers\Painel');
        $login('Painel');
        $route->get('/cep/{zipcode}', 'Painel:zipcode');
        $route->get('/', 'Painel:dashboard');
        $route->get('/pedidos', 'Painel:orders');
        $route->get('/pedidos/situacao', 'Painel:ordersStamp');
        $route->get('/pedidos/encerrados', 'Painel:orderHistory');
        $route->get('/pedidos/novo', 'Painel:newOrder');
        $route->post('/pedidos/novo', 'Painel:createOrder');
        $route->get('/pedidos/{id}/imprimir', 'Painel:printOrder');
        $route->post('/pedidos/{id}/mover', 'Painel:moveOrder');
        $route->post('/pedidos/{id}/entregador', 'Painel:callCourier');
        $route->post('/pedidos/{id}/codigo', 'Painel:handoff');
        $route->post('/pedidos/{id}/problema', 'Painel:deliveryIssue');
        $route->post('/pedidos/{id}/pix', 'Painel:orderPix');
        $route->get('/cardapio', 'Painel:menu');
        $route->post('/cardapio', 'Painel:menuAct');
        $route->get('/cardapio/produto', 'Painel:productForm');
        $route->post('/cardapio/produto', 'Painel:saveProduct');
        $route->get('/cardapio/produto/{id}', 'Painel:productForm');
        $route->post('/cardapio/produto/{id}', 'Painel:saveProduct');
        $route->get('/financeiro', 'Painel:finance');
        $route->get('/relatorios', 'Painel:reports');
        $route->get('/clientes', 'Painel:customers');
        $route->get('/avaliacoes', 'Painel:reviews');
        $route->post('/avaliacoes', 'Painel:replyReview');
        $route->get('/promocoes', 'Painel:promotions');
        $route->post('/promocoes', 'Painel:savePromotion');
        $route->get('/cupons', 'Painel:coupons');
        $route->post('/cupons', 'Painel:saveCoupon');
        $route->get('/horarios', 'Painel:hours');
        $route->post('/horarios', 'Painel:saveHours');
        $route->get('/area-de-entrega', 'Painel:areas');
        $route->post('/area-de-entrega', 'Painel:saveArea');
        $route->get('/entregadores', 'Painel:couriers');
        $route->post('/entregadores', 'Painel:saveCouriers');
        $route->get('/equipe', 'Painel:team');
        $route->post('/equipe', 'Painel:saveTeam');
        $route->get('/configuracoes', 'Painel:settings');
        $route->post('/configuracoes', 'Painel:saveSettings');
        $route->post('/loja/pausar', 'Painel:pause');
        $route->post('/loja/trocar', 'Painel:switchStore');
        $route->get('/ajuda', 'Painel:help');
        break;

    case Surface::ENTREGADOR:
        $route->namespace('Source\Controllers\Entregador');
        $login('Entregador');
        $route->get('/', 'Entregador:home');
        $route->get('/situacao', 'Entregador:stamp');
        $route->get('/mapa', 'Entregador:map');
        $route->get('/ganhos', 'Entregador:earnings');
        $route->get('/perfil', 'Entregador:profile');
        $route->post('/disponivel', 'Entregador:online');
        $route->post('/corrida/{id}', 'Entregador:act');
        break;

    case Surface::CMS:
        $route->namespace('Source\Controllers\Cms');
        $login('Cms');
        $route->get('/cep/{zipcode}', 'Cms:zipcode');
        $route->get('/', 'Cms:dashboard');
        $route->get('/pedidos', 'OrdersDesk:index');
        $route->get('/pedidos/{id}', 'OrdersDesk:show');
        $route->post('/pedidos/{id}', 'OrdersDesk:update');
        $route->get('/problemas', 'IssuesDesk:index');
        $route->post('/problemas', 'IssuesDesk:savePhone');
        $route->get('/lojas', 'StoresDesk:index');
        $route->get('/lojas/nova', 'StoresDesk:create');
        $route->post('/lojas/nova', 'StoresDesk:store');
        $route->get('/lojas/{id}', 'StoresDesk:show');
        $route->post('/lojas/{id}', 'StoresDesk:act');
        $route->get('/lojas/{id}/dados', 'StoresDesk:settings');
        $route->post('/lojas/{id}/configuracoes', 'StoresDesk:saveSettings');
        $route->get('/lojas/{id}/horarios', 'StoresDesk:hours');
        $route->post('/lojas/{id}/horarios', 'StoresDesk:saveHours');
        $route->get('/lojas/{id}/area-de-entrega', 'StoresDesk:areas');
        $route->post('/lojas/{id}/area-de-entrega', 'StoresDesk:saveArea');
        $route->get('/lojas/{id}/cardapio', 'StoresDesk:menu');
        $route->post('/lojas/{id}/cardapio', 'StoresDesk:menuAct');
        $route->get('/lojas/{id}/cardapio/produto', 'StoresDesk:productForm');
        $route->post('/lojas/{id}/cardapio/produto', 'StoresDesk:saveProduct');
        $route->get('/lojas/{id}/cardapio/produto/{product}', 'StoresDesk:productForm');
        $route->post('/lojas/{id}/cardapio/produto/{product}', 'StoresDesk:saveProduct');
        $route->get('/lojas/{id}/equipe', 'StoresDesk:team');
        $route->post('/lojas/{id}/equipe', 'StoresDesk:saveTeam');
        $route->get('/empresas', 'Companies:index');
        $route->get('/empresas/{id}', 'Companies:show');
        $route->post('/empresas/{id}', 'Companies:save');
        $route->post('/empresas/{id}/situacao', 'Companies:status');
        $route->post('/empresas/{id}/modulos', 'Companies:modules');
        $route->get('/entregadores', 'Couriers:index');
        $route->get('/entregadores/{id}', 'Couriers:show');
        $route->post('/entregadores/{id}', 'Couriers:review');
        $route->get('/entregadores/{id}/documento/{kind}', 'Couriers:document');
        $route->get('/clientes', 'People:index');
        $route->post('/clientes', 'People:act');
        $route->get('/contatos', 'Cms:leads');
        $route->post('/contatos', 'Cms:saveLead');
        $route->get('/negocio', 'Cms:business');
        $route->post('/negocio', 'Cms:saveCost');
        $route->get('/modulos', 'Cms:modules');
        $route->post('/modulos', 'Cms:savePrices');
        $route->get('/planos', 'Cms:plans');
        $route->post('/planos', 'Cms:savePlan');
        $route->get('/categorias', 'Cms:cuisines');
        $route->post('/categorias', 'Cms:saveCuisine');
        $route->get('/site', 'Cms:site');
        $route->post('/site', 'Cms:saveSite');
        $route->post('/site/depoimentos', 'Cms:saveTestimonial');
        $route->get('/equipe', 'People:team');
        $route->post('/equipe', 'People:saveTeam');
        $route->get('/historico', 'Cms:audit');
        break;

    case Surface::API:
        break;

    default:
        $route->namespace('Source\Controllers\Site');
        $login('Site');
        $route->get('/cep/{zipcode}', 'Site:zipcode');
        $route->get('/', 'Site:home');
        $route->get('/restaurantes', 'Site:restaurants');
        $route->get('/mercados', 'Site:markets');
        $route->get('/promocoes', 'Site:promotions');
        $route->get('/loja/{slug}', 'Site:store');
        $route->post('/cotacao', 'Site:quote');
        $route->get('/finalizar', 'Site:checkout');
        $route->post('/finalizar', 'Site:placeOrder');
        $route->get('/pedidos', 'Site:orders');
        $route->get('/pedido/{id}', 'Site:order');
        $route->get('/pedido/{id}/situacao', 'Site:orderStatus');
        $route->post('/pedido/{id}/avaliar', 'Site:review');
        $route->post('/pedido/{id}/descendo', 'Site:coming');
        $route->get('/favoritos', 'Site:favoritesPage');
        $route->post('/favoritos', 'Site:toggleFavorite');
        $route->get('/perfil', 'Site:profile');
        $route->post('/perfil', 'Site:addAddress');
        $route->get('/cadastro', 'Site:registerForm');
        $route->post('/cadastro', 'Site:register');
        $route->post('/contato', 'Site:lead');
        $route->get('/entregadores', 'Site:couriers');
        $route->get('/{slug}', 'Site:page');
        break;
}

$route->dispatch();

if ($route->error()) {
    $status = (int)$route->error();
    if (str_starts_with($path, '/api/') || Surface::current() === Surface::API) {
        json_response(['error' => ['code' => $status === 500 ? 'server_error' : 'not_found', 'message' => $status === 500 ? 'Erro interno.' : 'Recurso não encontrado.']], $status);
    } else {
        ob_clean();
        http_response_code($status);
        $home = Surface::current() === Surface::SITE ? '/' : '/entrar';
        [$title, $text] = $status === 500 ? ['Algo deu errado por aqui', 'O erro foi registrado. Tente de novo em instantes.'] : ['Página não encontrada', 'O endereço pode ter mudado.'];
        require CONF_ROOT . '/container/shared/error.php';
    }
}

ob_end_flush();
