<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\App\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Http\ResponsableInterface;
use Spline\Framework\Inertia\Inertia;
use Spline\Framework\Security\SessionIdleStatus;
use Spline\Http\Response;

class TestController
{
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(200, [], 'Home page');
    }

    public function login(ServerRequestInterface $request): ResponseInterface
    {
        // If this is a POST request, authentication has already been handled by the framework
        // If we reach here on POST, authentication succeeded - redirect to home
        if ('POST' === $request->getMethod()) {
            return Response::redirect('/');
        }

        // GET request - show login page
        return new Response(200, [], 'Login page');
    }

    public function logout(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(200, [], 'Logout');
    }

    /**
     * How a "how long have I got left?" endpoint is written. Its path is
     * declared in the firewall's `idle_ignore_paths`, so asking does not
     * itself renew the deadline being reported.
     */
    public function sessionStatus(SessionIdleStatus $status): ResponseInterface
    {
        return Response::json(['remaining' => $status->secondsRemaining]);
    }

    public function submit(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(200, [], 'Submitted');
    }

    /**
     * Not a response but something that becomes one: the kernel converts it
     * with the request it is handling.
     */
    public function responsable(ServerRequestInterface $request): ResponsableInterface
    {
        return new class implements ResponsableInterface {
            public function toResponse(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200, ['X-Converted-For' => $request->getUri()->getPath()], 'converted');
            }
        };
    }

    /** An Inertia page, finished by the kernel with the renderer the test app wired. */
    public function inertia(ServerRequestInterface $request): Inertia
    {
        return Inertia::render('Test/Page', ['a' => 1, 'lazy' => fn () => 'computed'])->flash('saved', true);
    }

    public function public(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(200, [], 'Public page');
    }

    /**
     * Echoes the parsed body and the request class the controller received, so
     * a test can see what a request from another PSR-7 implementation became.
     */
    public function echoBody(ServerRequestInterface $request): ResponseInterface
    {
        return Response::json([
            'class' => $request::class,
            'body' => $request->getParsedBody(),
        ]);
    }

    /**
     * Route parameters ahead of optional ones, with the request first.
     *
     * The parameter resolvers key their results by name and fill them in
     * resolver order — here the route params (`slug`, `page`) resolve before
     * the request does. Spreading positionally would hand `$request` the
     * string, so this signature is the regression guard for that.
     */
    public function ordered(
        ServerRequestInterface $request,
        string $slug,
        string $page,
        ?string $optional = null,
    ): ResponseInterface {
        return new Response(200, [], implode('|', [
            get_debug_type($request),
            $slug,
            $page,
            $optional ?? 'null',
        ]));
    }

    public function me(ServerRequestInterface $request): ResponseInterface
    {
        return Response::json(['status' => 'authenticated']);
    }
}
