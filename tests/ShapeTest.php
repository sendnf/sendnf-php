<?php

declare(strict_types=1);

namespace SendNF\Tests;

use PHPUnit\Framework\TestCase;
use SendNF\Tests\Support\Shape;

/** O conferidor de shapes do contrato pega o que tem de pegar (senão o contrato passaria sem conferir nada). */
final class ShapeTest extends TestCase
{
    public function testShapeFechado(): void
    {
        $type = "array{id: string, status: 'authorized'|'rejected', number: int|null, extra?: bool}";
        self::assertSame([], Shape::check(['id' => 'a', 'status' => 'authorized', 'number' => null], $type));
        self::assertSame(['$.id: obrigatório no tipo e ausente no exemplo'], Shape::check(['status' => 'rejected', 'number' => 1], $type));
        self::assertSame(['$.novo: está no exemplo e não no tipo'], Shape::check(['id' => 'a', 'status' => 'authorized', 'number' => 1, 'novo' => 1], $type));
        self::assertCount(1, Shape::check(['id' => 'a', 'status' => 'cancelled', 'number' => 1], $type));
        self::assertSame(['$.number: esperado int, veio "1"'], Shape::check(['id' => 'a', 'status' => 'authorized', 'number' => '1'], $type));
        self::assertSame(['$.extra: esperado bool, veio 1'], Shape::check(['id' => 'a', 'status' => 'authorized', 'number' => 1, 'extra' => 1], $type));
    }

    public function testShapeAbertoListaEMapa(): void
    {
        self::assertSame([], Shape::check(['id' => 'a', 'qualquer' => [1]], 'array{id: string, ...}'));
        self::assertSame([], Shape::check([['code' => 'E1']], 'list<array{code: string}>'));
        self::assertSame(['$[1].code: esperado string, veio 2'], Shape::check([['code' => 'E1'], ['code' => 2]], 'list<array{code: string}>'));
        self::assertSame(['$: esperado lista, veio objeto'], Shape::check(['a' => 1], 'list<int>'));
        self::assertSame([], Shape::check(['a' => 'x'], 'array<string, string>'));
        self::assertSame([], Shape::check(0.1, 'float'));
        self::assertSame([], Shape::check(1, 'float'));
    }

    public function testAliasesDeTypes(): void
    {
        self::assertArrayHasKey('FiscalDocument', Shape::aliases());
        self::assertArrayHasKey('Assessment', Shape::aliases());
        self::assertArrayHasKey('Company', Shape::aliases());
        self::assertNotSame([], Shape::check(['ok' => true], 'Assessment'));
    }

    public function testTipoIlegivelReprova(): void
    {
        $this->expectException(\LogicException::class);
        Shape::check([], 'array{id: string');
    }
}
