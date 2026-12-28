<?php

declare(strict_types=1);

namespace Source\Controllers\Painel;

use Source\Catalog\StoreAdmin;
use Source\Catalog\Stores;
use Source\Controllers\Base;
use Source\Core\Connect;
use Source\Delivery\StoreTeam;
use Source\Models\User;
use Source\Orders\Checkout;
use Source\Orders\Metrics;
use Source\Orders\OrderError;
use Source\Orders\Orders;
use Source\Platform\Modules;
use Source\Support\Access;
use Source\Support\ValidationError;
use Source\Tenancy\TenantContext;

/** Painel da loja (painel.). Toda ação confere vínculo, permissão e módulo no servidor. */
final class Painel extends Base
{
    /** id => [rótulo, ícone, rota, permissão, módulo] */
    public const MENU = [
        'inicio' => ['Início', 'home', '/', 'store.panel.view', null],
        'pedidos' => ['Pedidos', 'orders', '/pedidos', 'store.orders.view', 'pedidos'],
        'cardapio' => ['Cardápio', 'menu-book', '/cardapio', 'store.menu.manage', 'cardapio'],
        'financeiro' => ['Financeiro', 'money', '/financeiro', 'store.finance.view', 'financeiro'],
        'clientes' => ['Clientes', 'users', '/clientes', 'store.customers.view', 'clientes'],
        'avaliacoes' => ['Avaliações', 'star', '/avaliacoes', 'store.reviews.manage', 'avaliacoes'],
        'promocoes' => ['Promoções', 'megaphone', '/promocoes', 'store.marketing.manage', 'promocoes'],
        'cupons' => ['Cupons', 'ticket', '/cupons', 'store.marketing.manage', 'cupons'],
        'horarios' => ['Horários', 'clock', '/horarios', 'store.settings.manage', null],
        'area' => ['Área de entrega', 'area', '/area-de-entrega', 'store.settings.manage', 'entrega'],
        'entregadores' => ['Entregadores', 'moto', '/entregadores', 'store.settings.manage', null],
        'relatorios' => ['Relatórios', 'chart', '/relatorios', 'store.finance.view', 'relatorios'],
        'equipe' => ['Equipe', 'team', '/equipe', 'security.team.manage', null],
        'configuracoes' => ['Configurações', 'settings', '/configuracoes', 'store.settings.manage', null],
    ];

    private StoreAdmin $admin;

    protected function theme(): string
    {
        return 'erp/painel/v1';
    }

    protected function refusal(User $user): ?string
    {
        return TenantContext::membershipsFor($user->id) === [] ? 'Esta conta não tem acesso a nenhuma loja.' : null;
    }

    /** Porta de toda tela: login, loja, permissão e módulo. false = a resposta já foi enviada. */
    private function open(string $section, ?string $permission = null): bool
    {
        if ($this->user === null) {
            redirect('/entrar');
            return false;
        }
        TenantContext::boot($this->user);
        if (TenantContext::storeId() === null) {
            http_response_code(403);
            echo $this->view->render('pages/login', ['title' => 'Sem loja', 'email' => '', 'user' => null, 'error' => 'Sua conta não tem loja ativa. Fale com quem administra a empresa.']);
            return false;
        }
        $this->admin = new StoreAdmin();
        [, , , $view, $module] = self::MENU[$section];
        $allowed = Access::can($permission ?? $view, $this->user);
        if (!$allowed || !$this->hasModule($module)) {
            $this->render('denied', ['title' => 'Acesso negado', 'current' => $section, 'module' => $allowed ? self::MENU[$section][0] : null], 403);
            return false;
        }
        return true;
    }

    private function hasModule(?string $module): bool
    {
        return $module === null || (new Modules())->enabled($module, TenantContext::requireTenant());
    }

    protected function shared(): array
    {
        if ($this->user === null || TenantContext::storeId() === null) {
            return [];
        }
        $menu = array_filter(self::MENU, fn(array $m): bool => Access::can($m[3], $this->user) && $this->hasModule($m[4]));
        $store = $this->admin->store();
        $within = (new Stores())->withinHours((int)$store->id);
        return ['menu' => $menu, 'store' => $store, 'open' => !(int)$store->is_paused && $within, 'within' => $within, 'stores' => $this->admin->options(),
            'counts' => (new Orders())->counts(), 'role' => TenantContext::roleName($this->user), 'canSettings' => Access::can('store.settings.manage', $this->user)];
    }

