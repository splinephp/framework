<?php

declare(strict_types=1);

namespace Spline\Framework\Core;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Spline\Framework\DependencyInjection\ParameterAccessorInterface;
use Spline\Framework\DependencyInjection\ServiceDescription;
use Spline\Framework\Inertia\InertiaRendererInterface;
use Spline\Framework\Resolver\ParameterResolverInterface;
use Spline\Framework\Security\Csrf\CsrfTokenManagerInterface;
use Spline\Framework\Security\RoleHierarchy;
use Spline\Framework\Security\Token\TokenStorageInterface;
use Spline\Framework\Security\User\UserProviderInterface;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Application interface defining the contract between framework and application.
 *
 * This interface represents what the framework core expects from a concrete
 * application implementation. It extends PSR interfaces for interoperability
 * and defines the essential services that framework components depend on.
 *
 * Implementations should extend the abstract Kernel class which provides
 * the core infrastructure (routing, middleware, DI container).
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
interface AppInterface extends ContainerInterface, RequestHandlerInterface, ResetInterface, ParameterAccessorInterface
{
    // ============================================================================
    // ENVIRONMENT & CONFIGURATION
    // ============================================================================

    public function environment(): Environment;

    /**
     * @return array<mixed>|bool|string|int|float|null
     */
    public function getParameter(string $name): array|bool|string|int|float|null;

    public function hasParameter(string $name): bool;

    /**
     * All configured firewalls, keyed by name, in declaration order.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getFirewalls(): array;

    /**
     * The configured access-control rules, in declaration order.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAccessControlRules(): array;

    public function getRoleHierarchy(): ?RoleHierarchy;

    // ============================================================================
    // CORE SERVICES
    // ============================================================================

    public function serializer(): SerializerInterface;

    public function parameterResolver(): ParameterResolverInterface;

    public function validator(): ValidatorInterface;

    public function entityManager(): EntityManagerInterface;

    // ============================================================================
    // CONTROLLERS
    // ============================================================================

    /**
     * Resolve (instantiating and caching if needed) the controller instance
     * registered under $id in the DI container.
     */
    public function getController(string $id): object;

    /**
     * Prime request-scoped state with a synthetic request, for callers that
     * need the container (e.g. getController()) outside of a real HTTP
     * request/response cycle — CLI commands and test suites.
     */
    public function initializeConsoleState(): static;

    /**
     * The resolved listener wiring the kernel dispatches through: a name, an
     * event, a `[class, method]` pair and a priority, highest first. Read by
     * `debug:events`; see {@see AppEvents}.
     *
     * @return array<string, array{event: string, listener: array{0: class-string, 1: string}, priority: int}>
     */
    public function listenerMap(): array;

    /**
     * Every id the container answers from a table, with where it comes from.
     * Read by `debug:container`; see {@see AppContainer::describeServices()}.
     *
     * @return list<ServiceDescription>
     */
    public function describeServices(): array;

    /**
     * Where one id comes from on get(), without resolving it; null when
     * nothing answers it. Read by `debug:container`.
     */
    public function describeService(string $id): ?ServiceDescription;

    // ============================================================================
    // REQUEST & SESSION
    // ============================================================================

    public function request(): ServerRequestInterface;

    public function session(): FlashBagAwareSessionInterface;

    // ============================================================================
    // SECURITY
    // ============================================================================

    public function tokenStorage(): TokenStorageInterface;

    public function userProvider(): UserProviderInterface;

    public function csrfTokenManager(): CsrfTokenManagerInterface;

    public function inertia(): InertiaRendererInterface;

    // ============================================================================
    // ROUTING
    // ============================================================================

    /**
     * @param array<string, mixed> $parameters
     */
    public function generateUrl(
        string $name,
        array $parameters = [],
        int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH,
    ): string;

    public function urlGenerator(): UrlGeneratorInterface;
}
