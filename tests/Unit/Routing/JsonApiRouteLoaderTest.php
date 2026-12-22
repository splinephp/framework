<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Routing;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Spline\Framework\Routing\Loader\JsonApiRouteLoader;
use Spline\Framework\Security\AccessControl\AccessDecisionEngine;
use Spline\Framework\Security\Exception\AccessDeniedException;
use Spline\Framework\Security\Exception\AuthenticationException;
use Spline\Framework\Tests\Unit\Routing\fixtures\json_api\Article;
use Spline\Framework\Tests\Unit\Routing\fixtures\json_api\Report;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(JsonApiRouteLoader::class)]
final class JsonApiRouteLoaderTest extends TestCase
{
    private const WRITES = ['POST', 'PUT', 'PATCH', 'DELETE'];

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/spline-json-api-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        @unlink($this->dir.'/json_api.php');
        rmdir($this->dir);
    }

    /** Load routes from a configuration file with this body. */
    private function load(string $body, string $prefix = '/api'): RouteCollection
    {
        file_put_contents($this->dir.'/json_api.php', sprintf(
            "<?php\nuse %s;\nuse %s;\nreturn %s;\n",
            Article::class,
            Report::class,
            $body,
        ));

        return $this->loader($prefix)->load('json_api.php', 'json_api');
    }

    private function loader(string $prefix = '/api'): JsonApiRouteLoader
    {
        return new JsonApiRouteLoader(new FileLocator($this->dir), \stdClass::class, $prefix);
    }

    private function route(RouteCollection $routes, string $name): Route
    {
        return $routes->get($name) ?? self::fail(sprintf('Route "%s" was not registered.', $name));
    }

    public function testSupportsOnlyTheJsonApiType(): void
    {
        $this->assertTrue($this->loader()->supports('json_api.php', 'json_api'));
        $this->assertFalse($this->loader()->supports('json_api.php', 'array'));
        $this->assertFalse($this->loader()->supports('json_api.php'));
    }

    /**
     * @param list<string> $methods
     */
    #[DataProvider('operations')]
    public function testEachOperationGetsItsRoute(string $operation, string $path, array $methods): void
    {
        $route = $this->route($this->load('fn ($api) => $api->entities([Article::class])'), "api_article_{$operation}");

        $this->assertSame($path, $route->getPath());
        $this->assertSame($methods, $route->getMethods());
        $this->assertSame([\stdClass::class, 'handle'], $route->getDefault('_controller'));
        $this->assertSame(Article::class, $route->getDefault('entityClass'));
        $this->assertSame($operation, $route->getDefault('operation'));
        // Ids may be numeric or uuids; the resource layer resolves them.
        $this->assertNull($route->getRequirement('id'));
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function operations(): iterable
    {
        yield 'index' => ['index', '/api/article', ['GET']];
        yield 'show' => ['show', '/api/article/{id}', ['GET']];
        yield 'create' => ['create', '/api/article', ['POST']];
        yield 'update' => ['update', '/api/article/{id}', ['PATCH', 'PUT']];
        yield 'delete' => ['delete', '/api/article/{id}', ['DELETE']];
    }

    public function testEachRelationshipGetsAReadRoute(): void
    {
        $route = $this->route($this->load('fn ($api) => $api->entities([Article::class])'), 'api_article_related_comments');

        $this->assertSame('/api/article/{id}/comments', $route->getPath());
        $this->assertSame(['GET'], $route->getMethods());
        $this->assertSame('related', $route->getDefault('operation'));
        $this->assertSame('comments', $route->getDefault('relationship'));
    }

    public function testOnlyEnabledOperationsAreExposed(): void
    {
        $routes = $this->load("fn (\$api) => \$api->resource(Article::class)->key('post')->operations(['index' => true, 'delete' => false])");

        $this->assertSame(['api_post_index'], array_keys($routes->all()));
    }

    public function testThePrefixIsConfigurable(): void
    {
        $routes = $this->load('fn ($api) => $api->entities([Article::class])', '/v1');

        $this->assertSame('/v1/article', $this->route($routes, 'api_article_index')->getPath());
    }

    public function testAReadOnlyEntityNeverGetsWriteRoutes(): void
    {
        $routes = $this->load('fn ($api) => $api->entities([Report::class])');

        $this->assertNotNull($routes->get('api_report_index'));
        foreach (['create', 'update', 'delete'] as $operation) {
            $this->assertNull($routes->get("api_report_{$operation}"));
        }
        $this->assertNull($this->route($routes, 'api_report_index')->getDefault('_is_granted_roles'));
    }

    /**
     * @param list<mixed>|null $expected
     */
    #[DataProvider('roleDeclarations')]
    public function testRolesBecomeTheGroupsTheKernelEnforces(string $roles, ?array $expected): void
    {
        $routes = $this->load("fn (\$api) => \$api->entities([Article::class])->roles(Article::class, {$roles})");

        foreach ($routes as $name => $route) {
            $this->assertSame($expected, $route->getDefault('_is_granted_roles'), $name);
        }
    }

    /**
     * @return iterable<string, array{string, list<mixed>|null}>
     */
    public static function roleDeclarations(): iterable
    {
        $signedIn = ['roles' => ['IS_AUTHENTICATED'], 'methods' => self::WRITES];
        $users = ['roles' => ['ROLE_USER'], 'methods' => ['GET', 'HEAD']];
        $admins = ['roles' => ['ROLE_ADMIN'], 'methods' => self::WRITES];

        yield 'none: open reads, signed-in writes' => ['[]', [$signedIn]];
        yield 'flat: every route' => ["['ROLE_API']", [['ROLE_API']]];
        yield 'split' => ["['read' => ['ROLE_USER'], 'write' => ['ROLE_ADMIN']]", [$users, $admins]];
        yield 'only read: writes keep the default' => ["['read' => ['ROLE_USER']]", [$users, $signedIn]];
        yield 'only write' => ["['write' => ['ROLE_ADMIN']]", [$admins]];
        yield 'public on purpose' => ["['read' => [], 'write' => []]", null];
    }

    /** The groups in the form the engine reads them, not just in the form we wrote. */
    public function testAnUndeclaredWriteIsRefusedToAnAnonymousVisitor(): void
    {
        $groups = $this->route($this->load('fn ($api) => $api->entities([Article::class])'), 'api_article_create')
            ->getDefault('_is_granted_roles');
        $engine = new AccessDecisionEngine([]);

        $engine->enforceRoleGroups($groups, null, 'GET');

        try {
            $engine->enforceRoleGroups($groups, null, 'POST');
            $this->fail('An anonymous write was let through.');
        } catch (AuthenticationException|AccessDeniedException) {
            $this->addToAssertionCount(1);
        }
    }

    /** setResourceConfig() skips the configurator's own check of the keys. */
    public function testAMisspelledRolesKeyIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown roles key(s) "raed"');

        $this->load("fn (\$api) => \$api->setResourceConfig(Article::class, ['resource_key' => 'article', 'operations' => ['index' => true], 'roles' => ['raed' => ['ROLE_USER']]])");
    }

    public function testAMissingResourceKeyIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing "resource_key"');

        $this->load("fn (\$api) => \$api->setResourceConfig(Article::class, ['operations' => ['index' => true]])");
    }

    public function testAFileThatReturnsNoClosureIsRefused(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('must return a closure');

        $this->load('[]');
    }

    /** What lets the router rebuild its cache in development. */
    public function testTheConfigurationFileIsTracked(): void
    {
        $routes = $this->load('fn ($api) => $api->entities([Article::class])');
        $files = array_map(strval(...), array_filter($routes->getResources(), static fn ($r) => $r instanceof FileResource));

        $this->assertContains(realpath($this->dir.'/json_api.php'), $files);
    }
}
