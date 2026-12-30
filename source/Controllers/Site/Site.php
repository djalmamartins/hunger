<?php

declare(strict_types=1);

namespace Source\Controllers\Site;

use Source\Catalog\Cities;
use Source\Catalog\Stores;
use Source\Controllers\Base;
use Source\Core\Connect;
use Source\Delivery\Issues;
use Source\Models\Auth;
use Source\Orders\Checkout;
use Source\Orders\CustomerOrders;
use Source\Orders\OrderError;
use Source\Orders\Status;
use Source\Platform\Modules;
use Source\Services\Accounts;
use Source\Support\ValidationError;

/** Site e conta do cliente (www.). */
final class Site extends Base
{
    private Stores $stores;

    public function __construct($router = null)
    {
        parent::__construct($router);
        $this->stores = new Stores();
    }

    protected function theme(): string
    {
        return 'site/hunger/v1';
    }

    protected function shared(): array
    {
        return ['favorites' => $this->favorites()];
    }

    /** @return list<int> */
    private function favorites(): array
    {
        if ($this->user === null) {
            return [];
        }
        $stmt = Connect::getInstance()->prepare('SELECT store_id FROM favorites WHERE user_id = :u');
        $stmt->execute(['u' => $this->user->id]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    private function signedIn(string $after): bool
    {
        if ($this->user !== null) {
            return true;
        }
        $_SESSION['afterLogin'] = $after;
        redirect('/entrar');
        return false;
    }

    public function home(array $data): void
    {
        $db = Connect::getInstance();
        $settings = $db->query("SELECT name, value FROM site_settings")->fetchAll(\PDO::FETCH_KEY_PAIR);
        $real = $db->query("SELECT (SELECT COUNT(*) FROM stores WHERE status = 'active') AS stores, (SELECT ROUND(AVG(rating), 1) FROM reviews) AS rating, (SELECT ROUND(AVG(eta_min)) FROM delivery_areas WHERE active = 1) AS eta")->fetch();
        $this->render('home', [
            'title' => 'Delivery do seu jeito', 'current' => 'inicio', 'overlay' => true,
            'cuisines' => $this->stores->cuisines(), 'featured' => $this->stores->list(['featured' => true], 6),
            'testimonials' => $db->query('SELECT * FROM testimonials WHERE active = 1 ORDER BY id LIMIT 3')->fetchAll(),
            'maxOff' => $this->stores->bestDiscount(),
            // Sem valor definido no CMS, vale o número real do banco.
            'stats' => [
                [$settings['stat_stores'] ?? (string)$real->stores, 'restaurantes'],
                [$settings['stat_rating'] ?? ($real->rating !== null ? str_replace('.', ',', (string)$real->rating) : '—'), 'avaliação média'],
                [$settings['stat_time'] ?? ($real->eta !== null ? $real->eta . ' min' : '—'), 'tempo médio'],
            ],
        ]);
    }

    public function restaurants(array $data): void
    {
        $this->listing('Restaurantes', 'restaurantes', 'restaurant');
    }

    public function markets(array $data): void
    {
        $this->listing('Mercados', 'mercados', 'market');
    }

    private function listing(string $title, string $current, string $kind): void
    {
        $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
        $cuisine = (string)($_GET['categoria'] ?? '');
        // Busca e categoria olham restaurantes e mercados juntos.
        $this->render('stores', ['title' => $title, 'current' => $current, 'q' => $q, 'cuisine' => $cuisine, 'cuisines' => $this->stores->cuisines(),
            'stores' => $this->stores->list(['q' => $q, 'cuisine' => $cuisine, 'kind' => $q !== '' || $cuisine !== '' ? '' : $kind])]);
    }

    public function promotions(array $data): void
    {
        $this->render('promotions', ['title' => 'Promoções', 'current' => 'promocoes', 'products' => $this->stores->promotions()]);
    }

    public function store(array $data): void
    {
        $store = $this->stores->bySlug((string)$data['slug']);
        if ($store === null) {
            $this->render('message', ['title' => 'Loja não encontrada', 'text' => 'Ela pode ter mudado de endereço ou saído do Hunger.'], 404);
            return;
        }
        $this->render('store', ['title' => $store->name, 'current' => $store->kind === 'market' ? 'mercados' : 'restaurantes', 'store' => $store, 'menu' => $this->stores->menu((int)$store->id),
            'hours' => $this->stores->hours((int)$store->id), 'areas' => $this->stores->areas((int)$store->id), 'reviews' => $this->stores->reviews((int)$store->id)]);
    }

    /** Prévia do total (JSON). Não grava nada. */
    public function quote(array $data): void
    {
        $input = json_decode((string)file_get_contents('php://input'), true);
        $store = is_array($input) ? $this->stores->bySlug((string)($input['store'] ?? '')) : null;
        if ($store === null) {
            json_response(['error' => 'Loja não encontrada.'], 404);
            return;
        }
        try {
            self::sameCity($store, $input);
            $q = (new Checkout())->quote($store, (array)($input['items'] ?? []), (string)($input['type'] ?? 'delivery'), (string)($input['district'] ?? ''), (string)($input['coupon'] ?? ''));
            json_response(['subtotal' => $q['subtotal'], 'fee' => $q['fee'], 'discount' => $q['discount'], 'total' => $q['total'], 'eta' => $q['eta_min'] . '–' . $q['eta_max'] . ' min']);
        } catch (OrderError | ValidationError $e) {
            json_response(['error' => $e->getMessage()], 422);
        }
    }

    private static function sameCity(object $store, array $in): void
    {
        if (($in['type'] ?? '') !== 'delivery') {
            return;
        }
        if (trim((string)($in['city'] ?? '')) === '') {
            throw new ValidationError('Informe o CEP para calcular a entrega.');
        }
        Cities::requireDelivery($store, (string)$in['city'], (string)($in['state'] ?? ''));
    }

    public function checkout(array $data): void
    {
        if ($this->signedIn('/finalizar')) {
            $this->checkoutPage([], null);
        }
    }

    private function checkoutPage(array $old, ?string $error, int $status = 200): void
    {
        $stmt = Connect::getInstance()->prepare('SELECT * FROM customer_addresses WHERE user_id = :u ORDER BY id DESC');
        $stmt->execute(['u' => $this->user->id]);
        $phone = Connect::getInstance()->prepare('SELECT phone FROM users WHERE id = :u');
        $phone->execute(['u' => $this->user->id]);
        $this->render('checkout', ['title' => 'Finalizar pedido', 'old' => $old, 'error' => $error, 'addresses' => $stmt->fetchAll(), 'phone' => (string)$phone->fetchColumn()], $status);
    }

    public function placeOrder(array $data): void
    {
        if (!$this->signedIn('/finalizar') || !$this->checked($data, '/finalizar')) {
            return;
        }
        $cart = json_decode((string)($data['cart'] ?? ''), true);
        $store = is_array($cart) ? $this->stores->bySlug((string)($cart['store'] ?? '')) : null;
        if ($store === null) {
            $this->checkoutPage($data, 'Seu carrinho está vazio.', 422);
            return;
        }
        try {
            self::sameCity($store, $data);
            $uuid = (new Checkout())->place($store, ['items' => (array)($cart['items'] ?? [])] + $data, $this->user->id);
            if (!empty($data['save_address']) && ($data['type'] ?? '') === 'delivery') {
                $this->saveAddress($data);
            }
            redirect('/pedido/' . $uuid . '?novo=1');
        } catch (OrderError | ValidationError $e) {
            $this->checkoutPage($data, $e->getMessage(), 422);
        }
    }

    private function saveAddress(array $d): void
    {
        $cut = static fn(string $k, int $n): string => mb_substr(trim((string)($d[$k] ?? '')), 0, $n);
        if ($cut('street', 160) === '' || $cut('address_number', 20) === '' || $cut('district', 80) === '' || $cut('city', 80) === '' || !preg_match('/^[A-Za-z]{2}$/', $cut('state', 2))) {
            throw new ValidationError('Preencha rua, número, bairro, cidade e estado.');
        }
        $city = (new Cities())->require($cut('city', 80), $cut('state', 2));
        Connect::getInstance()->prepare('INSERT INTO customer_addresses (user_id, label, street, number, complement, district, city, state, zipcode, at_door) VALUES (:u, :l, :s, :n, :c, :d, :ci, :st, :z, :ad)')
            ->execute(['u' => $this->user->id, 'l' => $cut('label', 40) ?: 'Casa', 's' => $cut('street', 160), 'n' => $cut('address_number', 20), 'c' => $cut('complement', 80) ?: null,
                'd' => $cut('district', 80), 'ci' => $city->city, 'st' => $city->state, 'z' => strlen(digits($d['zipcode'] ?? '')) === 8 ? digits($d['zipcode']) : null, 'ad' => (int)!empty($d['at_door'])]);
    }

    public function orders(array $data): void
    {
        if ($this->signedIn('/pedidos')) {
            $this->render('orders', ['title' => 'Meus pedidos', 'current' => 'pedidos', 'orders' => (new CustomerOrders($this->user->id))->list()]);
        }
    }

    public function order(array $data): void
    {
        if (!$this->signedIn('/pedidos')) {
            return;
        }
        $order = (new CustomerOrders($this->user->id))->find((string)$data['id']);
        if ($order === null) {
            $this->render('message', ['title' => 'Pedido não encontrado', 'text' => 'Confira a lista em Meus pedidos.'], 404);
            return;
        }
        $arrival = (new Issues(Connect::getInstance()))->arrival($order);
        $this->render('order', ['title' => 'Pedido #' . $order->number, 'current' => 'pedidos', 'order' => $order, 'arrival' => $arrival, 'mark' => self::arrivalMark($arrival), 'fresh' => isset($_GET['novo'])]);
    }

    public function orderStatus(array $data): void
    {
        $order = $this->user ? (new CustomerOrders($this->user->id))->find((string)$data['id']) : null;
        $order === null ? json_response(['error' => 'Pedido não encontrado.'], 404) : json_response(['status' => $order->status, 'courier' => $order->courier_name, 'arrival' => self::arrivalMark((new Issues(Connect::getInstance()))->arrival($order))]);
    }

    /** Muda quando o entregador chega ou avisa um problema: a página só recarrega quando este valor é outro. */
    private static function arrivalMark(?object $arrival): string
    {
        return $arrival === null ? '' : md5(json_encode($arrival));
    }

    /** "Estou descendo" */
    public function coming(array $data): void
    {
        $back = '/pedido/' . (string)$data['id'];
        if (!$this->signedIn('/pedidos') || !$this->checked($data, $back)) {
            return;
        }
        $order = (new CustomerOrders($this->user->id))->find((string)$data['id']);
        try {
            (new Issues(Connect::getInstance()))->coming($order ?? throw new OrderError('Pedido não encontrado.'));
            $this->say('success', 'Avisamos o entregador que você está indo.');
        } catch (OrderError $e) {
            $this->say('warning', $e->getMessage());
        }
        redirect($back);
    }

    public function review(array $data): void
    {
        $back = '/pedido/' . (string)$data['id'];
        if (!$this->signedIn('/pedidos') || !$this->checked($data, $back)) {
            return;
        }
        try {
            (new CustomerOrders($this->user->id))->review((string)$data['id'], (int)($data['rating'] ?? 0), (string)($data['comment'] ?? ''));
            $this->say('success', 'Obrigado pela avaliação!');
        } catch (OrderError $e) {
            $this->say('warning', $e->getMessage());
        }
        redirect($back);
    }

    public function favoritesPage(array $data): void
    {
        if ($this->signedIn('/favoritos')) {
            $this->render('favorites', ['title' => 'Favoritos', 'current' => 'favoritos', 'stores' => $this->stores->list(['favorites_of' => $this->user->id])]);
        }
    }

    public function toggleFavorite(array $data): void
    {
        if ($this->user === null || !csrf_verify($data)) {
            json_response(['error' => 'Entre na sua conta para salvar favoritos.'], 401);
            return;
        }
        $db = Connect::getInstance();
        $bind = ['u' => $this->user->id, 's' => (int)($data['store'] ?? 0)];
        $del = $db->prepare('DELETE FROM favorites WHERE user_id = :u AND store_id = :s');
        $del->execute($bind);
        if ($del->rowCount() === 0) {
            $db->prepare("INSERT INTO favorites (user_id, store_id) SELECT :u, id FROM stores WHERE id = :s AND status = 'active'")->execute($bind);
        }
        json_response(['favorite' => $del->rowCount() === 0]);
    }

    public function profile(array $data): void
    {
        if (!$this->signedIn('/perfil')) {
            return;
        }
        $stmt = Connect::getInstance()->prepare('SELECT * FROM customer_addresses WHERE user_id = :u ORDER BY id DESC');
        $stmt->execute(['u' => $this->user->id]);
        $this->render('profile', ['title' => 'Meu perfil', 'current' => 'perfil', 'addresses' => $stmt->fetchAll()]);
    }

    public function addAddress(array $data): void
    {
        if (!$this->signedIn('/perfil') || !$this->checked($data, '/perfil')) {
            return;
        }
        try {
            if (!empty($data['remove'])) {
                Connect::getInstance()->prepare('DELETE FROM customer_addresses WHERE id = :i AND user_id = :u')->execute(['i' => (int)$data['remove'], 'u' => $this->user->id]);
                $this->say('success', 'Endereço removido.');
            } else {
                $this->saveAddress($data);
                $this->say('success', 'Endereço salvo.');
            }
        } catch (ValidationError $e) {
            $this->say('warning', $e->getMessage());
        }
        redirect('/perfil');
    }

    public function registerForm(array $data): void
    {
        $this->user !== null ? redirect('/') : $this->render('register', ['title' => 'Criar minha conta', 'old' => []]);
    }

    public function register(array $data): void
    {
        $fail = fn(string $text, int $status) => $this->render('register', ['title' => 'Criar minha conta', 'old' => $data, 'error' => $text], $status);
        if (!csrf_verify($data)) {
            $fail('A página expirou. Tente de novo.', 419);
            return;
        }
        if (request_limit('site.register', 5, 600)) {
            $fail('Muitos cadastros seguidos. Aguarde alguns minutos.', 429);
            return;
        }
        if (empty($data['terms'])) {
            $fail('Para criar a conta é preciso aceitar os termos de uso.', 422);
            return;
        }
        try {
            Auth::loginAs(Accounts::create((string)($data['name'] ?? ''), (string)($data['email'] ?? ''), (string)($data['phone'] ?? ''), (string)($data['password'] ?? '')));
            $after = ($_SESSION['afterLogin'] ?? '') === '/finalizar' ? '/finalizar' : '/';
            unset($_SESSION['afterLogin']);
            redirect($after);
        } catch (ValidationError $e) {
            $fail($e->getMessage(), 422);
        }
    }

    /** Páginas de texto e formulários de interesse. */
    public function page(array $data): void
    {
        $pages = ['sobre' => 'Sobre o Hunger', 'hunger-mais' => 'Hunger+',
            'termos' => 'Termos de uso', 'privacidade' => 'Política de privacidade', 'ajuda' => 'Central de ajuda'];
        $slug = (string)($data['slug'] ?? '');
        if ($slug === 'sobre') {
            $this->render('about', ['title' => $pages[$slug], 'current' => $slug, 'pitch' => true, 'styles' => ['about'],
                'description' => 'O Hunger é o delivery que junta quem pede, quem prepara e quem entrega, a partir de Conselheiro Lafaiete, Minas Gerais.']);
            return;
        }
        isset($pages[$slug]) ? $this->render('page', ['title' => $pages[$slug], 'current' => $slug, 'slug' => $slug])
            : $this->render('message', ['title' => 'Página não encontrada', 'text' => 'O endereço pode ter mudado.'], 404);
    }

    /** Convite para entregadores. */
    public function couriers(array $data): void
    {
        $this->render('couriers', ['title' => 'Seja entregador', 'current' => 'entregadores', 'pitch' => true,
            'description' => 'Entregue pelo Hunger em Conselheiro Lafaiete, de moto, bike ou carro. O valor que aparece na corrida é seu, sem comissão do Hunger.']);
    }

    /** Convite para lojas. Planos e taxas saem do CMS, para a página nunca prometer outro preço. */
    public function partners(array $data): void
    {
        $plans = Connect::getInstance()->query('SELECT name, description, commission_percent, monthly_price, modules_json FROM plans WHERE active = 1 ORDER BY monthly_price, id')->fetchAll();
        $this->render('partners', ['title' => 'Venda pelo Hunger', 'current' => 'parceiros', 'pitch' => true,
            'description' => 'Venda pelo Hunger em Conselheiro Lafaiete. Veja os planos e faça a conta de quanto a sua loja recebe em cada pedido.',
            'plans' => array_map(static fn(object $p): array => ['name' => $p->name, 'description' => (string)$p->description, 'rate' => cents($p->commission_percent),
                'monthly' => cents($p->monthly_price), 'modules' => Modules::fromJson($p->modules_json)], $plans)]);
    }

    public function lead(array $data): void
    {
        $kinds = ['store' => '/parceiros', 'courier' => '/entregadores', 'newsletter' => '/', 'plus' => '/hunger-mais'];
        $kind = (string)($data['kind'] ?? '');
        $back = $kinds[$kind] ?? '/';
        if (!isset($kinds[$kind]) || !$this->checked($data, $back)) {
            return;
        }
        $email = mb_strtolower(trim((string)($data['email'] ?? '')));
        if (!is_email($email) || mb_strlen($email) > 160 || request_limit('site.lead', 6, 600)) {
            $this->say('warning', 'Confira o e-mail e tente de novo.');
        } else {
            if (is_array($data['detail'] ?? null)) {
                $data['detail'] = implode(' · ', array_filter(array_map('trim', array_filter($data['detail'], 'is_string'))));
            }
            $cut = static fn(string $k, int $n): ?string => mb_substr(trim((string)($data[$k] ?? '')), 0, $n) ?: null;
            Connect::getInstance()->prepare('INSERT IGNORE INTO leads (kind, name, email, phone, detail) VALUES (:k, :n, :e, :p, :d)')
                ->execute(['k' => $kind, 'n' => $cut('name', 160), 'e' => $email, 'p' => substr(digits($data['phone'] ?? ''), 0, 11) ?: null, 'd' => $cut('detail', 255)]);
            $this->say('success', 'Recebemos o seu contato. Obrigado!');
        }
        redirect($back);
    }
}
