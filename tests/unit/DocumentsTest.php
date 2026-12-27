<?php

declare(strict_types=1);

namespace Tests\unit;

use PHPUnit\Framework\TestCase;
use Source\Support\Documents;

final class DocumentsTest extends TestCase
{
    public function testCpfAndCnpj(): void
    {
        self::assertSame('52998224725', Documents::cpf('529.982.247-25'));
        self::assertNull(Documents::cpf('529.982.247-26'));
        self::assertNull(Documents::cpf('111.111.111-11'));
        self::assertSame('11222333000181', Documents::cnpj('11.222.333/0001-81'));
        self::assertNull(Documents::cnpj('11.222.333/0001-82'));
        // Exemplo oficial da Receita para o CNPJ com letras.
        self::assertSame('12ABC34501DE35', Documents::cnpj('12.ABC.345/01DE-35'));
        self::assertSame('12.ABC.345/01DE-35', Documents::format('12ABC34501DE35'));
    }
}
