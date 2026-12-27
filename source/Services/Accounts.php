<?php

declare(strict_types=1);

namespace Source\Services;

use Source\Core\Connect;
use Source\Models\User;
use Source\Support\PasswordPolicy;
use Source\Support\ValidationError;

/** Criação de conta (cliente, entregador e equipe da loja usam a mesma tabela de usuários). */
final class Accounts
{
    public static function create(string $name, string $email, string $phone, string $password): User
    {
        [$name, $email, $phone] = self::checkPerson($name, $email, $phone);
        self::checkPassword($password);
        return self::insert($name, $email, $phone, $password);
    }

    /** Conta sem senha conhecida: a pessoa cria a senha pelo link de acesso. */
    public static function invite(string $name, string $email, string $phone): User
    {
        [$name, $email, $phone] = self::checkPerson($name, $email, $phone);
        return self::insert($name, $email, $phone, bin2hex(random_bytes(32)));
    }

    public static function checkPassword(string $password): void
    {
        if (mb_strlen($password) < CONF_PASSWD_MIN_LEN || strlen($password) > CONF_PASSWD_MAX_LEN) {
            throw new ValidationError('A senha precisa ter de ' . CONF_PASSWD_MIN_LEN . ' a ' . CONF_PASSWD_MAX_LEN . ' caracteres.');
        }
        if (($problem = (new PasswordPolicy())->problem($password)) !== null) {
            throw new ValidationError($problem);
        }
    }

    /** @return array{0:string,1:string,2:string} */
    private static function checkPerson(string $name, string $email, string $phone): array
    {
        $name = trim($name);
        $email = mb_strtolower(trim($email));
        $phone = digits($phone);
        if (mb_strlen($name) < 3 || mb_strlen($name) > 160) {
            throw new ValidationError('Informe seu nome completo.');
        }
        if (!is_email($email) || mb_strlen($email) > 160) {
            throw new ValidationError('Informe um e-mail válido.');
        }
        if ($phone !== '' && !preg_match('/^\d{10,11}$/', $phone)) {
            throw new ValidationError('Informe um telefone com DDD.');
        }
        if (User::findByEmail($email) !== null) {
            throw new ValidationError('Este e-mail já tem conta. Entre com a sua senha.');
        }
        return [$name, $email, $phone];
    }

    private static function insert(string $name, string $email, string $phone, string $password): User
    {
        $db = Connect::getInstance();
        $db->prepare('INSERT INTO users (uuid, name, email, phone, password) VALUES (UUID(), :n, :e, :p, :s)')
            ->execute(['n' => $name, 'e' => $email, 'p' => $phone ?: null, 's' => passwd($password)]);
        return User::findById((int)$db->lastInsertId());
    }
}
