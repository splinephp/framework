<?php

declare(strict_types=1);

namespace Spline\Framework\Core;

use Negotiation\BaseAccept;
use Negotiation\Negotiator;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Attributes\RateLimit;
use Spline\Framework\Event\Security\ImpersonationEndedEvent;
use Spline\Framework\Event\Security\ImpersonationStartedEvent;
use Spline\Framework\Event\Security\LoginFailedEvent;
use Spline\Framework\Event\Security\RateLimitExceededEvent;
use Spline\Framework\Event\Security\RememberMeCookieTheftDetectedEvent;
use Spline\Framework\Event\Security\UserLoggedInEvent;
use Spline\Framework\Event\Security\UserLoggedOutEvent;
use Spline\Framework\Exception\NotFoundException;
use Spline\Framework\Security\AccessControl\AccessDecisionEngine;
use Spline\Framework\Security\AccessControl\RequestMatcher;
use Spline\Framework\Security\AuthenticationTrustResolver;
use Spline\Framework\Security\Authenticator\AmbientCredentialInterface;
use Spline\Framework\Security\Authenticator\AttemptedIdentifierInterface;
use Spline\Framework\Security\Authenticator\AuthenticationMethodsInterface;
use Spline\Framework\Security\Authenticator\AuthenticatorInterface;
use Spline\Framework\Security\Authenticator\RememberMeAuthenticator;
use Spline\Framework\Security\Csrf\CsrfTokenManagerInterface;
use Spline\Framework\Security\Exception\AccessDeniedException;
use Spline\Framework\Security\Exception\AccountStatusException;
use Spline\Framework\Security\Exception\AuthenticationException;
use Spline\Framework\Security\Exception\BadCredentialsException;
use Spline\Framework\Security\Exception\CookieTheftException;
use Spline\Framework\Security\Exception\RateLimitExceededException;
use Spline\Framework\Security\Exception\ReAuthenticationRequiredException;
use Spline\Framework\Security\Exception\TwoFactorRequiredException;
use Spline\Framework\Security\Exception\UnsupportedUserException;
use Spline\Framework\Security\Exception\UserNotFoundException;
use Spline\Framework\Security\FirewallConfiguration;
use Spline\Framework\Security\ReAuthentication;
use Spline\Framework\Security\RoleHierarchy;
use Spline\Framework\Security\SecurityConfigurator;
use Spline\Framework\Security\SessionIdleStatus;
use Spline\Framework\Security\Token\RememberMeToken;
use Spline\Framework\Security\Token\SwitchUserToken;
use Spline\Framework\Security\Token\TokenInterface;
use Spline\Framework\Security\Token\TwoFactorToken;
use Spline\Framework\Security\TokenUnserializer;
use Spline\Framework\Security\User\EquatableInterface;
use Spline\Framework\Security\User\PasswordAuthenticatedUserInterface;
use Spline\Framework\Security\User\UserCheckerInterface;
use Spline\Framework\Security\User\UserInterface;
use Spline\Framework\Toolkit\A;
use Spline\Http\Response;
use Symfony\Component\Config\Definition\Processor;

