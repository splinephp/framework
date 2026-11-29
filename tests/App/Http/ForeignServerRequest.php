<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\App\Http;

use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriInterface;
use Spline\Http\ServerRequest;

/**
 * A server request from "another" PSR-7 implementation, the way nyholm/psr7,
 * guzzlehttp/psr7 and laminas-diactoros behave: getParsedBody() returns only
 * what withParsedBody() set and never parses the body itself.
 *
 * It wraps a spline/http ServerRequest for everything else, but is not one, so
 * the kernel has to treat it as foreign.
 */
final class ForeignServerRequest implements ServerRequestInterface
{
    /**
     * @param array<mixed>|object|null $parsedBody
     */
    private function __construct(
        private readonly ServerRequestInterface $inner,
        private readonly array|object|null $parsedBody = null,
    ) {
    }

    /**
     * @param array<string, string|string[]> $headers
     */
    public static function create(string $method, string $uri, array $headers = [], string $body = ''): self
    {
        return new self(new ServerRequest($method, $uri, $headers, $body, '1.1', ['REQUEST_METHOD' => $method]));
    }

    private function with(ServerRequestInterface $inner): static
    {
        return new self($inner, $this->parsedBody);
    }

    /** @return array<mixed>|object|null */
    public function getParsedBody(): array|object|null
    {
        return $this->parsedBody;
    }

    /** @param array<mixed>|object|null $data */
    public function withParsedBody($data): static
    {
        return new self($this->inner, $data);
    }

    public function getProtocolVersion(): string
    {
        return $this->inner->getProtocolVersion();
    }

    public function withProtocolVersion(string $version): MessageInterface
    {
        return $this->with($this->inner->withProtocolVersion($version));
    }

    /** @return array<string, string[]> */
    public function getHeaders(): array
    {
        return $this->inner->getHeaders();
    }

    public function hasHeader(string $name): bool
    {
        return $this->inner->hasHeader($name);
    }

    /** @return string[] */
    public function getHeader(string $name): array
    {
        return $this->inner->getHeader($name);
    }

    public function getHeaderLine(string $name): string
    {
        return $this->inner->getHeaderLine($name);
    }

    public function withHeader(string $name, $value): MessageInterface
    {
        return $this->with($this->inner->withHeader($name, $value));
    }

    public function withAddedHeader(string $name, $value): MessageInterface
    {
        return $this->with($this->inner->withAddedHeader($name, $value));
    }

    public function withoutHeader(string $name): MessageInterface
    {
        return $this->with($this->inner->withoutHeader($name));
    }

    public function getBody(): StreamInterface
    {
        return $this->inner->getBody();
    }

    public function withBody(StreamInterface $body): MessageInterface
    {
        return $this->with($this->inner->withBody($body));
    }

    public function getRequestTarget(): string
    {
        return $this->inner->getRequestTarget();
    }

    public function withRequestTarget(string $requestTarget): static
    {
        return $this->with($this->inner->withRequestTarget($requestTarget));
    }

    public function getMethod(): string
    {
        return $this->inner->getMethod();
    }

    public function withMethod(string $method): static
    {
        return $this->with($this->inner->withMethod($method));
    }

    public function getUri(): UriInterface
    {
        return $this->inner->getUri();
    }

    public function withUri(UriInterface $uri, bool $preserveHost = false): static
    {
        return $this->with($this->inner->withUri($uri, $preserveHost));
    }

    /** @return array<string, mixed> */
    public function getServerParams(): array
    {
        return $this->inner->getServerParams();
    }

    /** @return array<string, string> */
    public function getCookieParams(): array
    {
        return $this->inner->getCookieParams();
    }

    /** @param array<string, string> $cookies */
    public function withCookieParams(array $cookies): static
    {
        return $this->with($this->inner->withCookieParams($cookies));
    }

    /** @return array<string, mixed> */
    public function getQueryParams(): array
    {
        return $this->inner->getQueryParams();
    }

    /** @param array<string, mixed> $query */
    public function withQueryParams(array $query): static
    {
        return $this->with($this->inner->withQueryParams($query));
    }

    /** @return array<mixed> */
    public function getUploadedFiles(): array
    {
        return $this->inner->getUploadedFiles();
    }

    /** @param array<mixed> $uploadedFiles */
    public function withUploadedFiles(array $uploadedFiles): static
    {
        return $this->with($this->inner->withUploadedFiles($uploadedFiles));
    }

    /** @return array<string, mixed> */
    public function getAttributes(): array
    {
        return $this->inner->getAttributes();
    }

    public function getAttribute(string $name, $default = null): mixed
    {
        return $this->inner->getAttribute($name, $default);
    }

    public function withAttribute(string $name, $value): static
    {
        return $this->with($this->inner->withAttribute($name, $value));
    }

    public function withoutAttribute(string $name): static
    {
        return $this->with($this->inner->withoutAttribute($name));
    }
}
