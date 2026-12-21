# OAuth

## Plaid OAuth service

The [Plaid OAuth API](https://plaid.com/docs/api/oauth/) supports client credentials, refresh tokens and subject token exchange. Availability and scopes depend on your Plaid integration.

```php
$session = $plaid->oauth->clientCredentials(['item:read'], store: $store, tenant: $tenantId);
$item = $session->client()->items->get($itemAccessToken);
$metadata = $session->introspect();
```

The first request obtains a grant lazily. The scoped client sends a bearer token only on [supported paths](../src/Generated/OAuthScopes.php). Plaid enforces scopes. Other paths fail locally. Item access tokens still identify the bank connection. The original client retains ordinary authentication. Token operations use Plaid credential headers.

```php
$delegated = $plaid->oauth->exchange(
    subjectToken: $userToken,
    subjectTokenType: 'urn:plaid:params:tokens:user',
    audience: $clientId,
    scopes: ['user:read'],
);
$token = $delegated->token();
$restored = $plaid->oauth->refresh($storedRefreshToken);
$rotated = $restored->token();
```

Pass the optional resource URI and audience appropriate to the grant. For partner exchange use the documented subject type, target audience and subject credential. The SDK refreshes within 60 seconds of expiry and saves the rotated pair. Use `refresh()` on a session to force rotation. Concurrent async callers within a session share an in-flight grant.

Implement [TokenStore](../src/OAuth/TokenStore.php) for encrypted persistence. Without it, credentials remain in the session object. Persist accessToken(), refreshToken() and expiresAt securely and reconstruct Token explicitly. The opaque key separates environments, clients, tenants and grant inputs including scopes. Use a distinct tenant or user identifier and coordinate refresh and revocation across workers with a lock and a fresh session inside it. Never serialize clients, log tokens or give your client to untrusted callbacks.

Call `$session->introspect(true)` to check the refresh token. Call `$session->revoke()` to revoke the refresh token and derived credentials, or `revoke(false)` for the access token alone. Both close the local session. `invalidate()` closes it locally only. An inactive token, invalid grant or HTTP 401 closes the session without replaying the operation. For standalone credentials use `$plaid->oauth->introspect($token)` or `revoke($token)` and clear any associated stored sessions yourself.

## Bank OAuth with Link

For [web Link redirects](https://plaid.com/docs/link/oauth/), register your HTTPS callback and use the exact same URI when starting Link.

```php
$link = $plaid->oauth->startLink($request, 'https://app.example.org/link-return');
$_SESSION['link'] = [$link->linkToken, $link->redirectUri, $link->expiration];
```

Initialize Link with that token. Bind the stored values to the authenticated user and a single attempt. On return, atomically consume that state, preserving the complete URL Plaid supplied.

```php
$link = new ChkltLabs\Plaid\OAuth\LinkSession(...$_SESSION['link']);
unset($_SESSION['link']);
$config = $link->resume($receivedRedirectUri);
```

Send the returned configuration to that user's browser to reinitialize Link. The helper checks expiry, the exact callback location and a single oauth_state_id. Plaid validates the state with the original Link token. Your app authenticates the user and protects its session and callbacks. For a new Item, send the public token from Link success to your server and call `$plaid->items->exchangeToken($publicToken)`. For Payment Initiation, `$plaid->oauth->exchangeLinkCorrelationId($id)` handles Plaid's short-lived correlation IDs. Native SDK redirects remain in the platform's Link integration.