    /** Executa um formulário: confere CSRF e permissão, mostra o resultado e volta. */
    private function act(array $data, string $section, string $back, callable $do, string $ok, ?string $permission = null): void
    {
        if (!$this->open($section, $permission) || !$this->checked($data, $back)) {
            return;
        }
        try {
            $do();
            $this->say('success', $ok);
        } catch (ValidationError | OrderError $e) {
            $this->say('warning', $e->getMessage());
        }
        redirect($back);
    }

    public function dashboard(array $data): void
    {
        if (!$this->open('inicio')) {
            return;
        }
        $m = new Metrics();
        $finance = Access::can('store.finance.view', $this->user);
        $this->render('dashboard', ['title' => 'Início', 'current' => 'inicio', 'finance' => $finance, 'today' => $m->today(), 'hours' => $finance ? $m->salesByHour() : [],
            'top' => $m->topProducts(), 'reviews' => $this->hasModule('avaliacoes') ? $this->admin->reviews(5) : null, 'recent' => Access::can('store.orders.view', $this->user) ? (new Orders())->recent() : []]);
    }

    public function orders(array $data): void
    {
        if (!$this->open('pedidos')) {
            return;
        }
        $repo = new Orders();
        $type = (string)($_GET['tipo'] ?? '');
        $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
        $board = $repo->board($type, $q);
        $wanted = (string)($_GET['aberto'] ?? '');
        $selected = $wanted === 'nenhum' ? null : $repo->find($wanted !== '' ? $wanted : (string)($this->firstNew($board)->uuid ?? ''));
        $vars = ['title' => 'Pedidos', 'current' => 'pedidos', 'board' => $board, 'selected' => $selected, 'type' => $type, 'q' => $q, 'stamp' => $repo->stamp(),
            'canManage' => Access::can('store.orders.manage', $this->user), 'canCounter' => $this->hasModule('balcao')];
        $vars['returning'] = $repo->returning();
        $vars['refunds'] = $repo->refunds();
        $vars['team'] = $vars['canManage'] && (new StoreTeam())->members() !== [];
        $vars['codes'] = $vars['canManage'] ? $repo->codes(array_filter([...$board, $selected])) : [];
        $this->render('orders', $vars);
    }

    /** Ao abrir o quadro, os detalhes mostram o pedido que espera resposta há mais tempo. */
    private function firstNew(array $board): ?object
    {
        foreach ($board as $order) {
            if ($order->status === 'new') {
                return $order;
            }
        }
        return $board[0] ?? null;
    }

    /** O painel pergunta a cada 5 segundos; só recarrega quando o valor muda. */
    public function ordersStamp(array $data): void
    {
        if ($this->user === null) {
            json_response(['error' => 'login'], 401);
            return;
        }
        TenantContext::boot($this->user);
        if (TenantContext::storeId() === null || !Access::can('store.orders.view', $this->user)) {
            json_response(['error' => 'forbidden'], 403);
            return;
        }
        $repo = new Orders();
        json_response(['stamp' => $repo->stamp(), 'new' => $repo->counts()['new']]);
    }

    public function orderHistory(array $data): void
    {
        if ($this->open('pedidos')) {
            $this->render('orders-history', ['title' => 'Pedidos encerrados', 'current' => 'pedidos', 'orders' => (new Orders())->history()]);
        }
    }

    public function moveOrder(array $data): void
    {
        $id = (string)$data['id'];
        $to = (string)($data['to'] ?? '');
        $this->act($data, 'pedidos', '/pedidos' . ($to === 'cancelled' || $to === 'completed' ? '' : '?aberto=' . rawurlencode($id)),
            fn() => (new Orders())->move($id, $to, $this->user->id, (string)($data['reason'] ?? '')), 'Pedido atualizado.', 'store.orders.manage');
    }

