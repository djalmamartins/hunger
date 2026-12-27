<?php

declare(strict_types=1);

namespace Source\Orders;

/** Pedido recusado por uma regra; a mensagem pode ir para a tela. */
final class OrderError extends \RuntimeException
{
}
