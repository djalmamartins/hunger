<?php

declare(strict_types=1);

namespace Source\Controllers;

use Source\Catalog\Cities;
use Source\Core\View;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\AccessLinks;
use Source\Support\Message;
use Source\Support\ValidationError;

/** Base dos ambientes: tema, login e formulários. Cada ambiente diz qual é o tema e quem pode entrar. */
abstract class Base
{
    protected View $view;
    protected ?User $user;

    public function __construct($router = null)
    {
        $this->view = new View(CONF_ROOT . '/container/' . $this->theme(), CONF_VIEW_EXT);
        $this->user = Auth::user();
    }

    abstract protected function theme(): string;

    /** Mensagem quando a conta existe mas não pode usar este ambiente; null libera. */
    protected function refusal(User $user): ?string
    {
        return null;
    }

    protected function shared(): array
    {
        return [];
    }

    protected function render(string $page, array $data = [], int $status = 200): void
    {
        http_response_code($status);
        header('Cache-Control: no-store');
        echo $this->view->render('pages/' . $page, $data + $this->shared() + ['title' => 'Hunger', 'user' => $this->user, 'current' => '', 'error' => null]);
    }

    /** Formulário válido desta sessão; senão volta com aviso. */
    protected function checked(array $data, string $back): bool
    {
        if (csrf_verify($data)) {
            return true;
        }
        $this->say('warning', 'A página expirou. Tente de novo.');
        redirect($back);
        return false;
    }

    protected function say(string $type, string $text): void
    {
        (new Message())->{$type}($text)->flash();
    }

    /** Endereço de um CEP (JSON), para preencher formulários. */
    public function zipcode(array $data): void
    {
        if ($this->user === null || $this->refusal($this->user) !== null) {
            json_response(['error' => 'Entre na sua conta para continuar.'], 401);
            return;
        }
        if (request_limit('zipcode', 30, 600)) {
            json_response(['error' => 'Muitas buscas seguidas. Preencha o endereço à mão.'], 429);
            return;
        }
        $found = (new Cities())->address((string)($data['zipcode'] ?? ''));
        match (true) {
            $found === null => json_response(['error' => 'A busca de CEP não respondeu. Preencha o endereço à mão.'], 503),
            !$found['found'] => json_response(['error' => 'Não encontramos este CEP. Confira os números.'], 404),
            default => json_response($found),
        };
    }

    public function loginForm(array $data): void
    {
        if ($this->user !== null && $this->refusal($this->user) === null) {
            redirect('/');
            return;
        }
        $this->render('login', ['title' => 'Entrar', 'email' => '']);
    }

    public function login(array $data): void
    {
        $email = (string)($data['email'] ?? '');
        $fail = fn(string $text, int $status) => $this->render('login', ['title' => 'Entrar', 'email' => $email, 'error' => $text], $status);
        if (!csrf_verify($data)) {
            $fail('A página expirou. Tente entrar de novo.', 419);
            return;
        }
        if (request_limit($this->theme() . '.login', 10, 300)) {
            $fail('Muitas tentativas. Aguarde alguns minutos.', 429);
            return;
        }
        $result = Auth::attempt($email, (string)($data['password'] ?? ''));
        if ($result === Auth::RESULT_OK) {
            $this->finishLogin();
        } elseif ($result === Auth::RESULT_TWO_FACTOR) {
            redirect('/entrar/codigo');
        } else {
            $result === Auth::RESULT_BLOCKED ? $fail('Muitas tentativas para esta conta. Aguarde 15 minutos.', 429) : $fail('E-mail ou senha incorretos.', 401);
        }
    }

    private function finishLogin(): void
    {
        $this->user = Auth::user();
        $refusal = $this->user ? $this->refusal($this->user) : 'Entre de novo.';
        if ($refusal !== null) {
            Auth::logout();
            $this->user = null;
            $this->render('login', ['title' => 'Entrar', 'email' => '', 'error' => $refusal], 403);
            return;
        }
        $after = (string)($_SESSION['afterLogin'] ?? '/');
        unset($_SESSION['afterLogin']);
        redirect(preg_match('~^/[a-z0-9/-]*$~', $after) && !str_starts_with($after, '//') ? $after : '/');
    }

    public function codeForm(array $data): void
    {
        empty($_SESSION['pendingTwoFactorUser']) ? redirect('/entrar') : $this->render('login', ['title' => 'Código de verificação', 'email' => '', 'code' => true]);
    }

    public function code(array $data): void
    {
        if (!csrf_verify($data)) {
            redirect('/entrar');
            return;
        }
        $result = Auth::attemptTwoFactor((string)($data['code'] ?? ''));
        if ($result === Auth::RESULT_OK) {
            $this->finishLogin();
            return;
        }
        $this->render('login', ['title' => 'Código de verificação', 'email' => '', 'code' => true,
            'error' => $result === Auth::RESULT_BLOCKED ? 'Muitas tentativas. Aguarde 15 minutos.' : 'Código inválido.'], 401);
    }

    /** Link de acesso (convite ou senha esquecida): a pessoa cria a própria senha. */
    public function accessForm(array $data): void
    {
        $this->accessPage((string)($data['token'] ?? ''), null);
    }

    public function access(array $data): void
    {
        $token = (string)($data['token'] ?? '');
        if (!csrf_verify($data)) {
            $this->accessPage($token, 'A página expirou. Tente de novo.', 419);
            return;
        }
        if (request_limit('access.link', 10, 600)) {
            $this->accessPage($token, 'Muitas tentativas. Aguarde alguns minutos.', 429);
            return;
        }
        try {
            AccessLinks::setPassword($token, (string)($data['password'] ?? ''), (string)($data['again'] ?? ''));
            $this->say('success', 'Senha criada. Agora é só entrar.');
            redirect('/entrar');
        } catch (ValidationError $e) {
            $this->accessPage($token, $e->getMessage(), 422);
        }
    }

    private function accessPage(string $token, ?string $error, int $status = 200): void
    {
        $person = AccessLinks::user($token);
        http_response_code($person === null ? 404 : $status);
        header('Cache-Control: no-store');
        require CONF_ROOT . '/container/shared/access.php';
    }

    public function logout(array $data): void
    {
        if (csrf_verify($data)) {
            Auth::logout();
        }
        redirect($this->theme() === 'site/hunger/v1' ? '/' : '/entrar');
    }
}
