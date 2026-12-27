<?php

declare(strict_types=1);

namespace Source\Tenancy;

/** Tentativa de ler ou gravar dado de cliente sem escopo resolvido no servidor (ADR 0002). */
final class TenantScopeMissing extends \RuntimeException
{
}
