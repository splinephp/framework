# Authenticators

Spline ships with seven authenticators. Each handles a different authentication strategy. Configure them in `config/authenticators.php` and reference them by name in `config/security.php`.

## Available authenticators

| Authenticator | Use case |
|---------------|----------|
| `FormLoginAuthenticator` | Username/password form login |
| `BasicAuthenticator` | HTTP Basic authentication |
| `ApiKeyAuthenticator` | Static API key in a header |
| `JwtAuthenticator` | JSON Web Token in `Authorization: Bearer` |
| `OAuthAuthenticator` | OAuth 2.1 access tokens (your app as provider) |
| `GoogleAuthenticator` | "Sign in with Google" (your app as client) |
| `RememberMeAuthenticator` | Persistent login cookie |

## Form login

The most common authenticator. Checks `POST /login` for email and password fields, validates a CSRF token, looks up the user, and verifies the password.

```php
// config/authenticators.php
use Spline\Framework\Security\Authenticator\FormLoginAuthenticator;
use Spline\Framework\Security\Csrf\CsrfTokenManagerInterface;
use Spline\Framework\Security\User\UserPasswordHasherInterface;
use Spline\Framework\Security\User\UserProviderInterface;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

return [
    'form_login' => function ($container) {
        return new FormLoginAuthenticator(
            userProvider:    $container->get(UserProviderInterface::class),
            csrfTokenManager: $container->get(CsrfTokenManagerInterface::class),
            session:         $container->get(FlashBagAwareSessionInterface::class),
            passwordHasher:  $container->get(UserPasswordHasherInterface::class),
            options: [
                'check_path'          => '/login',
                'login_path'          => '/login',
                'username_parameter'  => 'email',
                'password_parameter'  => 'password',
            ],
        );
    },
];
```

Security details:
- CSRF token required on every login attempt
- Timing-safe dummy password verification prevents user enumeration — invalid usernames take the same time as valid ones
- Inertia.js requests receive `303` redirects automatically

### Adding brute-force protection

Pass a `BruteForceProtectionInterface` to the constructor.

```php
use Spline\Framework\Security\BruteForce\FileBruteForceProtection;

new FormLoginAuthenticator(
    // ...
    bruteForce: new FileBruteForceProtection(
        storageDir:      dirname(__DIR__) . '/var/brute-force', // config/ sits one level below the project root
        maxAttempts:     5,
        lockoutDuration: 900,   // 15 minutes
        windowDuration:  300,   // 5-minute sliding window
    ),
);
```

Or use Redis:

```php
use Spline\Framework\Security\BruteForce\RedisBruteForceProtection;

new FormLoginAuthenticator(
    // ...
    bruteForce: RedisBruteForceProtection::fromDsn('redis://localhost:6379'),
);
```

`RedisBruteForceProtection::fromDsn()` accepts `redis://[user:password@]host[:port][/db]` and a Unix socket written as `redis:///path/to/redis.sock`. Only the `redis://` scheme is accepted — `rediss://` (TLS) is rejected with a `RuntimeException`. It requires the phpredis extension.

`BasicAuthenticator` accepts the same optional `BruteForceProtectionInterface` as its third constructor argument, so password-based HTTP Basic endpoints can be throttled the same way.

## Brute-force protection interface

Both implementations satisfy `BruteForceProtectionInterface`:

```php
$protection->recordFailure(string $identifier, ?string $ipAddress = null): void
$protection->recordSuccess(string $identifier, ?string $ipAddress = null): void
$protection->isLocked(string $identifier, ?string $ipAddress = null): bool
$protection->getFailureCount(string $identifier, ?string $ipAddress = null): int
$protection->getRemainingLockoutTime(string $identifier, ?string $ipAddress = null): int
$protection->reset(string $identifier, ?string $ipAddress = null): void
```

`FileBruteForceProtection` stores attempt data in JSON files under `storageDir`, using atomic file locking (`LOCK_EX`) for safety.

## JWT authenticator

Use this for stateless API firewalls where each request carries a signed JSON Web Token.

