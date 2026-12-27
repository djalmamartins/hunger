<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Source\Api\ApiError;
use Source\Api\TokenAuth;
use Source\Models\User;
use Source\Orders\OrderError;
use Source\Support\ValidationError;

/** Base da API: corpo em JSON, login por token e um só formato de erro: {"error":{"code","message"}}. */
abstract class Endpoint
{
    /** Só para testes: corpo do pedido sem passar pela rede. */
    public static ?array $body = null;

    public function __construct($router = null)
    {
    }

    /** @param callable(array):?array $work devolve o conteúdo de "data" */
    protected function run(callable $work, int $status = 200): void
    {
        try {
            json_response(['data' => $work(self::input())], $status);
        } catch (ApiError $e) {
            self::fail($e->slug, $e->getMessage(), $e->status);
        } catch (OrderError $e) {
            self::fail($e->slug, $e->getMessage(), 422);
        } catch (ValidationError $e) {
            self::fail('invalid', $e->getMessage(), 422);
        }
    }

    private static function fail(string $code, string $message, int $status): void
    {
        json_response(['error' => ['code' => $code, 'message' => $message]], $status);
    }

    private static function input(): array
    {
        if (self::$body !== null) {
            return self::$body;
        }
        $json = json_decode((string)file_get_contents('php://input'), true);
        return is_array($json) ? $json : $_POST;
    }

    protected function user(): User
    {
        $user = (new TokenAuth())->find(TokenAuth::fromHeader()) ?? throw new ApiError('unauthenticated', 'Entre na sua conta para continuar.', 401);
        $_SESSION['authUser'] = $user->id; // só para a auditoria saber quem foi; a API não abre sessão
        return $user;
    }

    protected function optionalUser(): ?User
    {
        $token = TokenAuth::fromHeader();
        return $token === '' ? null : (new TokenAuth())->find($token);
    }

    protected function limit(string $key, int $limit, int $seconds): void
    {
        if (request_limit_ip('api.' . $key, $limit, $seconds)) {
            throw new ApiError('too_many_requests', 'Muitos pedidos seguidos. Aguarde alguns minutos.', 429);
        }
    }

    protected static function notFound(string $message): ApiError
    {
        return new ApiError('not_found', $message, 404);
    }

    protected static function at(?string $date): ?string
    {
        return $date === null ? null : (new \DateTimeImmutable($date))->format(DATE_ATOM);
    }

    protected static function str(array $in, string $key): string
    {
        return is_scalar($in[$key] ?? null) ? (string)$in[$key] : '';
    }

    protected static function items(object $order): array
    {
        return array_map(static fn(object $i): array => ['name' => $i->name, 'options' => $i->options_text, 'quantity' => (int)$i->quantity, 'total' => cents($i->total), 'image' => $i->image ? asset($i->image) : null], $order->items);
    }
}