    /** A loja conferiu o código que ouviu, ou liberou sem código com o motivo. */
    public function handoff(array $data): void
    {
        $id = (string)$data['id'];
        $this->act($data, 'pedidos', '/pedidos?aberto=' . rawurlencode($id), function () use ($id, $data): void {
            $reason = ($data['do'] ?? '') === 'without' ? (string)($data['reason'] ?? '') : '';
            if (($data['do'] ?? '') === 'without' && trim($reason) === '') {
                throw new OrderError('Conte por que o pedido foi liberado sem o código.');
            }
            (new Orders())->handoff($id, $this->user->id, (string)($data['code'] ?? ''), $reason, (string)($data['payment_method'] ?? '') ?: null);
        }, 'Pedido liberado.', 'store.orders.manage');
    }

    /** Problema na entrega: a loja encerra, decide se o pedido volta e confirma a volta. */
    public function deliveryIssue(array $data): void
    {
        $id = (string)$data['id'];
        $do = (string)($data['do'] ?? '');
        $this->act($data, 'pedidos', '/pedidos' . ($do === 'close' ? '?aberto=nenhum' : ''), fn() => (new Orders())->issue($id, $do, $this->user->id),
            match ($do) { 'close' => 'Entrega encerrada. Diga se o pedido volta para a loja.', 'return' => 'O entregador vai trazer o pedido de volta.', 'received' => 'Volta confirmada.', default => 'O entregador foi avisado de que não precisa voltar.' }, 'store.orders.manage');
    }

    /** Pix pelo aplicativo: a loja confere a conta dela e diz se caiu ou se já devolveu. */
    public function orderPix(array $data): void
    {
        $id = (string)$data['id'];
        $do = (string)($data['do'] ?? '');
        $this->act($data, 'pedidos', '/pedidos?aberto=' . rawurlencode($id), fn() => (new Orders())->pix($id, $do, $this->user->id),
            match ($do) { 'missing' => 'O cliente foi avisado de que o Pix não foi encontrado.', 'refunded' => 'Devolução registrada. O cliente foi avisado.', default => 'Pix confirmado.' }, 'store.orders.manage');
    }

    public function callCourier(array $data): void
    {
        $id = (string)$data['id'];
        $pool = ($data['pool'] ?? '') === 'store' ? 'store' : 'hunger';
        $this->act($data, 'pedidos', '/pedidos?aberto=' . rawurlencode($id), fn() => (new Orders())->callCourier($id, $pool), $pool === 'store' ? 'Chamamos a sua equipe.' : 'Chamamos os entregadores do Hunger.', 'store.orders.manage');
    }

    public function printOrder(array $data): void
    {
        if ($this->open('pedidos')) {
            $order = (new Orders())->find((string)$data['id']);
            $order === null ? redirect('/pedidos') : $this->render('order-print', ['title' => 'Pedido #' . $order->number, 'order' => $order]);
        }
    }

    public function newOrder(array $data): void
    {
        if ($this->open('pedidos', 'store.orders.manage') && $this->hasModule('balcao')) {
            $this->render('order-new', ['title' => 'Novo pedido', 'current' => 'pedidos', 'categories' => (new Stores())->menu((int)TenantContext::storeId())]);
        }
    }

    public function createOrder(array $data): void
    {
        $this->act($data, 'pedidos', '/pedidos', function () use ($data): void {
            if (!$this->hasModule('balcao')) {
                throw new OrderError('O módulo de balcão não está ligado para esta empresa.');
            }
            $items = [];
            foreach ((array)($data['qty'] ?? []) as $uuid => $qty) {
                if ((int)$qty > 0) {
                    $items[] = ['id' => (string)$uuid, 'qty' => (int)$qty];
                }
            }
            $store = $this->admin->store();
            $store->open = true;
            (new Checkout())->place($store, ['type' => 'counter', 'items' => $items, 'customer_name' => $data['customer_name'] ?? '', 'customer_phone' => $data['customer_phone'] ?? '',
                'payment_method' => $data['payment_method'] ?? '', 'notes' => $data['notes'] ?? ''], null, 'painel');
        }, 'Pedido de balcão criado.', 'store.orders.manage');
    }

    public function menu(array $data): void
    {
        if ($this->open('cardapio')) {
            $this->render('menu', ['title' => 'Cardápio', 'current' => 'cardapio', 'categories' => $this->admin->menu(), 'promos' => $this->admin->hasPromos(), 'rate' => $this->admin->commission()]);
        }
    }

