<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Resolver;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Form\ValidationResult;
use Spline\Framework\Resolver\AssociativeArrayResolver;
use Spline\Framework\Resolver\AttributeParameterResolver;
use Spline\Framework\Resolver\MapRequestPayloadResolver;
use Spline\Framework\Resolver\ResolverPipeline;
use Spline\Framework\Resolver\TypeHintContainerResolver;
use Spline\Framework\Resolver\TypeHintResolver;
use Spline\Http\ServerRequest;
use Spline\Http\Uri;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\ArrayDenormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[CoversClass(MapRequestPayloadResolver::class)]
class MapRequestPayloadResolverTest extends TestCase
{
    private ValidatorInterface $validator;
    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = new Serializer(
            [new ObjectNormalizer(), new ArrayDenormalizer()],
            [new JsonEncoder()]
        );

        $this->validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();
    }

    public function testThrowOnErrorTrueThrowsValidationException(): void
    {
        $request = $this->createRequest(['name' => '', 'email' => 'invalid']);

        $pipeline = $this->createPipeline($request);

        $reflection = new \ReflectionMethod(
            TestPayloadController::class,
            'storeWithThrow'
        );

        $this->expectException(ValidationFailedException::class);

        $pipeline->getParameters($reflection, [
            ServerRequestInterface::class => $request,
        ], []);
    }

    public function testThrowOnErrorFalseWithInvalidDataInjectsValidationResult(): void
    {
        $request = $this->createRequest(['name' => '', 'email' => 'invalid']);

        $pipeline = $this->createPipeline($request);

        $reflection = new \ReflectionMethod(
            TestPayloadController::class,
            'storeWithValidationResult'
        );

        $result = $pipeline->getParameters($reflection, [
            ServerRequestInterface::class => $request,
        ], []);

        $this->assertArrayHasKey('dto', $result);
        $this->assertArrayHasKey('result', $result);
        $this->assertInstanceOf(TestCreateUserDto::class, $result['dto']);
        $this->assertInstanceOf(ValidationResult::class, $result['result']);
        $this->assertTrue($result['result']->hasErrors());
        $this->assertNotEmpty($result['result']->errors());
    }

    /**
     * The ValidationResult parameter may precede the payload it reports on.
     */
    public function testValidationResultIsFilledWhenDeclaredBeforeThePayload(): void
    {
        $request = $this->createRequest(['name' => '', 'email' => 'invalid']);
        $pipeline = $this->createPipeline($request);
        $reflection = new \ReflectionMethod(TestPayloadController::class, 'storeWithValidationResultFirst');

        $result = $pipeline->getParameters($reflection, [ServerRequestInterface::class => $request], []);

        $this->assertInstanceOf(TestCreateUserDto::class, $result['dto']);
        $this->assertInstanceOf(ValidationResult::class, $result['result']);
        $this->assertTrue($result['result']->hasErrors());
    }

    public function testAScalarWhereTheQueryStringObjectIsExpectedIsAnEmptyPayload(): void
    {
        $request = (new ServerRequest('GET', new Uri('/?query=oops')))->withQueryParams(['query' => 'oops']);
        $resolver = new MapRequestPayloadResolver($this->serializer, $request, $this->validator);
        $parameter = (new \ReflectionMethod(TestPayloadController::class, 'listNamedQuery'))->getParameters()[0];

        $resolved = $resolver->resolve($parameter, []);

        $this->assertInstanceOf(\Spline\Framework\Resolver\ResolvedPayload::class, $resolved);
        $this->assertInstanceOf(TestCreateUserDto::class, $resolved->payload);
    }

    public function testThrowOnErrorFalseWithValidDataInjectsEmptyValidationResult(): void
    {
        $request = $this->createRequest(['name' => 'John', 'email' => 'john@example.com']);

        $pipeline = $this->createPipeline($request);

        $reflection = new \ReflectionMethod(
            TestPayloadController::class,
            'storeWithValidationResult'
        );

        $result = $pipeline->getParameters($reflection, [
            ServerRequestInterface::class => $request,
        ], []);

        $this->assertArrayHasKey('dto', $result);
        $this->assertArrayHasKey('result', $result);
        $this->assertInstanceOf(TestCreateUserDto::class, $result['dto']);
        $this->assertInstanceOf(ValidationResult::class, $result['result']);
        $this->assertTrue($result['result']->isValid());
        $this->assertFalse($result['result']->hasErrors());
        $this->assertSame('John', $result['dto']->name);
        $this->assertSame('john@example.com', $result['dto']->email);
    }

    public function testThrowOnErrorTrueWithValidDataReturnsDto(): void
    {
        $request = $this->createRequest(['name' => 'Jane', 'email' => 'jane@example.com']);

        $pipeline = $this->createPipeline($request);

        $reflection = new \ReflectionMethod(
            TestPayloadController::class,
            'storeWithThrow'
        );

        $result = $pipeline->getParameters($reflection, [
            ServerRequestInterface::class => $request,
        ], []);

        $this->assertArrayHasKey('dto', $result);
        $this->assertInstanceOf(TestCreateUserDto::class, $result['dto']);
        $this->assertSame('Jane', $result['dto']->name);
        $this->assertSame('jane@example.com', $result['dto']->email);
    }

    public function testQueryStringThrowOnErrorFalseInjectsValidationResult(): void
    {
        $request = (new ServerRequest(method: 'GET', uri: new Uri('/')))
            ->withQueryParams(['name' => '', 'email' => 'bad']);

        $pipeline = $this->createPipeline($request);

        $reflection = new \ReflectionMethod(
            TestPayloadController::class,
            'listWithValidationResult'
        );

        $result = $pipeline->getParameters($reflection, [
            ServerRequestInterface::class => $request,
        ], []);

        $this->assertArrayHasKey('query', $result);
        $this->assertArrayHasKey('result', $result);
        $this->assertInstanceOf(TestCreateUserDto::class, $result['query']);
        $this->assertInstanceOf(ValidationResult::class, $result['result']);
        $this->assertTrue($result['result']->hasErrors());
    }

    /**
     * @return iterable<string, array{string, ServerRequestInterface}>
     */
    public static function wronglyTypedInput(): iterable
    {
        $input = ['qty' => 'abc', 'label' => 'x'];

        yield 'body' => ['storeTyped', (new ServerRequest('POST', new Uri('/')))->withParsedBody($input)];
        yield 'query string' => ['listTyped', (new ServerRequest('GET', new Uri('/')))->withQueryParams($input)];
    }

    #[DataProvider('wronglyTypedInput')]
    public function testAWrongInputTypeIsAValidationFailure(string $method, ServerRequestInterface $request): void
    {
        try {
            $this->createPipeline($request)->getParameters(new \ReflectionMethod(TestPayloadController::class, $method), [], []);
            $this->fail('Expected ValidationFailedException');
        } catch (ValidationFailedException $e) {
            $this->assertCount(1, $e->getViolations());
            $this->assertSame('qty', $e->getViolations()->get(0)->getPropertyPath());
            $this->assertStringContainsString('int', (string) $e->getViolations()->get(0)->getMessage());
        }
    }

    #[DataProvider('wronglyTypedInput')]
    public function testAWrongInputTypeIsReportedInTheValidationResult(string $method, ServerRequestInterface $request): void
    {
        $resolved = $this->createPipeline($request)->getParameters(
            new \ReflectionMethod(TestPayloadController::class, $method.'WithResult'),
            [],
            [],
        );

        $this->assertInstanceOf(TestTypedDto::class, $resolved['dto']);
        $this->assertInstanceOf(ValidationResult::class, $resolved['result']);
        $this->assertTrue($resolved['result']->hasErrors());
    }

    public function testNumericQueryStringValuesStillMapToInt(): void
    {
        $request = (new ServerRequest('GET', new Uri('/')))->withQueryParams(['qty' => '3', 'label' => 'x']);

        $resolved = $this->createPipeline($request)->getParameters(
            new \ReflectionMethod(TestPayloadController::class, 'listTyped'),
            [],
            [],
        );

        $this->assertInstanceOf(TestTypedDto::class, $resolved['dto']);
        $this->assertSame(3, $resolved['dto']->qty);
    }

    public function testValidationResultStaysNullWhenNoAttribute(): void
    {
        $request = $this->createRequest(['name' => 'John', 'email' => 'john@example.com']);

        $pipeline = $this->createPipeline($request);

        $reflection = new \ReflectionMethod(
            TestPayloadController::class,
            'storeDefault'
        );

        $result = $pipeline->getParameters($reflection, [
            ServerRequestInterface::class => $request,
        ], []);

        $this->assertArrayHasKey('dto', $result);
        $this->assertInstanceOf(TestCreateUserDto::class, $result['dto']);
        // ValidationResult should NOT be in resolved params since throwOnError defaults to true
        $this->assertArrayNotHasKey('result', $result);
    }

    /**
     * @param array<string, mixed> $parsedBody
     */
    private function createRequest(array $parsedBody): ServerRequestInterface
    {
        return (new ServerRequest(method: 'POST', uri: new Uri('/')))
            ->withParsedBody($parsedBody);
    }

    private function createPipeline(ServerRequestInterface $request): ResolverPipeline
    {
        // Empty real container: the terminal type-hint resolver finds nothing.
        $container = new class implements ContainerInterface {
            public function has(string $id): bool
            {
                return false;
            }

            public function get(string $id): mixed
            {
                throw new class('Not found') extends \RuntimeException implements NotFoundExceptionInterface {};
            }
        };

        return (new ResolverPipeline())
            ->addResolver(new AssociativeArrayResolver())
            ->addResolver(new TypeHintResolver())
            ->addResolver(new AttributeParameterResolver([
                new MapRequestPayloadResolver(
                    $this->serializer,
                    $request,
                    $this->validator
                ),
            ]))
            ->addResolver(new TypeHintContainerResolver($container));
    }
}
