<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Resolver;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Spline\Framework\Resolver\ParameterResolverInterface;
use Spline\Framework\Resolver\TypeHintContainerResolver;

#[CoversClass(TypeHintContainerResolver::class)]
class TypeHintContainerResolverTest extends TestCase
{
    private ContainerInterface&MockObject $container;
    private ParameterResolverInterface $resolver;

    protected function setUp(): void
    {
        $this->container = $this->createMock(ContainerInterface::class);
        $this->resolver = new TypeHintContainerResolver($this->container);
    }

    public function testResolveTypeHintedParameter(): void
    {
        $reflection = new \ReflectionFunction(function (TestDependency $param) {});
        $providedParameters = [];
        $resolvedParameters = [];

        $this->container->expects($this->once())
            ->method('has')
            ->with(TestDependency::class)
            ->willReturn(true);

        $this->container->expects($this->once())
            ->method('get')
            ->with(TestDependency::class)
            ->willReturn(new TestDependency());

        $result = $this->resolver->getParameters($reflection, $providedParameters, $resolvedParameters);

        $this->assertInstanceOf(TestDependency::class, $result['param']);
    }

    public function testSkipAlreadyResolvedParameter(): void
    {
        $reflection = new \ReflectionFunction(function (TestDependency $param) {});
        $providedParameters = [];
        $resolvedParameters = ['param' => new TestDependency()];

        $this->container->expects($this->never())->method('has');
        $this->container->expects($this->never())->method('get');

        $result = $this->resolver->getParameters($reflection, $providedParameters, $resolvedParameters);

        $this->assertSame($resolvedParameters, $result);
    }

    public function testSkipNonTypeHintedParameter(): void
    {
        $reflection = new \ReflectionFunction(function ($param) {});
        $providedParameters = [];
        $resolvedParameters = [];

        $this->container->expects($this->never())->method('has');
        $this->container->expects($this->never())->method('get');

        $result = $this->resolver->getParameters($reflection, $providedParameters, $resolvedParameters);

        $this->assertSame($resolvedParameters, $result);
    }

    public function testSkipBuiltinTypeParameter(): void
    {
        $reflection = new \ReflectionFunction(function (string $param) {});
        $providedParameters = [];
        $resolvedParameters = [];

        $this->container->expects($this->never())->method('has');
        $this->container->expects($this->never())->method('get');

        $result = $this->resolver->getParameters($reflection, $providedParameters, $resolvedParameters);

        $this->assertSame($resolvedParameters, $result);
    }
}
