<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Spline\Framework\Http\RequestAdopter;
use Spline\Framework\Tests\App\Http\ForeignServerRequest;
use Spline\Http\ServerRequest;
use Spline\Http\Stream;
use Spline\Http\UploadedFile;

#[CoversClass(RequestAdopter::class)]
final class RequestAdopterTest extends TestCase
{
    public function testTheStandInReallyDoesNotParseBodies(): void
    {
        $foreign = ForeignServerRequest::create('POST', '/x', ['Content-Type' => 'application/json'], '{"a":1}');

        $this->assertNull($foreign->getParsedBody(), 'precondition: a foreign request leaves JSON unparsed');
    }

    public function testASplineRequestIsReturnedAsIs(): void
    {
        $request = new ServerRequest('POST', '/x', ['Content-Type' => 'application/json'], '{"a":1}');

        $this->assertSame($request, RequestAdopter::adopt($request));
    }

    public function testAForeignJsonBodyIsParsedAfterAdoption(): void
    {
        $foreign = ForeignServerRequest::create('POST', '/x', ['Content-Type' => 'application/json'], '{"a":1,"b":[2,3]}');

        $adopted = RequestAdopter::adopt($foreign);

        $this->assertInstanceOf(ServerRequest::class, $adopted);
        $this->assertSame(['a' => 1, 'b' => [2, 3]], $adopted->getParsedBody());
    }

    public function testStructuredSyntaxSuffixIsParsedToo(): void
    {
        $foreign = ForeignServerRequest::create('PATCH', '/x', ['Content-Type' => 'application/vnd.api+json'], '{"data":{}}');

        $this->assertSame(['data' => []], RequestAdopter::adopt($foreign)->getParsedBody());
    }

    public function testMalformedJsonOnlyFailsWhenTheBodyIsRead(): void
    {
        $foreign = ForeignServerRequest::create('POST', '/x', ['Content-Type' => 'application/json'], '{nope');

        // Adopting must not read the body: a route that never looks at it
        // must not fail because of it.
        $adopted = RequestAdopter::adopt($foreign);

        $this->expectException(\JsonException::class);
        $adopted->getParsedBody();
    }

    public function testAParsedBodyTheOtherImplementationSetIsKept(): void
    {
        $foreign = ForeignServerRequest::create('POST', '/x', ['Content-Type' => 'application/x-www-form-urlencoded'], 'a=1')
            ->withParsedBody(['from' => 'runtime']);

        $this->assertSame(['from' => 'runtime'], RequestAdopter::adopt($foreign)->getParsedBody());
    }

    public function testEverythingElseTheRequestCarriesIsKept(): void
    {
        $file = new UploadedFile(Stream::create('file'), 4, \UPLOAD_ERR_OK, 'a.txt', 'text/plain');
        $foreign = ForeignServerRequest::create('PUT', 'https://example.com/items/7?sort=name', ['X-Trace' => ['a', 'b']], '{"a":1}')
            ->withProtocolVersion('2')
            ->withCookieParams(['sid' => 'abc'])
            ->withQueryParams(['sort' => 'name'])
            ->withUploadedFiles(['doc' => $file])
            ->withAttribute('route', 'items.update')
            ->withRequestTarget('/items/7?sort=name');

        $adopted = RequestAdopter::adopt($foreign);

        $this->assertSame('PUT', $adopted->getMethod());
        $this->assertSame('https://example.com/items/7?sort=name', (string) $adopted->getUri());
        $this->assertSame('2', $adopted->getProtocolVersion());
        $this->assertSame(['a', 'b'], $adopted->getHeader('X-Trace'));
        $this->assertSame('example.com', $adopted->getHeaderLine('Host'));
        $this->assertSame(['REQUEST_METHOD' => 'PUT'], $adopted->getServerParams());
        $this->assertSame(['sid' => 'abc'], $adopted->getCookieParams());
        $this->assertSame(['sort' => 'name'], $adopted->getQueryParams());
        $this->assertSame(['doc' => $file], $adopted->getUploadedFiles());
        $this->assertSame('items.update', $adopted->getAttribute('route'));
        $this->assertSame('/items/7?sort=name', $adopted->getRequestTarget());
        $this->assertSame($foreign->getBody(), $adopted->getBody(), 'the body stream is shared, not copied');
    }
}
