# Forms

Spline validates input with Symfony's Validator. The parameter attributes
`#[MapRequestPayload]` and `#[MapQueryString]` deserialize and validate
request data directly in controller methods; `#[MapFilter]` builds a filter
object from the query string without validating it. For anything else, call
the validator yourself.

## Validating an array

To validate data that does not arrive through a mapped DTO, pass it to the
kernel's validator (`$app->validator()`, from `AppInterface`) with a
constraint, and wrap the violations in a `ValidationResult`:

```php
use Spline\Framework\Form\ValidationResult;
use Symfony\Component\Validator\Constraints as Assert;

// getParsedBody() returns null, an array or an object: take only an array.
$body = $request->getParsedBody();
$data = is_array($body) ? $body : [];

$result = ValidationResult::fromViolations($app->validator()->validate($data, new Assert\Collection([
    'title' => [new Assert\NotBlank(), new Assert\Length(max: 255)],
    'body'  => [new Assert\NotBlank()],
])));

if ($result->hasErrors()) {
    // show errors
}
```

`getParsedBody()` is `null` on a request without a body and may be an object for
other media types, so cast it to an array first.

## `ValidationResult`

A `ValidationResult` wraps a list of violations. `#[MapRequestPayload]` hands you one when `throwOnError` is `false` (see [Handling errors without exceptions](#handling-errors-without-exceptions)), and `ValidationResult::fromViolations()` builds one from any validator call. It is immutable.

```php
$result->isValid();          // bool
$result->hasErrors();        // bool — opposite of isValid()
$result->errors();           // array<string, string[]> — field => [messages]
$result->first('title');     // ?string — first error message for a field
$result->messages();         // string[] — flat list of all messages
$result->violations();       // Symfony ConstraintViolationListInterface
$result->throwIfFailed();    // throws ValidationException if invalid
```

Field names in `errors()` have bracket notation stripped. `[title]` becomes `title`.

## `ValidationException`

```php
try {
    $result->throwIfFailed();
} catch (\Spline\Framework\Form\ValidationException $e) {
    $e->getErrors();            // same as $result->errors()
    $e->getValidationResult();  // the ValidationResult instance
}
```

The exception handler does not know this class. `Form\ValidationException` extends `\RuntimeException`, so one that escapes a controller falls through to the built-in `\RuntimeException` handler and becomes a **500 "Runtime error"** — the 422 mapping is registered for Symfony's `ValidationFailedException` only. To turn a failed result into a 422, throw that exception yourself with the result's violations:

```php
use Symfony\Component\Validator\Exception\ValidationFailedException;

if ($result->hasErrors()) {
    throw new ValidationFailedException($data, $result->violations());
}
```

Or register `Form\ValidationException` with its own handler in `configureExceptionHandler()` — see [Exception handling](exception-handling.md).

## Mapping request payloads automatically

Use `#[MapRequestPayload]` to skip deserializing and validating the body by hand. Spline deserializes the request body and validates it against the DTO's constraints in one step.

Deserialization goes through whatever your `App::serializer()` returns — the framework declares that method abstract, and the resolver only requires a `DenormalizerInterface`. The framework's own test app wires a `Serializer` with Symfony's `ObjectNormalizer` (`tests/App/App.php`), and the notes below assume that normalizer: how it populates your DTO depends on the property visibility you choose. A different denormalizer brings its own rules.

### DTOs with public properties

The simplest approach. `ObjectNormalizer` writes directly to public properties — no extra methods needed.

```php
// src/Dto/CreatePostDto.php
namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

class CreatePostDto
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public string $title = '';

    #[Assert\NotBlank]
    public string $body = '';
}
```

### DTOs with private properties

When properties are private and there is no constructor for the serializer to call, `ObjectNormalizer` falls back to setters. Without them, the properties stay at their default values and validation will silently pass on empty data.

Provide a setter for each property you want populated:

```php
// src/Dto/CreatePostDto.php
namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

class CreatePostDto
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $title = '';

    #[Assert\NotBlank]
    private string $body = '';

    public function setTitle(string $title): void { $this->title = $title; }
    public function getTitle(): string { return $this->title; }

    public function setBody(string $body): void { $this->body = $body; }
    public function getBody(): string { return $this->body; }
}
```

> If your DTO has private properties and no setters, the serializer cannot populate them. The object will contain only default values and validation will run against those defaults, not the actual request data. Always use either public properties or getters/setters — not private properties alone.

### Use it in a controller

```php
use Spline\Framework\Attributes\MapRequestPayload;

#[Route(path: '/api/posts', name: 'api.posts.create', methods: ['POST'])]
public function create(#[MapRequestPayload] CreatePostDto $dto): ResponseInterface
{
    // If we get here, validation passed
    $post = new Post();
    $post->setTitle($dto->title);
    $this->entityManager->persist($post);
    $this->entityManager->flush();

    return Response::json(['id' => $post->getId()], 201);
}
```

Validation failures automatically return a `422` response with error details. You never need to check `$result->hasErrors()` when `throwOnError` is true (the default).

Input of the wrong type, such as `"abc"` for an `int` property, is a validation failure too. The constraints are not run in that case, so the response lists only the type errors.

### Handling errors without exceptions

Set `throwOnError: false` and receive a `ValidationResult` in a parameter typed with it.

```php
public function create(
    #[MapRequestPayload(throwOnError: false)] CreatePostDto $dto,
    ValidationResult $result,
): ResponseInterface {
    if ($result->hasErrors()) {
        return Response::json(['errors' => $result->errors()], 422);
    }

    // $dto is fully populated even when throwOnError: false
    // ...
}
```

When the result reports a type error, properties of the DTO may be uninitialized: check `hasErrors()` before reading them.

Spline fills a `ValidationResult` parameter automatically, wherever it sits in the signature; with several mapped payloads, the first `ValidationResult` parameter receives the first payload's result, and so on. No extra wiring is needed.

## Mapping query strings

`#[MapQueryString]` works the same way but reads from `$request->getQueryParams()` instead of the request body.

```php
// src/Dto/SearchQuery.php
class SearchQuery
{
    #[Assert\Length(max: 100)]
    public ?string $q = null;

    #[Assert\Range(min: 1)]
    public int $page = 1;

    #[Assert\Choice(choices: ['asc', 'desc'])]
    public string $sort = 'desc';
}
```

```php
#[Route(path: '/posts', name: 'posts.index', methods: ['GET'])]
public function index(#[MapQueryString] SearchQuery $query): ResponseInterface
{
    // $query->q, $query->page, $query->sort are populated from the URL
}
```

## Filter objects

`#[MapFilter]` is designed for filter objects with a `fromArray()` static method. The class must implement `MapFilterInterface`; the resolver checks this in every environment and throws a `\LogicException` for a class that merely has a `fromArray()`. Spline calls `fromArray($request->getQueryParams())` and injects the result.

```php
// src/Filter/PostFilter.php
use Spline\Framework\Resolver\MapFilterInterface;

class PostFilter implements MapFilterInterface
{
    public function __construct(
        public readonly ?string $status = null,
        public readonly ?string $author = null,
    ) {}

    public static function fromArray(array $params): self
    {
        return new self(
            status: $params['status'] ?? null,
            author: $params['author'] ?? null,
        );
    }
}
```

```php
#[Route(path: '/posts', name: 'posts.index', methods: ['GET'])]
public function index(#[MapFilter] PostFilter $filter): ResponseInterface
{
    // $filter->status, $filter->author
}
```

## Symfony validator constraints

Any `symfony/validator` constraint works in DTOs and in your own validator calls. Common ones:

```php
use Symfony\Component\Validator\Constraints as Assert;

#[Assert\NotBlank]
#[Assert\NotNull]
#[Assert\Length(min: 3, max: 255)]
#[Assert\Email]
#[Assert\Url]
#[Assert\Range(min: 1, max: 100)]
#[Assert\Choice(choices: ['draft', 'published'])]
#[Assert\Regex(pattern: '/^[a-z0-9-]+$/')]
#[Assert\Count(min: 1, max: 10)]
```

Group multiple constraints on one property:

```php
#[Assert\NotBlank]
#[Assert\Length(min: 8)]
#[Assert\Regex(pattern: '/[A-Z]/', message: 'Must contain an uppercase letter')]
public string $password = '';
```

## Injecting a validator manually

Outside of controllers, inject `ValidatorInterface` to run validation directly.

```php
use Symfony\Component\Validator\Validator\ValidatorInterface;

class SomeService
{
    public function __construct(private readonly ValidatorInterface $validator) {}

    public function process(MyDto $dto): ValidationResult
    {
        $violations = $this->validator->validate($dto);
        return ValidationResult::fromViolations($violations);
    }
}
```