/**
 * Security trait for authentication and authorization functionality.
 *
 * This trait provides authentication flow and authorization enforcement for the App class.
 * It handles:
 * - Authentication flow (session restoration, authenticators, entry points)
 * - Authorization (access control enforcement)
 * - Logout functionality
 *
 * @method \Spline\Framework\Security\User\UserProviderInterface userProvider()
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
trait AppSecurity
{
    /**
     * Reserved switch-user identifier that ends an impersonation and returns
     * the session to the impersonator's own account.
     */
    public const SWITCH_USER_EXIT = '_exit';

    // ============================================================================
    // AUTHENTICATION FLOW
    // ============================================================================

    /**
     * Handle authentication for the current request.
     * Manages firewall configuration, session restoration, and authenticator execution.
     *
     * @throws \ReflectionException
     * @throws NotFoundException
     * @throws \Exception
     */
    public function handleAuthentication(ServerRequestInterface $request): ResponseInterface
    {
        // Backstop for applications that build their request state by hand
        // instead of via createState(): nothing below may run for a request
        // whose Host header is not on the trusted-hosts allowlist, or that host
        // would end up in entry-point redirects, https upgrades and every
        // absolute URL the response generates. No-op when the list is empty.
        $this->assertTrustedHost($request);

        // Parse JSON bodies the same way whichever PSR-7 implementation built
        // the request. createState() adopted the same request already, so this
        // returns that copy; keep a state built by hand in step with it.
        $original = $request;
        $request = $this->adoptRequest($request);
        if ($request !== $original && $this->state?->getRequest() === $original) {
            $this->state->setRequest($request);
        }

        $firewallName = $this->getFirewallNameForRequest($request);

        if (null === $firewallName) {
            return $this->controllerResolver($request);
        }

        $config = $this->getFirewallConfig($firewallName);
        $stateless = $config['stateless'] ?? false;

        if (($config['security'] ?? true) === false) {
            return $this->controllerResolver($request);
        }

        if ($this->isLogoutRequest($request, $config)) {
            $this->assertValidLogoutCsrfToken($request, $config);

            return $this->logout($firewallName);
        }

        $this->stopwatch()->start('security.session', 'security');
        try {
            $token = $this->tryRestoreSessionToken($firewallName, $stateless);
        } finally {
            $this->stopwatch()->stop('security.session');
        }

        // A signed-in user who was asked to log in again submits the login
        // form while their session still exists: the authenticators below
        // take that request instead of the restored session.
        if ($token && !$this->isReAuthenticationSubmission($request, $config, $firewallName)) {
            $token = $this->refreshUser($token);
            if (null === $token) {
                return $this->logout($firewallName);
            }
            $user = $token->getUser();

            if (null === $user) {
                return $this->logout($firewallName);
            }

            try {
                $userChecker = $this->get(UserCheckerInterface::class);
                assert($userChecker instanceof UserCheckerInterface);
                $userChecker->checkPreAuth($user);
                $userChecker->checkPostAuth($user);
            } catch (AuthenticationException) {
                return $this->logout($firewallName);
            }

            // Idle timeout, before anything else this request could do: an
            // expired session must not reach the controller, and must not have
            // its CSRF token accepted either.
            if (null !== ($expired = $this->enforceIdleTimeout($request, $config, $firewallName))) {
                return $expired;
            }

            $this->tokenStorage()->setToken($token);

            // CSRF protection for cookie/session-authenticated state changes.
            // Reached only on the restored-session path, so stateless firewalls
            // (REST APIs, GraphQL with bearer/API-key auth) are never checked.
            //
            // A switch-user request is exempt here because handleSwitchUser()
            // below enforces its own token, under the dedicated `switch_user`
            // id, exactly as logout does. Checking it here as well would
            // demand the firewall's session token in the same `_csrf_token`
            // field, and reject the documented form before the switch-user
            // check ever ran.
            if (!$this->isSwitchUserRequest($request, $config)
                && null !== ($csrfFailure = $this->enforceCsrf($request, $config))) {
                return $csrfFailure;
            }

            // Impersonation runs on an already-authenticated token and only on
            // this path — the same position Symfony's SwitchUserListener holds
            // in the firewall chain: after the session context is restored and
            // CSRF is settled, before access control and the controller.
            if (null !== ($switched = $this->handleSwitchUser($request, $config, $firewallName))) {
                return $switched;
            }

            return $this->resolveOrReAuthenticate($request, $config, $firewallName);
        }

        // The login page is served anonymously — unless the browser brought a
        // remember-me cookie. Symfony's firewall runs its remember-me listener
        // on /login as on any other path, so a returning visitor whose session
        // expired reaches the login controller already signed in and can be
        // sent on. Same here: such a request goes through the authenticators
        // below instead of short-circuiting; a cookie that no longer validates
        // falls through to the form, expired on the response.
        if ($this->isEntryPointPage($request, $config) && !$this->isLoginPageWithRememberMeCookie($request, $config)) {
            return $this->serveEntryPoint($request, $config);
        }

        // Set-Cookie headers expiring ambient credentials (remember-me cookies)
        // that failed to validate — attached to whichever response this request
        // produces, otherwise the browser re-presents the dead cookie forever.
        $staleCookies = [];

        // Set-Cookie headers re-issuing a rotated persistent remember-me cookie
        // (see RememberMeAuthenticator persistent mode), attached to the response
        // so the browser stores the freshly rotated value.
        $reissueCookies = [];

        $ambientCredential = false;
        $authenticatorName = null;
        $this->stopwatch()->start('security.authenticate', 'security');
        try {
            $result = $this->tryAuthenticators($request, $config, $firewallName, $stateless, $staleCookies, $reissueCookies, $ambientCredential, $authenticatorName);
        } finally {
            $this->stopwatch()->stop('security.authenticate');
        }

        // Handle ResponseInterface (e.g., 2FA redirect)
        if ($result instanceof ResponseInterface) {
            return $this->withStaleCookiesExpired($result, $staleCookies);
        }

        // Handle TokenInterface (successful authentication)
        if ($result instanceof TokenInterface) {
            // A token minted from an ambient credential — one the browser
            // re-attaches on its own, such as a remember-me cookie or a cached
            // HTTP Basic realm — is forgeable cross-site the same way a
            // restored session is, so a state-changing first request must still
            // carry a valid CSRF token. Bearer/API-key tokens are not ambient
            // and are intentionally exempt. Keyed on the authenticator rather
            // than the token class: BasicAuthenticator also mints a plain
            // UsernamePasswordToken, so a token-class check silently missed it.
            //
            // Not on a stateless firewall, though: no session is ever
            // restored there, so no token was minted for the client to
            // present and the check could only fail — every write with valid
            // credentials answered 403. Stateless implies no CSRF check, the
            // same rule the restored-session and public-path branches apply;
            // a session-backed firewall with Basic or remember-me keeps it.
            if ($ambientCredential && !$stateless) {
                $csrfFailure = $this->enforceCsrf($request, $config);
                if (null !== $csrfFailure) {
                    return $this->withStaleCookiesExpired($csrfFailure, $staleCookies);
                }
            }

            $this->tokenStorage()->setToken($result);
            if (!$stateless) {
                $session = $this->session();
                if (!$session->isStarted()) {
                    $session->start();
                }
                $session->set('_security_'.$firewallName, serialize($result));

                // Defend against session fixation: rotate the session ID once
                // the auth token has been associated with it. Any ID an attacker
                // might have pre-set on the victim becomes worthless.
                //
                // $destroy = true DELETES the old session storage — it does not
                // touch the attributes, which migrate() always carries over to
                // the new ID (see SessionInterface::migrate). Passing false
                // would leave the pre-login ID valid until garbage collection,
                // and since the auth token was just written above, that stale ID
                // would remain a usable authenticated session — exactly the
                // fixation window this is meant to close. Symfony's
                // SessionAuthenticationStrategy::MIGRATE uses true for the same
                // reason. (OWASP A07:2021)
                $session->migrate(true);

                // Rotate CSRF tokens at login — migrate() preserves session
                // attributes, so any pre-auth CSRF tokens that may have leaked
                // (referrer logs, shared-machine browser history) would otherwise
                // remain valid after authentication.
                $this->csrfTokenManager()->clear();

                // Start the idle clock. Before save(), which closes the session.
                $this->stampIdleDeadline($config, $firewallName);

                // A login answers any pending request to log in again.
                $session->remove(ReAuthentication::PENDING_KEY.$firewallName);

                $session->save();
            }

            // The login is committed — token stored, session saved — and the
            // controller has not run. Notification only: see Kernel::notify().
            $this->notify(new UserLoggedInEvent(
                userIdentifier: $result->getUserIdentifier(),
                firewallName: $firewallName,
                authenticator: $authenticatorName ?? '',
                roles: array_values($result->getRoleNames()),
                viaRememberMe: $result instanceof RememberMeToken,
                clientIp: $this->clientIp($request),
            ));

            // Expire stale cookies BEFORE issuing a fresh one: with duplicate
            // Set-Cookie headers for the same name, the browser honors the
            // last one — the expiry must not clobber a cookie minted by the
            // login that just succeeded.
            $response = $this->withStaleCookiesExpired($this->resolveOrReAuthenticate($request, $config, $firewallName), $staleCookies);

            // Auto-issue the remember-me cookie on a fresh interactive login,
            // so no controller has to assemble a Set-Cookie header itself.
            // Skipped for stateless firewalls and for the remember-me restore
            // path (that token is not an interactive login and carries no
            // opt-in parameter anyway).
            if (!$stateless && !($result instanceof RememberMeToken)) {
                $response = $this->issueRememberMeCookie($request, $config, $result, $response);
            }

            // Re-send the rotated persistent remember-me cookie (if any). Only
            // the restore path produces these, so it does not conflict with the
            // fresh-login issuance above.
            foreach ($reissueCookies as $header) {
                $response = $response->withAddedHeader('Set-Cookie', $header);
            }

            return $response;
        }

        // Nobody authenticated. The login page reached with a remember-me
        // cookie that did not validate is still the login page.
        if ($this->isEntryPointPage($request, $config)) {
            return $this->withStaleCookiesExpired($this->serveEntryPoint($request, $config), $staleCookies);
        }

        // A path declared public is served anonymously instead of being
        // bounced to the entry point — the authenticators ran first, so a
        // remember-me cookie still signs the visitor in.
        // See SecurityConfigurator::publicPath() for how paths opt in.
        if ($this->accessDecisionEngine()->isPublic($request, $firewallName)) {
            // An anonymous session can still carry state worth forging a
            // request against (a guest cart, wizard progress), and its
            // cookie is just as ambient as an authenticated one — so
            // state-changing methods on public paths need a CSRF token too.
            // Stateless firewalls have no session to bind a token to and are
            // skipped, same as on the restored-session path; webhook-style
            // public POST endpoints opt out per firewall via `csrf => false`
            // or a `csrf_validator`.
            if (!$stateless && null !== ($csrfFailure = $this->enforceCsrf($request, $config))) {
                return $this->withStaleCookiesExpired($csrfFailure, $staleCookies);
            }

            return $this->withStaleCookiesExpired($this->controllerResolver($request), $staleCookies);
        }

        return $this->withStaleCookiesExpired($this->handleEntryPointRedirect($config, $stateless), $staleCookies);
    }

    /**
     * Attach Set-Cookie headers that expire ambient credentials which failed
     * validation during this request (collected by tryAuthenticators()).
     *
     * @param list<string> $staleCookies
     */
    private function withStaleCookiesExpired(ResponseInterface $response, array $staleCookies): ResponseInterface
    {
        foreach ($staleCookies as $header) {
            $response = $response->withAddedHeader('Set-Cookie', $header);
        }

        return $response;
    }

    /**
     * Attempt to restore authentication token from session.
     */
    private function tryRestoreSessionToken(string $firewallName, bool $stateless): ?TokenInterface
    {
        if ($stateless) {
            return null;
        }

        $sessionKey = '_security_'.$firewallName;
        if (!$this->session()->has($sessionKey)) {
            return null;
        }

        $serializedToken = $this->session()->get($sessionKey);
        $token = TokenUnserializer::create($serializedToken);

        return $token instanceof TokenInterface && $token->getUser()
            ? $token
            : null;
    }

    /**
     * Refresh user data from the user provider.
     */
    private function refreshUser(#[\SensitiveParameter] TokenInterface $token): ?TokenInterface
    {
        $user = $token->getUser();
        if (!$user instanceof UserInterface) {
            return null;
        }
        try {
            $refreshedUser = $this->userProvider()->refreshUser($user);

            // If security-relevant state changed (roles, password, identity),
            // the session is no longer trustworthy: force re-authentication.
            if ($this->hasUserChanged($user, $refreshedUser)) {
                return null;
            }

            $newToken = clone $token;
            $newToken->setUser($refreshedUser);

            return $newToken;
        } catch (UserNotFoundException|UnsupportedUserException) {
            return null;
        }
    }

    /**
     * Whether the refreshed user differs from the session user in a way that
     * should invalidate the existing session (revoked roles, changed password).
     */
    private function hasUserChanged(UserInterface $original, UserInterface $refreshed): bool
    {
        if ($original instanceof EquatableInterface) {
            return !$original->isEqualTo($refreshed);
        }

        if ($refreshed instanceof EquatableInterface) {
            return !$refreshed->isEqualTo($original);
        }

        // Order-insensitive: a provider that returns the same roles in a
        // different order has not changed anything security-relevant, and
        // must not sign the user out on every request.
        $originalRoles = $original->getRoles();
        $refreshedRoles = $refreshed->getRoles();
        sort($originalRoles);
        sort($refreshedRoles);

        if (array_values(array_unique($originalRoles)) !== array_values(array_unique($refreshedRoles))) {
            return true;
        }

        if ($original instanceof PasswordAuthenticatedUserInterface
            && $refreshed instanceof PasswordAuthenticatedUserInterface
            && $original->getPassword() !== $refreshed->getPassword()) {
            return true;
        }

        return $original->getUserIdentifier() !== $refreshed->getUserIdentifier();
    }

    /**
     * Check if the current request is a logout request.
     *
     * Logout MUST be POST to be safe from cross-site request forgery
     * (e.g. <img src="/logout"> or third-party links would otherwise log
     * the user out without their consent).
     *
     * @param array<string, mixed> $config
     */
    private function isLogoutRequest(ServerRequestInterface $request, array $config): bool
    {
        $logoutPath = A::get($config, 'logout.path');

        return $logoutPath
            && 'POST' === $request->getMethod()
            && $this->securityPath($request) === $logoutPath;
    }

    /**
     * Validate the CSRF token on a logout request.
     *
     * Two equivalent proofs are accepted, mirroring enforceCsrf():
     *
     *  - HTML forms submit the dedicated `logout` token as the
     *    `_csrf_token` body field. Templates obtain it via
     *    `$csrfTokenManager->getToken('logout')`.
     *  - fetch/XHR clients (SPAs) send the firewall's session token
     *    (`csrf_token_id`, default `csrf`) via the `X-CSRF-Token` /
     *    `X-XSRF-Token` header — the same header the general CSRF
     *    layer accepts for every other state-changing request.
     *
     * Both prove the same thing: same-origin JavaScript or markup with
     * access to the user's session minted the request.
     *
     * @param array<string, mixed> $config
     *
     * @throws AuthenticationException when no valid token is presented
     */
    private function assertValidLogoutCsrfToken(ServerRequestInterface $request, array $config): void
    {
        $this->assertValidActionCsrfToken($request, $config, 'logout', 'logout');
    }

    /**
     * Validate the CSRF token on a framework-owned, state-changing action
     * (logout, switch-user) that no controller gets to guard itself.
     *
     * Two equivalent proofs are accepted:
     *
     *  - HTML forms submit the action's dedicated token as the `_csrf_token`
     *    body field, obtained via `$csrfTokenManager->getToken($formTokenId)`.
     *  - fetch/XHR clients (SPAs) send the firewall's session token
     *    (`csrf_token_id`, default `csrf`) in the `X-CSRF-Token` /
     *    `X-XSRF-Token` header — the same header the general CSRF layer
     *    accepts for every other state-changing request.
     *
     * Both prove the same thing: same-origin JavaScript or markup with access
     * to the user's session minted the request. This runs independently of the
     * firewall's `csrf` setting — these actions are reachable on any firewall
     * and are exactly the ones an attacker most wants to trigger cross-site.
     *
     * @param array<string, mixed> $config
     *
     * @throws AuthenticationException when no valid token is presented
     */
    private function assertValidActionCsrfToken(
        ServerRequestInterface $request,
        array $config,
        string $formTokenId,
        string $purpose,
    ): void {
        $manager = $this->csrfTokenManager();

        $body = $request->getParsedBody();
        $bodyToken = is_array($body) ? ($body['_csrf_token'] ?? null) : null;

        if (is_string($bodyToken) && $manager->validateToken($formTokenId, $bodyToken)) {
            return;
        }

        $tokenId = $config['csrf_token_id'] ?? 'csrf';

        foreach (['X-CSRF-Token', 'X-XSRF-Token'] as $header) {
            $value = trim($request->getHeaderLine($header));
            if ('' !== $value && $manager->validateToken($tokenId, $value)) {
                return;
            }
        }

        throw new AuthenticationException(sprintf('Invalid CSRF token for %s.', $purpose));
    }

    /**
     * CSRF protection for session-authenticated, state-changing requests.
     *
     * Why this is safe for APIs: every caller in handleAuthentication() skips
     * it for a `stateless` firewall — the restored-session, ambient-credential
     * and public-path branches alike. Such a firewall never restores a session,
     * so there is no token to compare against. REST and GraphQL endpoints
     * configured as `stateless` authenticate with a bearer token or API key —
     * credentials the browser does NOT attach automatically — so they cannot
     * be driven cross-site and require no CSRF token.
     *
     * Safe HTTP methods (GET/HEAD/OPTIONS/TRACE) are never checked.
     *
     * Per-firewall configuration:
     *   'csrf'           => false   // disable CSRF entirely for this firewall
     *   'csrf_token_id'  => 'csrf'  // session token id to validate against
     *   'csrf_validator' => callable(ServerRequestInterface, CsrfTokenManagerInterface): ?bool
     *
     * The token may be supplied as the `_csrf_token` body field or via an
     * `X-CSRF-Token` / `X-XSRF-Token` request header (for fetch/XHR clients).
     * Templates obtain it with `$csrfTokenManager->getToken('csrf')`.
     *
     * `csrf_validator` covers request shapes the built-in extraction cannot
     * describe — a namespaced form field, a per-form token id, or a form layer
     * that validates its own token. Return true to accept, false to reject, or
     * null to fall through to the check above:
     *
     *   'csrf_validator' => function ($request, $tokens) {
     *       $body = $request->getParsedBody();
     *
     *       return isset($body['contact']['_token'])
     *           ? $tokens->validateToken('contact_form', $body['contact']['_token'])
     *           : null;
     *   },
     *
     * @param array<string, mixed> $config
     *
     * @return ResponseInterface|null a 403 response when the token is missing or
     *                                invalid, or null when the request may proceed
     *
     * @throws \JsonException
     */
    private function enforceCsrf(ServerRequestInterface $request, array $config): ?ResponseInterface
    {
        if (($config['csrf'] ?? true) === false) {
            return null;
        }

        $method = strtoupper($request->getMethod());
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS', 'TRACE'], true)) {
            return null;
        }

        // The login entry point validates its own CSRF token (a different id)
        // inside the authenticator, so don't double-check it here.
        if (isset($config['entry_point']) && $this->securityPath($request) === $config['entry_point']) {
            return null;
        }

        // Paths whose controller validates its own CSRF token — a Symfony form
        // with form-level CSRF, a component with a per-form token id. The
        // kernel steps aside so that layer can answer with its own failure
        // shape (a re-rendered form with a field error, a 422) instead of the
        // kernel's hard 403 — the right response for a public form whose
        // visitor's session simply expired mid-compose. Delegation is per
        // path (firewall pattern syntax), so the rest of the firewall keeps
        // the kernel check; the delegated controller MUST actually validate.
        $path = $this->securityPath($request);
        foreach ($config['csrf_delegated_paths'] ?? [] as $pattern) {
            if (is_string($pattern) && RequestMatcher::matches($pattern, $path)) {
                return null;
            }
        }

        $manager = $this->csrfTokenManager();

        // Symfony forms namespace their token as `<name>[_token]` and key it
        // by a form-specific token id — a shape the flat `_csrf_token`
        // extraction below cannot see. Declaring the (form name → token id)
        // pairs lets such a form authorise the request declaratively, as an
        // ADDITIONAL accepted proof: when none matches, the header and
        // `_csrf_token` checks below still run as usual.
        //
        //   'csrf_form_tokens' => ['contact' => 'contact_form']
        //     → accepts body field `contact[_token]` validated against the
        //       token id `contact_form` (the form type's `csrf_token_id`).
        $formTokens = $config['csrf_form_tokens'] ?? [];
        if ([] !== $formTokens) {
            $body = $request->getParsedBody();
            foreach ($formTokens as $form => $tokenId) {
                $token = is_array($body) ? ($body[$form]['_token'] ?? null) : null;
                if (is_string($token) && is_string($tokenId) && $manager->validateToken($tokenId, $token)) {
                    return null;
                }
            }
        }

        // A form layer with a shape neither the built-in extraction nor
        // `csrf_form_tokens` can express supplies a validator instead of
        // being forced to disable CSRF wholesale.
        $validator = $config['csrf_validator'] ?? null;

        if (is_callable($validator)) {
            $verdict = $validator($request, $manager);

            if (true === $verdict) {
                return null;
            }

            if (false === $verdict) {
                return $this->csrfFailureResponse($request);
            }

            // null → the validator has no opinion, fall through to the default.
        }

        $tokenId = $config['csrf_token_id'] ?? 'csrf';

        if ($manager->validateToken($tokenId, $this->extractCsrfToken($request))) {
            return null;
        }

        return $this->csrfFailureResponse($request);
    }

    /**
     * The response for a missing or invalid CSRF token.
     *
     * A browser posting a form gets whatever the app's exception handler
     * renders for AccessDeniedException (an HTML page, typically); fetch/XHR
     * and API clients get a JSON body.
     *
     * @throws \JsonException
     */
    private function csrfFailureResponse(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->clientPrefersHtml($request)) {
            return $this->exceptionHandler()->handle(
                new AccessDeniedException('Missing or invalid CSRF token.'),
                $request,
            );
        }

        return Response::json([
            'error' => 'invalid_csrf_token',
            'error_description' => 'Missing or invalid CSRF token.',
        ], 403);
    }

    /**
     * Whether the client asked for HTML ahead of anything else — a form
     * submission from a browser, as opposed to fetch/XHR or an API client.
     *
     * Negotiated with the same library the exception handler uses, so the two
     * agree on what a request wants: this decides whether to hand the failure
     * to the handler, and the handler then picks its formatter the same way.
     * JSON leads the priority list, so a client expressing no preference
     * (`Accept: *\/*`, or no header at all) gets the machine-readable body.
     */
    private function clientPrefersHtml(ServerRequestInterface $request): bool
    {
        // An XHR that announces itself wants data back, whatever it accepts.
        if ('xmlhttprequest' === strtolower($request->getHeaderLine('X-Requested-With'))) {
            return false;
        }

        $accept = $request->getHeaderLine('Accept');

        if ('' === $accept) {
            return false;
        }

        $best = (new Negotiator())->getBest($accept, ['application/json', 'text/html']);

        return $best instanceof BaseAccept && 'text/html' === $best->getValue();
    }

    /**
     * Read the submitted CSRF token from the request, preferring headers
     * (fetch/XHR) and falling back to the `_csrf_token` body field (forms).
     */
    private function extractCsrfToken(ServerRequestInterface $request): ?string
    {
        foreach (['X-CSRF-Token', 'X-XSRF-Token'] as $header) {
            if (!$request->hasHeader($header)) {
                continue;
            }

            $value = trim($request->getHeaderLine($header));
            if ('' !== $value) {
                return $value;
            }
        }

        $body = $request->getParsedBody();
        $value = is_array($body) ? ($body['_csrf_token'] ?? null) : null;

        return is_string($value) ? $value : null;
    }

    /**
     * Check if the current request is for an entry point page (login, 2FA).
     *
     * @param array<string, mixed> $config
     */
    private function isEntryPointPage(ServerRequestInterface $request, array $config): bool
    {
        $path = $this->securityPath($request);
        $method = $request->getMethod();

        // HEAD is answered wherever GET is.
        $isRead = 'GET' === $method || 'HEAD' === $method;

        // Allow entry point (login page)
        if (isset($config['entry_point'])
            && $isRead
            && $path === $config['entry_point']) {
            return true;
        }

        // Allow 2FA page (GET, HEAD and POST) when there's a pending 2FA token
        $twoFactorPath = $config['two_factor_path'] ?? '/2fa';
        if (($isRead || 'POST' === $method)
            && $path === $twoFactorPath
            && $this->session()->has('_2fa_token')) {
            return true;
        }

        // Allow the 2FA cancel route. POST only: cancelling wipes the pending
        // 2FA token from the session — a state change — so it must not be
        // reachable through a cross-site GET (an <img> tag would do). The
        // caller additionally enforces the CSRF token on it.
        if ('POST' === $method
            && $path === $twoFactorPath.'/cancel'
            && $this->session()->has('_2fa_token')) {
            return true;
        }

        return false;
    }

    /**
     * Whether this request is the framework-hardcoded 2FA cancel action.
     *
     * @param array<string, mixed> $config
     */
    private function isTwoFactorCancelRequest(ServerRequestInterface $request, array $config): bool
    {
        $twoFactorPath = $config['two_factor_path'] ?? '/2fa';

        return 'POST' === $request->getMethod()
            && $this->securityPath($request) === $twoFactorPath.'/cancel';
    }

    /**
     * Terminate a session that has been idle for longer than `idle_timeout`.
     *
     * The deadline is kept in the session under a key of our own rather than
     * read from Symfony's MetadataBag, because the bag's UPDATED stamp is
     * bumped by *every* request that touches the session. That distinction is
     * the whole feature: a browser polling "how long have I got left?" would
     * otherwise renew the session forever and the timeout would never fire.
     * Paths listed in `idle_ignore_paths` are served without stamping.
     *
     * Returns null when the session is still live (having moved the deadline
     * on, unless this path is ignored), or the logout response when it is not.
     *
     * @param array<string, mixed> $config
     */
    private function enforceIdleTimeout(
        ServerRequestInterface $request,
        array $config,
        string $firewallName,
    ): ?ResponseInterface {
        $timeout = (int) ($config['idle_timeout'] ?? 0);

        if ($timeout <= 0 || ($config['stateless'] ?? false)) {
            return null;
        }

        $deadline = $this->session()->get(SessionIdleStatus::DEADLINE_KEY.$firewallName);

        // No deadline yet — a session that predates the setting, or one whose
        // login happened before it was configured. Stamp it and carry on
        // rather than signing a live user out on the deploy that enables this.
        if (!is_int($deadline)) {
            $this->stampIdleDeadline($config, $firewallName);

            return null;
        }

        if ($this->now() < $deadline) {
            $this->stampIdleDeadline($config, $firewallName);

            return null;
        }

        // Expired. logout() invalidates the session and clears any remember-me
        // cookie — without that the cookie would sign the user straight back
        // in on the next request and the timeout would mean nothing.
        $response = $this->logout($firewallName, $config['entry_point'] ?? null);

        // After the invalidate inside logout(), so the message survives into
        // the fresh session the login page will read it from.
        $this->session()->getFlashBag()->add('info', SessionIdleStatus::TIMEOUT_MESSAGE);

        return $response;
    }

    /**
     * Move the idle deadline to now + `idle_timeout`, unless this request is
     * on a path declared not to count as activity.
     *
     * @param array<string, mixed> $config
     */
    private function stampIdleDeadline(array $config, string $firewallName): void
    {
        $timeout = (int) ($config['idle_timeout'] ?? 0);

        if ($timeout <= 0 || ($config['stateless'] ?? false)) {
            return;
        }

        if ($this->isIdleIgnoredPath($config)) {
            return;
        }

        $this->session()->set(
            SessionIdleStatus::DEADLINE_KEY.$firewallName,
            $this->now() + $timeout,
        );
    }

    /**
     * Current unix timestamp, through the container's clock so a test can
     * travel forward without sleeping.
     */
    private function now(): int
    {
        $clock = $this->get(ClockInterface::class);
        assert($clock instanceof ClockInterface);

        return $clock->now()->getTimestamp();
    }

    /**
     * Whether the current request is on a path that must not count as user
     * activity (firewall pattern syntax, like `csrf_delegated_paths`).
     *
     * @param array<string, mixed> $config
     */
    private function isIdleIgnoredPath(array $config): bool
    {
        $patterns = $config['idle_ignore_paths'] ?? [];

        if ([] === $patterns) {
            return false;
        }

        $path = $this->securityPath($this->request());

        foreach ($patterns as $pattern) {
            if (is_string($pattern) && RequestMatcher::matches($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Seconds of inactivity left on the current session, or null when the
     * firewall sets no `idle_timeout` or nothing is signed in. Never negative.
     *
     * This is what an application's "session status" endpoint returns — mark
     * that endpoint's path as an `idle_ignore_path`, or polling it renews the
     * very deadline it reports.
     */
    public function idleSecondsRemaining(?string $firewallName = null): ?int
    {
        $firewallName ??= $this->getFirewallNameForRequest($this->request());

        if (null === $firewallName) {
            return null;
        }

        $config = $this->getFirewallConfig($firewallName);

        if ((int) ($config['idle_timeout'] ?? 0) <= 0) {
            return null;
        }

        $deadline = $this->session()->get(SessionIdleStatus::DEADLINE_KEY.$firewallName);

        if (!is_int($deadline)) {
            return null;
        }

        return max(0, $deadline - $this->now());
    }

    /**
     * Serve an entry-point page (login, 2FA) to an anonymous visitor.
     *
     * @param array<string, mixed> $config
     */
    private function serveEntryPoint(ServerRequestInterface $request, array $config): ResponseInterface
    {
        // Cancelling a pending 2FA login is a state change on a
        // framework-hardcoded route, so the kernel owns its CSRF check —
        // unlike POST {two_factor_path} (the code submission), whose
        // token the 2FA controller validates itself under its own token
        // id, exactly like the login entry point.
        if ($this->isTwoFactorCancelRequest($request, $config)
            && null !== ($csrfFailure = $this->enforceCsrf($request, $config))) {
            return $csrfFailure;
        }

        return $this->controllerResolver($request);
    }

    /**
     * GET {entry_point} with a remember-me cookie on the request. Only the
     * login page: a 2FA page is never let past the second factor by a cookie.
     *
     * @param array<string, mixed> $config
     */
    private function isLoginPageWithRememberMeCookie(ServerRequestInterface $request, array $config): bool
    {
        if (!isset($config['entry_point']) || $this->securityPath($request) !== $config['entry_point']) {
            return false;
        }

        foreach ($this->rememberMeAuthenticators($config) as $rememberMe) {
            if ($rememberMe->supports($request)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Try each configured authenticator until one succeeds.
     *
     * Failures are handled by credential kind:
     *
     *  - Ambient credentials (a remember-me cookie the browser attaches on its
     *    own) fail silently: nobody typed anything, so a dead cookie — expired,
     *    password changed, secret rotated — is not a failed login attempt and
     *    must not surface an error on every request until the cookie expires.
     *    The cookie is expired via $staleCookies and the request continues to
     *    the remaining authenticators, then anonymously.
     *
     *  - Interactive credentials (a submitted login form) flash the exception's
     *    getMessageKey() — the user-safe message, while getMessage() may carry
     *    internal detail for logs. Account-status failures (locked, disabled,
     *    expired) deliberately read as 'Invalid credentials.' so the response
     *    never confirms that an account exists. A failed interactive login also
     *    expires any remember-me cookie riding along on the request.
     *
     * See docs/security/accounts.md § "Authentication failure behaviour".
     *
     * @param array<string, mixed> $config
     * @param list<string>         $reissueCookies Set-Cookie headers re-issuing rotated
     *                                             remember-me cookies
     * @param list<string>         $staleCookies   Filled with Set-Cookie headers that
     *                                             expire remember-me cookies invalidated
     *                                             by this attempt; the caller attaches
     *                                             them to whatever response it returns
     *
     * @throws \Exception
     */
    private function tryAuthenticators(
        ServerRequestInterface $request,
        array $config,
        string $firewallName,
        bool $stateless,
        array &$staleCookies = [],
        array &$reissueCookies = [],
        bool &$ambientCredential = false,
        ?string &$authenticatorName = null,
    ): TokenInterface|ResponseInterface|null {
        // Iterate in the order the firewall declares its authenticators, not the
        // order of the global registry. array_intersect_key() would key off the
        // registry, silently ignoring the firewall's intended precedence.
        $registry = $this->authenticators();

        foreach ($config['authenticators'] ?? [] as $name) {
            if (!isset($registry[$name])) {
                continue;
            }
            $authenticator = $registry[$name]($this);
            $supports = $authenticator->supports($request);

            if ($supports) {
                // The login throttle: a presented credential counts against
                // the firewall's limiter, per client address, before it is
                // read. Only presented ones — an anonymous visitor browsing
                // public pages presents nothing and is not counted — and not
                // a remember-me cookie, which is signed and not guessable.
                if (isset($config['rate_limit']) && !$authenticator instanceof RememberMeAuthenticator) {
                    $this->enforceRateLimit(
                        (string) $config['rate_limit'],
                        'ip:'.($this->clientIp($request) ?? 'unknown'),
                        $request,
                    );
                }

                try {
                    $user = $authenticator->authenticate($request);

                    $userChecker = $this->get(UserCheckerInterface::class);
                    assert($userChecker instanceof UserCheckerInterface);
                    $userChecker->checkPreAuth($user);
                    $userChecker->checkPostAuth($user);

                    $token = $authenticator->createToken($user, $firewallName);
                    $this->stampAuthenticationProofs($token, $authenticator);

                    // For the UserLoggedInEvent notification the caller dispatches.
                    $authenticatorName = $name;

                    // Whether the browser attaches this credential by itself,
                    // which decides if the caller must enforce CSRF.
                    $ambientCredential = $authenticator instanceof AmbientCredentialInterface;

                    // Persistent remember-me rotates its cookie value on each
                    // use; carry the fresh Set-Cookie back so the caller can
                    // attach it to the response.
                    if ($authenticator instanceof RememberMeAuthenticator
                        && null !== ($rotated = $authenticator->consumePendingCookieHeader())) {
                        $reissueCookies[] = $rotated;
                    }

                    return $token;
                } catch (AuthenticationException $e) {
                    // Ambient credential: expire the dead cookie, continue anonymously.
                    if ($authenticator instanceof RememberMeAuthenticator) {
                        $staleCookies[] = $authenticator->buildClearCookieHeader();

                        // A stale cookie is not a failed login; a replayed one
                        // is theft, and the owner should hear about it. The
                        // authenticator has already revoked every series.
                        if ($e instanceof CookieTheftException) {
                            $this->notify(new RememberMeCookieTheftDetectedEvent(
                                userIdentifier: $e->getUserIdentifier(),
                                firewallName: $firewallName,
                                clientIp: $this->clientIp($request),
                            ));
                        }

                        continue;
                    }

                    // Every other refusal is an attempt someone made and lost,
                    // whichever branch below answers it.
                    $this->notify(new LoginFailedEvent(
                        userIdentifier: $authenticator instanceof AttemptedIdentifierInterface
                            ? $authenticator->attemptedIdentifier($request)
                            : null,
                        firewallName: $firewallName,
                        authenticator: $name,
                        reason: $e::class,
                        clientIp: $this->clientIp($request),
                    ));

                    if (!$stateless && isset($config['entry_point'])) {
                        // If 2FA is required, create partial auth token and redirect to /2fa
                        if ($e instanceof TwoFactorRequiredException) {
                            $user = $e->getUser();
                            $twoFactorToken = new TwoFactorToken($user, $firewallName, $user->getRoles());
                            // The first factor is proven; the controller that
                            // checks the second adds its own proof.
                            $this->stampAuthenticationProofs($twoFactorToken, $authenticator);

                            // Rotate the session id before binding the pending
                            // 2FA state to it, for the same reason the
                            // successful-login path migrates (see above): the
                            // password has just been proven, so any id an
                            // attacker pre-set on the victim must not survive
                            // into the authenticated session the 2FA step is
                            // about to produce. Without this, enabling 2FA
                            // would REMOVE the fixation protection a
                            // password-only login already has, because the
                            // authenticator-success path that migrates is
                            // never reached for a 2FA account.
                            $session = $this->session();
                            if (!$session->isStarted()) {
                                $session->start();
                            }
                            $session->migrate(true);
                            $this->csrfTokenManager()->clear();

                            // Store partial token in session
                            $session->set('_2fa_token', serialize($twoFactorToken));

                            // Set flash message for 2FA screen
                            $this->session()->getFlashBag()->add('info', '2FA code required');

                            // Return the authenticator's unauthorized response (redirect to /2fa)
                            return $authenticator->unauthorizedResponse($request, $e);
                        }

                        // Account-status detail must not confirm the account exists.
                        $publicException = $e instanceof AccountStatusException
                            ? new BadCredentialsException('Account status rejected', 0, $e)
                            : $e;
                        $this->session()->getFlashBag()->add('error', $publicException->getMessageKey());

                        // A failed interactive login also invalidates remember-me cookies.
                        foreach ($this->rememberMeAuthenticators($config) as $rememberMe) {
                            $staleCookies[] = $rememberMe->buildClearCookieHeader();
                        }

                        return null;
                    }
                    throw $e;
                }
            }
        }

        return null;
    }

    /**
     * Record, on a token the authenticator just created, that it proved the
     * user now — the proofs IS_AUTHENTICATED_RECENTLY and
     * IS_AUTHENTICATED_VERY_RECENTLY are decided from.
     */
    private function stampAuthenticationProofs(#[\SensitiveParameter] TokenInterface $token, AuthenticatorInterface $authenticator): void
    {
        if (!$authenticator instanceof AuthenticationMethodsInterface) {
            return;
        }

        $now = $this->now();
        $proofs = $token->getAuthenticationProofs();

        foreach ($authenticator->authenticationMethods() as $method) {
            $proofs[$method] = $now;
        }

        $token->setAuthenticationProofs($proofs);
    }

    /**
     * Run the controller, and turn a ReAuthenticationRequiredException into a
     * trip through the login page on a session firewall that has one.
     *
     * @param array<string, mixed> $config
     */
    private function resolveOrReAuthenticate(ServerRequestInterface $request, array $config, string $firewallName): ResponseInterface
    {
        try {
            return $this->controllerResolver($request);
        } catch (ReAuthenticationRequiredException $e) {
            if (($config['stateless'] ?? false) || !isset($config['entry_point'])) {
                throw $e;
            }

            return $this->startReAuthentication($request, $config, $firewallName, $e);
        }
    }

    /**
     * Send a signed-in user to log in again: record what for, remember the
     * page to come back to, and redirect to the entry point.
     *
     * Only a page the browser can be sent back to is remembered — a GET that
     * is not an XHR. A form posted to a page that needs a fresh login is lost;
     * the login controller sends the user wherever it sends them by default.
     *
     * @param array<string, mixed> $config
     */
    private function startReAuthentication(
        ServerRequestInterface $request,
        array $config,
        string $firewallName,
        ReAuthenticationRequiredException $e,
    ): ResponseInterface {
        $session = $this->session();
        if (!$session->isStarted()) {
            $session->start();
        }

        $session->set(ReAuthentication::PENDING_KEY.$firewallName, $e->getAttribute());

        if ('GET' === $request->getMethod() && 'xmlhttprequest' !== strtolower($request->getHeaderLine('X-Requested-With'))) {
            $uri = $request->getUri();
            $session->set(
                ReAuthentication::targetPathKey($firewallName),
                $uri->getPath().('' !== $uri->getQuery() ? '?'.$uri->getQuery() : ''),
            );
        }

        $session->getFlashBag()->add('info', $e->getMessageKey());

        return Response::redirect($this->url($config['entry_point']), 'GET' === $request->getMethod() ? 302 : 303);
    }

    /**
     * Whether this request is the login form submitted by a signed-in user
     * the kernel asked to log in again: a re-authentication is pending and an
     * authenticator that proves the user interactively claims the request.
     *
     * @param array<string, mixed> $config
     */
    private function isReAuthenticationSubmission(ServerRequestInterface $request, array $config, string $firewallName): bool
    {
        if (($config['stateless'] ?? false) || !ReAuthentication::isPending($this->session(), $firewallName)) {
            return false;
        }

        $registry = $this->authenticators();

        foreach ($config['authenticators'] ?? [] as $name) {
            if (!isset($registry[$name])) {
                continue;
            }

            $authenticator = $registry[$name]($this);

            if ($authenticator instanceof AuthenticatorInterface
                && $authenticator instanceof AuthenticationMethodsInterface
                && $authenticator->supports($request)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Handle redirect to entry point (login page) when authentication fails.
     *
     * @param array<string, mixed> $config
     */
    private function handleEntryPointRedirect(array $config, bool $stateless): ResponseInterface
    {
        if ($stateless || !isset($config['entry_point'])) {
            return Response::unauthorized();
        }

        return Response::redirect($this->url($config['entry_point']));
    }

    /**
     * Log out the current user and redirect to target path.
     */
    public function logout(string $firewallName, ?string $path = null): ResponseInterface
    {
        $config = $this->getFirewallConfig($firewallName);
        $target = A::get($config, 'logout.target', $path ?? '/');

        // Who is leaving, read before anything is cleared. A logout request
        // is answered before the session token is restored into the token
        // storage, so fall back to the session's own copy; null when the
        // kernel is signing out a session that never resolved to a user.
        $stateless = $config['stateless'] ?? false;
        $userIdentifier = ($this->tokenStorage()->getToken() ?? $this->tryRestoreSessionToken($firewallName, $stateless))
            ?->getUserIdentifier();

        // Clear authentication data
        $sessionKey = '_security_'.$firewallName;
        $this->session()->remove($sessionKey);
        $this->tokenStorage()->setToken(null);

        // Invalidate session if not stateless
        if (!($config['stateless'] ?? false)) {
            $this->session()->invalidate();
        }

        $response = Response::redirect($target);

        // Expire any remember-me cookies issued for this firewall. The session
        // is gone, but a surviving cookie would re-authenticate the user on the
        // next request — so clearing it is what makes logout actually log out.
        //
        // In persistent mode the series is revoked server-side as well: the
        // clear-cookie header only reaches this browser, and a copy of the
        // cookie taken from it would otherwise stay valid for its lifetime.
        // That is the per-device revocation persistent mode exists for.
        $request = $this->state?->getRequest();
        foreach ($this->rememberMeAuthenticators($config) as $rememberMe) {
            if (null !== $request) {
                $rememberMe->revoke($request);
            }
            $response = $response->withAddedHeader('Set-Cookie', $rememberMe->buildClearCookieHeader());
        }

        if (null !== $userIdentifier) {
            $this->notify(new UserLoggedOutEvent(
                userIdentifier: $userIdentifier,
                firewallName: $firewallName,
                clientIp: null !== $request ? $this->clientIp($request) : null,
            ));
        }

        return $response;
    }

    /**
     * Handle a user-impersonation request ("su"), when the firewall enables it:
     *
     *     'switch_user' => [
     *         'enabled'   => true,
     *         'role'      => 'ROLE_SUPER_ADMIN',   // the impersonator must hold this
     *         'parameter' => '_switch_user',       // carries the target identifier
     *         'target'    => '/dashboard',         // optional landing path
     *     ]
     *
     * Sending `{parameter}={identifier}` switches the session to that user;
     * sending the reserved value `_exit` (SWITCH_USER_EXIT) returns to the
     * impersonator's own account. Returns null when the request is not a
     * switch-user request, so the caller continues normally.
     *
     * Unlike Symfony — whose listener also accepts a plain `?_switch_user=…`
     * link — Spline requires POST plus a CSRF token, exactly as it does for
     * logout. A GET link would let `<img src="/panel?_switch_user=victim">` on
     * any third-party page silently switch an administrator's session into
     * another account, and the impersonator's own identity is the last thing
     * that should be forgeable cross-site.
     *
     * @param array<string, mixed> $config
     *
     * @throws AccessDeniedException   when the impersonator lacks the configured role
     * @throws AuthenticationException when the CSRF token is missing or invalid
     */
    private function handleSwitchUser(
        ServerRequestInterface $request,
        array $config,
        string $firewallName,
    ): ?ResponseInterface {
        $identifier = $this->switchUserIdentifier($request, $config);

        if (null === $identifier) {
            return null;
        }

        /** @var array<string, mixed> $switch */
        $switch = $config['switch_user'];

        $this->assertValidActionCsrfToken($request, $config, 'switch_user', 'switch user');

        $token = $this->tokenStorage()->getToken();

        if (null === $token) {
            throw new AuthenticationException('Could not find original Token object.');
        }

        $newToken = self::SWITCH_USER_EXIT === $identifier
            ? $this->attemptExitSwitchUser($token)
            : $this->attemptSwitchUser($request, $token, $identifier, $switch, $firewallName);

        $this->tokenStorage()->setToken($newToken);

        if (!($config['stateless'] ?? false)) {
            $session = $this->session();
            if (!$session->isStarted()) {
                $session->start();
            }
            $session->set('_security_'.$firewallName, serialize($newToken));

            // The effective identity just changed — the same reason login
            // migrates the session. Without this, the pre-switch session ID
            // stays valid while carrying the impersonated identity.
            $session->migrate(true);
            $session->save();
        }

        // Committed; say so. Re-switching to the same target returns the
        // same token and is not a new impersonation.
        if ($newToken instanceof SwitchUserToken && $newToken !== $token) {
            $this->notify(new ImpersonationStartedEvent(
                impersonatorIdentifier: $newToken->getOriginalToken()->getUserIdentifier(),
                targetIdentifier: $newToken->getUserIdentifier(),
                firewallName: $firewallName,
                clientIp: $this->clientIp($request),
            ));
        } elseif (!$newToken instanceof SwitchUserToken && $token instanceof SwitchUserToken) {
            $this->notify(new ImpersonationEndedEvent(
                impersonatorIdentifier: $newToken->getUserIdentifier(),
                impersonatedIdentifier: $token->getUserIdentifier(),
                firewallName: $firewallName,
                clientIp: $this->clientIp($request),
            ));
        }

        return Response::redirect(
            $this->switchUserTarget($request, $switch, $token, $newToken)
        );
    }

    /**
     * Whether this request asks to switch user: the firewall enables it, the
     * method is POST and the configured parameter carries an identifier.
     *
     * @param array<string, mixed> $config
     */
    private function isSwitchUserRequest(ServerRequestInterface $request, array $config): bool
    {
        return null !== $this->switchUserIdentifier($request, $config);
    }

    /**
     * The target identifier of a switch-user request, or null when the request
     * is not one.
     *
     * @param array<string, mixed> $config
     */
    private function switchUserIdentifier(ServerRequestInterface $request, array $config): ?string
    {
        $switch = $config['switch_user'] ?? null;

        if (!is_array($switch) || true !== ($switch['enabled'] ?? false)) {
            return null;
        }

        if ('POST' !== $request->getMethod()) {
            return null;
        }

        $parameter = $switch['parameter'] ?? '_switch_user';
        $body = $request->getParsedBody();
        $identifier = is_array($body) ? ($body[$parameter] ?? null) : null;

        // Identifiers can be falsy-looking strings ("0"), so only null/'' opt out.
        return is_string($identifier) && '' !== $identifier ? $identifier : null;
    }

    /**
     * Build the token impersonating $identifier, after checking the current
     * token is allowed to.
     *
     * @param array<string, mixed> $switch
     *
     * @throws AccessDeniedException
     */
    private function attemptSwitchUser(
        ServerRequestInterface $request,
        #[\SensitiveParameter] TokenInterface $token,
        string $identifier,
        array $switch,
        string $firewallName,
    ): TokenInterface {
        // Already impersonating: unwind first, so the original token always
        // holds the real administrator. Chained switches must not nest — that
        // would make "exit" step back into another impersonation.
        if ($token instanceof SwitchUserToken) {
            if ($token->getUserIdentifier() === $identifier) {
                return $token;
            }

            $token = $this->attemptExitSwitchUser($token);
        }

        $role = $switch['role'] ?? 'ROLE_ALLOWED_TO_SWITCH';

        // Decided through the role hierarchy, so configuring
        // 'role' => 'ROLE_SUPER_ADMIN' also admits anything that reaches it.
        if (!$this->accessDecisionEngine()->isGranted([$role], $token)) {
            throw new AccessDeniedException(sprintf('Switching users requires %s.', $role));
        }

        try {
            $targetUser = $this->userProvider()->loadUserByIdentifier($identifier);

            $userChecker = $this->get(UserCheckerInterface::class);
            assert($userChecker instanceof UserCheckerInterface);
            $userChecker->checkPreAuth($targetUser);
            $userChecker->checkPostAuth($targetUser);
        } catch (AuthenticationException|AccountStatusException) {
            // Deliberately indistinguishable from "not allowed": a caller who
            // has cleared the role check must not be able to probe which
            // identifiers exist, or which accounts are locked or expired.
            throw new AccessDeniedException('Switch user failed.');
        }

        return new SwitchUserToken(
            user: $targetUser,
            firewallName: $firewallName,
            roles: $targetUser->getRoles(),
            originalToken: $token,
            originatedFromUri: $this->switchUserOriginUri($request),
        );
    }

    /**
     * Restore the impersonator's own token.
     *
     * @throws AuthenticationException when the session is not impersonating
     */
    private function attemptExitSwitchUser(#[\SensitiveParameter] TokenInterface $token): TokenInterface
    {
        if (!$token instanceof SwitchUserToken) {
            throw new AuthenticationException('Could not find original Token object.');
        }

        $original = $token->getOriginalToken();

        // Re-read the impersonator from the provider: roles or account status
        // may have changed while the switch was in effect, and the returning
        // session must reflect that rather than the snapshot taken at switch time.
        return $this->refreshUser($original) ?? throw new AuthenticationException('Original user is no longer valid.');
    }

    /**
     * Where to land after switching or exiting.
     *
     * @param array<string, mixed> $switch
     */
    private function switchUserTarget(
        ServerRequestInterface $request,
        array $switch,
        #[\SensitiveParameter] TokenInterface $previousToken,
        #[\SensitiveParameter] TokenInterface $newToken,
    ): string {
        // Exiting returns to wherever the switch was started from, when known.
        if (!$newToken instanceof SwitchUserToken
            && $previousToken instanceof SwitchUserToken
            && null !== ($origin = $previousToken->getOriginatedFromUri())) {
            return $origin;
        }

        $body = $request->getParsedBody();
        $targetPath = is_array($body) ? ($body['_target_path'] ?? null) : null;

        // Only same-site paths — a caller-supplied absolute URL would turn the
        // redirect into an open redirect.
        if (is_string($targetPath) && null !== ($safe = $this->sameSitePath($targetPath, $request))) {
            return $safe;
        }

        $configured = $switch['target'] ?? null;

        return is_string($configured) && '' !== $configured ? $configured : '/';
    }

    /**
     * The page the impersonator was on when starting the switch, recorded on
     * the token so exiting can return there. Taken from the submitted target
     * path or the Referer, and only when it is a same-site absolute path.
     */
    private function switchUserOriginUri(ServerRequestInterface $request): ?string
    {
        $body = $request->getParsedBody();
        $candidates = [
            is_array($body) ? ($body['_target_path'] ?? null) : null,
            $request->getHeaderLine('Referer'),
        ];

        foreach ($candidates as $candidate) {
            if (!is_string($candidate) || '' === $candidate) {
                continue;
            }

            $path = $this->sameSitePath($candidate, $request);

            if (null !== $path) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Reduce a submitted path or a Referer to a same-site absolute path, or
     * null when it points anywhere else. Used to keep switch-user redirects
     * from becoming an open redirect.
     */
    private function sameSitePath(string $candidate, ServerRequestInterface $request): ?string
    {
        // A Referer is an absolute URL: accept it only when its host matches
        // ours, and keep just the path.
        if (null !== parse_url($candidate, PHP_URL_SCHEME)) {
            if (parse_url($candidate, PHP_URL_HOST) !== $request->getUri()->getHost()) {
                return null;
            }

            $candidate = parse_url($candidate, PHP_URL_PATH) ?: '/';
        }

        // A single leading slash only — `//evil.example` is a protocol-relative
        // URL, which the browser would follow off-site.
        //
        // Backslashes are folded first: the WHATWG URL parser treats `\` as `/`
        // while reading the authority, so `/\evil.example` resolves to
        // `//evil.example` and leaves the site just as surely. Normalising is
        // safer than enumerating the shapes — `/\`, `/\/`, `\\` and friends all
        // collapse to the same check.
        $normalised = str_replace('\\', '/', $candidate);

        return str_starts_with($normalised, '/') && !str_starts_with($normalised, '//')
            ? $candidate
            : null;
    }

    /**
     * Attach a signed remember-me cookie to the response when the just-completed
     * interactive login opted in via the configured parameter (default
     * `_remember_me`). A no-op when the firewall has no remember-me authenticator
     * or the opt-in parameter is absent, so ordinary logins are unaffected.
     *
     * @param array<string, mixed> $config
     */
    private function issueRememberMeCookie(
        ServerRequestInterface $request,
        array $config,
        #[\SensitiveParameter] TokenInterface $token,
        ResponseInterface $response,
    ): ResponseInterface {
        $user = $token->getUser();
        if (null === $user) {
            return $response;
        }

        foreach ($this->rememberMeAuthenticators($config) as $rememberMe) {
            if (!$this->requestOptedIntoRememberMe($request, $rememberMe->getRememberParameter())) {
                continue;
            }

            $response = $response->withAddedHeader(
                'Set-Cookie',
                $rememberMe->buildRememberMeCookieHeader($user),
            );
        }

        return $response;
    }

    /**
     * Whether the request opted into a persistent session. The opt-in is read
     * from the parsed body (login POST) first, then the query string, and
     * accepts the usual truthy encodings ("1"/"true"/"on"/true).
     */
    private function requestOptedIntoRememberMe(ServerRequestInterface $request, string $parameter): bool
    {
        $body = $request->getParsedBody();
        $value = is_array($body) ? ($body[$parameter] ?? null) : null;

        if (null === $value) {
            $value = $request->getQueryParams()[$parameter] ?? null;
        }

        return null !== $value && filter_var($value, FILTER_VALIDATE_BOOL);
    }

    /**
     * Instantiate the firewall's configured remember-me authenticators.
     *
     * @param array<string, mixed> $config
     *
     * @return list<RememberMeAuthenticator>
     */
    private function rememberMeAuthenticators(array $config): array
    {
        $factories = array_intersect_key($this->authenticators(), array_flip($config['authenticators'] ?? []));

        $result = [];
        foreach ($factories as $factory) {
            $authenticator = $factory($this);
            if ($authenticator instanceof RememberMeAuthenticator) {
                $result[] = $authenticator;
            }
        }

        return $result;
    }

    /**
     * Consume one hit from a limiter for a client, and refuse the request
     * when the window is spent.
     *
     * The refusal is a RateLimitExceededException the handler turns into a
     * 429 with Retry-After; RateLimitExceededEvent goes out first. Shared by
     * the firewall's login throttle and the route-level #[RateLimit].
     *
     * @throws RateLimitExceededException
     */
    private function enforceRateLimit(string $limiter, string $key, ServerRequestInterface $request): void
    {
        $limit = $this->rateLimiter($limiter)->create($key)->consume();

        if ($limit->isAccepted()) {
            return;
        }

        $exception = new RateLimitExceededException($limiter, $limit->getRetryAfter(), $limit->getLimit());

        $this->notify(new RateLimitExceededEvent(
            limiter: $limiter,
            key: $key,
            path: $this->securityPath($request),
            method: $request->getMethod(),
            userIdentifier: $this->state?->getTokenStorage()->getToken()?->getUserIdentifier(),
            clientIp: $this->clientIp($request),
            retryAfterSeconds: $exception->getRetryAfterSeconds(),
        ));

        throw $exception;
    }

    /**
     * The key a route-level #[RateLimit] counts a request under.
     */
    private function rateLimitKey(string $by, ServerRequestInterface $request): string
    {
        $user = RateLimit::BY_IP === $by ? null : $this->tokenStorage()->getToken()?->getUserIdentifier();

        return null !== $user ? 'user:'.$user : 'ip:'.($this->clientIp($request) ?? 'unknown');
    }

    /**
     * The client address as the server reported it, for the notifications.
     * REMOTE_ADDR only — the same value firewall selection and `ips` rules
     * trust; a forwarded header is the application's to interpret.
     */
    private function clientIp(ServerRequestInterface $request): ?string
    {
        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? null;

        return is_string($ip) && '' !== $ip ? $ip : null;
    }

    // ============================================================================
    // AUTHORIZATION
    // ============================================================================

    /**
     * Enforces global access control rules.
     *
     * @see AccessDecisionEngine::enforce()
     *
     * @throws AuthenticationException when the matched rule requires a login
     * @throws AccessDeniedException   when the authenticated user is not allowed
     */
    private function enforceAccessControl(ServerRequestInterface $request): void
    {
        $this->accessDecisionEngine()->enforce(
            $request,
            $this->tokenStorage()->getToken(),
            $this->getFirewallNameForRequest($request),
        );
    }

    /**
     * The request path as the router will see it, for security matching.
     *
     * @see RequestMatcher::securityPath()
     */
    private function securityPath(ServerRequestInterface $request): string
    {
        return RequestMatcher::securityPath($request->getUri());
    }

    /**
     * Enforces access control based on #[IsGranted] roles in route defaults.
     *
     * @param array<string, mixed> $parameters
     *
     * @see AccessDecisionEngine::enforceRoleGroups()
     *
     * @throws AuthenticationException when authentication (or a stronger one) is required
     * @throws AccessDeniedException   when a role group is not satisfied
     */
    private function enforceAttributeAccessControl(array $parameters, ?ServerRequestInterface $request = null): void
    {
        $this->accessDecisionEngine()->enforceRoleGroups(
            $parameters['_is_granted_roles'] ?? [],
            $this->tokenStorage()->getToken(),
            $request?->getMethod(),
        );
    }

    // ============================================================================
    // FIREWALL & SECURITY CONFIGURATION
    // ============================================================================

    /**
     * @param array<string, mixed> $config
     */
    public function configureFirewall(array $config): self
    {
        $this->assertValidFirewallConfig($config['firewalls'] ?? []);
        $this->firewallConfig = $config['firewalls'] ?? [];
        $this->accessControlRules = $config['access_control'] ?? [];
        $this->roleHierarchy = new RoleHierarchy($config['role_hierarchy'] ?? []);
        $this->denyUnmatchedAccess = (bool) ($config['deny_unmatched'] ?? false);
        $this->accessDecisionEngine = null;
        $this->rateLimiterConfig = $config['rate_limiters'] ?? [];
        $this->rateLimiterFactories = [];
        $this->recentAuthenticationLifetime = (int) ($config['recent_authentication_lifetime'] ?? AuthenticationTrustResolver::DEFAULT_RECENT_LIFETIME);
        $this->veryRecentAuthenticationLifetime = (int) ($config['very_recent_authentication_lifetime'] ?? AuthenticationTrustResolver::DEFAULT_VERY_RECENT_LIFETIME);

        // Sync firewall config to application state if it exists
        $this->state?->setFirewallConfig($this->firewallConfig);

        return $this;
    }

    /**
     * Configure security from a SecurityConfigurator, normally built by
     * config/security.php.
     */
    public function configureSecurity(SecurityConfigurator $configurator): static
    {
        $this->assertValidFirewallConfig($configurator->getFirewalls());
        $this->firewallConfig = $configurator->getFirewalls();
        $this->accessControlRules = $configurator->getAccessControlRules();
        $this->roleHierarchy = $configurator->getRoleHierarchy();
        $this->denyUnmatchedAccess = $configurator->deniesUnmatchedRequests();
        $this->accessDecisionEngine = null;
        $this->rateLimiterConfig = $configurator->getRateLimiters();
        $this->rateLimiterFactories = [];
        $this->recentAuthenticationLifetime = $configurator->getRecentAuthenticationLifetime();
        $this->veryRecentAuthenticationLifetime = $configurator->getVeryRecentAuthenticationLifetime();
        $this->state?->setFirewallConfig($this->firewallConfig);

        return $this;
    }

    /**
     * Validate firewall configuration against the FirewallConfiguration schema.
     *
     * Type-checks the keys Spline itself consumes, including the `methods`,
     * `host` and `ips` restrictions firewall selection honours. App-specific
     * keys the schema does not know are passed through untouched, since
     * firewall config is handed to the app's own ApplicationState.
     *
     * Skipped in prod. Under PHP-FPM the application is configured on every
     * request, and building and normalizing the schema tree is not free;
     * re-checking config that has not changed since deploy would add that to
     * every production hit. Symfony makes the same trade by validating at
     * container compile time. Here the config is validated in dev and test,
     * where it is authored and a failure is wanted loud and immediate, and
     * trusted in prod. Run `security:validate` in CI for deploys that never
     * pass through dev or test.
     *
     * @param array<string, array<string, mixed>> $firewalls
     *
     * @throws \Symfony\Component\Config\Definition\Exception\InvalidConfigurationException
     */
    private function assertValidFirewallConfig(array $firewalls): void
    {
        if ($this->environment()->isProd()) {
            return;
        }

        (new Processor())->processConfiguration(
            new FirewallConfiguration(),
            [['firewalls' => $firewalls]],
        );
    }

    /**
     * @return array<string, \Closure>
     */
    public function authenticators(): array
    {
        return $this->authenticators;
    }

    /**
     * Register or override an authenticator factory at runtime.
     *
     * Useful for tests that need a specific authenticator configuration
     * without modifying the global config file.
     */
    public function registerAuthenticator(string $name, \Closure $factory): static
    {
        $this->authenticators[$name] = $factory;

        return $this;
    }

    public function getFirewallName(string $path): ?string
    {
        if (null === $this->state) {
            throw new \RuntimeException('Firewall resolution is not available. ApplicationState must be initialized by handling a request first.');
        }

        return $this->state->getFirewallName($path);
    }

    /**
     * Resolve the firewall for a request, honouring pattern + methods + host +
     * ips restrictions (Symfony-style). Security-critical selection uses this.
     */
    public function getFirewallNameForRequest(ServerRequestInterface $request): ?string
    {
        if (null === $this->state) {
            throw new \RuntimeException('Firewall resolution is not available. ApplicationState must be initialized by handling a request first.');
        }

        return $this->state->getFirewallNameForRequest($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function getFirewallConfig(string $firewallName): array
    {
        return $this->firewallConfig[$firewallName] ?? [];
    }

    /**
     * All configured firewalls, keyed by name, in declaration order.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getFirewalls(): array
    {
        return $this->firewallConfig;
    }

    /**
     * The configured access-control rules, in declaration order.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAccessControlRules(): array
    {
        return $this->accessControlRules ?? [];
    }

    public function getRoleHierarchy(): ?RoleHierarchy
    {
        return $this->roleHierarchy;
    }

    /**
     * The engine enforcing access-control rules and #[IsGranted] attributes.
     *
     * Built lazily from the configured rules and role hierarchy; rebuilt when
     * configureFirewall()/configureSecurity() replaces the configuration.
     * Register custom rule constraints on it during application setup:
     *
     *   $app->accessDecisionEngine()->registerConstraint(new OfficeHoursConstraint());
     */
    public function accessDecisionEngine(): AccessDecisionEngine
    {
        if (null !== $this->accessDecisionEngine) {
            return $this->accessDecisionEngine;
        }

        $clock = $this->get(ClockInterface::class);
        assert($clock instanceof ClockInterface);

        return $this->accessDecisionEngine = new AccessDecisionEngine(
            rules: $this->accessControlRules ?? [],
            roleHierarchy: $this->roleHierarchy,
            trustResolver: new AuthenticationTrustResolver(
                $this->recentAuthenticationLifetime,
                $this->veryRecentAuthenticationLifetime,
                $clock,
            ),
            denyByDefault: $this->denyUnmatchedAccess,
        );
    }
}
