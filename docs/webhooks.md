# Receiving Plaid webhooks in 3.1

The existing 3.0 methods for Link setup, webhook URL updates, key lookup and Sandbox triggers work unchanged. The new inbound helpers verify a delivery and return a [typed event](webhook-events.md). Your application owns the HTTP route, authorization of the affected Item, durable queue and business actions.

## Install the verifier

For the [3.1 development branch](../README.md#try-the-development-branch), enable PHP OpenSSL and add the JWT library to your **application’s production dependencies**.

```bash
composer require 'firebase/php-jwt:^7.3.1'
```

This dependency is optional for applications that only make outbound calls. If the verifier is unavailable, the inbound helpers throw `LogicException`. Check the dependency at deploy time. Never fall back to accepting unsigned JSON.

## Verify the delivery

Use the [configured Plaid client](../README.md#create-a-link-token) for the intended environment. Choose the environment from your server configuration. Do not select credentials from incoming JSON.

```php
$event = $plaid->webhooks->verify(
    body: $rawRequestBody,
    signature: $plaidVerificationHeader,
);
```

Pass the original HTTP body bytes and the single `Plaid-Verification` header. Parsing and re-encoding JSON can change whitespace and invalidate the digest. For a PSR-7 request, use the following shortcut instead.

```php
$event = $plaid->webhooks->verifyRequest($request);
```

The helper reads a seekable stream from the beginning and restores its position on success. A non-seekable stream must be unread. Set a body-size limit and rate limit at your HTTP boundary. A previously unseen key ID can require an outbound request.

The SDK follows [Plaid’s verification procedure](https://plaid.com/docs/api/webhooks/webhook-verification/). It requires ES256 and a matching, unexpired P-256 signing key from Plaid, verifies the JWT, checks the issued-at time against the last five minutes and compares the SHA-256 digest of the original body in constant time. Keep server clocks synchronized. If an event contains an environment, it must match the configured client. Verification authenticates Plaid as the sender. Resolve Item and user identifiers against your own tenant records before acting.

### Verification key cache

A client keeps up to eight public keys for five minutes. Rotation to a new key ID triggers a fresh lookup. A cached key can remain in use until its TTL elapses. No webhook bodies, signatures or decisions are cached.

For a shared cache, pass a trusted PSR-16 implementation as `cache:` to either helper. Restrict write access to the cache as carefully as the verifier itself. Cache identifiers are scoped to client ID, environment and key ID. Cache misses use the same Plaid transport as other SDK calls.

```php
$event = $plaid->webhooks->verifyRequest($request, cache: $cache);
```

## Route events

Use `instanceof` or register one handler per concrete class. The router calls the handler synchronously, returns false for an unregistered class and propagates handler exceptions. A later registration for the same class replaces its handler.

```php
use ChkltLabs\Plaid\Generated\Model\ItemError;
use ChkltLabs\Plaid\Generated\Model\TransactionsSyncUpdatesAvailable;
use ChkltLabs\Plaid\Webhooks\UnknownWebhook;
use ChkltLabs\Plaid\Webhooks\WebhookRouter;

$router = (new WebhookRouter())
    ->on(TransactionsSyncUpdatesAvailable::class, function (TransactionsSyncUpdatesAvailable $event) use ($enqueueSync) {
        $enqueueSync($event->item_id);
    })
    ->on(ItemError::class, function (ItemError $event) use ($enqueueItemReview) {
        $enqueueItemReview($event->item_id, $event->error?->error_code);
    })
    ->on(UnknownWebhook::class, function (UnknownWebhook $event) use ($countUnknown) {
        $countUnknown();
    });

$handled = $router->dispatch($event);
```

The example callbacks belong to your application. Store only the fields needed by the worker. Use `raw()` for additional data and avoid logging entire events, signatures or request bodies. Constructing a model with `fromArray()` performs no authentication.

The [event index](webhook-events.md) maps the pinned Plaid schemas to 98 classes. Two bank transfer schemas describe the same delivery. Transaction events containing an account ID in place of an Item ID use processor classes. For Auth deliveries with the same code, a string error selects the fallback variant. Indistinguishable payloads use the standard event class. New type/code combinations return `UnknownWebhook`. The 3.0 `WebhookEvent` model still represents a delivery history record.

## Laravel example

Register a dedicated POST route in your API routes. Bind the configured `Plaid` client in the container. This example handles only Item transaction sync notifications. Supply your own `SyncPlaidItem` queued job and use a durable, asynchronous queue.

```php
use App\Jobs\SyncPlaidItem;
use ChkltLabs\Plaid\Exceptions\InvalidWebhookException;
use ChkltLabs\Plaid\Exceptions\WebhookVerificationException;
use ChkltLabs\Plaid\Generated\Model\TransactionsSyncUpdatesAvailable;
use ChkltLabs\Plaid\Plaid;
use ChkltLabs\Plaid\PlaidException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/plaid', function (Request $request, Plaid $plaid) {
    $signatures = $request->headers->all('plaid-verification');
    if (count($signatures) !== 1) {
        return response('', 401);
    }

    try {
        $event = $plaid->webhooks->verify($request->getContent(), $signatures[0]);
    } catch (WebhookVerificationException) {
        return response('', 401);
    } catch (InvalidWebhookException) {
        return response('', 400);
    } catch (PlaidException $error) {
        logger()->warning('Plaid key lookup failed', $error->getLogContext());
        return response('', 503);
    }

    if ($event instanceof TransactionsSyncUpdatesAvailable) {
        SyncPlaidItem::dispatch($event->item_id);
    }

    return response()->noContent();
});
```

### Retries and duplicates

- [Plaid’s delivery rules](https://plaid.com/docs/api/webhooks/) allow ten seconds for acknowledgement. Bundled verification lookups use a two-second connection timeout and five-second total timeout. Set `verificationTimeout` in the Plaid constructor to tune the total. Injected clients keep their own settings. Direct key API calls still use the normal transport.
- Return a 2xx response after durable acceptance or an intentional no-op. Use a retryable failure such as 503 for temporary key service or queue outages. Most 4xx responses stop retries. Monitor rejected deliveries without retaining sensitive content.
- Verification does not enforce exactly-once processing. Notifications can be repeated or arrive out of order. Avoid dropping events solely because their JSON is identical. Two legitimate updates can carry the same fields.
- For transaction sync, serialize work per Item and read from the last committed cursor. Apply changes idempotently by transaction ID and commit the final cursor with them. If another notification arrives during a sync, keep a pending job or flag for a follow-up pass. See [pagination and recovery](migration-to-3.0.md#read-results).

## Sandbox testing

Use a Sandbox client, a Sandbox Item with Transactions enabled, and a public HTTPS endpoint you control. Configure the URL during Link with `withWebhook()` or update the Item. Start the first sync for the Item, then request a test delivery.

```php
$plaid->webhooks->update($accessToken, $webhookUrl);
$plaid->sandbox->fireWebhook(
    access_token: $accessToken,
    webhook_code: 'SYNC_UPDATES_AVAILABLE',
    webhook_type: 'TRANSACTIONS',
);
```

Confirm receipt, verification and queue persistence at your endpoint. A successful trigger alone does not establish receipt. The [offline tests](../tests/WebhookVerificationTest.php) use [synthetic fixtures](../tests/fixtures/webhooks) and ephemeral signing keys. Run `vendor/bin/phpunit --filter WebhookVerificationTest` and the [OpenAPI checks](api.md#maintain-the-snapshot) without Sandbox credentials.

## Reconcile missed deliveries

The [beta history API](https://plaid.com/docs/api/webhooks/) retains seven days. The iterator follows cursors even across short pages. Filter with `statuses`, `types`, `codes` and `itemIds`. Set `maxPages` for a smaller work budget.

```php
foreach ($plaid->webhooks->history(since: new DateTimeImmutable('-24 hours'), statuses: ['FAILED']) as $record) {
    $record->reconcile($router, $store);
}
```

These records come from the authenticated history API. Keep using verification for HTTP deliveries. Inspect `$record->delivery` for delivery metadata and `$record->event` for the typed payload. The optional [DeliveryStore](../src/Webhooks/DeliveryStore.php) checks the message ID and marks it only after successful handling. Unhandled and previously processed records return false. Serialize concurrent reconciliation jobs or use transactional idempotency in your handler. A crash between handling and recording can cause repeats. Poll product data for longer outages.
