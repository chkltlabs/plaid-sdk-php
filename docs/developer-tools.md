# Developer tools

## Exercise workflows offline

```php
use ChkltLabs\Plaid\Testing\{Fixtures, PlaidFake};

$fake = (new PlaidFake())
    ->syncPage('partial', true, [['transaction_id' => 'discarded']])
    ->mutation()
    ->syncPage('complete', added: [['transaction_id' => 'accepted']]);

$plaid = $fake->client();
$result = $plaid->transactions->syncAll('synthetic-token');
$fake->assertSent('transactions/sync', 3);
$fake->assertComplete();

$request = $fake->signedWebhook(Fixtures::syncWebhook());
$event = $plaid->webhooks->verifyRequest($request);
$fake->assertComplete();
```

[PlaidFake](../src/Testing/PlaidFake.php) implements PSR-18 with a strict queue. An unexpected request throws AssertionError. The fake retains requests for assertions, so use synthetic data only. Queue arrays or PSR-7 responses with respond(), emulate API errors with error(), and simulate transport failure with timeout(). Use assertSent() with a predicate to inspect request shape. [Fixtures](../src/Testing/Fixtures.php) provides common response bodies. Signed fixtures use the same optional JWT dependency and OpenSSL as verification and automatically queue a matching key response. Install them only in environments that need them. Async tests can use a Guzzle mock handler as in [AsyncTest](../tests/AsyncTest.php).

## Use generated values

```php
use ChkltLabs\Plaid\Generated\{CountryCode, Products, WebhookCode};
use ChkltLabs\Plaid\Generated\Enums\PlaidErrorCode;

$products = [Products::Transactions];
$countries = [CountryCode::US];
$code = WebhookCode::SyncUpdatesAvailable;
$known = PlaidErrorCode::tryFrom($error->errorCode() ?? '');
```

Products, CountryCode, WebhookType, WebhookCode and PlaidErrorCode have string constants in Generated and backed enums in [Generated\Enums](../src/Generated/Enums). Pass a constant or an enum's value to existing string arguments. Keep a default path for unknown codes. Plaid's error code field is open, so the generator combines examples with a curated set of common errors.

## Validate before sending

```php
use ChkltLabs\Plaid\{Environment, Plaid, RequestValidator};

RequestValidator::validate('transactions/sync', [
    'access_token' => 'synthetic-token',
    'count' => 100,
    'options' => ['days_requested' => 90],
]);
$plaid = new Plaid($clientId, $secret, Environment::Sandbox, validateRequests: true);
```

Use the static method to check a single body locally or enable checks on the client for all JSON requests. Validation supplements structural checks with numeric bounds, list sizes, uniqueness, Unicode string lengths and common formats such as dates and timestamps. Nested errors identify the field path. The [rules](../src/Generated/RequestRules.php) follow the pinned OpenAPI schemas. New fields and enum values remain welcome. Product-specific business rules, combinations of fields and access rights still depend on Plaid. Validation is off by default.

## Save a binary response

```php
use ChkltLabs\Plaid\Download;

$response = $plaid->api->statementsDownload([
    'access_token' => $accessToken,
    'statement_id' => $statementId,
]);
$bytes = Download::toFile($response, $privatePath, maxBytes: 10 * 1024 * 1024);
```

Use any existing PDF or ZIP response. Choose a new server-controlled filename in a private directory on a local filesystem supporting hard links. The helper publishes a completed file without replacing an existing one. For an open writable PHP stream use `Download::toStream($response, $handle)` and close it yourself. A stream may contain partial output on failure. Both helpers read from the current body position in chunks up to 64 KiB with a default 50 MiB output limit. The HTTP transport may already have buffered the response. Apply transport limits separately when necessary.
