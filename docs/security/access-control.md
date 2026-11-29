# Access control

## Global access control

Define path-based rules that apply before any controller runs.

```php
$security->accessControl('/admin', ['ROLE_ADMIN']);
$security->accessControl('/api/users', ['ROLE_ADMIN'], ['DELETE']);
```

Parameters:

1. Path pattern (same syntax as firewall patterns)
2. Required roles (array)
3. Methods (optional) — the verbs the path accepts. A request to the path
   with any other verb is answered `405`, for everyone, before roles are
   checked. This is deliberately not Symfony's "the rule only applies to
   these verbs": a method list on a role rule closes the path to other
   verbs rather than leaving them unguarded. To exempt a verb instead, use
   `publicPath($path, [$verb])`, whose method list *is* a scope.
4. Options (optional) — `ips`, `requires_channel`, `firewall`

Restrict by IP range:

```php
$security->accessControl('/metrics', ['ROLE_ADMIN'], null, [
    'ips' => ['127.0.0.1', '10.0.0.0/8'],
]);
```

Require HTTPS (the scheme is read from the request URI; behind a proxy that
terminates TLS the runtime must rewrite the scheme from `X-Forwarded-Proto`
for a trusted proxy, or every request is upgraded again in a loop):

```php
$security->accessControl('/checkout', [], null, [
    'requires_channel' => 'https',
]);
```

An `http` request to an `https`-required path is **redirected** to the same URL
over `https` (preserving path and query), not hard-denied — the same request
over `https` is legitimate, so bouncing the user to an error page would be
wrong. The redirect is carried by `InsecureChannelException` and issued by the
exception handler.

Register multiple rules at once:

Unlike `accessControl()`, the bulk method stores each rule verbatim, so the rules must use associative keys (`path`, `roles`, optional `methods`) — positional arrays will silently match nothing and leave the paths unprotected:

```php
$security->accessControlRules([
    ['path' => '/admin', 'roles' => ['ROLE_ADMIN']],
    ['path' => '/api',   'roles' => ['ROLE_USER'], 'methods' => ['GET', 'POST']],
]);
```

For route-level access control, use `#[IsGranted]` instead. See [Routing](../routing.md).

### Deny by default

By default a request that matches **no** access-control rule is allowed through
(the firewall still governs authentication). To flip this to fail-closed — deny
anything not explicitly allowed by a rule — opt in:

```php
$security->denyUnmatchedRequests();
```

With this on, a request matching no rule is refused: an unauthenticated visitor
is sent to the entry point to log in, an authenticated one gets a hard `403`.
A path a `publicPath()` rule matches counts as explicitly allowed, so the
login page and assets stay reachable.
Make sure every legitimately public path (assets, health checks, the login page)
has a matching `publicPath()` / `accessControl()` rule before enabling it.

### Trust-level access

Alongside ordinary `ROLE_*` attributes, rules and `#[IsGranted]` accept
trust-level attributes decided by *how* the request authenticated rather than by
the user's roles:

| Attribute | Granted when |
|-----------|--------------|
| `IS_AUTHENTICATED` | any authenticated token (including remember-me) |
| `IS_AUTHENTICATED_REMEMBERED` | a full login **or** a remember-me cookie |
| `IS_AUTHENTICATED_FULLY` | an interactive login this session (not remember-me) |
| `IS_AUTHENTICATED_RECENTLY` | an interactive login within the last two hours |
| `IS_AUTHENTICATED_VERY_RECENTLY` | an interactive login within the last five minutes |
| `IS_IMPERSONATOR` | the request is impersonating another user (switch-user) |

```php
use Spline\Framework\Security\AuthenticationTrustResolverInterface as Trust;

// Reachable from a remember-me cookie...
$security->accessControl('/account', [Trust::IS_AUTHENTICATED_REMEMBERED]);
// ...but changing the password needs a fresh, full login.
$security->accessControl('/account/password', [Trust::IS_AUTHENTICATED_FULLY], ['POST']);
```

When a rule requires `IS_AUTHENTICATED_FULLY` but the visitor is only
remembered, they are sent to log in again (step-up) rather than hard-denied —
the distinction between "authenticate more strongly" and "you may not do this"
is preserved.

### Asking for the password again

Some actions deserve a password typed a moment ago, not hours ago: changing the
email address, adding a second factor, deleting the account.
`IS_AUTHENTICATED_RECENTLY` and `IS_AUTHENTICATED_VERY_RECENTLY` say exactly
that, on a rule or a route:

```php
use Spline\Framework\Attributes\IsGranted;

#[IsGranted('IS_AUTHENTICATED_RECENTLY')]
public function changeEmail(): ResponseInterface { /* … */ }

#[IsGranted('IS_AUTHENTICATED_VERY_RECENTLY')]
public function deleteAccount(): ResponseInterface { /* … */ }
```

Every login records when each method was proven on the token
(`$token->getAuthenticationProofs()`, e.g. `['pwd' => 1789140200]`); the
attributes compare the latest proof with the window. A remember-me cookie
proves nothing, so a remembered user never passes them. Form login and HTTP
Basic record a password proof; another authenticator records its own by
implementing `AuthenticationMethodsInterface`.

The windows default to two hours and five minutes:

```php
$security->recentAuthentication(recent: 3_600, veryRecent: 60);
```

or `'recent_authentication_lifetime'` / `'very_recent_authentication_lifetime'`
next to `'firewalls'` in the array form.

A signed-in user who is denied one of these, or `IS_AUTHENTICATED_FULLY`, is not
refused. On a session firewall with an `entry_point` the kernel:

1. records what they are logging in again for
   (`ReAuthentication::pendingAttribute($session, 'main')`),
2. saves the page they asked for under `ReAuthentication::targetPathKey('main')`
   (a GET only — a submitted form cannot be replayed),
3. flashes `Please sign in again to continue.` as `info`, and redirects to the
   entry point.

They stay signed in. While the re-authentication is pending, the login form
authenticates over the live session, and a successful login clears it. On a
stateless firewall the same refusal is a 401.

The login controller has two jobs here: show the form to a signed-in user who
is logging in again, instead of sending them on, and send them back to the
saved page afterwards:

```php
$reAuthenticating = 'GET' === $request->getMethod() && ReAuthentication::isPending($this->session, 'main');

if (null !== $this->getUser() && !$reAuthenticating) {
    $target = $this->session->get(ReAuthentication::targetPathKey('main'));
    $this->session->remove(ReAuthentication::targetPathKey('main'));

    return Response::redirect(is_string($target) && str_starts_with($target, '/') && !str_starts_with($target, '//') ? $target : '/');
}
```

With two-factor enabled, the password step records `pwd` on the pending
`TwoFactorToken`. The controller that checks the second factor carries those
proofs onto the token it promotes, adds its own, and clears the pending
re-authentication:

```php
$fullToken->setAuthenticationProofs([
    ...$twoFactorToken->getAuthenticationProofs(),
    AuthenticationMethod::ONE_TIME_PASSWORD => time(),
]);
$session->remove(ReAuthentication::PENDING_KEY.'main');
```

## Role hierarchy

Users with a higher role automatically have all roles below it.

```php
$security->roleHierarchy([
    'ROLE_SUPER_ADMIN' => ['ROLE_ADMIN'],
    'ROLE_ADMIN'       => ['ROLE_USER'],
    'ROLE_USER'        => ['ROLE_GUEST'],
]);
```

Spline caches up to 256 role combinations to keep role resolution fast in long-running workers.

