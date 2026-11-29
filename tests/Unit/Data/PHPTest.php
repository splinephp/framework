<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Data;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Spline\Framework\Data\PHP;
use Spline\Framework\Toolkit\F;

#[CoversClass(PHP::class)]
class PHPTest extends TestCase
{
    public function testEncode(): void
    {
        $input = __DIR__.'/fixtures/php/input.php';
        $expected = __DIR__.'/fixtures/php/expected.php';
        $result = PHP::encode(include $input);

        $this->assertSame(trim((string) file_get_contents($expected)), $result);

        // scalar values
        $this->assertSame("'test'", PHP::encode('test'));
        $this->assertSame('123', PHP::encode(123));
    }

    public function testDecode(): void
    {
        $this->expectException(\BadMethodCallException::class);
        $this->expectExceptionMessage('The PHP::decode() method is not implemented');

        $input = include __DIR__.'/fixtures/php/input.php';
        $result = PHP::decode($input);
    }

    /**
     * @throws \Exception
     */
    public function testRead(): void
    {
        $input = __DIR__.'/fixtures/php/input.php';
        $result = PHP::read($input);

        $this->assertSame($result, include $input);
    }

    public function testReadFileMissing(): void
    {
        $file = sys_get_temp_dir().'/spline-does-not-exist-'.uniqid().'.php';

        $this->expectException('Exception');
        $this->expectExceptionMessage('The file "'.$file.'" does not exist');

        PHP::read($file);
    }

    public function testWrite(): void
    {
        $input = include __DIR__.'/fixtures/php/input.php';
        $file = __DIR__.'/fixtures/php/tmp.php';

        $this->assertTrue(PHP::write($file, $input));

        $this->assertSame($input, include $file);
        $this->assertSame($input, PHP::read($file));

        F::remove($file);
    }

    public function testReadDisallowsOutput(): void
    {
        $file = sys_get_temp_dir().'/spline-php-output-'.uniqid().'.php';
        file_put_contents($file, "\n<?php\n\nreturn ['a' => 'b'];");

        $level = ob_get_level();

        try {
            PHP::read($file);
            $this->fail('Expected a LogicException');
        } catch (\LogicException $e) {
            $this->assertSame(
                'Disallowed output from file "'.$file.'", possible accidental whitespace?',
                $e->getMessage()
            );
        } finally {
            F::remove($file);
        }

        // the held-back output is discarded, not leaked
        $this->assertSame($level, ob_get_level());
    }
}
