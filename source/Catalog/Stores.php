<?php

declare(strict_types=1);

namespace Source\Catalog;

use PDO;
use Source\Core\Connect;
use Source\Platform\Modules;

/** Vitrine pública: lojas ativas, com nota, taxa e situação. Só lê o que o cliente pode ver. */
final class Stores
{
    /** Módulo desligado some da vitrine: sem Entrega não há taxa nem prazo, sem Promoções vale o preço normal. */
    private static function select(): string
    {
        $delivery = Modules::sql('entrega', 's.tenant_id') . ' = 1';
        $promos = Modules::sql('promocoes', 's.tenant_id') . ' = 1';
        $area = static fn(string $value): string => "(SELECT {$value} FROM delivery_areas a WHERE a.store_id = s.id AND a.active = 1 AND {$delivery})";
        return "SELECT s.*, c.name AS cuisine, c.slug AS cuisine_slug, {$delivery} AS delivers,
            (SELECT ROUND(AVG(r.rating), 1) FROM reviews r WHERE r.store_id = s.id) AS rating,
            (SELECT COUNT(*) FROM reviews r WHERE r.store_id = s.id) AS reviews,
            {$area('MIN(a.eta_min)')} AS eta_min, {$area('MAX(a.eta_max)')} AS eta_max, {$area('MIN(a.fee)')} AS fee_from, {$area('MIN(a.free_over)')} AS free_over,
            (SELECT COUNT(*) FROM products p WHERE p.store_id = s.id AND p.promo_price IS NOT NULL AND p.available = 1 AND p.deleted_at IS NULL AND {$promos}) AS promos
        FROM stores s JOIN tenants t ON t.id = s.tenant_id AND t.status IN ('trial', 'active')
        LEFT JOIN cuisines c ON c.id = s.cuisine_id WHERE s.status = 'active'";
    }

    private PDO $db;

    public function __construct(?PDO $pdo = null)
    {
        $this->db = $pdo ?? Connect::getInstance();
    }

