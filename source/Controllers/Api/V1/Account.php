<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Source\Api\TokenAuth;
use Source\Core\Connect;
use Source\Delivery\CourierSignup;
use Source\Models\User;
use Source\Services\AccountClosing;
use Source\Services\Accounts;
use Source\Support\ValidationError;

/** Conta usada nos dois aplicativos: criar, entrar, sair, dados e exclusão. */
final class Account extends Endpoint
{
    private static function view(User $user): array
    {
        $stmt = Connect::getInstance()->prepare('SELECT phone FROM users WHERE id = :u');
        $stmt->execute(['u' => $user->id]);
        $courier = (new CourierSignup($user->id))->courier();
        return ['name' => $user->name, 'email' => $user->email, 'phone' => (string)$stmt->fetchColumn(), 'courier' => $courier?->status];
    }

    public function register(array $data): void
    {
        $this->run(function (array $in): array {
            $this->limit('register', 5, 600);
            if (empty($in['terms'])) {
                throw new ValidationError('Para criar a conta é preciso aceitar os termos de uso.');
            }
            $user = Accounts::create(self::str($in, 'name'), self::str($in, 'email'), self::str($in, 'phone'), self::str($in, 'password'));
            return ['token' => (new TokenAuth())->issue($user, self::str($in, 'device')), 'user' => self::view($user)];
        }, 201);
    }

    public function login(array $data): void
    {
        $this->run(function (array $in): array {
            $this->limit('login', 10, 300);
            $r = (new TokenAuth())->login(self::str($in, 'email'), self::str($in, 'password'), self::str($in, 'device'));
            return isset($r['challenge']) ? ['challenge' => $r['challenge']] : ['token' => $r['token'], 'user' => self::view($r['user'])];
        });
    }

    public function twoFactor(array $data): void
    {
        $this->run(function (array $in): array {
            $this->limit('login', 10, 300);
            $r = (new TokenAuth())->twoFactor(self::str($in, 'challenge'), self::str($in, 'code'), self::str($in, 'device'));
            return ['token' => $r['token'], 'user' => self::view($r['user'])];
        });
    }

    public function logout(array $data): void
    {
        $this->run(function (): array {
            (new TokenAuth())->revoke(TokenAuth::fromHeader());
            return ['ok' => true];
        });
    }

    public function show(array $data): void
    {
        $this->run(fn(): array => self::view($this->user()));
    }

    public function close(array $data): void
    {
        $this->run(function (array $in): array {
            $user = $this->user();
            $this->limit('close', 5, 600);
            AccountClosing::close($user, self::str($in, 'password'));
            return ['ok' => true];
        });
    }
}
