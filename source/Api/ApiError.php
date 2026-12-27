<?php

declare(strict_types=1);

namespace Source\Api;

/** Resposta de erro da API: código fixo para o aplicativo, mensagem pronta para a tela. */
final class ApiError extends \RuntimeException
{
    public function __construct(public readonly string $slug, string $message, public readonly int $status)
    {
        parent::__construct($message);
    }
}