It needs `firebase/php-jwt`, which Spline suggests rather than installs:

```bash
composer require firebase/php-jwt
```

```php
// config/security.php
$security->firewall('api', [
    'pattern'        => '/api',
    'authenticators' => ['jwt'],
    'stateless'      => true,
]);
```

```php
// config/authenticators.php
use Spline\Framework\Security\Authenticator\JwtAuthenticator;
use Spline\Framework\Security\User\UserProviderInterface;

'jwt' => function ($container) {
    return new JwtAuthenticator(
        userProvider: $container->get(UserProviderInterface::class),
        options: [
            'algorithm'  => 'HS256',
            'secret_key' => env()->getRequired('JWT_SECRET'), // HMAC: fills both signing and verification keys
        ],
    );
},
```

The authenticator extracts the token from `Authorization: Bearer <token>` and validates the signature. `secret_key` is only valid for HMAC algorithms (HS256/HS384/HS512); for asymmetric algorithms (RS*, ES*, EdDSA) pass `signing_key` and `verification_key` separately.

## API key authenticator

For simple machine-to-machine requests where a static key is passed in a header.

The constructor takes two parameters — `userProvider` and an `options` array. The
individual settings are keys inside `options`, not constructor parameters of their
own, so `header_name` goes in the array rather than being passed as `headerName:`.

```php
use Spline\Framework\Security\Authenticator\ApiKeyAuthenticator;
use Spline\Framework\Security\User\UserProviderInterface;

'api_key' => function ($container) {
    return new ApiKeyAuthenticator(
        userProvider: $container->get(UserProviderInterface::class),
        options: [
            'api_keys'    => ['key-for-service-a' => 'service-a@example.com'],
            'header_name' => 'X-API-KEY',   // default
        ],
    );
},
```

| Option | Default | Description |
|---|---|---|
| `api_keys` | `[]` | **Required.** An empty array throws `InvalidArgumentException` at construction. |
| `header_name` | `X-API-KEY` | Header carrying the key |
| `query_parameter` | `null` | Optional query-string fallback |

## Remember me

`RememberMeAuthenticator` issues a long-lived cookie that authenticates the user on return visits. The cookie is HMAC-signed and tied to the user's current password hash, so rotating the password immediately invalidates all outstanding remember-me cookies — no revocation table required.

### Configuring the authenticator

```php
// config/authenticators.php
use Spline\Framework\Security\Authenticator\RememberMeAuthenticator;
use Spline\Framework\Security\User\UserProviderInterface;

return [
    'remember_me' => function ($container) {
        return new RememberMeAuthenticator(
            userProvider: $container->get(UserProviderInterface::class),
            options: [
                'secret'          => env()->getRequired('APP_SECRET'), // shared HMAC secret
                'cookie_name'     => 'REMEMBERME',
                'cookie_lifetime' => 2592000, // 30 days
                // Mirror the session cookie so both follow one HTTP/HTTPS
                // policy, as Symfony's remember-me inherits framework.session.
                'cookie_secure'   => env()->getBool('COOKIE_SECURE', true),
                'cookie_httponly' => true,
                'cookie_samesite' => 'Lax',
            ],
        );
    },
];
```

Add it to your firewall after `form_login` so it runs when the session token is absent:

```php
// config/security.php
$security->firewall('main', [
    'pattern'        => '/',
    'authenticators' => ['form_login', 'remember_me'],
    'entry_point'    => '/login',
    'logout'         => ['path' => '/logout', 'target' => '/'],
]);
```

### Issuing the cookie after login

The firewall issues the cookie automatically. When an interactive login (e.g. `form_login`) succeeds and the login request carries the opt-in parameter, the firewall attaches the signed `Set-Cookie` header to the response itself — no controller code required.

The opt-in parameter defaults to `_remember_me` and is read from the login POST body first, then the query string. Any usual truthy encoding counts (`1`, `true`, `on`, or boolean `true`); an absent or falsey value means no cookie is issued, so ordinary logins are unaffected. A typical login form just adds:

```html
<label>
    <input type="checkbox" name="_remember_me" value="1"> Remember me
</label>
```

Rename the parameter via the authenticator's `remember_parameter` option:

```php
new RememberMeAuthenticator(
    userProvider: $container->get(UserProviderInterface::class),
    options: [
        'secret'             => env()->getRequired('APP_SECRET'),
        'remember_parameter' => 'remember', // default: '_remember_me'
        // ...
    ],
);
```

Auto-issue only requires the `remember_me` authenticator to be listed on the firewall (as shown above). It is skipped for stateless firewalls, and a request authenticated purely by an existing remember-me cookie does not re-issue the cookie — only a fresh interactive login does.

#### Manual issuance (advanced)

If you need to mint the cookie outside the interactive login flow — for example right after programmatic registration — you can still build it yourself:

Authenticators live in the container under their `config/authenticators.php` key, and a controller has no `get()`, so give the class id an alias and inject it:

```php
// config/services.php
$services->set(RememberMeAuthenticator::class, fn (App $app) => $app->get('remember_me'));

// config/controllers.php
RegistrationController::class => [RememberMeAuthenticator::class],
```

```php
use Spline\Framework\Core\AbstractController;
use Spline\Framework\Security\Authenticator\RememberMeAuthenticator;
use Spline\Http\Response;

final class RegistrationController extends AbstractController
{
    public function __construct(private readonly RememberMeAuthenticator $rememberMe)
    {
    }

    // ...
}
```

Then, inside the action, after the user is registered:

```php
$rememberMe = $this->rememberMe;

// $user is the User you just registered; $this->urlGenerator comes with AbstractController
$response = Response::redirect($this->urlGenerator->generate('dashboard'));

// buildRememberMeCookieHeader() produces the complete Set-Cookie value
return $response->withAddedHeader(
    'Set-Cookie',
    $rememberMe->buildRememberMeCookieHeader($user),
);
```

For full control over the header, `generateRememberMeCookie()` returns just the signed value and `getCookieOptions()` the configured attributes:

```php
$cookieValue   = $rememberMe->generateRememberMeCookie($user);
$cookieOptions = $rememberMe->getCookieOptions();

return $response->withAddedHeader('Set-Cookie', sprintf(
    '%s=%s; Expires=%s; Path=%s; SameSite=%s%s%s',
    $rememberMe->getCookieName(),
    $cookieValue,
    gmdate('D, d M Y H:i:s T', $cookieOptions['expires']),
    $cookieOptions['path'],
    $cookieOptions['samesite'],
    $cookieOptions['secure']   ? '; Secure'   : '',
    $cookieOptions['httponly'] ? '; HttpOnly' : '',
));
```

### How the cookie works

The cookie value is `base64(identifier:expires:hmac)`. The HMAC covers the identifier, the expiry timestamp, and a SHA-256 fingerprint of the user's stored password hash. This means:

- Changing the user's password invalidates the cookie without touching the database.
- The expiry is checked before the HMAC, so expired cookies fail fast.
- `hash_equals()` is used for the signature comparison — timing-safe.

> **Secret rotation**: if you rotate `APP_SECRET`, all existing remember-me cookies are invalidated. Users will need to log in again.

### Persistent tokens (theft detection)

