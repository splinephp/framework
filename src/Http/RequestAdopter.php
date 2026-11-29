<?php

declare(strict_types=1);

namespace Spline\Framework\Http;

use Psr\Http\Message\ServerRequestInterface;
use Spline\Http\ServerRequest;

/**
 * Brings a server request from any PSR-7 implementation into spline/http.
 *
 * The kernel accepts any ServerRequestInterface, but parsing JSON bodies is
 * not part of PSR-7: spline/http's ServerRequest parses them lazily in
 * getParsedBody(), while nyholm/psr7, guzzlehttp/psr7 and laminas-diactoros
 * return null. Without this step a JSON request built by another
 * implementation (a RoadRunner worker, a test, a bridge) would reach
 * #[MapRequestPayload] and the JSON authenticators as if it had no body.
 *
 * Parsing the body up front instead would change behaviour: a malformed body
 * would fail a request whose route never reads it. Copying the request into a
 * spline/http ServerRequest keeps parsing lazy and identical for every request
 * — the same size and depth limits, the same exceptions, the same media-type
 * parsers — whichever implementation built it.
 *
 * Everything the request carries is kept: method, URI, protocol version,
 * headers, the body stream itself (not a copy, so nothing is read), server
 * params, cookies, query params, uploaded files, attributes, and a parsed body
 * the other implementation already set (form posts usually arrive that way).
 *
 * A request that is already a spline/http ServerRequest is returned as is.
 * That check only skips the copy; copying it would give the same result.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final class RequestAdopter
{
    public static function adopt(ServerRequestInterface $request): ServerRequestInterface
    {
        if ($request instanceof ServerRequest) {
            return $request;
        }

        $adopted = (new ServerRequest(
            $request->getMethod(),
            $request->getUri(),
            $request->getHeaders(),
            $request->getBody(),
            $request->getProtocolVersion(),
            $request->getServerParams(),
        ))
            ->withRequestTarget($request->getRequestTarget())
            ->withCookieParams($request->getCookieParams())
            ->withQueryParams($request->getQueryParams())
            ->withUploadedFiles($request->getUploadedFiles());

        // Only carry a parsed body over when there is one. withParsedBody(null)
        // marks the body as resolved and would switch the lazy parsing off.
        $parsedBody = $request->getParsedBody();
        if (null !== $parsedBody) {
            $adopted = $adopted->withParsedBody($parsedBody);
        }

        foreach ($request->getAttributes() as $name => $value) {
            $adopted = $adopted->withAttribute($name, $value);
        }

        return $adopted;
    }
}
