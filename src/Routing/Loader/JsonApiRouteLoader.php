<?php

declare(strict_types=1);

namespace Spline\Framework\Routing\Loader;

use Doctrine\ORM\Mapping\Entity;
use Spline\Framework\Security\AuthenticationTrustResolverInterface;
use Spline\JsonApi\JsonApiConfigurator;
use Symfony\Component\Config\FileLocatorInterface;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\Config\Resource\ReflectionClassResource;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Generates the CRUD and relationship routes of the resources declared in a
 * JSON:API configuration file. Needs the spline/json-api package.
 *
 * Every route points at one controller, with the `entityClass`, `operation`
 * and, for related resources, `relationship` it is for in its defaults.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final class JsonApiRouteLoader extends Loader
{
    /**
     * HTTP methods the generated write routes answer to. HEAD is absent: the
     * router treats it as GET, so it belongs to the read gate.
     */
    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /** operation => [path suffix, methods, whether it writes] */
    private const OPERATIONS = [
        'index' => ['', ['GET'], false],
        'show' => ['/{id}', ['GET'], false],
        'create' => ['', ['POST'], true],
        'update' => ['/{id}', ['PATCH', 'PUT'], true],
        'delete' => ['/{id}', ['DELETE'], true],
    ];

    /**
     * @param class-string $controllerClass its `handle` method answers every generated route
     */
    public function __construct(
        private readonly FileLocatorInterface $fileLocator,
        private readonly string $controllerClass,
        private readonly string $prefix = '/api',
        ?string $env = null,
    ) {
        parent::__construct($env);
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        /** @var string $filePath */
        $filePath = $this->fileLocator->locate($resource);
        $closure = require $filePath;

        if (!is_callable($closure)) {
            throw new \RuntimeException(sprintf('The JSON:API configuration file "%s" must return a closure.', $filePath));
        }

        $configurator = new JsonApiConfigurator();
        $closure($configurator);

        $routes = new RouteCollection();
        $routes->addResource(new FileResource($filePath));

        foreach ($configurator->buildConfig() as $entityClass => $config) {
            if (!class_exists($entityClass)) {
                throw new \InvalidArgumentException(sprintf('Configured JSON:API entity class "%s" does not exist.', $entityClass));
            }

            // An entity can declare its own operations and relationships.
            $routes->addResource(new ReflectionClassResource(new \ReflectionClass($entityClass)));
            $routes->addCollection($this->entityRoutes($entityClass, $config));
        }

        return $routes;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return 'json_api' === $type;
    }

    /**
     * @param class-string         $entityClass
     * @param array<string, mixed> $config
     */
    private function entityRoutes(string $entityClass, array $config): RouteCollection
    {
        $key = $config['resource_key'] ?? null;

        if (!is_string($key) || '' === $key) {
            throw new \InvalidArgumentException(sprintf('Missing "resource_key" for entity "%s".', $entityClass));
        }

        $readOnly = $this->isReadOnly($entityClass);
        $routes = new RouteCollection();
        $writes = false;

        foreach (self::OPERATIONS as $operation => [$suffix, $methods, $isWrite]) {
            if (!($config['operations'][$operation] ?? false) || ($isWrite && $readOnly)) {
                continue;
            }

            $writes = $writes || $isWrite;
            $routes->add("api_{$key}_{$operation}", $this->route("/{$key}{$suffix}", $methods, $operation, $entityClass));
        }

        foreach ($config['relationships'] ?? [] as $relationship) {
            $route = $this->route("/{$key}/{id}/{$relationship}", ['GET'], 'related', $entityClass);
            $route->setDefault('relationship', $relationship);
            $routes->add("api_{$key}_related_{$relationship}", $route);
        }

        // The same default #[IsGranted] produces, so the kernel applies the
        // role hierarchy and refuses before the controller is reached.
        $roleGroups = $this->roleGroups($entityClass, $config['roles'] ?? [], $writes);

        if ([] !== $roleGroups) {
            $routes->addDefaults(['_is_granted_roles' => $roleGroups]);
        }

        return $routes;
    }

    /**
     * @param list<string> $methods
     */
    private function route(string $path, array $methods, string $operation, string $entityClass): Route
    {
        return new Route(
            path: $this->prefix.$path,
            defaults: [
                '_controller' => [$this->controllerClass, 'handle'],
                'entityClass' => $entityClass,
                'operation' => $operation,
            ],
            methods: $methods,
        );
    }

    /**
     * Normalise the declared roles into the groups the kernel enforces.
     *
     * A flat list guards every route of the entity. A `read`/`write` map
     * splits the gate by operation kind; a key that is present but empty
     * leaves that side open on purpose.
     *
     * Generated writes are never open by accident: without declared write
     * roles they require a signed-in user. Public writes have to be asked for
     * with `['read' => [], 'write' => []]`.
     *
     * @return list<list<string>|array{roles: list<string>, methods: list<string>}>
     */
    private function roleGroups(string $entityClass, mixed $roles, bool $hasWriteRoutes): array
    {
        if (!is_array($roles)) {
            throw new \InvalidArgumentException(sprintf('The roles of entity "%s" must be an array.', $entityClass));
        }

        $defaultWriteGate = $hasWriteRoutes
            ? [['roles' => [AuthenticationTrustResolverInterface::IS_AUTHENTICATED], 'methods' => self::WRITE_METHODS]]
            : [];

        if (array_is_list($roles)) {
            $flat = $this->roleNames($roles);

            return [] !== $flat ? [$flat] : $defaultWriteGate;
        }

        // A misspelled "read" would leave that side public without a trace.
        $unknown = array_diff(array_keys($roles), ['read', 'write']);
        if ([] !== $unknown) {
            throw new \InvalidArgumentException(sprintf('Unknown roles key(s) "%s" for entity "%s"; expected "read" and/or "write".', implode('", "', $unknown), $entityClass));
        }

        $groups = [];
        $read = $this->roleNames((array) ($roles['read'] ?? []));

        if ([] !== $read) {
            $groups[] = ['roles' => $read, 'methods' => ['GET', 'HEAD']];
        }

        if (!array_key_exists('write', $roles)) {
            return [...$groups, ...$defaultWriteGate];
        }

        $write = $this->roleNames((array) $roles['write']);

        if ([] !== $write) {
            $groups[] = ['roles' => $write, 'methods' => self::WRITE_METHODS];
        }

        return $groups;
    }

    /**
     * @param array<array-key, mixed> $roles
     *
     * @return list<string>
     */
    private function roleNames(array $roles): array
    {
        return array_values(array_filter(
            $roles,
            static fn (mixed $role): bool => is_string($role) && '' !== $role,
        ));
    }

    /**
     * Whether Doctrine maps the entity as `#[Entity(readOnly: true)]`. Such an
     * entity gets no write routes, whatever its configuration says.
     *
     * @param class-string $entityClass
     */
    private function isReadOnly(string $entityClass): bool
    {
        $attribute = (new \ReflectionClass($entityClass))->getAttributes(Entity::class)[0] ?? null;

        return null !== $attribute && $attribute->newInstance()->readOnly;
    }
}
