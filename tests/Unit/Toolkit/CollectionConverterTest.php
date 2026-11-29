<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Toolkit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Spline\Framework\Toolkit\Collection;

#[CoversClass(Collection::class)]
class CollectionConverterTest extends TestCase
{
    public function testToArray(): void
    {
        $array = [
            'one' => 'eins',
            'two' => 'zwei',
        ];
        $collection = new Collection($array);
        $this->assertSame($array, $collection->toArray());
    }

    public function testToArrayMap(): void
    {
        $collection = new Collection([
            'one' => 'eins',
            'two' => 'zwei',
        ]);
        $this->assertSame([
            'one' => 'einsy',
            'two' => 'zweiy',
        ], $collection->toArray(function ($item) {
            return $item.'y';
        }));
    }

    public function testToJson(): void
    {
        $collection = new Collection([
            'one' => 'eins',
            'two' => 'zwei',
        ]);
        $this->assertSame('{"one":"eins","two":"zwei"}', $collection->toJson());
    }

    public function testToString(): void
    {
        $collection = new Collection([
            'one' => 'eins',
            'two' => 'zwei',
        ]);
        $string = 'one<br />two';
        $this->assertSame($string, $collection->toString());
        $this->assertSame($string, (string) $collection);
    }

    public function testJoin(): void
    {
        $collection = new Collection(['a', 'b', 'c']);

        $this->assertSame('a, b, c', $collection->join());
        $this->assertSame('a-b-c', $collection->join('-'));
        $this->assertSame('A|B|C', $collection->join('|', fn ($item) => strtoupper($item)));
    }

    public function testValues(): void
    {
        $collection = new Collection(['a' => 1, 'b' => 2]);

        $this->assertSame([1, 2], $collection->values());
        $this->assertSame([2, 4], $collection->values(fn ($value) => $value * 2));
    }

    public function testToJsonThrowsOnInvalidData(): void
    {
        $collection = new Collection(['bad' => "\xB1\x31"]);

        $this->expectException(\JsonException::class);
        $collection->toJson();
    }
}
