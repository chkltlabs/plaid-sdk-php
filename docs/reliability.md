# Reliability and concurrency

All policies are optional. The existing constructor, single-attempt default and injected PSR-18 client continue to work.

```php
use ChkltLabs\Plaid\{Environment, Plaid, RequestEvent, RetryPolicy};

$plaid = new Plaid(
    $clientId, $secret, Environment::Sandbox,
    retryPolicy: RetryPolicy::conservative(maxAttempts: 3, maxElapsedMs: 3000),
    observer: RequestEvent::logger($logger),
);
```

The [policy](../src/RetryPolicy.php) uses exponential backoff with jitter on a short list of reads. It honors Retry-After seconds and HTTP dates. Attempts include the first call. The time budget governs starting retries. An in-flight request still has its own transport timeout. The policy skips writes, token grants, verification and individual sync pages. It cannot control retries in application middleware.

Pass any callable taking a RequestEvent or use the PSR-3 adapter. The observer sees the endpoint template, total duration, HTTP status, safe request ID and error code when available, and attempt count. Observer exceptions are ignored. Raw downloads are never consumed to collect metadata. Disable middleware that records headers, URLs or payloads. Treat application callbacks and token stores as trusted.

## Item health

```php
$health = $plaid->items->health($accessToken);
if ($health->recommendedAction === 'update_link') {
    $request = ChkltLabs\Plaid\Requests\LinkTokenRequest::forUpdate(
        'Example', $user, $accessToken, ['US'], 'en'
    );
    $link = $plaid->tokens->create($request);
}
```

[ItemHealth](../src/Responses/ItemHealth.php) interprets an Item snapshot, a verified Item webhook via `fromWebhook()` or an ApiException via `fromError()`. A notification is a hint. Refetch the latest Item before changing persisted state. Consent expiring within seven days triggers update mode. Stop sync on revoked permission and respect the user's decision. Actions are advisory. Review [Plaid's Item errors](https://plaid.com/docs/errors/item/) for the appropriate user flow.

[ApiException](../src/Exceptions/ApiException.php) exposes documented reason codes and tests for reauthentication, consent revocation, invalid tokens, pagination mutation, product readiness, institution availability, rate limits and transient errors. Catch TransportException for failures without an HTTP response. Use getLogContext() for diagnostics.

## Async and concurrent requests

Install `composer require guzzlehttp/guzzle:^7.10`. Reuse the async client to share Guzzle's curl multi handler.

```php
$async = $plaid->async();
$pending = $async->request(fn($p) => $p->items->get($accessToken));
$batch = $async->concurrent([
    'accounts' => fn($p) => $p->accounts->list($accessToken),
    'sync' => fn($p) => $p->transactions->syncAll($accessToken, $cursor),
], concurrency: 2);
$item = $pending->wait();
foreach ($batch->wait() as $key => $outcome) {
    if (isset($outcome['error'])) {
        $failures[$key] = $outcome['error'];
    } else {
        $results[$key] = $outcome['value'];
    }
}
```

Use the provided client **inside** the callback. Consume lazy iterators there. Each callback runs in a PHP fiber and can issue multiple dependent requests. A Guzzle promise suspends it at each HTTP call. Drive the promises with wait() or integrate the handler with your event loop. CPU work and synchronous application callbacks still block. Single failures reject the promise. Batches preserve input keys and isolate errors. Cancelling a promise cannot undo work already accepted by Plaid.

The default async transport verifies TLS, disables redirects, and uses five-second connection and twenty-second overall timeouts. An injected Guzzle client retains its configured timeouts. With another PSR-18 implementation pass a trusted Guzzle client explicitly to async(). Configure custom handlers for real concurrency, TLS and suitable timeouts. Avoid concurrent writes or multiple syncs against the same cursor.
