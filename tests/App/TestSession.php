<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\App;

use Symfony\Component\HttpFoundation\Session\Flash\FlashBag;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpFoundation\Session\SessionBagInterface;
use Symfony\Component\HttpFoundation\Session\Storage\MetadataBag;

/**
 * Minimal in-memory session for testing.
 *
 * Implements FlashBagAwareSessionInterface so FormLoginAuthenticator
 * can store flash messages without a real session backend.
 */
class TestSession implements FlashBagAwareSessionInterface
{
    private FlashBagInterface $flashBag;
    /** @var array<string, mixed> */
    private array $attributes = [];
    private bool $started = false;
    private string $id;

    /**
     * Session IDs retired by migrate($destroy: true) — the storage a real
     * backend deletes. Tests can assert a pre-login ID landed here, proving
     * the fixation window is closed.
     *
     * @var list<string>
     */
    private array $destroyedIds = [];

    public function __construct(?FlashBagInterface $flashBag = null)
    {
        $this->flashBag = $flashBag ?? new FlashBag();
        $this->id = bin2hex(random_bytes(16));
    }

    public function getFlashBag(): FlashBagInterface
    {
        return $this->flashBag;
    }

    public function start(): bool
    {
        $this->started = true;

        return true;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function setId(string $id): void
    {
        $this->id = $id;
    }

    public function getName(): string
    {
        return 'PHPSESSID';
    }

    public function setName(string $name): void
    {
    }

    public function invalidate(?int $lifetime = null): bool
    {
        $this->attributes = [];

        return true;
    }

    public function migrate(bool $destroy = false, ?int $lifetime = null): bool
    {
        // Faithful to SessionInterface::migrate: a new ID is issued and the
        // current attributes are ALWAYS carried over to it. $destroy controls
        // only whether the OLD session storage is deleted (true) or left to
        // garbage collection (false) — it never touches the current data.
        $oldId = $this->id;
        $this->id = bin2hex(random_bytes(16));

        if ($destroy) {
            $this->destroyedIds[] = $oldId;
        }

        return true;
    }

    /**
     * IDs that migrate($destroy: true) retired, for fixation assertions.
     *
     * @return list<string>
     */
    public function getDestroyedIds(): array
    {
        return $this->destroyedIds;
    }

    public function save(): void
    {
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->attributes);
    }

    public function get(string $name, mixed $default = null): mixed
    {
        return $this->attributes[$name] ?? $default;
    }

    public function set(string $name, mixed $value): void
    {
        $this->attributes[$name] = $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->attributes;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function replace(array $attributes): void
    {
        $this->attributes = $attributes;
    }

    public function remove(string $name): mixed
    {
        $value = $this->attributes[$name] ?? null;
        unset($this->attributes[$name]);

        return $value;
    }

    public function clear(): void
    {
        $this->attributes = [];
    }

    public function isStarted(): bool
    {
        return $this->started;
    }

    public function registerBag(SessionBagInterface $bag): void
    {
    }

    public function getBag(string $name): SessionBagInterface
    {
        throw new \RuntimeException('Not implemented');
    }

    public function getMetadataBag(): MetadataBag
    {
        throw new \RuntimeException('Not implemented');
    }
}
