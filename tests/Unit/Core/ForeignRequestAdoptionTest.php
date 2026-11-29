<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Core;

use Spline\Framework\Security\SecurityConfigurator;
use Spline\Framework\Tests\App\Http\ForeignServerRequest;
use Spline\Framework\Tests\Case\AppTestCase;
use Spline\Http\ServerRequest;

/**
 * The kernel accepts a request from any PSR-7 implementation and gives
 * controllers, resolvers and authenticators a JSON body parsed the same way
 * spline/http parses its own requests.
 */
final class ForeignRequestAdoptionTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // No firewall: these tests are about the request, not authentication.
        $this->app()->configureSecurity(new SecurityConfigurator());
    }

    public function tearDown(): void
    {
        $this->app()->accessControlRules = null;
        parent::tearDown();
    }

    private function foreignJson(string $path, string $body): ForeignServerRequest
    {
        return ForeignServerRequest::create('POST', 'http://localhost'.$path, [
            'Host' => 'localhost',
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ], $body);
    }

    public function testAControllerReceivesTheParsedJsonBodyOfAForeignRequest(): void
    {
        $response = $this->app()->handle($this->foreignJson('/public/echo-body', '{"name":"Ada","tags":["x"]}'));

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame(
            ['class' => ServerRequest::class, 'body' => ['name' => 'Ada', 'tags' => ['x']]],
            \json_decode((string) $response->getBody(), true, flags: \JSON_THROW_ON_ERROR),
        );
    }

    public function testTheKernelsRequestIsTheAdoptedOne(): void
    {
        $this->app()->handle($this->foreignJson('/public/echo-body', '{"a":1}'));

        // What #[MapRequestPayload] and anything else asking the container
        // for the request gets.
        $request = $this->app()->request();
        $this->assertInstanceOf(ServerRequest::class, $request);
        $this->assertSame(['a' => 1], $request->getParsedBody());
    }

    public function testMalformedJsonDoesNotFailARouteThatNeverReadsTheBody(): void
    {
        $response = $this->app()->handle($this->foreignJson('/public', '{nope'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Public page', (string) $response->getBody());
    }

    public function testMalformedJsonFailsExactlyLikeASplineRequestWhenTheBodyIsRead(): void
    {
        $headers = ['Host' => 'localhost', 'Content-Type' => 'application/json', 'Accept' => 'application/json'];
        $native = $this->app()->handle(new ServerRequest('POST', 'http://localhost/public/echo-body', $headers, '{nope'));
        $foreign = $this->app()->handle($this->foreignJson('/public/echo-body', '{nope'));

        // \JsonException maps to 422 "Invalid JSON payload" (docs/exception-handling.md).
        $this->assertSame(422, $native->getStatusCode());
        $this->assertSame($native->getStatusCode(), $foreign->getStatusCode());
        $this->assertSame((string) $native->getBody(), (string) $foreign->getBody());
    }
}
