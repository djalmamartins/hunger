<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Source\Api\ApiError;
use Source\Catalog\Choices;
use Source\Catalog\Cities;
use Source\Catalog\Stores;
use Source\Orders\Status;

/** Vitrine da API, sem login. Valores em centavos. Conta, pedidos e entregas ficam em Account, Customer e Courier. */
final class Api extends Endpoint
{
    public function health(array $data): void
    {
        \Source\Core\Connect::getInstance()->query('SELECT 1');
        json_response(['status' => 'ok', 'version' => app_version()]);
    }

    public function cities(array $data): void
    {
        json_response(['data' => array_map(static fn(object $c): array => ['city' => $c->city, 'state' => $c->state], (new Cities())->served())]);
    }

    /** Endereço do CEP e se a cidade é atendida. Rua e bairro vêm vazios quando o CEP é da cidade inteira. */
    public function zipcode(array $data): void
    {
        $this->run(function () use ($data): array {
            $this->limit('zipcode', 30, 600);
            $found = (new Cities())->address((string)$data['zipcode']) ?? throw new ApiError('zipcode_unavailable', 'A busca de CEP não respondeu agora.', 503);
            if (!$found['found']) {
                throw self::notFound('Não encontramos este CEP. Confira os números.');
            }
            return ['street' => $found['street'], 'district' => $found['district'], 'city' => $found['city'], 'state' => $found['state'], 'served' => $found['served']];
        });
    }

    public static function summary(object $s): array
    {
        return ['slug' => $s->slug, 'name' => $s->name, 'kind' => $s->kind, 'cuisine' => $s->cuisine, 'cuisine_slug' => $s->cuisine_slug, 'featured' => (bool)$s->is_featured, 'promos' => (int)$s->promos, 'open' => $s->open, 'rating' => $s->rating !== null ? (float)$s->rating : null,
            'reviews' => (int)$s->reviews, 'cover' => $s->cover ? asset($s->cover) : null, 'fee_from' => $s->fee_from !== null ? cents($s->fee_from) : null, 'free_over' => $s->free_over !== null ? cents($s->free_over) : null,
            'eta' => $s->eta_min !== null ? [(int)$s->eta_min, (int)$s->eta_max] : null, 'price_level' => (int)$s->price_level, 'delivery' => (bool)$s->delivers];
    }

    public function stores(array $data): void
    {
        $filter = ['q' => mb_substr((string)($_GET['q'] ?? ''), 0, 80), 'cuisine' => (string)($_GET['cuisine'] ?? ''), 'kind' => (string)($_GET['kind'] ?? '')];
        json_response(['data' => array_map([self::class, 'summary'], (new Stores())->list($filter))]);
    }

    public function store(array $data): void
    {
        $this->run(function () use ($data): array {
            $repo = new Stores();
            $s = $repo->bySlug((string)$data['slug']) ?? throw self::notFound('Loja não encontrada.');
            $id = (int)$s->id;
            $user = $this->optionalUser();
            return self::summary($s) + [
                'favorite' => $user !== null && in_array($s->slug, array_column($repo->list(['favorites_of' => $user->id]), 'slug'), true),
                'min_order' => cents($s->min_order), 'pickup' => (bool)$s->accepts_pickup, 'phone' => $s->phone, 'prep_minutes' => (int)$s->prep_minutes,
                'address' => ['street' => $s->street, 'number' => $s->number, 'district' => $s->district, 'city' => $s->city, 'state' => $s->state],
                'menu' => array_map(static fn(object $c): array => ['name' => $c->name, 'products' => array_map([self::class, 'product'], $c->products)], $repo->menu($id)),
                'areas' => array_map(static fn(object $a): array => ['district' => $a->district, 'fee' => cents($a->fee), 'free_over' => $a->free_over !== null ? cents($a->free_over) : null, 'eta' => [(int)$a->eta_min, (int)$a->eta_max]], $repo->areas($id)),
                'hours' => array_map(static fn(object $h): array => ['weekday' => (int)$h->weekday, 'opens' => substr($h->opens, 0, 5), 'closes' => substr($h->closes, 0, 5)], $repo->hours($id)),
                // Na avaliação aparece só o primeiro nome de quem comprou.
                'latest_reviews' => array_map(static fn(object $r): array => ['name' => explode(' ', $r->customer_name)[0], 'rating' => (int)$r->rating, 'comment' => $r->comment, 'reply' => $r->reply, 'at' => self::at($r->created_at)], $repo->reviews($id)),
                'payments' => array_map(static fn(string $k, string $v): array => ['key' => $k, 'label' => $v], array_keys(Status::PAYMENTS), Status::PAYMENTS),
            ];
        });
    }

    private static function product(object $p): array
    {
        $groups = Choices::present($p->groups);
        return ['id' => $p->uuid, 'name' => $p->name, 'description' => $p->description, 'price' => cents($p->price), 'promo_price' => $p->promo_price !== null ? cents($p->promo_price) : null, 'image' => $p->image ? asset($p->image) : null,
            // extra: o mínimo que as escolhas obrigatórias somam. options, sem grupo, é para versões antigas do aplicativo.
            'extra' => $p->extra, 'varies' => $p->varies, 'groups' => $groups, 'options' => array_merge(...array_column($groups, 'options'))];
    }

    public function cuisines(array $data): void
    {
        $this->run(fn(): array => array_map(static fn(object $c): array => ['slug' => $c->slug, 'name' => $c->name, 'image' => $c->image ? asset($c->image) : null], (new Stores())->cuisines()));
    }

    public function promotions(array $data): void
    {
        $this->run(fn(): array => array_map(static fn(object $p): array => self::product($p) + ['store' => ['slug' => $p->store_slug, 'name' => $p->store]], (new Stores())->promotions()));
    }
}
