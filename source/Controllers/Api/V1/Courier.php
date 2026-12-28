<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Source\Api\ApiError;
use Source\Core\Connect;
use Source\Delivery\CourierDesk;
use Source\Delivery\CourierSignup;
use Source\Delivery\Directions;
use Source\Delivery\Issues;
use Source\Delivery\Membership;
use Source\Delivery\Tracking;
use Source\Models\User;
use Source\Orders\Status;
use Source\Support\ValidationError;

/** Aplicativo do entregador: inscrição, disponibilidade, corridas e ganhos. */
final class Courier extends Endpoint
{
    private function desk(): CourierDesk
    {
        $desk = CourierDesk::forUser($this->user()->id);
        return $desk !== null && $desk->canWork() ? $desk : throw new ApiError('courier_not_approved', 'Sua inscrição ainda não foi aprovada.', 403);
    }

    private static function profile(User $user): array
    {
        $signup = new CourierSignup($user->id);
        $c = $signup->courier();
        $desk = CourierDesk::forUser($user->id);
        $teams = array_map(static fn(object $s): array => ['id' => $s->uuid, 'name' => $s->name, 'logo' => $s->logo ? asset($s->logo) : null, 'city' => $s->city], $desk?->teams() ?? []);
        // Quem só entrou na equipe de uma loja tem registro, mas ainda não começou a inscrição.
        $status = $c === null || ($c->status === 'draft' && $c->document === null) ? 'none' : $c->status;
        $labels = static fn(array $m): array => array_map(static fn(string $k, string $v): array => ['key' => $k, 'label' => $v], array_keys($m), $m);
        return ['name' => $user->name, 'status' => $status, 'online' => (bool)($c->is_online ?? 0), 'note' => $c->review_note ?? null, 'can_work' => (bool)$desk?->canWork(), 'teams' => $teams, 'other_stores' => (bool)($c->other_stores ?? 1), 'cities' => $signup->cities(),
            'signup' => ['vehicle' => $c->vehicle ?? 'moto', 'city' => $c->city ?? null, 'document' => $c->document ?? null, 'birth_date' => $c->birth_date ?? null, 'plate' => $c->plate ?? null,
                'license_number' => $c->license_number ?? null, 'license_expires_on' => $c->license_expires_on ?? null, 'pix_key' => $c->pix_key ?? null],
            'documents' => $c ? array_keys($signup->documents((int)$c->id)) : [], 'missing' => $labels($signup->missing($c)), 'applied_at' => self::at($c->applied_at ?? null)];
    }

    private static function ride(object $o): array
    {
        $known = $o->street !== null;
        return ['id' => $o->uuid, 'number' => (int)$o->number, 'status' => $o->status, 'team' => $o->courier_pool === 'store', 'earning' => $o->courier_pool === 'store' ? null : cents($o->courier_fee), 'items' => self::items($o),
            'store' => ['name' => $o->store, 'logo' => $o->store_logo ? asset($o->store_logo) : null, 'phone' => $o->store_phone, 'address' => implode(', ', array_filter([$o->store_street, $o->store_number])), 'district' => $o->store_district, 'city' => $o->store_city, 'state' => $o->store_state, 'point' => Tracking::point($o->store_lat, $o->store_lng)],
            'offer_seconds' => $o->offer_seconds ?? null,
            // Nome, telefone e endereço só entre o aceite e a entrega (LGPD): CourierDesk já devolve sem eles fora disso.
            'customer' => ['name' => $o->customer_name, 'phone' => $o->customer_phone, 'address' => $known ? implode(', ', array_filter([$o->street, $o->address_number, $o->complement])) : null, 'district' => $o->district, 'point' => Tracking::point($o->lat, $o->lng)],
            'charge' => $known ? ['total' => cents($o->total), 'payment' => Status::PAYMENTS[$o->payment_method] ?? $o->payment_method, 'payment_method' => $o->payment_method, 'paid' => Status::prepaid($o), 'change_for' => $o->change_for !== null ? cents($o->change_for) : null] : null,
            'notes' => $known ? $o->notes : null, 'pickup_code' => $o->pickup_code ?? null, 'completed_at' => self::at($o->completed_at ?? $o->cancelled_at),
            'at_door' => (bool)$o->at_door, 'arrived_at' => self::at($o->arrived_at), 'customer_coming_at' => self::at($o->coming_at), 'issue_reasons' => $o->issue_reasons ?? [], 'issue' => isset($o->issue) ? self::issue($o->issue) : null,
            'result' => self::result($o), 'rate' => isset($o->rate_reasons) ? ['reasons' => $o->rate_reasons] : null,
            'receipt' => $o->status === Status::COMPLETED ? self::receipt($o) : null];
    }

    /** Dentro da corrida: em andamento leva o problema aberto; encerrada sem entregar, o resultado. */
    private static function issue(object $i): array
    {
        $r = Issues::REASONS[$i->reason];
        return ['reason' => $i->reason, 'label' => $r['label'], 'hint' => $r['hint'], 'message' => $r['message'], 'opened_at' => self::at($i->opened_at), 'wait_until' => self::at($i->wait_until),
            'calls' => (int)$i->calls, 'calls_needed' => $r['calls'], 'customer_coming_at' => self::at($i->coming_at), 'can_close' => Issues::canClose($i), 'waits_team' => !$r['wait']];
    }