    public function productForm(array $data): void
    {
        if (!$this->open('cardapio')) {
            return;
        }
        $id = (string)($data['id'] ?? '');
        $product = $id !== '' ? $this->admin->product($id) : null;
        if ($id !== '' && $product === null) {
            redirect('/cardapio');
            return;
        }
        $this->render('product', ['title' => $product ? 'Editar produto' : 'Novo produto', 'current' => 'cardapio', 'product' => $product, 'categories' => $this->admin->menu(), 'promos' => $this->admin->hasPromos(), 'rate' => $this->admin->commission()]);
    }

    public function saveProduct(array $data): void
    {
        $id = (string)($data['id'] ?? '') ?: null;
        $this->act($data, 'cardapio', '/cardapio', fn() => $this->admin->saveProduct($id, $data, $_FILES['image'] ?? null), 'Produto salvo.');
    }

    public function menuAct(array $data): void
    {
        [$do, $id] = [(string)($data['do'] ?? ''), (string)($data['item'] ?? '')];
        $this->act($data, 'cardapio', '/cardapio', fn() => match ($do) {
            'add-category' => $this->admin->addCategory($data),
            'remove-category' => $this->admin->removeCategory((int)$id),
            'toggle' => $this->admin->toggleProduct($id),
            'remove' => $this->admin->removeProduct($id),
            default => throw new ValidationError('Ação desconhecida.'),
        }, 'Cardápio atualizado.');
    }

    private function days(): int
    {
        $days = (int)($_GET['dias'] ?? 30);
        return in_array($days, [7, 30, 90], true) ? $days : 30;
    }

    public function finance(array $data): void
    {
        if ($this->open('financeiro')) {
            $this->render('finance', ['title' => 'Financeiro', 'current' => 'financeiro', 'days' => $this->days(), 'r' => (new Metrics())->period($this->days()),
                'share' => (new Metrics())->share($this->days(), $this->admin->commission()), 'pix' => (new Metrics())->pix($this->days(), $this->admin->commission())]);
        }
    }

    public function reports(array $data): void
    {
        if ($this->open('relatorios')) {
            $this->render('reports', ['title' => 'Relatórios', 'current' => 'relatorios', 'days' => $this->days(), 'r' => (new Metrics())->period($this->days()), 'top' => (new Metrics())->topProducts($this->days(), 10)]);
        }
    }

    public function customers(array $data): void
    {
        if ($this->open('clientes')) {
            $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
            $this->render('customers', ['title' => 'Clientes', 'current' => 'clientes', 'q' => $q, 'customers' => (new Metrics())->customers($q)]);
        }
    }

    public function reviews(array $data): void
    {
        if ($this->open('avaliacoes')) {
            $this->render('reviews', ['title' => 'Avaliações', 'current' => 'avaliacoes', 'reviews' => $this->admin->reviews()]);
        }
    }

    public function replyReview(array $data): void
    {
        $this->act($data, 'avaliacoes', '/avaliacoes', fn() => $this->admin->reply((int)($data['review'] ?? 0), (string)($data['reply'] ?? '')), 'Resposta publicada.');
    }

    public function promotions(array $data): void
    {
        if ($this->open('promocoes')) {
            $this->render('promotions', ['title' => 'Promoções', 'current' => 'promocoes', 'categories' => $this->admin->menu(), 'rate' => $this->admin->commission()]);
        }
    }

    public function savePromotion(array $data): void
    {
        $this->act($data, 'promocoes', '/promocoes', fn() => $this->admin->setPromo((string)($data['item'] ?? ''), empty($data['clear']) ? ((string)($data['promo'] ?? '') ?: 'x') : ''), 'Promoção atualizada.');
    }

    public function coupons(array $data): void
    {
        if ($this->open('cupons')) {
            $this->render('coupons', ['title' => 'Cupons', 'current' => 'cupons', 'coupons' => $this->admin->coupons()]);
        }
    }

    public function saveCoupon(array $data): void
    {
        $this->act($data, 'cupons', '/cupons', fn() => isset($data['toggle']) ? $this->admin->toggleCoupon((int)$data['toggle']) : $this->admin->addCoupon($data), 'Cupons atualizados.');
    }

    public function hours(array $data): void
    {
        if ($this->open('horarios')) {
            $this->render('hours', ['title' => 'Horários', 'current' => 'horarios', 'hours' => $this->admin->hours()]);
        }
    }

