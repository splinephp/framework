<?php

declare(strict_types=1);

namespace Spline\Framework\Toolkit;

/**
 * A smart extension of Closures with
 * magic dependency injection based on the
 * defined variable names.
 *
 * @author    Bastian Allgeier <bastian@getkirby.com>
 * @author    Maarten Thiebou
 *
 * @see      https://getkirby.com
 *
 * @copyright Bastian Allgeier GmbH
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class Controller
{
    /**
     * Cached parameter list of the wrapped closure.
     *
     * @var list<\ReflectionParameter>|null
     */
    protected ?array $params = null;

    public function __construct(
        protected \Closure $function,
    ) {
    }

    /**
     * Get arguments for the closure based on available data.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     *
     * @throws \ReflectionException
     */
    public function arguments(array $data = []): array
    {
        $this->params ??= (new \ReflectionFunction($this->function))->getParameters();
        $args = [];

        foreach ($this->params as $param) {
            $name = $param->getName();

            if (true === $param->isVariadic()) {
                // Variadic ... argument collects all remaining values
                $args += $data;
            } elseif (true === isset($data[$name])) {
                // Use provided argument value if available
                $args[$name] = $data[$name];
            } elseif (false === $param->isDefaultValueAvailable()) {
                // Use null for any other arguments that don't define
                // a default value for themselves
                $args[$name] = null;
            }
        }

        return $args;
    }

    /**
     * Call the closure with dependency injection.
     *
     * @param array<string, mixed> $data
     */
    public function call($bind = null, $data = []): mixed
    {
        // Get matched arguments based on parameter names
        $args = $this->arguments($data);

        if (null === $bind) {
            return ($this->function)(...$args);
        }

        return $this->function->call($bind, ...$args);
    }

    /**
     * Load a controller from a PHP file.
     */
    public static function load(string $file, ?string $in = null): ?static
    {
        if (!is_file($file)) {
            return null;
        }

        if (null !== $in) {
            $root = realpath($in);
            $real = realpath($file);

            if (
                false === $root
                || false === $real
                || !str_starts_with($real, rtrim($root, '/\\').DIRECTORY_SEPARATOR)
            ) {
                return null;
            }
        }

        $function = require $file;

        if (!$function instanceof \Closure) {
            return null;
        }

        return new static($function);
    }
}
