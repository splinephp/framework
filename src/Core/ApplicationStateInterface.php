<?php

declare(strict_types=1);

namespace Spline\Framework\Core;

use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Security\Token\TokenStorageInterface;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpFoundation\Session\Storage\SessionStorageInterface;

/**
 * Interface for managing request-scoped application state.
 *
 * Implementations handle runtime-specific behaviors (RoadRunner vs built-in PHP server)
 * for session management, token storage, and request-scoped services.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
interface ApplicationStateInterface extends ResetInterface
{
    /**
     * Get the current HTTP request.
     */
    public function getRequest(): ServerRequestInterface;

    /**
     * Get the base URL for the application.
     */
    public function getBaseUrl(): string;

    /**
     * Get the application base directory (used for var/sessions and other
     * runtime paths).
     */
    public function getBaseDir(): string;

    /**
     * Get the writable runtime directory (sessions, caches, proxies).
     *
     * Defaults to the base directory's var/ folder.
     */
    public function getVarDir(): string;

    /**
     * Replace the current request with a new one.
     *
     * Recalculates base URL and clears firewall cache.
     */
    public function setRequest(ServerRequestInterface $request): self;

    /**
     * Get the current session.
     */
    public function getSession(): FlashBagAwareSessionInterface;

    /**
     * Get the session storage for advanced operations.
     */
    public function getSessionStorage(): ?SessionStorageInterface;

    /**
     * Check if a new session was created (requires Set-Cookie header).
     */
    public function isNewSession(): bool;

    /**
     * Get the session cookie name.
     */
    public function getSessionCookieName(): string;

    /**
     * Get the current session ID (for Set-Cookie header).
     */
    public function getSessionId(): ?string;

    /**
     * Set the session instance.
     */
    public function setSession(FlashBagAwareSessionInterface $session): self;

    /**
     * Check if a session has been initialized.
     */
    public function hasSession(): bool;

    /**
     * Get the token storage for authentication.
     */
    public function getTokenStorage(): TokenStorageInterface;

    /**
     * Set the token storage instance.
     */
    public function setTokenStorage(TokenStorageInterface $storage): self;

    /**
     * Check if token storage has been initialized.
     */
    public function hasTokenStorage(): bool;

    /**
     * Get the firewall name for a given path (pattern-only).
     */
    public function getFirewallName(string $path): ?string;

    /**
     * Resolve the firewall for a request, honouring pattern + methods + host +
     * ips restrictions (Symfony-style). Use this for security-critical
     * selection; getFirewallName() is a pattern-only convenience.
     */
    public function getFirewallNameForRequest(ServerRequestInterface $request): ?string;

    /**
     * Set the firewall configuration.
     *
     * @param array<string, array<string, mixed>> $config
     */
    public function setFirewallConfig(array $config): self;

    /**
     * Get the firewall configuration.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getFirewallConfig(): array;

    /**
     * Get the firewall name for the current request.
     */
    public function getCurrentFirewallName(): ?string;

    /**
     * Check if a request-scoped instance exists.
     */
    public function hasRequestInstance(string $id): bool;

    /**
     * Get a request-scoped instance.
     */
    public function getRequestInstance(string $id): mixed;

    /**
     * Store a request-scoped instance.
     */
    public function setRequestInstance(string $id, mixed $instance): self;

    /**
     * Clear all request-scoped instances.
     */
    public function clearRequestInstances(): self;
}
