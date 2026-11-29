<?php

declare(strict_types=1);

namespace Spline\Framework\DependencyInjection;

/**
 * Where one service id comes from, as the kernel would resolve it: the source
 * that answers it, every lower source it shadows, the declarations it
 * replaced, and how long what it returns lives. Read by `debug:container`.
 *
 * A description is built from the kernel's tables without resolving
 * anything, so describing a service never constructs it.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final readonly class ServiceDescription
{
    /** config/services.php, or another configureServices() call by the application */
    public const string SOURCE_APPLICATION = 'application';
    /** A module's services(), from config/modules.php */
    public const string SOURCE_MODULE = 'module';
    /** The kernel's own core services */
    public const string SOURCE_CORE = 'core';
    /** An object already in the kernel's instance table */
    public const string SOURCE_INSTANCE = 'instance';
    /** A configured authenticator, by name */
    public const string SOURCE_AUTHENTICATOR = 'authenticator';
    /** A Doctrine repository, declared or discovered from the mapping */
    public const string SOURCE_REPOSITORY = 'repository';
    /** The Symfony container behind the kernel */
    public const string SOURCE_SYMFONY = 'symfony';
    /** Built from its constructor types, with autowiring switched on */
    public const string SOURCE_AUTOWIRED = 'autowired';

    /** The factory runs once and the object is kept for the request */
    public const string LIFETIME_SHARED = 'shared';
    /** The factory runs on every get() */
    public const string LIFETIME_FRESH = 'fresh';
    /** The source decides: a kernel accessor, a repository, Symfony's own sharing */
    public const string LIFETIME_SOURCE = 'source';

    /**
     * @param string       $id          the service id
     * @param string       $source      the answering source, one of the SOURCE_* constants
     * @param string|null  $module      the declaring module's name, when $source is SOURCE_MODULE
     * @param string       $lifetime    one of the LIFETIME_* constants
     * @param string|null  $aliasOf     the id this one resolves through, when declared with alias()
     * @param string|null  $deprecation the message resolving it triggers, when deprecated
     * @param list<string> $shadows     lower sources that also answer the id, in lookup order, and never reached for it
     * @param list<string> $overrides   earlier declarations this one replaced, oldest first: `module "blog"`, `application`
     * @param string|null  $accessor    a #[Service] accessor returning this type; '@name' and direct calls use it, not get()
     */
    public function __construct(
        public string $id,
        public string $source,
        public ?string $module = null,
        public string $lifetime = self::LIFETIME_SOURCE,
        public ?string $aliasOf = null,
        public ?string $deprecation = null,
        public array $shadows = [],
        public array $overrides = [],
        public ?string $accessor = null,
    ) {
    }

    /**
     * The source as a reader names it: `module "blog"` rather than `module`.
     */
    public function sourceLabel(): string
    {
        return self::SOURCE_MODULE === $this->source && null !== $this->module
            ? sprintf('module "%s"', $this->module)
            : $this->source;
    }
}
