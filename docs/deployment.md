# Deployment

## Pre-deployment checklist

Before going live, confirm each of these.

- [ ] `APP_ENV=prod` in your server environment
- [ ] Any variable your own code reads through `env()` is set. Nothing in the framework reads an `APP_URL` — base URLs come from the request
- [ ] `COOKIE_SECURE=true`
- [ ] `composer install --no-dev --classmap-authoritative` completed — see [Autoloader](#autoloader)
- [ ] `npm run build` completed and compiled assets uploaded to `public/assets/`
- [ ] `php bin/console migrations:migrate` completed
- [ ] `php bin/console security:validate` passes — config validation is skipped at runtime in `prod`, so this is the last gate that catches a bad firewall or access-control rule (see [Security](security/firewalls.md#validating-configuration)). The framework ships the command as `SecurityValidateCommand`; register it in your console runner
- [ ] `storage/logs/` is writable by the web server user
- [ ] `var/` is writable by both the web server user and the CLI user
- [ ] `storage/` survives a deploy (a shared or mounted directory, not part of the release); `var/` can be rebuilt
- [ ] Any secrets (JWT keys, OAuth secrets, DB passwords) are in the server environment, not in `.env` files

## Web server configuration

Only `public/` should be accessible from the web. The project root must not be served directly.

### nginx

```nginx
server {
    listen 443 ssl;
    server_name example.com;

    root /var/www/my-app/public;
    index index.php;

    location / {
        try_files $uri /index.php$is_args$args;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param APP_ENV prod;
        fastcgi_param COOKIE_SECURE true;
        include fastcgi_params;
    }

    location ~ /\. {
        deny all;
    }
}
```

Pass environment variables via `fastcgi_param` so they are available through `getenv()`.

### Caddy

```caddy
example.com {
    root * /var/www/my-app/public
    php_fastcgi unix//run/php-fpm/php-fpm.sock {
        env APP_ENV prod
        env COOKIE_SECURE true
    }
    file_server
    @notFound not file
    rewrite @notFound /index.php
}
```

## `storage/` and `var/`

Two top-level directories hold everything the application writes, split by whether it can be thrown away:

- **`storage/`** — data that must persist: logs (`storage/logs/`) and uploaded files. Keep it outside the release, on a shared or mounted directory that every deploy points at, and back it up.
- **`var/`** — generated files the app rebuilds on demand: caches, Doctrine proxies, sessions, brute-force state, locks. A fresh deploy can start with an empty `var/`; the only cost is a cold cache (and, with file sessions, logged-out users — see [Session storage](#session-storage)).

If you are unsure where something goes, ask whether losing it on the next deploy would be a bug. If yes, it belongs in `storage/`.

## File permissions

| Path | Needs write access | Who |
|------|--------------------|-----|
| `storage/logs/` | Yes | Web server user |
| `var/` | Yes | Web server user and CLI user |
| `database/data.db` | Yes (SQLite only) | Web server user |
| `database/` (directory) | Yes (SQLite only) | Web server user — SQLite WAL mode writes a `-wal` and `-shm` file next to the DB |

Everything else should be read-only for the web server user.

> **Application code.** `storage/logs/` and `bin/console` are not framework paths. They belong to your application: a logger that writes to `storage/logs/`, and a console you boot yourself. The framework's own writes — sessions, caches, proxies — go under `var/` (`Kernel::setVarDir()` moves them).

## Compiled assets

`public/assets/css/app.css`, `public/assets/js/app.js`, and `public/assets/js/app.js.map` are gitignored. Rebuild them as part of every deployment.

```bash
npm ci
npm run build
```

If you use a CDN or object storage for assets, copy the compiled files there and queue them by full URL: `$this->css('https://cdn.example.com/app.css')` renders that URL as is, since `Template::url()` leaves absolute URLs alone. Setting `APP_URL` changes nothing: the framework does not read it, so it only matters if your own code does through `env('APP_URL')`.

### Versioned assets

With `FileHashVersioning` in its default placement, templates render
`/assets/css/app.<hash>.css` for a file that exists on disk as
`/assets/css/app.css`, so the web server has to map the hashed name back.
One rewrite before `try_files` does it:

```nginx
location ~ ^(.+)\.[0-9a-f]{32}\.(css|js|png|jpe?g|gif|svg|webp|avif|woff2?|ico)$ {
    try_files $uri $1.$2 =404;
    expires 1y;
    add_header Cache-Control "public, immutable";
}
```

Caddy: `@versioned path_regexp v ^(.+)\.[0-9a-f]{32}\.(css|js|png|jpe?g|gif|svg|webp|avif|woff2?|ico)$` then `rewrite @versioned {re.v.1}.{re.v.2}`. PHP's built-in server needs the same in a router script; `FileHashVersioning::unversion($path)` gives the real path. The query placement (`?v=<hash>`) needs none of this. With `ManifestVersioning` the build already wrote the hashed files, so nothing is rewritten either.

Run `assets:sri` after every build when templates render integrity attributes: a stale `config/sri.php` makes the browser refuse the new files, which is the check doing its job.

## Switching from SQLite

Change `config/doctrine.php` to use a different DBAL driver. Add the corresponding environment variables.

```php
$orm->connection([
    'driver'   => 'pdo_mysql',
    'host'     => getenv('DB_HOST'),
    'port'     => getenv('DB_PORT') ?: 3306,
    'dbname'   => getenv('DB_NAME'),
    'user'     => getenv('DB_USER'),
    'password' => getenv('DB_PASSWORD'),
    'charset'  => 'utf8mb4',
])->entities($projectDir . '/src/Entity');
```

For PostgreSQL:

```php
$orm->connection([
    'driver'   => 'pdo_pgsql',
    'host'     => getenv('DB_HOST'),
    'dbname'   => getenv('DB_NAME'),
    'user'     => getenv('DB_USER'),
    'password' => getenv('DB_PASSWORD'),
])->entities($projectDir . '/src/Entity');
```

After switching drivers, generate a fresh migration from your entities and run it against the new database.

## Logging

The framework asks for a PSR-3 `LoggerInterface` and logs through whatever you give it. Pass it to the `App` constructor in your `AppFactory::create()` — Monolog, for example:

```php
use Monolog\Handler\StreamHandler;
use Monolog\Logger;

$app = new App(
    baseDir: $baseDir,
    // ...
    logger: (new Logger('app'))->pushHandler(new StreamHandler($baseDir.'/storage/logs/app.log')),
);
```

Write logs somewhere the web server user can write to, and keep secrets — passwords, tokens, `Authorization` headers, cookies — out of the log context.

## Autoloader

Always deploy with an authoritative classmap:

```bash
composer install --no-dev --classmap-authoritative
```

Without it, Composer resolves every class through PSR-4 prefix lookups and
`file_exists()` probes — several hundred per request — which can account for more
than half of a page's response time. `--classmap-authoritative` (which implies
`--optimize-autoloader`) turns each lookup into a single array hit and skips the
filesystem entirely for unknown classes. `--no-dev` matters too: dev packages can
register Composer `files` autoloads (PHPUnit does) that would otherwise be
included on every production request.

Don't use `--classmap-authoritative` in development — classes added after the
dump are not found until you re-run it.

## Caching

Persistent caches are namespaced by environment — `var/cache/prod`, `var/cache/dev`, … (`Kernel::cacheDir()`) — so switching `APP_ENV` on one machine can never serve a cache built by another environment. A stale prod metadata cache after an entity change is exactly the failure mode this prevents.

Doctrine uses different cache adapters per environment:

| Environment | Adapter |
|-------------|---------|
| `prod` | `FilesystemAdapter` — persisted in `var/cache/prod/` |
| `dev` / `test` | `ArrayAdapter` — in-memory, cleared on each request |

Clear the Doctrine cache after a deployment that changes entity metadata:

```bash
php bin/console orm:clear-cache:metadata
php bin/console orm:clear-cache:query
php bin/console orm:clear-cache:result
```

### The router cache

The compiled matcher and URL generator are cached in `var/cache/<env>/router` in
**every** environment. Only the freshness check differs, and it follows the
kernel's `debug` flag, which is on in every environment except production
(`!Environment::isProd()`):

| | `dev`, `test` (`debug=true`) | `prod` (`debug=false`) |
|---|---|---|
| Cache written | yes | yes |
| Resource metadata written | yes | yes |
| Resource metadata **read** | every request | never |
| Rebuilds when | a tracked resource changed | the cache file is missing |

In development the cache validates itself against the resources the route
loaders recorded — one `ReflectionClassResource` per controller (a *signature*
comparison, so `touch` alone changes nothing), plus a `GlobResource` per scanned
directory and a `FileResource` for `config/routes.php`. Editing a `#[Route]`
attribute, or adding or deleting a controller, takes effect on the next request
with no cache clear. That check costs a few milliseconds per request; it is the
only reason dev is slower than prod here.

In production `ConfigCache::isFresh()` returns `true` as soon as the file exists
and never looks at the metadata. The cache is still *built* on demand when the
file is absent, so a cleared cache warms itself on the first request — but a
changed route in an existing cache is never noticed. Clear it on deploy:

```bash
rm -rf var/cache/prod/router/
```

A stale router cache fails silently: no error, no warning, just the previous
routes. Wire the clear into the deployment script rather than relying on
remembering it.

If the application uses [the Symfony container behind the kernel](dependency-injection.md#the-symfony-container-behind-the-kernel), the compiled container lives next to it. A changed module set (`config/modules.php`) rebuilds it on its own — a hash of the resolved manifest sits beside the class — but a changed `config/container.php` or a module's `container.php` does not, so clear it on deploy:

```bash
rm -rf var/cache/prod/container/
```

## RoadRunner

Spline runs under RoadRunner's persistent worker model. The relevant behaviours:

- A fresh application state is created per request
- Controller instances are cached per request, not across requests
- Static state in core classes is *managed*, not absent — `Router` keeps a static
  compiled-route cache and clears it in `Router::reset()`
- Anything derived from a file that a deploy or a build rewrites must be keyed
  on the file, not on the process. The Inertia asset version is the example:
  it is re-hashed when the file's mtime changes, so after a build every worker
  in the pool answers with the new version at once instead of some sending
  browsers the 409 handshake until they are replaced. A cache of your own that
  reads a manifest, a config file or a route file needs the same rule, or a
  rolling reset to make the pool agree
- Workers keep the code they booted with. In development, the `reload` block
  in `.rr.yaml` resets them when a PHP file changes; in
  production a deploy restarts them

There is no framework-supplied runtime. The worker loop is written explicitly, so
what happens per request is visible in your own code rather than hidden behind a
runtime abstraction.

```bash
composer require spiral/roadrunner spiral/roadrunner-cli spiral/roadrunner-http
```

```php
// worker.php
use App\AppFactory;
use App\RoadRunnerApp;
use Spline\Http\Factory\Psr17Factory;
use Spiral\RoadRunner\Http\PSR7Worker;
use Spiral\RoadRunner\Worker;

require_once __DIR__ . '/bootstrap.php';

$psr17  = new Psr17Factory();
$worker = new PSR7Worker(Worker::create(), $psr17, $psr17, $psr17);

$app = AppFactory::create(__DIR__, RoadRunnerApp::class);

$requestCount = 0;
$gcInterval   = 100;

while (true) {
    try {
        $request = $worker->waitRequest();
    } catch (\Throwable $e) {
        $worker->getWorker()->error((string) $e);
        continue;
    }

    if ($request === null) {
        break;   // graceful shutdown
    }

    try {
        $response = $app->handle($request);
        $worker->respond($response);
    } catch (\Throwable $e) {
        $worker->getWorker()->error((string) $e);
    } finally {
        $app->reset();

        if (++$requestCount % $gcInterval === 0) {
            gc_collect_cycles();
        }
    }
}
```

> **Application code.** `AppFactory` and `RoadRunnerApp` are not part of the framework; your application provides them. Here `AppFactory::create()` takes the app class as a second argument — `create(string $baseDir, string $appClass = App::class)` — and `RoadRunnerApp` is a subclass of your `App` that overrides `handle()` for the worker.

Three details that are easy to miss:

- `waitRequest()` returning `null` means shutdown — break, do not `continue`
- `$app->reset()` belongs in `finally`, so it runs even when the handler throws
- periodic `gc_collect_cycles()` keeps cyclic garbage from accumulating across
  thousands of requests in one process

### The reset contract

**`Kernel::reset()` is abstract.** The framework mandates nothing — each
application supplies its own and is responsible for tearing down whatever the
framework does not.

`AbstractApplicationState::reset()` clears exactly six things:

| Cleared | Not cleared |
|---|---|
| `session` (saved, then nulled) | Router / route collection |
| `sessionStorage` | Entity manager |
| `tokenStorage` (token set to `null` first) | Emitter |
| `requestInstances` | Environment |
| `firewallNameCache` | Cached service instances |
| `firewallRequestCache` | |

Everything in the right column is yours. A typical `App::reset()`, abridged from the reference implementation:

```php
public function reset(): void
{
    $this->state?->reset();
    $this->state = null;

    $this->debugStack->resetQueries();
    $this->entityManagerFactory?->reset();

    $this->emitter = null;
    $this->environment = null;
    $this->resetServiceInstances();
}
```

> **Whether you must also reset the router depends on your route loaders.**
>
> Routes loaded from PHP attributes or static config genuinely do not change
> between requests, so leaving the router in place is correct and saves rebuilding
> the collection every request. The reference implementation does exactly this.
>
> Routes *generated from the filesystem* are different. If a loader scans a
> directory — a flat-file page loader, for example — then adding a file adds a
> route, and a worker holding its boot-time collection will keep serving the old
> one. Existing pages work, newly created ones 404 until workers restart. In that
> case call `Router::reset()`, which clears the matcher, generator, collection and
> the static route cache.

### Configuration

`.rr.yaml` at the project root:

```yaml
version: '3'

server:
    command: "php worker.php"
    relay: pipes
    env:
        XDEBUG_MODE: "off"

http:
    address: 0.0.0.0:8080
    middleware: ["static", "gzip"]
    static:
        dir: "public"
        forbid: [".php", ".htaccess"]
    pool:
        num_workers: 8
        supervisor:
            max_worker_memory: 128
```

`max_worker_memory` (MB) restarts a worker that exceeds the limit — a safety net
for slow leaks, not a substitute for resetting state properly. Disabling xdebug in
the worker environment matters: it roughly halves throughput when left on.

### Background jobs

**For background jobs, use RoadRunner's first-party jobs plugin** via
[`spiral/roadrunner-jobs`](https://github.com/roadrunner-php/jobs). Spline
deliberately ships no queue abstraction of its own and does not integrate
Symfony Messenger — you are already running RoadRunner, and its jobs plugin
gives you queues, workers, and driver-swappable pipelines with no extra
infrastructure layer in PHP.

The pattern:

- **One worker script serves both modes.** `worker.php` branches on `RR_MODE` —
  HTTP requests go through `$app->handle()`, job payloads through a
  `Spiral\RoadRunner\Jobs\Consumer` loop dispatching to your handler classes
  (`src/Jobs/`, one class per task type).
- **Push from PHP over the RPC socket**; handlers run in dedicated job workers
  with their own pool and `max_worker_memory` supervisor.
- **Durability is a config decision, not a code change.** Pipelines start on
  `driver: memory` (in-process, zero infrastructure) and swap to
  `redis`/`amqp`/`sqs` per pipeline in `.rr.yaml` when a queue needs to survive
  restarts — the PHP side does not change.

**Job handlers get the application, not console-style isolation.** The console
is repair tooling and must survive a broken app; jobs are the *application's
own deferred work* — if the app cannot boot, its jobs should stop, not run
against broken wiring. So the jobs branch of `worker.php` boots the `App` the
same way the HTTP branch does, and handlers take their dependencies from its
accessors (`$app->entityManager()`, your own service methods) — one
construction site, no third wiring system. Two rules follow:

- **Call `$app->reset()` in the task loop's `finally`**, exactly like the HTTP
  loop. Job workers are long-lived PHP processes, and the same
  [reset contract](#the-reset-contract) applies — above all
  `EntityManager::clear()`, or entities from one task bleed into the next.
- **Only application-level services.** Request-scoped accessors — `session()`,
  `tokenStorage()`, `request()` — have no meaning in jobs mode; no request ever
  creates their state. A handler that needs to know "who" acts on an id in the
  payload, not on a session.

## Session storage

The default session store is PHP's file handler under `var/sessions`. That is
one node's disk: behind a load balancer, or with RoadRunner workers on more
than one machine, declare a shared `\SessionHandlerInterface` in
`config/services.php` — Redis, PDO, Memcached — and sticky sessions become
unnecessary. The cookie's name, flags and lifetime are a `SessionConfiguration`
declared beside it. Both are described in
[Sessions](security/sessions.md#session-storage-and-cookie).

## Security headers

Set these in your reverse proxy, not in Spline:

```nginx
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
add_header X-Frame-Options SAMEORIGIN always;
add_header X-Content-Type-Options nosniff always;
add_header Referrer-Policy strict-origin-when-cross-origin always;
add_header Content-Security-Policy "default-src 'self'" always;
```

Spline handles CSRF protection and session hardening. Edge-level headers belong in your infrastructure layer.
