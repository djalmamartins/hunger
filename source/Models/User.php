<?php

declare(strict_types=1);

namespace Source\Models;

use PDO;
use Source\Core\Connect;

/**
 * Usuário global (um login para todas as lojas a que tem vínculo). Os vínculos ficam em memberships
 * (ADR 0002). Versão enxuta do User do Connect: sem dono de unidade, morador ou nível legado.
 */
final class User
{
    public const STATUS_ACTIVE = 'active';

    public function __construct(
        public readonly int $id,
        public readonly string $uuid,
        public readonly string $name,
        public readonly string $email,
        public readonly string $status,
        public readonly bool $isPlatformAdmin,
        private readonly string $passwordHash = '',
    ) {
    }

    public static function fromRow(object $row): self
    {
        return new self((int)$row->id, (string)$row->uuid, (string)$row->name, (string)$row->email,
            (string)$row->status, (bool)$row->is_platform_admin, (string)($row->password ?? ''));
    }

    public static function findById(int $id, ?PDO $pdo = null): ?self
    {
        $stmt = ($pdo ?? Connect::getInstance())->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_OBJ);
        return $row ? self::fromRow($row) : null;
    }

    public static function findByEmail(string $email, ?PDO $pdo = null): ?self
    {
        $stmt = ($pdo ?? Connect::getInstance())->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => mb_strtolower(trim($email))]);
        $row = $stmt->fetch(PDO::FETCH_OBJ);
        return $row ? self::fromRow($row) : null;
    }

    public function passwordMatches(string $password): bool
    {
        return $this->passwordHash !== '' && passwd_verify($password, $this->passwordHash);
    }

    public function passwordNeedsRehash(): bool
    {
        return passwd_rehash($this->passwordHash);
    }

    public function firstName(): string
    {
        return explode(' ', trim($this->name))[0] ?? $this->name;
    }
}
