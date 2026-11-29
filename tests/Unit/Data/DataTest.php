<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Data;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Spline\Framework\Data\Data;
use Spline\Framework\Data\Json;
use Spline\Framework\Data\PHP;
use Spline\Framework\Data\Txt;
use Spline\Framework\Data\Xml;
use Spline\Framework\Data\Yaml;
use Spline\Framework\Toolkit\F;

#[CoversClass(Data::class)]
class DataTest extends TestCase
{
    /**
     * Per-test scratch directory. Tests must not share a fixed path: under
     * ParaTest sibling workers run this class concurrently, and a shared file
     * would have one worker unlink what another is asserting on.
     */
    protected string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir().'/spline-data-'.uniqid();
        mkdir($this->tmp, 0o777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tmp.'/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->tmp);
    }

    public function testDefaultHandlers(): void
    {
        $this->assertInstanceOf(Json::class, Data::handler('json'));
        $this->assertInstanceOf(PHP::class, Data::handler('php'));
        $this->assertInstanceOf(Txt::class, Data::handler('txt'));
        $this->assertInstanceOf(Xml::class, Data::handler('xml'));
        $this->assertInstanceOf(Yaml::class, Data::handler('yaml'));

        // aliases
        $this->assertInstanceOf(Txt::class, Data::handler('md'));
        $this->assertInstanceOf(Txt::class, Data::handler('mdown'));
        $this->assertInstanceOf(Xml::class, Data::handler('rss'));
        $this->assertInstanceOf(Yaml::class, Data::handler('yml'));

        // different case
        $this->assertInstanceOf(Json::class, Data::handler('JSON'));
        $this->assertInstanceOf(Json::class, Data::handler('JsOn'));
    }

    public function testCustomHandler(): void
    {
        Data::$handlers['test'] = CustomHandler::class;
        $this->assertInstanceOf(CustomHandler::class, Data::handler('test'));
    }

    public function testCustomAlias(): void
    {
        Data::$aliases['plaintext'] = 'txt';
        $this->assertInstanceOf(Txt::class, Data::handler('plaintext'));
    }

    public function testMissingHandler(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Missing handler for type: "foo"');

        Data::handler('foo');
    }

    #[DataProvider('handlerProvider')]
    public function testEncodeDecode(string $handler): void
    {
        $data = [
            'name' => 'Homer Simpson',
            'email' => 'homer@simpson.com',
        ];

        $encoded = Data::encode($data, $handler);
        $decoded = Data::decode($encoded, $handler);

        $this->assertSame($data, $decoded);
    }

    #[DataProvider('handlerProvider')]
    public function testDecodeInvalid1(string $handler): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid '.strtoupper($handler).' data; please pass a string');
        Data::decode(1, $handler);
    }

    #[DataProvider('handlerProvider')]
    public function testDecodeInvalid2(string $handler): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid '.strtoupper($handler).' data; please pass a string');
        Data::decode(new \stdClass(), $handler);
    }

    #[DataProvider('handlerProvider')]
    public function testDecodeInvalid3(string $handler): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid '.strtoupper($handler).' data; please pass a string');
        Data::decode(true, $handler);
    }

    /**
     * @return list<array<int, mixed>>
     */
    public static function handlerProvider(): array
    {
        $handlers = array_filter(
            array_keys(Data::$handlers),
            static fn ($handler) => 'php' !== $handler
        );

        return array_values(array_map(static fn ($handler) => [$handler], $handlers));
    }

    public function testReadWrite(): void
    {
        $data = [
            'name' => 'Homer Simpson',
            'email' => 'homer@simpson.com',
        ];

        $file = $this->tmp.'/data.json';

        @unlink($file);

        Data::write($file, $data);
        $this->assertFileExists($file);
        $this->assertSame(Json::encode($data), F::read($file));

        $result = Data::read($file);
        $this->assertSame($data, $result);

        Data::write($file, $data, 'yml');
        $this->assertFileExists($file);
        $this->assertSame(Yaml::encode($data), F::read($file));

        $result = Data::read($file, 'yml');
        $this->assertSame($data, $result);
    }

    public function testReadInvalid(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Missing handler for type: "foo"');

        Data::read($this->tmp.'/data.foo');
    }

    public function testWriteInvalid(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Missing handler for type: "foo"');

        $data = [
            'name' => 'Homer Simpson',
            'email' => 'homer@simpson.com',
        ];

        Data::write($this->tmp.'/data.foo', $data);
    }
}
