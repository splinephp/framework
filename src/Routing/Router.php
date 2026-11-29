<?php

declare(strict_types=1);

namespace Spline\Framework\Routing;

use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Core\ResetInterface;
use Spline\Framework\Http\TrustedHosts;
use Symfony\Component\Config\ConfigCacheFactory;
use Symfony\Component\Config\ConfigCacheFactoryInterface;
use Symfony\Component\Config\ConfigCacheInterface;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Routing\Generator\CompiledUrlGenerator;
use Symfony\Component\Routing\Generator\Dumper\CompiledUrlGeneratorDumper;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Matcher\CompiledUrlMatcher;
use Symfony\Component\Routing\Matcher\Dumper\CompiledUrlMatcherDumper;
use Symfony\Component\Routing\Matcher\UrlMatcherInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

/**
 * Router implementation for matching requests and generating URLs.
 *
 * Memory Leak Prevention:
 * - Static route cache is cleared in reset() to prevent unbounded growth
 * - Request context is nullified to release query strings and path data
 * - Matcher and generator instances are cleared to free compiled route data
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class Router implements RouterInterface, ResetInterface
{
    private ?UrlMatcherInterface $matcher = null;
    private ?UrlGeneratorInterface $generator = null;
    private ?RequestContext $context = null;
    private ?RouteCollection $collection = null;
    private ?ConfigCacheFactoryInterface $configCacheFactory = null;
    private ?TrustedHosts $trustedHosts = null;

    /**
     * Projections of the route collection, by key, for the life of the
     * request. Cleared in reset() with everything else route-shaped.
     *
     * @var array<string, mixed>
     */
    private array $routeData = [];

    /**
     * Static cache for compiled routes. Cleared in reset() to prevent memory leaks
     * in long-running workers.
     *
     * @var array<string, array<string, mixed>>|null
     */
    private static ?array $routeCache = [];

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        private readonly LoaderInterface $routeLoader,
        private readonly mixed $routeResource,
        private array $options = [],
    ) {
        $this->setDefaultOptions();
    }

    private function setDefaultOptions(): void
    {
        $this->options = array_merge([
            'cache_dir' => null,
            'debug' => false,
            'resource_type' => null,
            'strict_requirements' => true,
            // Allowlist of hostnames the router may take from the incoming request
            // when building absolute URLs. Empty = trust the request Host header
            // (fine behind a trusted proxy/load balancer that pins Host, unsafe
            // otherwise). Populate it in production to block Host-header poisoning
            // of generated links (e.g. password-reset URLs). Takes the same
            // entries as Symfony's framework.trusted_hosts (regexes such as
            // "^(.+\.)?example\.com$") plus "example.com" / "*.example.com"
            // shorthands — see TrustedHosts. The kernel applies the same list
            // before request state is built; this covers standalone router use.
            'trusted_hosts' => [],
        ], $this->options);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws \Exception
     */
    public function match(ServerRequestInterface $request): array
    {
        $this->ensureContext($request);

        return $this->matchPath($request->getUri()->getPath());
    }

    /**
     * @return array<string, mixed>
     *
     * @throws \Exception
     */
    public function matchPath(string $pathinfo): array
    {
        return $this->getMatcher()->match($pathinfo);
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @throws \Exception
     */
    public function generateUrl(
        string $name,
        array $parameters = [],
        int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH,
    ): string {
        return $this->getUrlGenerator()->generate($name, $parameters, $referenceType);
    }

    /**
     * @throws \Exception
     */
    public function getUrlGenerator(): UrlGeneratorInterface
    {
        if (isset($this->generator)) {
            return $this->generator;
        }

        if (null === $this->options['cache_dir']) {
            $routes = $this->getRouteCollection();
            $generatorDumper = new CompiledUrlGeneratorDumper($routes);
            $routes = array_merge(
                $generatorDumper->getCompiledRoutes(),
                $generatorDumper->getCompiledAliases()
            );

            $this->generator = new CompiledUrlGenerator($routes, $this->getContext());
        } else {
            $cache = $this->getConfigCacheFactory()->cache(
                $this->options['cache_dir'].'/url_generating_routes.php',
                function (ConfigCacheInterface $cache) {
                    $dumper = new CompiledUrlGeneratorDumper($this->getRouteCollection());
                    $cache->write($dumper->dump(), $this->getRouteCollection()->getResources());
                    unset(self::$routeCache[$cache->getPath()]);
                }
            );

            $this->generator = new CompiledUrlGenerator(
                self::getCompiledRoutes($cache->getPath()),
                $this->getContext()
            );
        }

        $this->generator->setStrictRequirements($this->options['strict_requirements']);

        return $this->generator;
    }

    /**
     * Get the URL matcher instance.
     *
     * @throws \Exception
     */
    private function getMatcher(): UrlMatcherInterface
    {
        if (isset($this->matcher)) {
            return $this->matcher;
        }

        if (null === $this->options['cache_dir']) {
            $routes = $this->getRouteCollection();
            $routes = (new CompiledUrlMatcherDumper($routes))->getCompiledRoutes();
            $this->matcher = new CompiledUrlMatcher($routes, $this->getContext());

            return $this->matcher;
        }

        $cache = $this->getConfigCacheFactory()->cache(
            $this->options['cache_dir'].'/url_matching_routes.php',
            function (ConfigCacheInterface $cache) {
                $dumper = new CompiledUrlMatcherDumper($this->getRouteCollection());
                $cache->write($dumper->dump(), $this->getRouteCollection()->getResources());
                unset(self::$routeCache[$cache->getPath()]);
            }
        );

        return $this->matcher = new CompiledUrlMatcher(
            self::getCompiledRoutes($cache->getPath()),
            $this->getContext()
        );
    }

    /**
     * @param \Closure(RouteCollection): array<mixed> $project
     *
     * @return array<mixed>
     *
     * @throws \Exception
     */
    public function cachedRouteData(string $key, \Closure $project): array
    {
        if (\array_key_exists($key, $this->routeData)) {
            return $this->routeData[$key];
        }

        if (!preg_match('/^[a-z0-9_-]++$/', $key)) {
            throw new \InvalidArgumentException(sprintf('Route data key "%s" is not a usable filename: expected [a-z0-9_-].', $key));
        }

        if (null === $this->options['cache_dir']) {
            return $this->routeData[$key] = $project($this->getRouteCollection());
        }

        $cache = $this->getConfigCacheFactory()->cache(
            $this->options['cache_dir'].'/route_data_'.$key.'.php',
            function (ConfigCacheInterface $cache) use ($project) {
                $routes = $this->getRouteCollection();

                $cache->write(
                    '<?php return '.var_export($project($routes), true).";\n",
                    $routes->getResources()
                );
                unset(self::$routeCache[$cache->getPath()]);
            }
        );

        return $this->routeData[$key] = self::getCompiledRoutes($cache->getPath());
    }

    /**
     * Get the route collection.
     *
     * @throws \Exception
     */
    public function getRouteCollection(): RouteCollection
    {
        return $this->collection ??= $this->routeLoader->load(
            $this->routeResource,
            $this->options['resource_type']
        );
    }

    /**
     * Get or create the request context.
     */
    private function getContext(): RequestContext
    {
        return $this->context ??= new RequestContext();
    }

    /**
     * Ensure context is initialized from request.
     */
    private function ensureContext(ServerRequestInterface $request): void
    {
        $uri = $request->getUri();
        $scheme = strtolower($uri->getScheme());
        $host = $uri->getHost();
        $port = $uri->getPort();

        $this->assertHostTrusted($host);

        if (null === $this->context) {
            $this->setContext(new RequestContext());
        }

        $this->getContext()
            ->setMethod($request->getMethod())
            ->setHost($host)
            ->setScheme($scheme)
            // Only apply the request's port to the scheme actually in use; the
            // other scheme keeps its standard default. Setting both to the same
            // incoming port made an HTTP request on :8080 generate HTTPS URLs on
            // :8080. Both are reset every request so a stale port cannot carry
            // over in long-running workers.
            ->setHttpPort('http' === $scheme ? ($port ?: 80) : 80)
            ->setHttpsPort('https' === $scheme ? ($port ?: 443) : 443)
            ->setPathInfo($uri->getPath())
            ->setQueryString($uri->getQuery());
    }

    /**
     * Reject a request Host that is not in the configured allowlist.
     *
     * A no-op when 'trusted_hosts' is empty (opt-in). When configured, an
     * unlisted host throws instead of being propagated into generated URLs.
     *
     * @throws \Spline\Framework\Exception\UntrustedHostException
     */
    private function assertHostTrusted(string $host): void
    {
        $this->trustedHosts()->assert($host);
    }

    public function trustedHosts(): TrustedHosts
    {
        return $this->trustedHosts ??= new TrustedHosts($this->options['trusted_hosts'] ?? []);
    }

    /**
     * Set the request context.
     */
    public function setContext(RequestContext $context): void
    {
        $this->context = $context;

        if (isset($this->matcher)) {
            $this->matcher->setContext($context);
        }
        if (isset($this->generator)) {
            $this->generator->setContext($context);
        }
    }

    /**
     * Get the config cache factory.
     */
    private function getConfigCacheFactory(): ConfigCacheFactoryInterface
    {
        return $this->configCacheFactory ??= new ConfigCacheFactory($this->options['debug']);
    }

    /**
     * Get compiled routes from cache file.
     *
     * @return array<string, mixed>
     */
    private static function getCompiledRoutes(string $path): array
    {
        if ([] === self::$routeCache && \function_exists('opcache_invalidate')
            && filter_var(\ini_get('opcache.enable'), \FILTER_VALIDATE_BOOL)
            && (!\in_array(\PHP_SAPI, ['cli', 'phpdbg', 'embed'], true)
                || filter_var(\ini_get('opcache.enable_cli'), \FILTER_VALIDATE_BOOL))) {
            self::$routeCache = null;
        }

        if (null === self::$routeCache) {
            return require $path;
        }

        return self::$routeCache[$path] ??= require $path;
    }

    /**
     * Reset the router state to prevent memory leaks in long-running workers.
     *
     * Clears:
     * - Request context (contains path and query strings)
     * - Matcher and generator instances
     * - Route collection
     * - Static route cache (prevents unbounded growth)
     */
    public function reset(): void
    {
        $this->context = null;
        $this->matcher = null;
        $this->generator = null;
        $this->collection = null;
        $this->routeData = [];

        // Clear static route cache to prevent memory leaks in long-running workers
        // This is critical for RoadRunner/FrankenPHP where the same process handles
        // multiple requests and static variables persist across requests
        self::$routeCache = [];
    }
}
