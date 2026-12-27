<?php

declare(strict_types=1);

namespace Source\Orders;

/** Pedido recusado por uma regra; a mensagem pode ir para a tela e o código fixo vai para os aplicativos. */
final class OrderError extends \RuntimeException
{
    public function __construct(string $message, public readonly string $slug = 'invalid')
    {
        parent::__construct($message);
    }
}
