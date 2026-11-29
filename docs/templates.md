# Templates

Spline's template engine is built around plain PHP files. There is no new syntax to learn and no compilation step. Variables passed to `render()` become available directly in the template.

The engine is intentionally minimal. If your project needs a different template engine, add it as a Composer dependency and use it directly.

## Template basics

Create a PHP file in `resources/views/`. Construct a `Template` instance in your controller, then call `render()`.

```php
use Spline\Framework\Template\Template;

$template = new Template(
    name:          'about',
    templatePaths: [dirname(__DIR__, 2) . '/resources/views'],
    layoutPaths:   [dirname(__DIR__, 2) . '/resources/views/layouts'],
    request:       $request,
);

$html = $template->render(['title' => 'About us']);
```

The template file at `resources/views/about.php` receives `$title`, `$template` (the current `Template` instance), and any other keys you passed.

## Declaring a layout

Add this line at the top of a template to wrap it in a layout:

```php
<?php $template->layout('default') ?>
```

Spline looks for `resources/views/layouts/default.php`. The template's rendered output is available in the layout as `$content`.

Omit the layout declaration to render the template standalone.

## Creating a layout

A layout file wraps the template output and provides the HTML shell.

```php
<!-- resources/views/layouts/default.php -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= $this->esc($title ?? 'App') ?></title>
    <?php $this->css('/assets/css/app.css') ?>
    <?= $this->renderCss() ?>
</head>
<body>
    <?= $content ?>
    <?php $this->js('/assets/js/app.js') ?>
    <?= $this->renderJs() ?>
</body>
</html>
```

`$this` inside both templates and layouts refers to the `Template` instance.

## Sections

Sections let a template define named regions that the layout can place anywhere.

In the template, wrap content in `start()` / `end()`:

```php
<?php $template->layout('default') ?>

<?php $template->start('sidebar') ?>
<nav>...</nav>
<?php $template->end() ?>

<main>Page content here.</main>
```

In the layout, output the section:

```php
<aside><?= $template->section('sidebar') ?></aside>
<main><?= $content ?></main>
```

Provide a default value for when the section is empty:

```php
<?= $template->section('sidebar', '<p>No sidebar.</p>') ?>
```

## Snippets

Snippets are reusable partial templates. They share the parent's asset collection, so any CSS or JS queued inside a snippet is available in the final `renderCss()` / `renderJs()` output.

```php
<?= $template->snippet('cards/post', ['post' => $post]) ?>
```

Spline looks for `resources/views/cards/post.php`. The array passed as the second argument becomes available as variables inside the snippet.

Snippet directories are derived from the *template* paths (`/templates` becomes `/snippets`), and a layout keeps those paths, so `$this->snippet()` resolves the same way from a layout as from the template it wrapped.

## Template helper reference

`$template` and `$this` are the same object inside a template file — the table below uses whichever form the examples in this page use, but every helper works on both.