The default mode above is stateless: nothing is stored server-side, so a stolen
cookie stays valid until it expires or the password changes, and there is no
per-device revocation. For higher-value applications you can opt into
**persistent tokens**, which add server-side theft detection and rotation
(Symfony's series+value scheme).

Pass a `RememberMeTokenProviderInterface` as the third constructor argument:

```php
use Spline\Framework\Security\Authenticator\RememberMeAuthenticator;
use Spline\Framework\Security\RememberMe\FileTokenProvider;
use Spline\Framework\Security\User\UserProviderInterface;

new RememberMeAuthenticator(
    userProvider: $container->get(UserProviderInterface::class),
    options: ['secret' => env()->getRequired('APP_SECRET'), /* cookie_* … */],
    tokenProvider: new FileTokenProvider(storageDir: dirname(__DIR__) . '/var/remember-me'),
);
```

With a provider configured, each cookie carries a **series** id and a one-time
**value**:

- On every successful use the value is **rotated** — a fresh value is stored and
  re-issued in the cookie, so a captured cookie is good for at most one request
  (plus the parallel-request window below).
- If a cookie presents a known series with a value that is neither the current
  one nor the one it just replaced, that is the fingerprint of a
  stolen-and-replayed cookie: all tokens in the series are deleted (logging the
  device out everywhere) and `CookieTheftException` is raised.

- The token stores a fingerprint of the user's password hash. Once the password
  **changes**, every token issued before it is refused and deleted on its next
  use, as in the default mode.

#### Parallel requests

This authenticator runs precisely when there is no session yet, so the requests
a page fires on load — an Inertia visit plus its XHRs — arrive together, all
carrying the same cookie value. Only one of them can win the rotation.

Two things keep that from reading as theft:

- The value a rotation replaced stays acceptable for 60 seconds — a private
  constant on `RememberMeAuthenticator` (`PARALLEL_REQUEST_GRACE_SECONDS`),
  not an option. A request that
  loaded the token after the winner wrote it still authenticates, and
  deliberately does *not* rotate or re-issue the cookie — the winner's response
  already carries the new value.
- `updateExistingToken()` is a compare-and-swap: it rotates only if the stored
  value is still the one the caller read. A request that loaded before the
  winner and writes after is refused, so it cannot overwrite the winner's value
  and leave the live cookie orphaned.

The trade is explicit: a cookie captured and replayed within 60 seconds of a
legitimate use is accepted once instead of detected. Nothing distinguishes it
from the straggler at that point. Beyond the window, replay is theft as before.

A custom provider **must** store and return every `PersistentToken` field. One
that drops `passwordFingerprint` has its tokens refused for every user with a
password, so remember-me stops working rather than outliving a password change.

It **must** also implement the compare-and-swap atomically — a
`UPDATE … WHERE token_value = ?` and its affected-row count, or a held lock. One
that ignores `$expectedCurrentValue` and always writes reintroduces the race,
whose failure mode is logging the user out of every device on an ordinary page
load.

`FileTokenProvider` (filesystem) and `InMemoryTokenProvider` (tests) ship with
the framework; implement `RememberMeTokenProviderInterface` to back tokens with
your own store (e.g. a database table). Deleting a user's tokens
(`deleteTokensByUserIdentifier()`) revokes remember-me on all their devices.

### The login page

The firewall serves `GET {entry_point}` (and `HEAD`) anonymously, but a remember-me cookie
on that request is honoured first — the same order Symfony's firewall uses,
whose remember-me listener runs on `/login` like on any other path. A
returning visitor whose session expired therefore reaches the login
controller already signed in. Sending them on is the controller's decision,
exactly as in a Symfony app (`if ($this->getUser()) return
$this->redirectToRoute(...)`):

```php
public function login(#[CurrentUser] ?User $user): ResponseInterface|Inertia
{
    if ($user !== null) {
        return Response::redirect($this->urlGenerator->generate('dashboard'));
    }
    // … render the form
}
```

A cookie that no longer validates falls through to the form and is expired
on the response. The 2FA page is not affected: a cookie never lets a visitor
past the second factor.

### When the cookie stops validating

A remember-me cookie that fails validation is not treated as a failed login: the firewall silently expires it on the response and serves the request anonymously — no error message, no flash. Without this, a browser holding a dead cookie (password changed, secret rotated) would see *"Invalid credentials."* on every request until the cookie expired. See [Authentication failure behaviour](security/accounts.md#authentication-failure-behaviour).

## OAuth 2.1

`OAuthService` handles token issuance, validation, refresh, and revocation. You provide a Doctrine entity that implements `OAuthAccessTokenInterface`.

### Issuing a token

```php
use Spline\Framework\Security\OAuth\OAuthService;

$tokenService = new OAuthService(
    entityManager:       $this->entityManager(),
    tokenRepository:     $this->get(OAuthAccessTokenRepositoryInterface::class),
    accessTokenEntityClass: AccessToken::class,
);

$token = $tokenService->createAccessToken(
    user:               $user,
    clientId:           'mobile-app',
    grantType:          'password',
    scopes:             ['read', 'write'],
    includeRefreshToken: true,
);

return Response::json($tokenService->formatTokenResponse($token));
```

### Validating a token

```php
$token = $tokenService->validateAccessToken($bearerToken);

if ($token === null) {
    return Response::json(['error' => 'Unauthorized'], 401);
}
```

### Refreshing a token

`refreshAccessToken()` implements refresh token rotation: each use issues a new access token and a new refresh token. The old refresh token is invalidated.

```php
$newToken = $tokenService->refreshAccessToken($refreshToken, $clientId, $request);
```

### Token storage

Access tokens and refresh tokens are hashed with SHA-256 before storage. The entity also stores the IP address and User-Agent of the issuing request. Token lifetimes: access tokens expire after 1 hour, refresh tokens after 30 days.

Your `AccessToken` entity must implement `OAuthAccessTokenInterface`. Use `OAuthAccessTokenRepositoryInterface` for the repository.

## Google sign-in

"Sign in with Google" is the OAuth *client* flow — distinct from the OAuth 2.1 section above, which is the provider side that issues your own tokens. Here your app redirects the user to Google and turns the identity Google returns into a session.

Two pieces cooperate. `GoogleOAuthClient` builds the authorization redirect, exchanges the code, and verifies the returned ID token — its RS256 signature against Google's published keys, plus issuer, audience, expiry, and `email_verified`. `GoogleAuthenticator` runs the callback leg: it checks the one-time OAuth `state`, requires a verified email, and resolves it to an **existing** user. It never provisions an account.

### Wiring

Install `firebase/php-jwt`, which verifies the ID token, and a PSR-18 HTTP client if your app has none (Guzzle brings `psr/http-client` with it):

```bash
composer require firebase/php-jwt
```

The client depends only on PSR-18 (an HTTP client) and PSR-17 (message factories), so supply whichever your app already uses — Guzzle's client implements PSR-18, and the PSR-7 `Psr17Factory` is both the request and stream factory.

```php
// config/services.php — register the client once
use Spline\Framework\Security\OAuth\Google\GoogleOAuthClient;
use Spline\Framework\Security\OAuth\Google\GoogleOAuthClientInterface;
use Spline\Http\Factory\Psr17Factory;

$services->set(GoogleOAuthClientInterface::class, fn () => new GoogleOAuthClient(
    clientId:       env()->getString('GOOGLE_CLIENT_ID', ''),
    clientSecret:   env()->getString('GOOGLE_CLIENT_SECRET', ''),
    redirectUri:    env()->getString('GOOGLE_REDIRECT_URI', ''),
    httpClient:     new \GuzzleHttp\Client(['timeout' => 10]), // any PSR-18 client
    requestFactory: new Psr17Factory(),
    streamFactory:  new Psr17Factory(),
));
```

```php
// config/authenticators.php
use Spline\Framework\Security\Authenticator\GoogleAuthenticator;
use Spline\Framework\Security\OAuth\Google\GoogleOAuthClientInterface;
use Spline\Framework\Security\User\UserProviderInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

'google_login' => function ($container) {
    return new GoogleAuthenticator(
        $container->get(GoogleOAuthClientInterface::class),
        $container->get(UserProviderInterface::class),
        $container->get(SessionInterface::class),
        options: [
            'callback_path' => '/panel/auth/google/callback',
            'login_path'    => '/panel/login',
            // Optional: restrict to one Google Workspace domain (the `hd` claim).
            'allowed_hosted_domain' => env()->getString('GOOGLE_ALLOWED_DOMAIN', '') ?: null,
        ],
    );
},
```

Then add `google_login` to the firewall's `authenticators` list in `config/security.php`.

### The two routes

The authenticator only handles the return trip. The redirect that *starts* the flow is an ordinary controller action that mints the `state` and hands off to Google:

```php
#[Route('/panel/auth/google/start', methods: ['GET'])]
public function start(): ResponseInterface
{
    $state = bin2hex(random_bytes(16));
    $codeVerifier = GoogleOAuthClient::generateCodeVerifier();
    $this->session->set('_google_oauth_state', $state);
    $this->session->set('_google_oauth_code_verifier', $codeVerifier);

    return Response::redirect($this->google->authorizationUrl($state, $codeVerifier));
}
```

The verifier is PKCE (RFC 7636), which OAuth 2.1 requires for every
authorization-code client: the code Google issues is bound to it, so a code
captured in flight cannot be exchanged by anyone who did not start the flow.
The authenticator reads the verifier back from the session (removing it, like
the state) and sends it with the exchange. Omit it and the flow still works,
without that protection.

Make the **start** path public — `$security->publicPath('/panel/auth/google/start')` — so a logged-out visitor can begin; no authenticator claims that path, so without this the firewall bounces them to the login page. Leave the **callback** path protected: the authenticator runs on it precisely *because* it is inside the firewall (authenticators run ahead of the public/entry-point decision), and a failed exchange falls through to the login page. Keep the two paths as siblings so `publicPath` on `/start` does not also expose the callback.

### Behaviour

- **Existing users only.** The verified Google email is resolved with `loadUserByIdentifier`; an unknown address is a failed login, not a new account. Control who may sign in the usual way — by adding users.
- **State is single-use.** It is removed from the session on read, so a replayed callback URL is inert, and a callback arriving without a stored state is rejected.
- **`allowed_hosted_domain`** is a second gate: only accounts in that Workspace domain pass, on top of the existing-user match. Leave it `null` to accept any domain.
- The session token minted is the same `UsernamePasswordToken` a form login produces, so a Google session behaves identically afterward — switch-user, logout, and role checks all apply.
- **Two-factor applies.** Pass the `TwoFactorServiceInterface` as the authenticator's fifth argument and a user with TOTP enabled is sent to `two_factor_path` after Google vouches for the address, exactly as after a password. Without it, Google sign-in would be the one door that skips the second factor.

## Two-factor authentication (TOTP)

Spline includes a full TOTP implementation via `TotpService`. It is built on `spomky-labs/otphp`, and `generateQrCode()` uses `endroid/qr-code`, which needs the `gd` extension. Both are suggested rather than installed:

```bash
composer require spomky-labs/otphp endroid/qr-code
```

`endroid/qr-code` is optional: to draw the QR code yourself, pass `getProvisioningUri()` to any QR library instead.

### Setting up 2FA for a user

```php
$totpService = new TotpService(
    entityManager:          $this->entityManager(),
    totpSecretRepository:   $this->get(UserTotpSecretRepositoryInterface::class),
    twoFactorEntityClass:   TotpSecret::class,
    clock:                  $this->get(Psr\Clock\ClockInterface::class),
    issuer:                 'My App',
);

// Generate and persist a secret
$secret = $totpService->generateSecret($user);
```

`generateSecret()` produces a 160-bit (20-byte) secret — the RFC 4226 recommendation, and what authenticator apps expect. Pass `secretBytes:` to the constructor to change it (minimum 16). There is rarely a reason to raise it: the codes are HMAC-SHA1, so a secret longer than SHA-1's 160-bit output adds no strength while making the QR code denser and the manual key longer.

```php
$totpService = new TotpService(
    // …
    secretBytes: 32, // only if you have a specific reason to exceed 160 bits
);
```

```php
// Show the QR code to the user
$qrCodeDataUri = $totpService->generateQrCode($secret);

// Or get the provisioning URI for a custom QR generator
$uri = $totpService->getProvisioningUri($secret);
```

### Enabling 2FA after QR scan

```php
$enabled = $totpService->enableTwoFactor($secret, $codeFromAuthApp);
```

The user must submit a valid TOTP code to confirm they scanned the QR code correctly.

### Verifying a code during login

The `FormLoginAuthenticator` handles the 2FA flow automatically when a `TwoFactorServiceInterface` is passed to it. If the user has 2FA enabled, authentication pauses and they are redirected to the `two_factor_path` (default `/2fa`) to enter their code.

### Backup codes

```php
$codes = $totpService->regenerateBackupCodes($secret); // returns 10 codes, format XXXX-XXXX
$valid = $totpService->verifyBackupCode($secret, $enteredCode);
```

Backup codes are single-use. Each verified code is removed from the stored list.

### Disabling 2FA

```php
$totpService->disableTwoFactor($user);
```

### Your entity

Your `TotpSecret` entity must implement `UserTotpSecretInterface` (which extends `TwoFactorSecret`). The repository must implement `UserTotpSecretRepositoryInterface`.

## User model requirements

All authenticators require your `User` class to implement `Spline\Framework\Security\User\UserInterface`:

```php
getId(): mixed               // primary key, used to reload the user
getEmail(): string           // email address
getUserIdentifier(): string  // unique identifier, typically email
getRoles(): array            // e.g. ['ROLE_USER']
isEnabled(): bool            // return false to block login
eraseCredentials(): void     // clear any transient sensitive data
```

### Loading users

Authenticators look users up through a `UserProviderInterface`. You can implement it on your Doctrine repository, or use the built-in `EntityUserProvider` as a drop-in instead of hand-rolling `loadUserByIdentifier`/`refreshUser`/`supportsClass`:

```php
use Doctrine\ORM\EntityManagerInterface;
use Spline\Framework\Security\User\EntityUserProvider;

'user_provider' => fn ($container) => new EntityUserProvider(
    entityManager:      $container->get(EntityManagerInterface::class),
    entityClass:        App\Entity\User::class,
    identifierProperty: 'email',
);
```

It reloads the user from the database on refresh (so revoked roles / changed passwords are picked up) and implements `PasswordUpgraderInterface`, so transparent rehashing works out of the box when the entity has a `setPassword()` method.

Optional interfaces unlock additional checks in `UserChecker`:

| Interface | Methods | Behaviour |
|-----------|---------|-----------|
| `PasswordAuthenticatedUserInterface` | `getPassword()` | Required for form login |
| `LockableUserInterface` | `isLocked()`, `getLockedAt()`, `getLockedReason()` | Blocks login when locked |
| `ExpirableUserInterface` | `isAccountExpired()`, `getAccountExpiresAt()` | Blocks login when expired |
| `CredentialsExpirableUserInterface` | `isCredentialsExpired()`, `getCredentialsExpireAt()` | Forces password change |

## Passwords

`UserPasswordHasher` uses Argon2id by default.

```php
use Spline\Framework\Security\User\UserPasswordHasher;

$hasher = new UserPasswordHasher();

$hash = $hasher->hashPassword($user, $plainPassword);
$valid = $hasher->isPasswordValid($user, $plainPassword);
$needs = $hasher->needsRehash($user); // true when algorithm changed
```

The `hashPassword()` and `isPasswordValid()` methods use PHP 8.2's `#[\SensitiveParameter]` on the plaintext argument, so it is excluded from stack traces and error logs.

### Transparent password rehashing

When you raise the hashing cost or change the algorithm, existing users still have the old hash stored. `FormLoginAuthenticator` and `BasicAuthenticator` upgrade it automatically after a successful login — but only when the user provider can persist the new hash. Implement `PasswordUpgraderInterface` on your provider to opt in:

```php
use Spline\Framework\Security\User\PasswordAuthenticatedUserInterface;
use Spline\Framework\Security\User\PasswordUpgraderInterface;
use Spline\Framework\Security\User\UserProviderInterface;

class UserRepository extends ServiceEntityRepository implements UserProviderInterface, PasswordUpgraderInterface
{
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->flush();
    }
}
```

After each successful login the authenticator calls `needsRehash()`; if the hash is outdated and the provider implements `PasswordUpgraderInterface`, it rehashes the supplied password and calls `upgradePassword()`. Providers that do not implement the interface are left untouched.
