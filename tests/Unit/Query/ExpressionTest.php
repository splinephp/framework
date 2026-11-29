<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Query;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Spline\Framework\Query\Argument;
use Spline\Framework\Query\Expression;
use Spline\Framework\Query\Segments;

#[CoversClass(Expression::class)]
class ExpressionTest extends TestCase
{
    public function testFactory(): void
    {
        $expression = Expression::factory('a ? b : c');
        $this->assertInstanceOf(Expression::class, $expression);
        $this->assertSame(5, count($expression->parts));
        $this->assertInstanceOf(Argument::class, $expression->parts[0]);
        $this->assertIsString($expression->parts[1]);
        $this->assertInstanceOf(Argument::class, $expression->parts[2]);
        $this->assertIsString($expression->parts[3]);
        $this->assertInstanceOf(Argument::class, $expression->parts[4]);
    }

    public function testFactoryWithoutComparison(): void
    {
        $expression = Expression::factory('foo.bar(true).url');
        $this->assertInstanceOf(Segments::class, $expression);
    }

    /**
     * @return list<array<int, mixed>>
     */
    public static function parseProvider(): array
    {
        return [
            [
                'a ? b : c',
                ['a', '?', 'b', ':', 'c'],
            ],
            [
                'a ?: c',
                ['a', '?:', 'c'],
            ],
            [
                'a ?? b',
                ['a', '??', 'b'],
            ],
            [
                'a ?? b ?? c ?? d',
                ['a', '??', 'b', '??', 'c', '??', 'd'],
            ],
            [
                'a ? "x ? y : z" : c',
                ['a', '?', '"x ? y : z"', ':', 'c'],
            ],
            [
                'a ? (x ?: z) : c',
                ['a', '?', '(x ?: z)', ':', 'c'],
            ],
            [
                'null ?? (null ?? null ?? (false ? "what" : 42)) ?? "no"',
                ['null', '??', '(null ?? null ?? (false ? "what" : 42))', '??', '"no"'],
            ],
            [
                'page.cover.toFile?.url ?? page.image?.url',
                ['page.cover.toFile?.url', '??', 'page.image?.url'],
            ],
        ];
    }

    /**
     * @param list<string> $result
     */
    #[DataProvider('parseProvider')]
    public function testParse(string $expression, array $result): void
    {
        $parts = Expression::parse($expression);
        $this->assertSame($result, $parts);
    }

    /**
     * @return list<array<int, mixed>>
     */
    public static function resolveProvider(): array
    {
        return [
            ['true ? "yes" : "no"', 'yes'],
            ['false ? "yes" : "no"', 'no'],
            ['0 ? "yes" : "no"', 'no'],
            ['"yes" ?: "no"', 'yes'],
            ['0 ?: "no"', 'no'],
            ['null ?? null ?? null ?? "yes"', 'yes'],
            ['"yes" ?? "no"', 'yes'],
            ['null ?? (null ?? null ?? (false ? "what" : 42)) ?? "no"', 42],
        ];
    }

    #[DataProvider('resolveProvider')]
    public function testResolve(string $input, mixed $result): void
    {
        $expression = Expression::factory($input);
        $this->assertSame($result, $expression->resolve());
    }

    public function testResolveWithObject(): void
    {
        $expression = Expression::factory('user.isYello(true) ? user.says("me") : "you"');
        $data = ['user' => new TestUser()];
        $this->assertSame('me', $expression->resolve($data));
    }

    public function testResolveIncompleteTernary(): void
    {
        $expression = Expression::factory('"a" ? "b"');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Query: Incomplete ternary operator (missing matching `? :`)');

        $expression->resolve();
    }
}