| Helper | Description |
|--------|-------------|
| `$template->layout(string $name)` | Declare the parent layout (call once, at the top). |
| `$template->start(string $name)` | Begin capturing a named section. |
| `$template->end()` | Stop capturing the current section. |
| `$template->section(string $name, string $default = '')` | Output a named section in the layout. |
| `$template->snippet(string $name, array $data = [])` | Render a partial template. |
| `$this->esc(string\|int\|float\|\Stringable\|null $value, string $context = 'html')` | Context-aware output escaping (`html`, `attr`, `js`, `css`, `url`). |
| `$this->url(string $path = '')` | Prepend the request's base URL (scheme + host + port) to a path; an absolute URL is returned as is. |
| `$this->asset(string $path)` | The versioned URL of an asset under the base URL — see [Versioned assets](#versioned-assets-and-subresource-integrity). |
| `$this->css(string\|array $url)` | Queue a stylesheet for `renderCss()`. |
| `$this->js(string\|array $url)` | Queue a script for `renderJs()`. |
| `$this->renderCss()` | Emit all queued `<link>` tags. |
| `$this->renderJs()` | Emit all queued `<script>` tags. |
| `$template->exists()` | Check if the template file exists on disk. |
| `$template->name()` | Return the template's name string. |

## Queuing assets per template

Call `$this->css()` or `$this->js()` inside any template or snippet to queue an asset. Assets bubble up to the parent template's collection.

```php
<!-- resources/views/pages/dashboard.php -->
<?php $template->layout('default') ?>
<?php $this->js('/assets/js/charts.js') ?>

<h1>Dashboard</h1>
```

The `charts.js` script tag will appear in the layout's `renderJs()` output.

## Versioned assets and Subresource Integrity

Queued paths name files as they are written; what the browser fetches can
carry a content hash, so a far-future `Cache-Control` is safe and a deploy
is picked up at once. Declare the strategy once, in `config/services.php`,
and every template applies it in `renderCss()`, `renderJs()` and the
`$this->asset()` helper:

```php
use Spline\Framework\Template\Asset\AssetVersioningInterface;
use Spline\Framework\Template\Asset\FileHashVersioning;

$services->set(AssetVersioningInterface::class, fn (App $app) => new FileHashVersioning($app->publicDir()));
```

| Strategy | Renders | Needs |
|----------|---------|-------|
| `NoVersioning` (default) | `/assets/css/app.css` | nothing |
| `FileHashVersioning($publicDir)` | `/assets/css/app.<hash>.css` | a rewrite from the hashed name to the file — see [Deployment › Versioned assets](deployment.md#versioned-assets) |
| `FileHashVersioning($publicDir, FileHashVersioning::IN_QUERY)` | `/assets/css/app.css?v=<hash>` | nothing; some caches ignore the query |
| `ManifestVersioning($file, $prefix)` | whatever the build wrote | a Vite `manifest.json` or a flat `{queued: built}` map |

`FileHashVersioning` hashes each file once per process and again when its
modification time changes. Absolute URLs pass through every strategy, and
through `url()`, untouched — a CDN asset is queued as itself.

For a Subresource Integrity attribute on every `<link>` and `<script>`, run
`assets:sri` after each build; it writes `config/sri.php`, which the kernel
reads through `assetIntegrity()`. The map is keyed by the *queued* path,
so it works with any versioning strategy:

```html
<link href="https://example.com/assets/css/app.3f2a….css" rel="stylesheet"
      integrity="sha384-…" crossorigin="anonymous">
```

Templates built by `#[Template]` receive both from the resolver; hand
`versioning:` and `integrity:` to a `Template` you construct yourself, from
`$app->assetVersioning()` and `$app->assetIntegrity()`. Images and fonts
take the `asset()` helper:

```php
<img src="<?= $this->asset('/assets/img/logo.svg') ?>" alt="">
```

## Escaping output

Spline does not escape output automatically. Use the context-aware `$this->esc()` helper on every untrusted value, and pick the context that matches *where* the value is printed. Escaping rules differ between HTML text, attributes, JavaScript, CSS, and URLs — using the wrong one (for example HTML-escaping a value placed inside a `<script>` block) leaves an XSS hole.

```php
<p><?= $this->esc($user->getName()) ?></p>                  <!-- html (default) -->
<input value="<?= $this->esc($query, 'attr') ?>">           <!-- attribute -->
<script>var t = "<?= $this->esc($title, 'js') ?>";</script> <!-- JS string -->
<div style="color: <?= $this->esc($color, 'css') ?>"></div> <!-- CSS value -->
<a href="/search?q=<?= $this->esc($query, 'url') ?>">…</a>   <!-- URL component -->
```

| Context | Use for |
|---------|---------|
| `html` (default) | Text inside an HTML element |
| `attr` | A value inside a quoted HTML attribute |
| `js` | A value inside a `<script>` block or JS string literal |
| `css` | A value inside a `<style>` block or CSS context |
| `url` | A value used as a URL query-string component |

`esc()` accepts `null` (it becomes an empty string) as well as numbers and `Stringable` values. **An unrecognised context throws an `InvalidArgumentException`** rather than returning the value unescaped, so a typo in the context name can never silently open an XSS hole. The helper wraps [laminas/laminas-escaper](https://docs.laminas.dev/laminas-escaper/) — the same battle-tested escaper Kirby uses; `Str::esc($value, $context)` exposes the identical function outside templates.

For blocks of HTML you generate and trust yourself, output directly with `<?=`.

## Error templates

The framework's `ExceptionHandler` turns an exception into an associative array — `status`, `title`, `detail` — and hands it to a formatter chosen by content negotiation. Its built-in `text/html` formatter (`ExceptionHandler::renderHtml()`) produces one self-contained document with no assets and no links, because the handler cannot know where your home page is. To render errors through your own template, register a `text/html` formatter that builds a `Template`:

```php
$handler->registerFormatter('text/html', static function (array $data) use ($baseDir, $request): Response {
    $status = (int) ($data['status'] ?? 500);

    $body = (new Template(
        name:          'errors/default',
        templatePaths: [$baseDir . '/resources/views'],
        layoutPaths:   [$baseDir . '/resources/views/layouts'],
        request:       $request,
    ))->render([
        'status' => $status,
        'title'  => $data['title'] ?? 'Error',
        'detail' => $data['detail'] ?? null,
    ]);

    return new Response($status, ['Content-Type' => 'text/html; charset=utf-8'], $body);
});
```

In an application built on the framework `Kernel`, the place to do this is the `configureExceptionHandler()` hook, called once before the handler's first use. See [HTML error pages](exception-handling.md#html-error-pages) for the full pattern, including what to do when the template file is missing.

> **Application code.** `resources/views/errors/default.php` is not part of the framework. Your application provides it, rendered by the formatter above and registered in its `App` class's `configureExceptionHandler()`.

The template receives three variables:

| Variable | Type | Description |
|----------|------|-------------|
| `$status` | `int` | HTTP status code (404, 500, etc.) |
| `$title` | `string` | Short error title |
| `$detail` | `string\|null` | Longer description — see below for when it carries the exception message |

`$detail` is not hidden outside `dev` across the board. Only the handlers that call `shouldShowDetails()` — `UnresolvableServiceException`, `\LogicException`, `\RuntimeException`, and the fallback for unregistered exceptions — replace the message with `An unexpected error occurred. Please try again later.` in `prod`. The 400, 413 and 422 handlers (`\InvalidArgumentException`, `PayloadTooLargeException`, `\JsonException`, the two-factor exceptions) pass `$e->getMessage()` through in every environment, as do the 404 and 405 handlers with Symfony's routing messages. Escape `$detail` like any other untrusted value.

## Getting a template in a controller

Controllers rarely call the constructor: `#[Template('home')]` on a parameter hands them a ready instance with the paths and request set — see [Controllers](controllers.md#rendering-a-template).

## The `Template` constructor

```php
new Template(
    string $name,                          // Template name (maps to a .php file)
    array $templatePaths = [],             // Directories to search for templates
    array $layoutPaths = [],               // Directories to search for layouts
    array $data = [],                      // Initial data (merged with render() data)
    ?ServerRequestInterface $request = null, // Used for URL generation
    ?AssetCollection $assets = null,       // Shared asset collection (rarely set manually)
    ?AssetVersioningInterface $versioning = null, // Asset URL strategy (default: no versioning)
    ?AssetIntegrity $integrity = null,     // SRI map for renderCss()/renderJs()
)
```

Add paths after construction:

```php
$template->addTemplatePath('/path/to/more/views');
$template->addLayoutPath('/path/to/more/layouts');
```

## Casting to string

`Template` implements `Stringable`. Casting to string returns the template's name, not its rendered output.

```php
(string) $template; // 'home'
```

To render, always call `render()`.

## RoadRunner safety

`Template` uses instance-based state only. No static properties means no bleed between requests in long-running workers. The asset collection is shared between a parent template and its cloned snippets, but never between separate requests.
