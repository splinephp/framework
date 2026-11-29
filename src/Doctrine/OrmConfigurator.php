<?php

declare(strict_types=1);

namespace Spline\Framework\Doctrine;

use Doctrine\Common\EventSubscriber;
use Doctrine\DBAL\Configuration as DbalConfiguration;
use Doctrine\ORM\Configuration as OrmConfiguration;
use Psr\Cache\CacheItemPoolInterface;

/**
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final class OrmConfigurator
{
    /** @var array<string, mixed> */
    public array $connectionParams = [];
    public DbalConfiguration $dbalConfig;
    public OrmConfiguration $ormConfig;
    /** @var string[] */
    public array $entityPaths = [];
    /** @var list<EventSubscriber> */
    private array $subscribers = [];
    public ?CacheItemPoolInterface $metadataCache = null;
    public ?CacheItemPoolInterface $queryCache = null;
    public ?CacheItemPoolInterface $resultCache = null;

    public function __construct()
    {
        $this->dbalConfig = new DbalConfiguration();
        $this->ormConfig = new OrmConfiguration();

        $this->ormConfig->enableNativeLazyObjects(true);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function connection(array $params): self
    {
        $this->connectionParams = $params;

        return $this;
    }

    public function getDbalConfig(): DbalConfiguration
    {
        return $this->dbalConfig;
    }

    public function getOrmConfig(): OrmConfiguration
    {
        return $this->ormConfig;
    }

    public function entities(string ...$paths): self
    {
        $this->entityPaths = [...$this->entityPaths, ...$paths];

        return $this;
    }

    /**
     * @param class-string<\Doctrine\ORM\Query\Filter\SQLFilter> $class
     */
    public function addFilter(string $name, string $class): self
    {
        $this->ormConfig->addFilter($name, $class);

        return $this;
    }

    /**
     * @param list<\Doctrine\DBAL\Driver\Middleware> $middlewares
     */
    public function middlewares(array $middlewares): self
    {
        $this->dbalConfig->setMiddlewares($middlewares);

        return $this;
    }

    public function addSubscriber(EventSubscriber $subscriber): self
    {
        $this->subscribers[] = $subscriber;

        return $this;
    }

    public function cache(
        ?CacheItemPoolInterface $metadata = null,
        ?CacheItemPoolInterface $query = null,
        ?CacheItemPoolInterface $result = null,
    ): self {
        $this->metadataCache = $metadata;
        $this->queryCache = $query;
        $this->resultCache = $result;

        return $this;
    }

    /**
     * @return EventSubscriber[]
     */
    public function getSubscribers(): array
    {
        return $this->subscribers;
    }
}
