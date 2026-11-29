# Security

Spline's security system is configured through `config/security.php` using a fluent `SecurityConfigurator` API. It covers firewalls, global access control rules, role hierarchy, CSRF protection, and session hardening. The design and flow are inspired by [Symfony Security](https://symfony.com/doc/current/security.html) — with one deliberate exception: CSRF is enforced centrally by the kernel rather than per consumer. [Why the kernel enforces CSRF](security/csrf.md#why-the-kernel-enforces-csrf-and-symfony-doesnt) explains the reasoning.

| Page | What it covers |
|---|---|
| [Firewalls](security/firewalls.md) | `SecurityConfigurator`, every firewall option, multiple firewalls and how one is chosen, `security:validate` |
| [Access control](security/access-control.md) | Path rules, deny-by-default, trust levels (`IS_AUTHENTICATED_FULLY` and friends), role hierarchy |
| [CSRF protection](security/csrf.md) | What the kernel checks for you, the escape valves, and why enforcement lives in the kernel |
| [Sessions](security/sessions.md) | Cookie hardening, fixation defence, idle timeout and the paths that must not count as activity, token deserialization whitelist |
| [Accounts](security/accounts.md) | What a failed login does, locking and expiring accounts, expiring credentials, temporary passwords |
| [Trusted hosts](security/trusted-hosts.md) | The `Host` header allowlist, and why absolute URLs depend on it |
| [Impersonation](security/impersonation.md) | Switch user: POST plus CSRF, switching by hand, exiting, detecting |
| [Rate limiting](security/rate-limiting.md) | Declaring limiters, the firewall's login throttle, `#[RateLimit]` on routes, shared storage |

Authenticators — form login, remember-me, JWT, API key, OAuth, Google sign-in, 2FA — have their own reference in [Authenticators](authenticators.md).

## How a request is authenticated

Every request passes through the kernel's `handleAuthentication()` before any
controller runs. The firewall the request matches decides which branch it takes:

```mermaid
flowchart TD
    A[Request] --> B{"Host on the<br/>trusted-hosts list?"}
    B -- no --> B1[400 Bad Request]
    B -- yes --> C{"Matches a firewall<br/>with security on?"}
    C -- no --> CTRL[[Controller stage]]
    C -- yes --> D{"POST to the<br/>logout path?"}
    D -- yes --> D1["CSRF check, log out,<br/>redirect to logout target"]
    D -- no --> E{"Session holds a token?<br/>(never on a stateless firewall)"}

    E -- yes --> F["Refresh the user,<br/>run the user checker"]
    F -- "user changed or refused" --> F1[Log out]
    F -- ok --> G{"Idle timeout<br/>passed?"}
    G -- yes --> G1["Log out, redirect<br/>to the entry point"]
    G -- no --> H["CSRF check on<br/>unsafe methods"]
    H -- invalid --> H1[403]
    H -- ok --> I["Switch user,<br/>if requested"]
    I --> CTRL

    E -- "no, or logging in again" --> J{"GET entry point<br/>without a remember-me cookie?"}
    J -- yes --> J1[Login page]
    J -- no --> K["Firewall authenticators, in order:<br/>first one that supports the request,<br/>login throttle applied"]
    K -- "token" --> L["CSRF check if the credential is ambient,<br/>store the token, migrate the session,<br/>record the authentication proof"]
    L --> L1["UserLoggedInEvent"] --> CTRL
    K -- "two-factor required" --> M["Pending TwoFactorToken,<br/>redirect to /2fa"]
    K -- "failed or none" --> N{"Public path?"}
    N -- yes --> N1["CSRF check on unsafe methods"] --> CTRL
    N -- no --> O["Redirect to the entry point<br/>(401 on a stateless firewall)"]
```

The controller stage is the same for every branch. Access control runs before
the route is even matched, and a signed-in user whose login is not strong or
recent enough is sent to log in again rather than refused:

```mermaid
flowchart TD
    A[[Controller stage]] --> B{"Access-control rules<br/>for the path"}
    B -- denied --> X
    B -- ok --> C[Match the route]
    C --> D{"#[IsGranted] on<br/>the route"}
    D -- denied --> X
    D -- ok --> E{"#[RateLimit]<br/>window left?"}
    E -- no --> E1["429 with Retry-After"]
    E -- yes --> F["Controller → response"]

    X{"Why denied?"}
    X -- "not signed in<br/>(a public path)" --> X1[401 Unauthorized]
    X -- "signed in, needs a FULLY,<br/>RECENTLY or VERY_RECENTLY login" --> X2["Save the page, redirect to log in again<br/>(401 on a stateless firewall)"]
    X -- "signed in, missing the role" --> X3[403 Forbidden]
```

Each step has its own page: [firewalls](security/firewalls.md) for matching and
the options, [CSRF protection](security/csrf.md),
[sessions](security/sessions.md) for the idle timeout,
[access control](security/access-control.md#asking-for-the-password-again) for
trust levels and logging in again, and
[rate limiting](security/rate-limiting.md).

## What the framework does not handle

These are your responsibility — deliberately, not as gaps:

- **Brute-force protection** — `FileBruteForceProtection` and `RedisBruteForceProtection` ship with the framework but must be wired into `FormLoginAuthenticator` yourself, because the right backend (file vs Redis) and thresholds depend on your deployment. See [Authenticators](authenticators.md).
- **HSTS, Content-Security-Policy, X-Frame-Options** — response headers belong at the edge (nginx, Caddy, your CDN), where they also cover static assets and error pages the PHP app never renders, and where they can change without a deploy. If you prefer app-level headers, your `App` is a PSR-15 request handler and implements `handle()` itself, so it can wrap a small header-setting middleware around the kernel flow — or simply add the headers in `handle()` before returning the response.