    public function saveHours(array $data): void
    {
        $this->act($data, 'horarios', '/horarios', fn() => $this->admin->saveHours($data), 'Horários salvos.');
    }

    public function areas(array $data): void
    {
        if ($this->open('area')) {
            $this->render('areas', ['title' => 'Área de entrega', 'current' => 'area', 'areas' => $this->admin->areas()]);
        }
    }

    public function saveArea(array $data): void
    {
        $this->act($data, 'area', '/area-de-entrega', fn() => isset($data['toggle']) ? $this->admin->toggleArea((int)$data['toggle']) : $this->admin->saveArea($data), 'Área de entrega atualizada.');
    }

    /** Equipe de entrega da loja. O código do convite aparece uma vez, logo depois de criado. */
    public function couriers(array $data): void
    {
        if ($this->open('entregadores')) {
            $team = new StoreTeam();
            $invite = $_SESSION['courier_invite'] ?? null;
            unset($_SESSION['courier_invite']);
            $this->render('couriers', ['title' => 'Entregadores', 'current' => 'entregadores', 'own' => $team->ownDelivery(), 'members' => $team->members(), 'invites' => $team->invites(),
                'invite' => $invite !== null && $invite['store'] === TenantContext::storeId() ? $invite : null]);
        }
    }

    public function saveCouriers(array $data): void
    {
        [$ok, $do] = match (true) {
            isset($data['own']) => [$data['own'] === '1' ? 'Pronto. Os pedidos de entrega vão chamar a sua equipe.' : 'Desligado. Você escolhe quem chamar em cada pedido.', fn(StoreTeam $t) => $t->setOwnDelivery($data['own'] === '1')],
            isset($data['remove']) => ['Entregador fora da equipe.', fn(StoreTeam $t) => $t->remove((int)$data['remove'])],
            isset($data['cancel']) => ['Convite cancelado.', fn(StoreTeam $t) => $t->cancelInvite((int)$data['cancel'])],
            default => ['Convite criado. Passe o código para o entregador.', function (StoreTeam $t) use ($data): void {
                $name = trim((string)($data['name'] ?? ''));
                $_SESSION['courier_invite'] = ['code' => $t->invite($name, $this->user->id), 'name' => $name, 'store' => TenantContext::storeId()];
            }],
        };
        $this->act($data, 'entregadores', '/entregadores', fn() => $do(new StoreTeam()), $ok);
    }

    public function team(array $data): void
    {
        if ($this->open('equipe')) {
            $roles = Connect::getInstance()->query("SELECT slug, name, description FROM access_roles WHERE tenant_id IS NULL AND scope = 'store' ORDER BY id")->fetchAll();
            $this->render('team', ['title' => 'Equipe', 'current' => 'equipe', 'team' => $this->admin->team(), 'roles' => $roles]);
        }
    }

    public function saveTeam(array $data): void
    {
        $this->act($data, 'equipe', '/equipe', fn() => isset($data['remove']) ? $this->admin->removeMember((int)$data['remove'], $this->user->id) : $this->admin->addMember($data), 'Equipe atualizada.');
    }

    public function settings(array $data): void
    {
        if ($this->open('configuracoes')) {
            $this->render('settings', ['title' => 'Configurações', 'current' => 'configuracoes', 'cuisines' => (new Stores())->cuisines()]);
        }
    }

    public function saveSettings(array $data): void
    {
        $this->act($data, 'configuracoes', '/configuracoes', fn() => $this->admin->saveStore($data, $_FILES), 'Dados da loja salvos.');
    }

    public function pause(array $data): void
    {
        $paused = !empty($data['paused']);
        $this->act($data, 'inicio', '/', fn() => $this->admin->setPaused($paused), $paused ? 'Loja pausada. Os clientes não conseguem pedir agora.' : 'Loja liberada para receber pedidos no horário programado.', 'store.settings.manage');
    }

    public function switchStore(array $data): void
    {
        if ($this->open('inicio') && $this->checked($data, '/')) {
            TenantContext::switchTo($this->user, null, (string)($data['store'] ?? ''));
            redirect('/');
        }
    }

    public function help(array $data): void
    {
        if ($this->open('inicio')) {
            $this->render('help', ['title' => 'Ajuda e suporte', 'current' => 'ajuda']);
        }
    }
}
