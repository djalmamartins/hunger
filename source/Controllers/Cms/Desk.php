<?php

declare(strict_types=1);

namespace Source\Controllers\Cms;

use PDO;
use Source\Controllers\Base;
use Source\Core\Connect;
use Source\Models\User;
use Source\Orders\OrderError;
use Source\Platform\Modules;
use Source\Support\ValidationError;

/** Base das telas do CMS: só a equipe Hunger entra. */
abstract class Desk extends Base
{
    protected const PER_PAGE = 40;

    protected function theme(): string
    {
        return 'cms/hunger/v1';
    }

    protected function refusal(User $user): ?string
    {
        return $user->isPlatformAdmin ? null : 'Este acesso é só da equipe Hunger.';
    }

    protected function open(): bool
    {
        if ($this->user === null || !$this->user->isPlatformAdmin) {
            redirect('/entrar');
            return false;
        }
        return true;
    }

    protected function shared(): array
    {
        if ($this->user === null || !$this->user->isPlatformAdmin) {
            return [];
        }
        $access = $_SESSION['accessLink'] ?? null;
        unset($_SESSION['accessLink']);
        return ['access' => $access, 'badges' => self::db()->query("SELECT (SELECT COUNT(*) FROM couriers WHERE status = 'pending') AS entregadores, (SELECT COUNT(*) FROM leads WHERE status = 'new') AS contatos,
            (SELECT COUNT(*) FROM stores WHERE status = 'draft') AS lojas, (SELECT COUNT(*) FROM delivery_issues WHERE status = 'open' OR (status = 'failed' AND reviewed_at IS NULL)) AS problemas")->fetch(PDO::FETCH_ASSOC)];
    }

    protected static function db(): PDO
    {
        return Connect::getInstance();
    }

    /** @return list<object> */
    protected static function rows(string $sql, array $bind = []): array
    {
        $stmt = self::db()->prepare($sql);
        $stmt->execute($bind);
        return $stmt->fetchAll();
    }

    protected static function row(string $sql, array $bind = []): ?object
    {
        return self::rows($sql, $bind)[0] ?? null;
    }

    protected static function run(string $sql, array $bind = []): int
    {
        $stmt = self::db()->prepare($sql);
        $stmt->execute($bind);
        return $stmt->rowCount();
    }

    /** Lista com busca e páginas. @return array{rows:list<object>,page:int,more:bool} */
    protected static function paged(string $sql, array $bind = []): array
    {
        $page = max(1, min(1000, (int)($_GET['p'] ?? 1)));
        $rows = self::rows($sql . ' LIMIT ' . (static::PER_PAGE + 1) . ' OFFSET ' . ($page - 1) * static::PER_PAGE, $bind);
        return ['rows' => array_slice($rows, 0, static::PER_PAGE), 'page' => $page, 'more' => count($rows) > static::PER_PAGE];
    }

    protected static function query(string $key, int $max = 80): string
    {
        return is_string($_GET[$key] ?? null) ? mb_substr(trim($_GET[$key]), 0, $max) : '';
    }

    protected static function like(string $q): string
    {
        return '%' . addcslashes($q, '%_\\') . '%';
    }

    /** Executa um formulário: confere acesso e CSRF, mostra o resultado e volta. */
    protected function act(array $data, string $back, callable $do, string $ok): void
    {
        if (!$this->open() || !$this->checked($data, $back)) {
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

    /** Grava tudo ou nada. */
    protected static function transaction(callable $do): void
    {
        $db = self::db();
        $db->beginTransaction();
        try {
            $do();
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            Modules::clear();
            throw $e;
        }
    }

    /** O link de acesso aparece uma vez, no topo da próxima tela. @param array{name:string,phone:?string,url:?string} $access */
    protected function showAccess(array $access): void
    {
        $_SESSION['accessLink'] = $access;
    }

    protected function missing(string $text, string $back): void
    {
        $this->say('warning', $text);
        redirect($back);
    }
}
