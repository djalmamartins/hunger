<?php

declare(strict_types=1);

namespace Source\Api;

use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\LoginThrottle;
use Source\Services\SessionRevocation;
use Source\Services\TwoFactorService;
use Source\Support\AppLogger;
use Source\Support\ClientIp;

/**
 * Login dos aplicativos por token (Authorization: Bearer). Mesmas travas do login do site: limite por conta e IP, 2FA e revogação.
 * O banco guarda só o SHA-256 do token; ele vale 90 dias a partir do último uso.
 */
final class TokenAuth
{
    private const DAYS = 90;
    private const SAME = 'E-mail ou senha incorretos.';

    private PDO $db;

    public function __construct(?PDO $pdo = null)
    {
        $this->db = $pdo ?? Connect::getInstance();
    }

    /** @return array{token?:string,challenge?:string,user:User} */
    public function login(string $email, string $password, string $device): array
    {
        $email = mb_strtolower(trim($email));
        $throttle = new LoginThrottle($this->db);
        $subjects = LoginThrottle::subjects($email, ClientIp::resolve());
        $release = $throttle->hold($subjects);
        try {
            if ($throttle->blocked(LoginThrottle::LOGIN, $subjects)) {
                throw new ApiError('too_many_attempts', 'Muitas tentativas para esta conta. Aguarde 15 minutos.', 429);
            }
            $user = is_email($email) ? User::findByEmail($email, $this->db) : null;
            if ($user === null || !$user->passwordMatches($password) || $user->status !== User::STATUS_ACTIVE) {
                $throttle->fail(LoginThrottle::LOGIN, $subjects);
                AppLogger::log('notice', 'Login recusado', ['event_type' => 'login_failed'], 'auth');
                throw new ApiError('invalid_credentials', self::SAME, 401);
            }
            $throttle->clear(LoginThrottle::LOGIN, $subjects);
        } finally {
            $release();
        }
        if ((new TwoFactorService($this->db))->isEnabled($user->id)) {
            return ['challenge' => $this->issue($user, $device, 'challenge'), 'user' => $user];
        }
        return ['token' => $this->issue($user, $device), 'user' => $user];
    }

    /** @return array{token:string,user:User} */
    public function twoFactor(string $challenge, string $code, string $device): array
    {
        $user = $this->find($challenge, 'challenge') ?? throw new ApiError('challenge_expired', 'O tempo para informar o código acabou. Entre de novo.', 401);
        $throttle = new LoginThrottle($this->db);
        $subjects = LoginThrottle::subjects($user->email, ClientIp::resolve());
        $release = $throttle->hold($subjects);
        try {
            if ($throttle->blocked(LoginThrottle::TWO_FACTOR, $subjects)) {
                throw new ApiError('too_many_attempts', 'Muitas tentativas. Aguarde 15 minutos.', 429);
            }
            $service = new TwoFactorService($this->db);
            $code = trim($code);
            if (!(preg_match('/^\d{6}$/', $code) ? $service->verify($user->id, $code) : $service->verifyRecoveryCode($user->id, $code))) {
                $throttle->fail(LoginThrottle::TWO_FACTOR, $subjects);
                throw new ApiError('invalid_code', 'Código inválido.', 401);
            }
            $throttle->clear(LoginThrottle::TWO_FACTOR, $subjects);
        } finally {
            $release();
        }
        $this->revoke($challenge);
        return ['token' => $this->issue($user, $device), 'user' => $user];
    }

    public function issue(User $user, string $device, string $kind = 'session'): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->db->prepare('INSERT INTO api_tokens (user_id, kind, token_hash, device, created_ms, last_used_at, expires_at) VALUES (:u, :k, :h, :d, :ms, NOW(), NOW() + INTERVAL :m MINUTE)')
            ->execute(['u' => $user->id, 'k' => $kind, 'h' => hash('sha256', $token), 'd' => mb_substr(trim($device), 0, 120) ?: null, 'ms' => SessionRevocation::nowMs(), 'm' => $kind === 'session' ? self::DAYS * 1440 : 10]);
        if ($kind === 'session') {
            $this->db->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :u')->execute(['u' => $user->id]);
            $this->db->exec('DELETE FROM api_tokens WHERE expires_at < NOW()');
        }
        return $token;
    }

    /** Dono do token, ou null quando ele venceu, foi revogado ou a conta não está ativa. */
    public function find(string $token, string $kind = 'session'): ?User
    {
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $token)) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT * FROM api_tokens WHERE token_hash = :h AND kind = :k AND expires_at > NOW()');
        $stmt->execute(['h' => hash('sha256', $token), 'k' => $kind]);
        $row = $stmt->fetch();
        $user = $row ? User::findById((int)$row->user_id, $this->db) : null;
        if ($user === null || $user->status !== User::STATUS_ACTIVE || (new SessionRevocation($this->db))->isRevoked($user->id, (int)$row->created_ms)) {
            return null;
        }
        // Uma gravação por hora basta para renovar o prazo.
        if ($kind === 'session') {
            $this->db->prepare('UPDATE api_tokens SET last_used_at = NOW(), expires_at = NOW() + INTERVAL ' . self::DAYS . ' DAY WHERE id = :i AND last_used_at < NOW() - INTERVAL 1 HOUR')->execute(['i' => $row->id]);
        }
        return $user;
    }

    public function revoke(string $token): void
    {
        $this->db->prepare('DELETE FROM api_tokens WHERE token_hash = :h')->execute(['h' => hash('sha256', $token)]);
    }

    public static function fromHeader(): string
    {
        $header = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        return preg_match('/^Bearer\s+(\S+)$/i', $header, $m) ? $m[1] : '';
    }
}
