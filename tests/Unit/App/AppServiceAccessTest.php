<?php

namespace Spline\Framework\Tests\Unit\App;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Spline\Framework\Exception\ExceptionHandler;
use Spline\Framework\Resolver\ParameterResolverInterface;
use Spline\Framework\Security\Token\TokenStorageInterface;
use Spline\Framework\Tests\Case\AppTestCase;
use Spline\Http\EmitterInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class AppServiceAccessTest extends AppTestCase
{
    /**
     * @param class-string $expectedClass
     */
    #[DataProvider('serviceAccessProvider')]
    public function testAppServiceAccess(string $method, string $expectedClass): void
    {
        $app = $this->app();

        $service = $app->$method();

        $this->assertInstanceOf($expectedClass, $service);
    }

    /**
     * @return array<string, mixed>
     */
    public static function serviceAccessProvider(): array
    {
        return [
            'Emitter' => ['emitter', EmitterInterface::class],
            'EntityManager' => ['entityManager', EntityManagerInterface::class],
            'ExceptionHandler' => ['exceptionHandler', ExceptionHandler::class],
            'ParameterResolver' => ['parameterResolver', ParameterResolverInterface::class],
            'Serializer' => ['serializer', SerializerInterface::class],
            'Session' => ['session', SessionInterface::class],
            'TokenStorage' => ['tokenStorage', TokenStorageInterface::class],
            'Validator' => ['validator', ValidatorInterface::class],
        ];
    }
}