    /** @param array{q?:string,cuisine?:string,kind?:string,featured?:bool,promo?:bool,favorites_of?:int} $filter @return list<object> */
    public function list(array $filter = [], int $limit = 60): array
    {
        $sql = self::select();
        $bind = [];
        if (($filter['q'] ?? '') !== '') {
            $sql .= " AND (s.name LIKE :q1 OR c.name LIKE :q2 OR EXISTS (SELECT 1 FROM products p WHERE p.store_id = s.id AND p.deleted_at IS NULL AND p.available = 1 AND p.name LIKE :q3))";
            $like = '%' . addcslashes($filter['q'], '%_\\') . '%';
            $bind += ['q1' => $like, 'q2' => $like, 'q3' => $like];
        }
        if (($filter['cuisine'] ?? '') !== '') {
            $sql .= ' AND c.slug = :cuisine';
            $bind['cuisine'] = $filter['cuisine'];
        }
        if (($filter['kind'] ?? '') !== '') {
            $sql .= ' AND s.kind = :kind';
            $bind['kind'] = $filter['kind'];
        }
        if (!empty($filter['featured'])) {
            $sql .= ' AND s.is_featured = 1';
        }
        if (!empty($filter['favorites_of'])) {
            $sql .= ' AND EXISTS (SELECT 1 FROM favorites f WHERE f.store_id = s.id AND f.user_id = :fav)';
            $bind['fav'] = (int)$filter['favorites_of'];
        }
        if (!empty($filter['promo'])) {
            $sql .= ' HAVING promos > 0';
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY is_featured DESC, s.id LIMIT ' . $limit);
        $stmt->execute($bind);
        $stores = array_map(fn(object $s): object => $this->withOpen($s), $stmt->fetchAll());
        // Loja aberta primeiro; dentro de cada grupo, a ordem da consulta.
        usort($stores, static fn(object $a, object $b): int => (int)$b->open <=> (int)$a->open);
        return $stores;
    }

    public function bySlug(string $slug): ?object
    {
        $stmt = $this->db->prepare(self::select() . ' AND s.slug = :slug');
        $stmt->execute(['slug' => $slug]);
        $store = $stmt->fetch();
        return $store ? $this->withOpen($store) : null;
    }

    private function withOpen(object $store): object
    {
        $store->open = !(int)$store->is_paused && $this->withinHours((int)$store->id);
        return $store;
    }

    public function withinHours(int $storeId, ?\DateTimeImmutable $now = null): bool
    {
        $stmt = $this->db->prepare('SELECT weekday, opens, closes FROM store_hours WHERE store_id = :s');
        $stmt->execute(['s' => $storeId]);
        return self::openAt($stmt->fetchAll(), $now ?? new \DateTimeImmutable());
    }

    /** Regra pura do horário. Fechamento menor ou igual à abertura vai até o dia seguinte. @param iterable<object> $hours */
    public static function openAt(iterable $hours, \DateTimeImmutable $now): bool
    {
        $today = (int)$now->format('w');
        $time = $now->format('H:i:s');
        foreach ($hours as $h) {
            $overnight = $h->closes <= $h->opens;
            if ((int)$h->weekday === $today && $time >= $h->opens && ($overnight || $time < $h->closes)) {
                return true;
            }
            if ($overnight && (int)$h->weekday === ($today + 6) % 7 && $time < $h->closes) {
                return true;
            }
        }
        return false;
    }

    /** @return list<object> */
    public function hours(int $storeId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM store_hours WHERE store_id = :s ORDER BY weekday, opens');
        $stmt->execute(['s' => $storeId]);
        return $stmt->fetchAll();
    }

    /** @return list<object> */
    public function areas(int $storeId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM delivery_areas WHERE store_id = :s AND active = 1 AND ' . Modules::sql('entrega', 'delivery_areas.tenant_id') . ' = 1 ORDER BY district');
        $stmt->execute(['s' => $storeId]);
        return $stmt->fetchAll();
    }

    /** Cardápio para o cliente: categorias com produtos disponíveis e adicionais. @return list<object> */
    public function menu(int $storeId): array
    {
        $cats = $this->db->prepare('SELECT id, name FROM menu_categories WHERE store_id = :s ORDER BY position, id');
        $cats->execute(['s' => $storeId]);
        $products = $this->db->prepare('SELECT p.*, IF(' . Modules::sql('promocoes', 'p.tenant_id') . ' = 1, p.promo_price, NULL) AS promo_price FROM products p WHERE store_id = :s AND available = 1 AND deleted_at IS NULL ORDER BY position, id');
        $products->execute(['s' => $storeId]);
        $options = $this->db->prepare('SELECT * FROM product_options WHERE store_id = :s AND available = 1 ORDER BY id');
        $options->execute(['s' => $storeId]);
        $byProduct = [];
        foreach ($options->fetchAll() as $o) {
            $byProduct[(int)$o->product_id][] = $o;
        }
        $byCategory = [];
        foreach ($products->fetchAll() as $p) {
            $p->options = $byProduct[(int)$p->id] ?? [];
            $byCategory[(int)$p->category_id][] = $p;
        }
        $out = [];
        foreach ($cats->fetchAll() as $c) {
            if (isset($byCategory[(int)$c->id])) {
                $c->products = $byCategory[(int)$c->id];
                $out[] = $c;
            }
        }
        return $out;
    }

    /** @return list<object> */
    public function promotions(int $limit = 24): array
    {
        return $this->db->query("SELECT p.*, s.name AS store, s.slug AS store_slug FROM products p JOIN stores s ON s.id = p.store_id AND s.status = 'active'
            JOIN tenants t ON t.id = s.tenant_id AND t.status IN ('trial', 'active')
            WHERE p.promo_price IS NOT NULL AND p.available = 1 AND p.deleted_at IS NULL AND " . Modules::sql('promocoes', 'p.tenant_id') . " = 1 ORDER BY (1 - p.promo_price / p.price) DESC LIMIT " . $limit)->fetchAll();
    }

    /** Maior desconto no ar, em porcentagem. */
    public function bestDiscount(): int
    {
        return (int)round((float)(($p = $this->promotions(1)[0] ?? null) ? (1 - $p->promo_price / $p->price) * 100 : 0));
    }

    /** @return list<object> */
    public function reviews(int $storeId, int $limit = 20): array
    {
        $stmt = $this->db->prepare('SELECT r.rating, r.comment, r.reply, r.created_at, o.customer_name FROM reviews r JOIN orders o ON o.id = r.order_id WHERE r.store_id = :s ORDER BY r.created_at DESC LIMIT ' . $limit);
        $stmt->execute(['s' => $storeId]);
        return $stmt->fetchAll();
    }

    /** @return list<object> */
    public function cuisines(): array
    {
        return $this->db->query('SELECT * FROM cuisines WHERE active = 1 ORDER BY position, name')->fetchAll();
    }
}