    private static function result(object $o): ?array
    {
        $i = $o->failure ?? null;
        if ($i === null) {
            return null;
        }
        $team = $o->courier_pool === 'store';
        return ['label' => Issues::REASONS[$i->reason]['label'], 'earning' => $team ? null : cents($i->earning), 'goods' => $i->goods, 'return_fee' => $team || $i->goods === 'discard' ? null : cents($i->return_fee),
            'decide_until' => $i->goods === 'pending' ? self::at(date('Y-m-d H:i:s', strtotime($i->closed_at) + 60 * Issues::DECIDE_MINUTES)) : null];
    }

    /** Como a entrega terminou. `code` nulo com `released` falso é entrega anterior ao registro do código. */
    private static function receipt(object $o): array
    {
        return ['code' => $o->used_code, 'released' => $o->released ?? false, 'total' => cents($o->total), 'payment' => Status::RECEIVED[$o->received_method] ?? null];
    }

    public function show(array $data): void
    {
        $this->run(fn(): array => self::profile($this->user()));
    }

    public function signup(array $data): void
    {
        $this->run(function (array $in): array {
            $user = $this->user();
            (new CourierSignup($user->id))->save(array_map(static fn($v) => is_scalar($v) ? (string)$v : '', $in));
            return self::profile($user);
        });
    }

    public function document(array $data): void
    {
        $this->run(function () use ($data): array {
            $user = $this->user();
            $this->limit('courier.document', 30, 3600);
            (new CourierSignup($user->id))->addDocument((string)$data['kind'], $_FILES['file'] ?? []);
            return self::profile($user);
        });
    }

    public function submit(array $data): void
    {
        $this->run(function (): array {
            $user = $this->user();
            (new CourierSignup($user->id))->submit();
            return self::profile($user);
        });
    }

    public function online(array $data): void
    {
        $this->run(function (array $in): array {
            $on = !empty($in['online']);
            $this->desk()->setOnline($on);
            return ['online' => $on];
        });
    }

    /** Entra na equipe de uma loja com o código que ela passou. */
    public function join(array $data): void
    {
        $this->run(function (array $in): array {
            $user = $this->user();
            $this->limit('courier.join', 10, 900);
            $store = (new Membership(Connect::getInstance()))->join($user->id, self::str($in, 'code'));
            return ['store' => $store, 'profile' => self::profile($user)];
        });
    }

    public function leave(array $data): void
    {
        $this->run(function () use ($data): array {
            $desk = $this->desk();
            foreach ($desk->teams() as $store) {
                if ($store->uuid === (string)$data['id']) {
                    (new Membership(Connect::getInstance()))->leave((int)$store->id, (int)$desk->courier->id, true);
                    return self::profile($this->user());
                }
            }
            throw self::notFound('Você não está na equipe desta loja.');
        });
    }

    /** Da equipe de uma loja e aprovado pelo Hunger: escolhe se recebe corrida das outras lojas. */
    public function otherStores(array $data): void
    {
        $this->run(function (array $in): array {
            $this->desk()->setOtherStores(!empty($in['on']));
            return self::profile($this->user());
        });
    }

    /** Posição enviada pelo aplicativo enquanto o entregador está disponível ou com pedido a caminho. */
    public function position(array $data): void
    {
        $this->run(function (array $in): array {
            (new Tracking(Connect::getInstance()))->record((int)$this->desk()->courier->id, $in['lat'] ?? null, $in['lng'] ?? null, $in['accuracy'] ?? null);
            return ['shared' => true];
        });
    }

    /** Caminho pelas ruas até a próxima parada. As posições não são guardadas. */
    public function directions(array $data): void
    {
        $this->run(function (array $in): array {
            $this->desk();
            $this->limit('directions', 60, 300);
            $point = static fn(string $k): array => Tracking::point($in[$k]['lat'] ?? null, $in[$k]['lng'] ?? null) ?? throw new ValidationError('Posição inválida.');
            return Directions::between($point('from'), $point('to')) ?? throw new ApiError('directions_unavailable', 'Não consegui traçar o caminho agora.', 503);
        });
    }

    public function rides(array $data): void
    {
        $this->run(function (): array {
            $desk = $this->desk();
            return ['online' => (bool)$desk->courier->is_online, 'available' => array_map([self::class, 'ride'], $desk->available()), 'mine' => array_map([self::class, 'ride'], $desk->mine()),
                'closed' => array_map([self::class, 'ride'], $desk->closed()), 'support_phone' => Issues::supportPhone(Connect::getInstance()), 'earnings' => $desk->earnings()];
        });
    }

    public function done(array $data): void
    {
        $this->run(fn(): array => array_map([self::class, 'ride'], $this->desk()->mine(true)));
    }

    public function act(array $data): void
    {
        $this->run(function (array $in) use ($data): array {
            $desk = $this->desk();
            $id = (string)$data['id'];
            switch ((string)$data['action']) {
                case 'accept':
                    $desk->accept($id);
                    return ['status' => Status::READY];
                case 'refuse':
                    $desk->refuse($id);
                    return ['status' => 'refused'];
                case 'advance':
                    return ['status' => $desk->advance($id, self::str($in, 'code'), self::str($in, 'payment_method') ?: null)];
                case 'arrive':
                case 'issue':
                case 'call':
                case 'resolve':
                case 'close':
                case 'dismiss':
                case 'rate':
                    $desk->act($id, (string)$data['action'], self::str($in, 'reason'), (int)($in['rating'] ?? 0));
                    $ride = $data['action'] === 'dismiss' ? null : $desk->ride($id);
                    return ['status' => $ride->status ?? 'dismissed', 'ride' => $ride ? self::ride($ride) : null];
                default:
                    throw self::notFound('Ação desconhecida.');
            }
        });
    }
}
