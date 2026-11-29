<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\App;

use Doctrine\DBAL\Exception as DbalException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Spline\Framework\Core\ApplicationState;
use Spline\Framework\Core\Kernel;
use Spline\Framework\Core\ResetInterface;
use Spline\Framework\Exception\ExceptionHandlerInterface;
use Spline\Framework\Resolver\AssociativeArrayResolver;
use Spline\Framework\Resolver\AttributeParameterResolver;
use Spline\Framework\Resolver\DefaultValueResolver;
use Spline\Framework\Resolver\MapEntityResolver;
use Spline\Framework\Resolver\MapQueryParameterResolver;
use Spline\Framework\Resolver\MapRequestPayloadResolver;
use Spline\Framework\Resolver\ParameterResolverInterface;
use Spline\Framework\Resolver\ResolverPipeline;
use Spline\Framework\Resolver\TypeHintContainerResolver;
use Spline\Framework\Resolver\TypeHintResolver;
use Spline\Framework\Resolver\UserResolver;
use Spline\Framework\Security\BruteForce\BruteForceProtectionInterface;
use Spline\Framework\Security\Csrf\CsrfTokenManager;
use Spline\Framework\Security\Csrf\CsrfTokenManagerInterface;
use Spline\Framework\Security\TwoFactor\TotpService;
use Spline\Framework\Security\TwoFactor\UserTotpSecretRepositoryInterface;
use Spline\Framework\Security\User\UserProviderInterface;
use Spline\Framework\Tests\App\Entity\UserTotpSecret;
use Spline\Framework\Tests\App\Repository\UserTotpSecretRepository;
use Spline\Http\Response;
use Spline\Http\ServerRequest;
use Spline\Http\Stream;
use Spline\Http\Uri;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\ArrayDenormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Application container with hardwired application-specific services.
 *
 * This class extends the abstract Kernel and provides concrete service implementations
 * specific to this application, such as user providers, TOTP services, and default props.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class App extends Kernel
{
    private ?CsrfTokenManagerInterface $csrfTokenManager = null;
    private ?UserProviderInterface $userProvider = null;
    private ?BruteForceProtectionInterface $bruteForceProtection = null;
    private ?TotpService $totpServiceInstance = null;

    /**
     * @param array<string, mixed>                          $authenticators
     * @param array<class-string, array<int|string, mixed>> $controllers
     * @param array<string, string>                         $fileMap
     * @param array<string, object>                         $instances
     * @param array<class-string, class-string>             $repositories
     */
    public function __construct(
        string $baseDir,
        LoaderInterface $routeLoader,
        LoggerInterface $logger,
        private string $userProviderClass,
        array $authenticators = [],
        array $controllers = [],
        array $fileMap = [],
        array $instances = [],
        array $repositories = [],
    ) {
        $this->baseDir = $baseDir;
        $this->routeLoader = $routeLoader;
        $this->logger = $logger;
        $this->authenticators = $authenticators;
        $this->controllers = $controllers;
        $this->fileMap = $fileMap;
        $this->instances = $instances;
        $this->configureRepositories($repositories);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->state?->reset();

        try {
            // Fresh request-scoped state. createState() rejects an untrusted
            // Host header before the state (and its base URL) exists.
            $this->state = $this->createState($request);
            $response = $this->handleAuthentication($request);
        } catch (\Throwable $e) {
            $response = $this->exceptionHandler()->handle($e, $request);
        }

        return $this->prepareResponse()->prepare($request, $response);
    }

    // ============================================================================
    // APPLICATION-SPECIFIC SERVICES (Hardwired)
    // ============================================================================

    /**
     * Get user provider (repository-based).
     *
     * @throws DbalException
     */
    /**
     * Exercises the kernel's configureExceptionHandler() hook: a formatter
     * for a MIME type nothing else registers, so the hook's effect is
     * observable without changing how any other test's errors render.
     */
    protected function configureExceptionHandler(ExceptionHandlerInterface $handler): ExceptionHandlerInterface
    {
        $handler->registerFormatter('application/x-test-error', static fn (array $data) => new Response(
            $data['status'] ?? 500,
            ['Content-Type' => 'application/x-test-error'],
            'hooked: '.($data['title'] ?? 'Error'),
        ));

        return $handler;
    }

    public function userProvider(): UserProviderInterface
    {
        $provider = $this->getRepository($this->userProviderClass);

        if (!$provider instanceof UserProviderInterface) {
            throw new \LogicException(sprintf('Repository "%s" must implement %s.', $this->userProviderClass, UserProviderInterface::class));
        }

        return $this->userProvider ??= $provider;
    }

    /**
     * Get CSRF token manager.
     */
    public function csrfTokenManager(): CsrfTokenManagerInterface
    {
        return $this->csrfTokenManager ??= new CsrfTokenManager($this->session());
    }

    /**
     * Get brute force protection service (stub for testing).
     */
    #[\Spline\Framework\Attributes\Service]
    public function bruteForceProtection(): BruteForceProtectionInterface
    {
        return $this->bruteForceProtection ??= new StubBruteForceProtection();
    }

    /**
     * Register (or replace) one controller's dependency configuration.
     *
     * Only the given key is touched, so a test can wire its own fixture
     * controller without disturbing the entries that came from
     * tests/fixtures/config/controllers.php.
     *
     * @param class-string             $id
     * @param array<int|string, mixed> $dependencies
     */
    public function withController(string $id, array $dependencies): self
    {
        $this->controllers[$id] = $dependencies;

        return $this;
    }

    /**
     * @throws \RuntimeException if called outside test environment
     */
    public function initializeTestState(): self
    {
        if (!$this->environment()->isTest()) {
            throw new \RuntimeException('initializeTestState() can only be called in test environment');
        }

        if (null === $this->state) {
            // Create minimal test request
            $request = new ServerRequest(
                method: 'GET',
                uri: new Uri('http://127.0.0.1'),
                headers: [],
                body: Stream::create(''),
                version: '1.1',
                serverParams: [
                    'HTTP_HOST' => '127.0.0.1',
                    'REQUEST_METHOD' => 'GET',
                    'REQUEST_URI' => '/',
                    'SERVER_PROTOCOL' => 'HTTP/1.1',
                ]
            );

            $this->state = new ApplicationState($request, $this->baseDir, $this->firewallConfig, $this->varDir());
        }

        return $this;
    }

    /**
     * Get TOTP service for two-factor authentication.
     *
     * @throws DbalException
     */
    #[\Spline\Framework\Attributes\Service]
    public function totpService(): TotpService
    {
        return $this->totpServiceInstance ??= new TotpService(
            $this->entityManager(),
            $this->totpSecretRepository(),
            UserTotpSecret::class,
            new Clock(),
            'Spline Test',
            events: $this->eventDispatcher(),
        );
    }

    /**
     * Register an additional authenticator at runtime (test helper).
     */
    public function registerAuthenticator(string $name, \Closure $factory): static
    {
        $this->authenticators[$name] = $factory;

        return $this;
    }

    /**
     * Reset application state, including entity-manager-dependent service caches.
     */
    public function reset(): void
    {
        $this->state?->reset();
        $this->state = null;

        $this->debugStack->resetQueries();
        $this->entityManagerFactory?->reset();
        $this->emitter = null;
        $this->environment = null;

        if ($this->router) {
            if ($this->router instanceof ResetInterface) {
                $this->router->reset();
            }
            $this->router = null;
        }

        $this->resetServiceInstances();
        $this->userProvider = null;
        $this->csrfTokenManager = null;
        $this->totpServiceInstance = null;
        $this->parameterResolver = null;
    }

    // ============================================================================
    // ABSTRACT KERNEL METHOD IMPLEMENTATIONS
    // ============================================================================

    public function serializer(): SerializerInterface
    {
        return $this->serializer ??= new Serializer(
            [new ObjectNormalizer(), new ArrayDenormalizer()],
            [new JsonEncoder()]
        );
    }

    public function parameterResolver(): ParameterResolverInterface
    {
        $serializer = $this->serializer();
        assert($serializer instanceof DenormalizerInterface);

        return $this->parameterResolver ??= (new ResolverPipeline())
            ->addResolver(new AssociativeArrayResolver())
            ->addResolver(new TypeHintResolver())
            ->addResolver(new AttributeParameterResolver([
                new UserResolver($this->tokenStorage()),
                new MapQueryParameterResolver($this->request()),
                new MapEntityResolver($this->entityManager()),
                new MapRequestPayloadResolver(
                    $serializer,
                    $this->request(),
                    $this->validator()
                ),
            ]))
            ->addResolver(new TypeHintContainerResolver($this))
            ->addResolver(new DefaultValueResolver());
    }

    public function validator(): ValidatorInterface
    {
        return $this->validator ??= Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();
    }

    /**
     * @throws DbalException
     */
    private function totpSecretRepository(): UserTotpSecretRepositoryInterface
    {
        $repository = $this->getRepository(UserTotpSecretRepository::class);

        if (!$repository instanceof UserTotpSecretRepositoryInterface) {
            throw new \LogicException(sprintf('Repository "%s" must implement %s.', UserTotpSecretRepository::class, UserTotpSecretRepositoryInterface::class));
        }

        return $repository;
    }

    private ?\Closure $declaredEventDispatcher = null;

    /**
     * Drop the config/services.php declaration of the PSR-14 dispatcher and
     * the cached instance, so eventDispatcher() takes the branch an
     * application without such a declaration takes: the one the container
     * layer fills. Test seam only; {@see restoreDeclaredEventDispatcher()}
     * puts it back, because the test app is shared across a run.
     */
    public function forgetDeclaredEventDispatcher(): void
    {
        $id = \Psr\EventDispatcher\EventDispatcherInterface::class;

        $this->declaredEventDispatcher = $this->services[$id] ?? null;
        unset($this->services[$id]);
        $this->dropCachedEventDispatcher();
    }

    public function restoreDeclaredEventDispatcher(): void
    {
        $id = \Psr\EventDispatcher\EventDispatcherInterface::class;

        if (null !== $this->declaredEventDispatcher) {
            $this->services[$id] = $this->declaredEventDispatcher;
        }

        $this->declaredEventDispatcher = null;
        $this->dropCachedEventDispatcher();
    }

    /**
     * Both collaborators captured the previous dispatcher; rebuild them
     * lazily, exactly as Kernel::setEventDispatcher() does.
     */
    private function dropCachedEventDispatcher(): void
    {
        $this->eventDispatcher = null;
        $this->prepareResponse = null;
        $this->exceptionHandler = null;
    }
}
