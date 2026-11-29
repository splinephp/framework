<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Core;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Spline\Framework\Core\Env;

class EnvTest extends TestCase
{
    private Env $env;

    /** @var list<string> */
    private array $keys = [];

    /** @var list<string> */
    private array $files = [];

    private Env $published;

    protected function setUp(): void
    {
        parent::setUp();

        $this->env = new Env();
        // Tests here freeze their own readers, which replaces the process-wide
        // one this suite's bootstrap published; remember it so tearDown can put
        // it back rather than leaking into unrelated tests.
        $this->published = Env::instance();
    }

    protected function tearDown(): void
    {
        foreach ($this->keys as $key) {
            unset($_ENV[$key], $_SERVER[$key]);
        }

        foreach ($this->files as $file) {
            @unlink($file);
        }

        $this->keys = [];
        $this->files = [];
        $this->published->freeze();

        parent::tearDown();
    }

    private function set(string $key, string $value, bool $viaServer = false): void
    {
        $this->keys[] = $key;

        if ($viaServer) {
            $_SERVER[$key] = $value;

            return;
        }

        $_ENV[$key] = $value;
    }

    /**
     * The whole point of the typed reader: a real environment variable is
     * always a string, and the string "false" is truthy, so a plain (bool)
     * cast would turn a disabled flag back on.
     */
    #[DataProvider('booleans')]
    public function testGetBoolCastsTheStringsThatEnvironmentVariablesActuallyCarry(string $raw, bool $expected): void
    {
        $this->set('SPLINE_BOOL', $raw);

        $this->assertSame($expected, $this->env->getBool('SPLINE_BOOL'));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function booleans(): iterable
    {
        yield 'false' => ['false', false];
        yield 'mixed case False' => ['False', false];
        yield 'zero' => ['0', false];
        yield 'off' => ['off', false];
        yield 'no' => ['no', false];
        yield 'true' => ['true', true];
        yield 'uppercase TRUE' => ['TRUE', true];
        yield 'one' => ['1', true];
        yield 'on' => ['on', true];
        yield 'yes' => ['yes', true];
    }

    public function testGetBoolFallsBackToTheDefaultWhenUnset(): void
    {
        $this->assertTrue($this->env->getBool('SPLINE_ABSENT', true));
        $this->assertFalse($this->env->getBool('SPLINE_ABSENT', false));
    }

    public function testGetBoolRejectsAValueThatIsNotBooleanish(): void
    {
        $this->set('SPLINE_BOOL', 'maybe');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('cannot be read as bool');

        $this->env->getBool('SPLINE_BOOL');
    }

    public function testTypedGettersFailLoudlyWhenNothingIsSetAndNoDefaultIsGiven(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('is not set and no default was given');

        $this->env->getBool('SPLINE_ABSENT');
    }

    public function testGetIntCastsAndRejectsNonNumericValues(): void
    {
        $this->set('SPLINE_PORT', '3306');
        $this->assertSame(3306, $this->env->getInt('SPLINE_PORT'));
        $this->assertSame(5432, $this->env->getInt('SPLINE_ABSENT', 5432));

        $this->set('SPLINE_NOT_A_PORT', 'abc');
        $this->expectException(\RuntimeException::class);
        $this->env->getInt('SPLINE_NOT_A_PORT');
    }

    public function testGetFloatCasts(): void
    {
        $this->set('SPLINE_RATIO', '0.25');

        $this->assertSame(0.25, $this->env->getFloat('SPLINE_RATIO'));
    }

    public function testGetStringReturnsTheRawValueWithoutBooleanCoercion(): void
    {
        // A password that happens to read as a boolean must survive intact.
        $this->set('SPLINE_SECRET', 'false');

        $this->assertSame('false', $this->env->getString('SPLINE_SECRET'));
    }

    public function testGetRequiredReturnsTheValueOrExplainsWhatIsMissing(): void
    {
        $this->set('SPLINE_SECRET', 's3cret');
        $this->assertSame('s3cret', $this->env->getRequired('SPLINE_SECRET'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('SPLINE_MISSING_SECRET');

        $this->env->getRequired('SPLINE_MISSING_SECRET');
    }

    public function testGetRequiredTreatsAnEmptyValueAsMissing(): void
    {
        $this->set('SPLINE_EMPTY_SECRET', '');

        $this->expectException(\RuntimeException::class);

        $this->env->getRequired('SPLINE_EMPTY_SECRET');
    }

    public function testServerIsConsultedSoFastcgiParamAndSetEnvWork(): void
    {
        $this->set('SPLINE_FROM_SERVER', 'false', viaServer: true);

        $this->assertFalse($this->env->getBool('SPLINE_FROM_SERVER'));
    }

    public function testEnvWinsOverServer(): void
    {
        $this->set('SPLINE_PRECEDENCE', 'from-env');
        $_SERVER['SPLINE_PRECEDENCE'] = 'from-server';

        $this->assertSame('from-env', $this->env->getString('SPLINE_PRECEDENCE'));
    }

    public function testHasReportsPresence(): void
    {
        $this->set('SPLINE_PRESENT', 'x');

        $this->assertTrue($this->env->has('SPLINE_PRESENT'));
        $this->assertFalse($this->env->has('SPLINE_ABSENT'));
    }

    public function testGetKeepsTheLooselyTypedBehaviourTheHelperExposes(): void
    {
        $this->set('SPLINE_FLAG', 'false');

        $this->assertFalse($this->env->get('SPLINE_FLAG'));
        $this->assertSame('fallback', $this->env->get('SPLINE_ABSENT', 'fallback'));
        // A default is returned verbatim, never coerced.
        $this->assertSame('false', $this->env->get('SPLINE_ABSENT', 'false'));
    }

    public function testFromFileReadsAnEnvFileAndStripsTheQuotesIniLeavesBehind(): void
    {
        $path = $this->writeEnvFile("SPLINE_FILE_PLAIN=from-file\nSPLINE_FILE_QUOTED=\"quoted\"\n");

        $env = (new Env())->fromFile($path);

        $this->assertSame('from-file', $env->getString('SPLINE_FILE_PLAIN'));
        $this->assertSame('quoted', $env->getString('SPLINE_FILE_QUOTED'));
    }

    public function testFromStringParsesWithoutTouchingTheFilesystem(): void
    {
        $env = (new Env())->fromString("SPLINE_PLAIN=from-string\nSPLINE_QUOTED=\"quoted\"\n");

        $this->assertSame('from-string', $env->getString('SPLINE_PLAIN'));
        $this->assertSame('quoted', $env->getString('SPLINE_QUOTED'));
    }

    /**
     * `#` is the .env convention everywhere — Docker, the dotenv libraries,
     * our own .env.example — but INI reserves it. The scanner tolerates a
     * plain `#` line and then rejects the whole file over a comment holding a
     * character it cares about, so a line as ordinary as the one below used to
     * fail every variable in the file with a syntax error blaming a comment.
     */
    public function testHashCommentsAreStrippedIncludingAwkwardOnes(): void
    {
        $env = (new Env())->fromString(
            "# Generate with: php -r 'echo bin2hex(random_bytes(32));'\n"
            ."SPLINE_SECRET=abc123\n"
            ."   # indented comment with (parens) and \"quotes\"\n"
            ."SPLINE_OTHER=def\n"
        );

        $this->assertSame('abc123', $env->getString('SPLINE_SECRET'));
        $this->assertSame('def', $env->getString('SPLINE_OTHER'));
    }

    /**
     * Only whole-line comments: a `#` inside a value belongs to the secret.
     */
    public function testAHashInsideAValueIsKept(): void
    {
        $env = (new Env())->fromString("SPLINE_PASSWORD=\"p#ssw#rd\"\nSPLINE_BARE=a#b\n");

        $this->assertSame('p#ssw#rd', $env->getString('SPLINE_PASSWORD'));
        $this->assertSame('a#b', $env->getString('SPLINE_BARE'));
    }

    public function testSemicolonCommentsStillWork(): void
    {
        $this->assertSame(
            'yes',
            (new Env())->fromString("; a classic ini comment\nSPLINE_KEPT=yes\n")->getString('SPLINE_KEPT'),
        );
    }

    public function testExportPrefixIsDroppedFromString(): void
    {
        $env = (new Env())->fromString("export SPLINE_EXPORTED=yes\nSPLINE_PLAIN=no\n");

        $this->assertSame('yes', $env->getString('SPLINE_EXPORTED'));
        $this->assertSame('no', $env->getString('SPLINE_PLAIN'));
    }

    /**
     * A parse failure names where the text came from, so the message points at
     * the file when there was one and says so plainly when there was not.
     */
    public function testAParseFailureNamesItsSource(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/<string>/');

        (new Env())->fromString("SPLINE_BROKEN=\"line1\nline2\"\n");
    }

    public function testAParseFailureFromAFileNamesThePath(): void
    {
        $path = $this->writeEnvFile("SPLINE_BROKEN=\"line1\nline2\"\n");

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/'.preg_quote(basename($path), '/').'/');

        (new Env())->fromFile($path);
    }

    public function testRealEnvironmentVariablesOutrankTheFile(): void
    {
        $path = $this->writeEnvFile("SPLINE_OVERRIDDEN=from-file\n");
        $this->set('SPLINE_OVERRIDDEN', 'from-env');

        $this->assertSame('from-env', (new Env())->fromFile($path)->getString('SPLINE_OVERRIDDEN'));
    }

    /**
     * Production sets real environment variables and ships no .env at all, so
     * pointing the bootstrap at a path that is not there must not blow up.
     */
    public function testFromFileToleratesAMissingFile(): void
    {
        $env = (new Env())->fromFile('/does/not/exist/.env');

        $this->assertSame('default', $env->getString('SPLINE_ABSENT', 'default'));
    }

    /**
     * parse_ini_file fails the whole file on one bad line, so swallowing the
     * failure would drop every variable and leave the eventual "X is required"
     * error pointing at a secret that is present in the file.
     */
    public function testAMalformedFileFailsLoudlyInsteadOfSilentlyLosingEveryVariable(): void
    {
        // An unquoted newline inside a value — the classic .env mistake.
        $path = $this->writeEnvFile("SPLINE_GOOD=kept\nSPLINE_BROKEN=\"line1\nline2\"\n");

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($path);

        (new Env())->fromFile($path);
    }

    public function testTheParseErrorNamesTheOffendingLine(): void
    {
        $path = $this->writeEnvFile("SPLINE_GOOD=kept\nSPLINE_BROKEN=\"line1\nline2\"\n");

        try {
            (new Env())->fromFile($path);
            $this->fail('Expected a parse failure.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('line 3', $e->getMessage());
        }
    }

    /**
     * `export FOO=bar` is valid in a .env that also gets sourced by a shell,
     * and INI would otherwise register the key as the literal "export FOO".
     */
    public function testTheExportPrefixIsStripped(): void
    {
        $path = $this->writeEnvFile("export SPLINE_EXPORTED=yes\nSPLINE_PLAIN=no\n");

        $env = (new Env())->fromFile($path);

        $this->assertSame('yes', $env->getString('SPLINE_EXPORTED'));
        $this->assertSame('fallback', $env->getString('export SPLINE_EXPORTED', 'fallback'));
        $this->assertSame('no', $env->getString('SPLINE_PLAIN'));
    }

    public function testLaterFilesWinOverEarlierOnes(): void
    {
        $base = $this->writeEnvFile("SPLINE_LAYERED=base\nSPLINE_ONLY_BASE=kept\n");
        $local = $this->writeEnvFile("SPLINE_LAYERED=local\n");

        $env = (new Env())->fromFile($base)->fromFile($local);

        $this->assertSame('local', $env->getString('SPLINE_LAYERED'));
        $this->assertSame('kept', $env->getString('SPLINE_ONLY_BASE'));
    }

    public function testFreezingRejectsFurtherLoading(): void
    {
        $env = (new Env())->fromArray(['SPLINE_SEALED' => 'yes'])->freeze();

        $this->assertTrue($env->isFrozen());
        $this->assertSame('yes', $env->getString('SPLINE_SEALED'));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('frozen');

        $env->fromArray(['SPLINE_SEALED' => 'no']);
    }

    public function testFreezingPublishesTheReaderProcessWide(): void
    {
        $env = (new Env())->fromArray(['SPLINE_PUBLISHED' => 'from-frozen'])->freeze();

        $this->assertSame($env, Env::instance());
        $this->assertSame('from-frozen', env('SPLINE_PUBLISHED'));
    }

    /**
     * A process that never ran a bootstrap still has to resolve variables.
     */
    public function testInstanceFallsBackToAnEmptyFrozenReader(): void
    {
        Env::reset();

        $this->assertTrue(Env::instance()->isFrozen());
        $this->assertSame('fallback', Env::instance()->getString('SPLINE_ABSENT', 'fallback'));
    }

    private function writeEnvFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'spline-env-');
        self::assertIsString($path);
        file_put_contents($path, $contents);

        $this->files[] = $path;

        return $path;
    }
}
