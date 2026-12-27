<?php

declare(strict_types=1);

namespace Source\Models;

use Source\Core\Connect;
use Source\Services\LoginThrottle;
use Source\Services\SessionRevocation;
use Source\Services\TwoFactorService;
use Source\Support\AppLogger;
use Source\Support\Audit;
use Source\Support\ClientIp;
use Source\Tenancy\TenantContext;

/**
 * Login único (cliente, loja, entregador e equipe); cada ambiente confere se a conta pode entrar nele. Reaproveita do Connect o limitador por conta e IP (LoginThrottle), o 2FA TOTP
 * (TwoFactorService) e a revogação de sessões (SessionRevocation). O Auth do Connect não foi copiado
 * inteiro porque dependia de condomínio, corporação e morador.
 */
final class Auth
{
    public const RESULT_OK = 'ok';
    public const RESULT_TWO_FACTOR = 'two_factor';
    public const RESULT_INVALID = 'invalid';
    public const RESULT_BLOCKED = 'blocked';

    private static ?User $user = null;

    public static function user(): ?User
    {
        if (self::$user !== null) {
            return self::$user;
        }
        $id = (int)($_SESSION['authUser'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        $user = User::findById($id);
        if ($user === null || $user->status !== User::STATUS_ACTIVE
            || (new SessionRevocation())->isRevoked($id, isset($_SESSION['authAt']) ? (int)$_SESSION['authAt'] : null)) {
            self::logout();
            return null;
        }
        return self::$user = $user;
    }

    /**
     * Primeira etapa do login. Com 2FA ativo, guarda o usuário como pendente e pede o código.
     * Mensagem de erro é sempre a mesma para conta inexistente e senha errada.
     */
    public static function attempt(string $email, string $password): string
    {
        $email = mb_strtolower(trim($email));
        $throttle = new LoginThrottle();
        $subjects = LoginThrottle::subjects($email, ClientIp::resolve());
        if ($throttle->blocked(LoginThrottle::LOGIN, $subjects)) {
            return self::RESULT_BLOCKED;
        }

        $user = is_email($email) ? User::findByEmail($email) : null;
        if ($user === null || !$user->passwordMatches($password) || $user->status !== User::STATUS_ACTIVE) {
            $throttle->fail(LoginThrottle::LOGIN, $subjects);
            AppLogger::log('notice', 'Login recusado', ['event_type' => 'login_failed'], 'auth');
            return self::RESULT_INVALID;
        }
        $throttle->clear(LoginThrottle::LOGIN, $subjects);

        if ($user->passwordNeedsRehash()) {
            $stmt = Connect::getInstance()->prepare('UPDATE users SET password = :password WHERE id = :id');
            $stmt->execute(['password' => passwd($password), 'id' => $user->id]);
        }
        if ((new TwoFactorService())->isEnabled($user->id)) {
            $_SESSION['pendingTwoFactorUser'] = $user->id;
            return self::RESULT_TWO_FACTOR;
        }
        self::complete($user);
        return self::RESULT_OK;
    }

    /** Segunda etapa: código do aplicativo autenticador ou código de recuperação. */
    public static function attemptTwoFactor(string $code): string
    {
        $userId = (int)($_SESSION['pendingTwoFactorUser'] ?? 0);
        $user = $userId > 0 ? User::findById($userId) : null;
        if ($user === null) {
            return self::RESULT_INVALID;
        }
        $throttle = new LoginThrottle();
        $subjects = LoginThrottle::subjects($user->email, ClientIp::resolve());
        if ($throttle->blocked(LoginThrottle::TWO_FACTOR, $subjects)) {
            return self::RESULT_BLOCKED;
        }
        $service = new TwoFactorService();
        $code = trim($code);
        $valid = preg_match('/^\d{6}$/', $code) ? $service->verify($user->id, $code) : $service->verifyRecoveryCode($user->id, $code);
        if (!$valid) {
            $throttle->fail(LoginThrottle::TWO_FACTOR, $subjects);
            return self::RESULT_INVALID;
        }
        $throttle->clear(LoginThrottle::TWO_FACTOR, $subjects);
        unset($_SESSION['pendingTwoFactorUser']);
        self::complete($user);
        return self::RESULT_OK;
    }

    private static function complete(User $user): void
    {
        session_regenerate_id(true);
        $_SESSION['authUser'] = $user->id;
        $_SESSION['authAt'] = SessionRevocation::nowMs();
        unset($_SESSION['tenantId'], $_SESSION['storeId']);
        self::$user = $user;
        TenantContext::boot($user);
        $stmt = Connect::getInstance()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
        $stmt->execute(['id' => $user->id]);
        Audit::record('login', 'users', $user->id);
    }

    /** Entrar direto depois do cadastro do próprio cliente. */
    public static function loginAs(User $user): void
    {
        self::complete($user);
    }

    public static function logout(): void
    {
        self::$user = null;
        TenantContext::reset();
        foreach (['authUser', 'authAt', 'tenantId', 'storeId', 'pendingTwoFactorUser'] as $key) {
            unset($_SESSION[$key]);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /** Só para testes: define o usuário da requisição sem passar pela sessão. */
    public static function actAs(?User $user): void
    {
        self::$user = $user;
    }
}
