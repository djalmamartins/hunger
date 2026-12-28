<?php

declare(strict_types=1);

namespace Source\Controllers\Entregador;

use Source\Controllers\Base;
use Source\Core\Connect;
use Source\Delivery\CourierDesk;
use Source\Delivery\Issues;
use Source\Models\User;
use Source\Orders\OrderError;
use Source\Orders\Status;

/** Aplicativo do entregador (entregador.), instalável no celular. */
final class Entregador extends Base
{
    private CourierDesk $desk;

    protected function theme(): string
    {
        return 'app/entregador/v1';
    }

    protected function refusal(User $user): ?string
    {
        return CourierDesk::forUser($user->id) === null ? 'Esta conta não é de entregador.' : null;
    }

    private function open(): bool
    {
        $desk = $this->user ? CourierDesk::forUser($this->user->id) : null;
        if ($desk === null) {
            redirect('/entrar');
            return false;
        }
        $this->desk = $desk;
        return true;
    }

    private function show(string $page, string $title, string $current, array $data = []): void
    {
        $this->render($page, $data + ['title' => $title, 'current' => $current, 'courier' => $this->desk->courier, 'works' => $this->desk->canWork(), 'teams' => $this->desk->teams(), 'earnings' => $this->desk->earnings()]);
    }

    public function home(array $data): void
    {
        if (!$this->open()) {
            return;
        }
        $tab = in_array($_GET['aba'] ?? '', ['rota', 'concluidas'], true) ? $_GET['aba'] : 'novos';
        $new = $this->desk->available();
        $route = $this->desk->mine();
        $this->show('home', 'Pedidos', 'pedidos', ['tab' => $tab, 'stamp' => self::fingerprint($new, $route, self::goods($this->desk)), 'countNew' => count($new), 'countRoute' => count($route),
            'closed' => $tab === 'rota' ? $this->desk->closed() : [], 'support' => Issues::supportPhone(Connect::getInstance()), 'orders' => match ($tab) { 'rota' => $route, 'concluidas' => $this->desk->mine(true), default => $new }]);
    }

    public function stamp(array $data): void
    {
        if ($this->user === null || ($desk = CourierDesk::forUser($this->user->id)) === null) {
            json_response(['error' => 'login'], 401);
            return;
        }
        json_response(['stamp' => self::fingerprint($desk->available(), $desk->mine(), self::goods($desk))]);
    }

    /** @return array<string,?string> o que falta em cada entrega não concluída */
    private static function goods(CourierDesk $desk): array
    {
        return array_column(array_map(static fn(object $o): array => ['id' => $o->uuid, 'goods' => $o->failure->goods], $desk->closed()), 'goods', 'id');
    }

    private static function fingerprint(array $new, array $route, array $closed): string
    {
        return md5(implode(',', array_map(static fn(object $o): string => $o->uuid . $o->status . (isset($o->issue) ? json_encode([$o->issue->id, $o->issue->calls, $o->issue->coming_at, Issues::canClose($o->issue)]) : ''), [...$new, ...$route])) . json_encode($closed));
    }

    public function map(array $data): void
    {
        if ($this->open()) {
            $this->show('map', 'Mapa', 'mapa', ['orders' => $this->desk->mine()]);
        }
    }

    public function earnings(array $data): void
    {
        if ($this->open()) {
            $this->show('earnings', 'Ganhos', 'ganhos');
        }
    }

    public function profile(array $data): void
    {
        if ($this->open()) {
            $this->show('profile', 'Perfil', 'perfil');
        }
    }

    public function online(array $data): void
    {
        if ($this->open() && $this->checked($data, '/')) {
            $this->desk->setOnline(!empty($data['online']));
            redirect('/');
        }
    }

    public function act(array $data): void
    {
        if (!$this->open() || !$this->checked($data, '/')) {
            return;
        }
        $id = (string)$data['id'];
        try {
            switch ((string)($data['do'] ?? '')) {
                case 'accept':
                    $this->desk->accept($id);
                    $this->say('success', 'Corrida aceita. Vá até a loja para retirar.');
                    redirect('/?aba=rota');
                    return;
                case 'refuse':
                    $this->desk->refuse($id);
                    redirect('/');
                    return;
                case 'arrive':
                case 'issue':
                case 'call':
                case 'resolve':
                case 'close':
                case 'dismiss':
                    $this->desk->act($id, (string)$data['do'], (string)($data['reason'] ?? ''));
                    redirect('/?aba=rota');
                    return;
                case 'rate':
                    $this->desk->act($id, 'rate', (string)($data['reason'] ?? ''), (int)($data['rating'] ?? 0));
                    $this->say('success', 'Obrigado. Só a equipe Hunger vê esta nota.');
                    redirect('/?aba=concluidas');
                    return;
                default:
                    $to = $this->desk->advance($id, (string)($data['code'] ?? ''), (string)($data['payment_method'] ?? '') ?: null);
                    $left = $to === Status::DELIVERING;
                    $this->say('success', $left ? 'Saída marcada. Peça o código ao cliente na entrega.' : 'Entrega concluída. Bom trabalho!');
                    redirect($left ? '/?aba=rota' : '/?aba=concluidas');
            }
        } catch (OrderError $e) {
            $this->say('warning', $e->getMessage());
            redirect(match ($data['do'] ?? '') { 'accept', 'refuse' => '/', 'rate' => '/?aba=concluidas', default => '/?aba=rota' });
        }
    }
}
