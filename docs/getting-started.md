# Getting started

Spline is a library: it gives you a kernel, security, routing and the rest, and
your application supplies the few pieces that wire them together. This page
shows those pieces. The framework's own test application, in
[`tests/App/`](../tests/App/), is a complete working example of all of them —
read it alongside this page.

## Installing

```bash
composer require spline/framework
```

Spline needs PHP 8.4 or later and the extensions listed in the
[README](../README.md#requirements). It brings
[spline/http](https://github.com/splinephp/http) as its PSR-7 implementation;
requests from any other PSR-7 implementation are accepted too (see
[Requests from other PSR-7 implementations](kernel.md#requests-from-other-psr-7-implementations)).

## The three pieces your application provides

### 1. An `App` class

Your application class extends `Spline\Framework\Core\Kernel` and implements
`handle()`. The usual shape builds fresh request state, runs authentication and
routing, and turns any exception into a response:

```php
namespace App;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Core\Kernel;

class App extends Kernel
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->state?->reset();

        try {
            $this->state = $this->createState($request);
            $response = $this->handleAuthentication($request);
        } catch (\Throwable $e) {
            $response = $this->exceptionHandler()->handle($e, $request);
        }

        return $this->prepareResponse()->prepare($request, $response);
    }
}
```

The `App` class is also where your services live, as typed methods — see
[The service container](kernel.md#the-service-container) and
[Dependency injection](dependency-injection.md). The test application's
[`tests/App/App.php`](../tests/App/App.php) shows a full one.

### 2. An `AppFactory`

A factory builds the route loader, loads your config files and boots `App`.
[`tests/App/AppFactory.php`](../tests/App/AppFactory.php) is the reference:
it registers the route loaders, configures modules, services, the container
and security, and calls `boot()`. [The request lifecycle](kernel.md#the-request-lifecycle)
describes what `boot()` and `handle()` do.

### 3. A front controller

`public/index.php` creates the request, hands it to the app and emits the
response:

```php
use App\AppFactory;
use Spline\Http\Emitter;
use Spline\Http\Factory\ServerRequestCreatorFactory;

require dirname(__DIR__).'/vendor/autoload.php';

$request = ServerRequestCreatorFactory::create()->fromGlobals();
$app = AppFactory::create(dirname(__DIR__));

(new Emitter())->emit($app->handle($request));
```

Under a persistent worker such as RoadRunner the same `handle()` runs in a loop
instead — see [Deployment](deployment.md#roadrunner).

## Next steps

- [Routing](routing.md) and [Controllers](controllers.md) — your first routes
- [Configuration](configuration.md) — the config files `AppFactory` loads
- [Security](security.md) — firewalls, authenticators and access control
- [Database](database.md) — Doctrine ORM and migrations
- [Testing](testing.md) — `AppTestCase` and in-process requests
