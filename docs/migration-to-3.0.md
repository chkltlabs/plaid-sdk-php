# Migrating the Plaid PHP SDK from 2.1 to 3.0

**3.0 development branch.** This guide describes the code in [PR #6](https://github.com/chkltlabs/plaid-sdk-php/pull/6). The [release plan](3.0-release-plan.md) tracks verification before publication. The [2.1 baseline](https://github.com/chkltlabs/plaid-sdk-php/tree/448c53c644ff47a03c9a845187bb3474bc27ec2b) remains available for comparison.

If you only call `$plaid->accounts->list($accessToken)`, keep that line. Start with [client construction and HTTP settings](#construct-the-client) and [exception handling](#handle-errors). If you also create Link tokens, migrate that call before switching versions.

| Find in 2.1 | 3.0 replacement |
| --- | --- |
| `new Plaid($id, $secret)` or a string environment | Pass an explicit [environment enum](#construct-the-client). Rename named arguments `client_id` and `client_secret` to `clientId` and `secret`. |
| `setHttpClient`, `setRequestFactory`, `setStreamFactory` and corresponding getters | Inject dependencies once. Keep references in the application container. |
| `strictResponses` | Remove the argument. Strict JSON object validation is always on. |
| `$plaid->tokens->create(...)` | Choose [a new Item](#create-link-tokens), [repair](#repair-an-existing-item) or [advanced options](#migrate-advanced-link-options). |
| `items->getIncome`, Dwolla or bank transfer calls | Review the [route and field changes](#review-route-and-field-changes). |
| Mutable `stdClass` results for Link creation, exchange and sync | Read the same fields on [typed results](#read-results). |
| `PlaidRequestException`, raw HTTP exceptions and `UnexpectedValueException` | [Catch by failure type](#handle-errors). |
| Subclassed clients, manually constructed resources or serialized SDK objects | [Create a client per configuration](#migrate-workers-and-subclasses). |

## Prepare on 2.1

1. Keep the 2.x Composer constraint and save the working application revision and lockfile. If you are still on 1.x, start with the [2.0 upgrade guide](../UPGRADE.md).
2. In tests or staging, try `strictResponses: true` and the shorter timeouts. Keep your configured PSR-18 client if you already have one. Check slow balance and report requests before adopting a 20-second total limit.
3. Redact `PLAID-CLIENT-ID` and `PLAID-SECRET` in application logs, proxies and traces **before** changing versions. Keep body logging off. Access tokens and personal data can still appear in JSON.
4. Save synthetic fixtures for successful and failed calls. Include Link update mode, a paginated sync, an empty or malformed response, and any PDF downloads you use.

**2.1 rehearsal with the bundled client**

```php
use ChkltLabs\Plaid\Plaid;

$plaid = new Plaid($clientId, $secret, 'sandbox', strictResponses: true);
$plaid->setHttpClient(Plaid::createNonRedirectingClient());
```

## Upgrade the package

To test this PR before publication, use the [source checkout instructions](../README.md#try-the-development-branch) in an isolated project. Leave your production Composer constraint on 2.x.

**After 3.0.0 is published**, run these commands on a migration branch. Inspect the dry run for packages that still require 2.x.

```bash
composer require 'chkltlabs/plaid-sdk-php:^3.0' --dry-run
composer require 'chkltlabs/plaid-sdk-php:^3.0'
```

3.0 retains PHP 8.2+, `ext-curl`, `ext-json`, the existing namespace and Plaid API version. You can keep your existing PSR-18 client and PSR-17 factories.

## Construct the client

**2.1 with application HTTP dependencies**

```php
use ChkltLabs\Plaid\Plaid;

$plaid = new Plaid(client_id: $clientId, client_secret: $secret, environment: 'sandbox');
$plaid->setHttpClient($httpClient);
$plaid->setRequestFactory($requestFactory);
$plaid->setStreamFactory($streamFactory);
```

**3.0 equivalent**

```php
use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Plaid;

$plaid = new Plaid(
    clientId: $clientId,
    secret: $secret,
    environment: Environment::Sandbox,
    httpClient: $httpClient,
    requestFactory: $requestFactory,
    streamFactory: $streamFactory,
);
```

Omit the last three arguments to use the bundled transport and factories. If a single Guzzle `HttpFactory` implements both PSR-17 interfaces, pass it to both factory arguments.

- **Environment.** Choose `Environment::Production` explicitly for production. For validated configuration strings use `Environment::from($environment)`. An unrecognized value raises `ValueError`. The old `development` setting has no automatic mapping. Confirm the [Plaid host and credentials](https://plaid.com/docs/api/#api-host) for the intended environment. Sandbox and production Items are separate.
- **Transport.** The bundled client disables redirects and uses 5 seconds to connect and 20 seconds total. For a longer request budget, pass `httpClient: Plaid::createNonRedirectingClient(timeout: 60)`. Injected clients retain their settings. Verify redirects, timeouts, certificate validation and retries in the injected stack.
- **Request matchers.** For authenticated requests, assert [`PLAID-CLIENT-ID` and `PLAID-SECRET` headers](https://plaid.com/docs/api/#api-access) and remove `client_id` and `secret` from expected JSON. Keep endpoint-specific tokens in the body. Continue checking `Plaid-Version`, the request path and uppercase `POST`. Verify proxies forward the new headers.

## Create Link tokens

**2.1**

```php
use ChkltLabs\Plaid\Entities\User;

$result = $plaid->tokens->create(
    client_name: 'Example',
    language: 'en',
    country_codes: ['US'],
    user: new User($userId),
    products: ['transactions'],
    webhook: $webhook,
    enable_multi_item_link: false,
);
```

**3.0**

```php
use ChkltLabs\Plaid\Entities\User;
use ChkltLabs\Plaid\Requests\LinkTokenRequest;

$request = LinkTokenRequest::forNewItem(
    clientName: 'Example',
    user: new User($userId),
    products: ['transactions'],
    countryCodes: ['US'],
    language: 'en',
)->withWebhook($webhook)->withMultiItemLink(false);

$result = $plaid->tokens->create($request);
$linkToken = $result->link_token;
```

Use a stable opaque ID for `$userId`. Each `with…` method returns a new request. Chain the calls or keep the returned instance. Omit `withMultiItemLink` to leave the field out. Passing `false` sends an explicit boolean.

The remaining fluent methods are `withRedirectUri($redirectUri)` and `withAccountFilters($accountFilters)`. The latter takes a nonempty `ChkltLabs\Plaid\Entities\AccountFilters`. For more options, use `fromArray()`.

### Repair an existing Item

Replace the 2.1 combination of `access_token: $accessToken` and omitted or empty `products` with the update factory. Use the existing Item's access token.

```php
use ChkltLabs\Plaid\Entities\User;
use ChkltLabs\Plaid\Requests\LinkTokenRequest;

$repair = LinkTokenRequest::forUpdate(
    clientName: 'Example',
    user: new User($userId),
    accessToken: $accessToken,
    countryCodes: ['US'],
    language: 'en',
);

$linkToken = $plaid->tokens->create($repair)->link_token;
```

Ordinary repair omits `products` and does not require another public token exchange. For user-based updates, adding products or changing consent, follow [Plaid's update-mode rules](https://plaid.com/docs/link/update-mode/) and use the advanced form below.

### Migrate advanced Link options

For a long positional call, first label arguments using the [2.1 parameter order](https://github.com/chkltlabs/plaid-sdk-php/blob/448c53c644ff47a03c9a845187bb3474bc27ec2b/src/Resources/Tokens.php#L51-L86). The `fromArray()` accepts [Plaid's JSON field names](https://plaid.com/docs/api/link/#linktokencreate). Build this payload on the server from trusted inputs.

```php
use ChkltLabs\Plaid\Requests\LinkTokenRequest;

$request = LinkTokenRequest::fromArray([
    'client_name' => 'Example',
    'language' => 'en',
    'country_codes' => ['US'],
    'user' => $user->toArray(),
    'products' => ['transactions'],
    'transactions' => ['days_requested' => 180],
    'account_filters' => $accountFilters->toArray(),
    'enable_multi_item_link' => false,
]);

$result = $plaid->tokens->create($request);
```

| Former argument | Payload conversion |
| --- | --- |
| `user`, `account_filters` | Call the entity's `toArray()`. Omit unused filters. |
| `client_name`, `language`, `country_codes`, `products` | Use the same keys. For ordinary repair, omit `products`. |
| `access_token`, `user_id`, `user_token` | Keep the exact key for your flow. These identifiers serve different purposes. |
| All other optional arguments | Keep their snake_case names and nesting, including `payment_initiation.payment_id`, `update` and `additional_consented_products`. Omit unused placeholders. |

Never add client credentials to the payload. Compare `$request->toArray()` against the expected JSON body with synthetic data. Avoid unqualified `array_filter()` calls that would remove `false` or `0`. Across endpoints, valid zero values such as `offset: 0` will be sent. Known Link object fields accept associative arrays or `stdClass`. Use `new stdClass()` for an empty JSON object. Empty product and country lists are invalid. New product names and additional payload keys pass through. The SDK checks the shape of the request and leaves product eligibility to Plaid. A sync `count` outside 1–500 now fails before any HTTP request.

## Review route and field changes

The 15 shortcut resources keep 58 of the 59 method names from 2.1. You can adopt [generated models](api.md) one endpoint at a time. Search the [operation index](operations.md) by URL, then call that method on `$plaid->api`. It accepts a typed request or an associative array and returns a generated JSON model or a PSR-7 response. For example, `$plaid->api->accountsGet(['access_token' => $accessToken])` returns an `AccountsGetResponse`. Keep using `$plaid->accounts->list($accessToken)` for the existing object shape.

| 2.1 usage | Migration action |
| --- | --- |
| `items->getIncome` | Removed. Plaid no longer lists `/income/get`. Select the appropriate [Income product](https://plaid.com/docs/income/) and review its permissions, consent, token requirements and result structure. There is no automatic conversion. |
| `processors->createDwollaToken` | The deprecated shortcut now calls `/processor/token/create` with `processor=dwolla`. Prefer `processors->createToken($accessToken, $accountId, 'dwolla')`. Update route matchers. |
| `sandbox->setVerificationStatus` | Change the expected URL to `/sandbox/item/set_verification_status`. |
| `payments->list($options)` | Pass `count`, `cursor` and `consent_id` directly in the array. Update tests that expect a nested `options` object. |
| `bank_transfers->listEvents` | The PHP argument remains `event_type`. Expect the JSON key `event_types`. |
| `bank_transfers->syncEvents` | Pass an integer `after_id`, starting at `0`. Validate stored string cursors before conversion. |
| `bank_transfers->create` | The description limit is now 10 bytes. `AccountHolder::toArray()` sends `email_address` in place of `email`. Review stored payloads. |
| `transactions->sync` | Include `accounts` and `transactions_update_status` in success fixtures. Both are now required typed properties. |
| `tokens->create` | The result also exposes `hosted_link_url` and `user_id` when supplied. For additional product fields use `LinkTokenRequest::fromArray()` or `$plaid->api->linkTokenCreate(...)`. |

The shortcuts also accept Item removal reasons, recipient pagination, payment options and user ID, report options and user tokens, processor balance options, Sandbox user and webhook options, and a wire routing number for account migration. Check [shortcut signatures](../README.md#resource-reference) if your code reflects on parameter counts or generates mocks. The generated API exposes the full nested field sets.

Review methods marked `@deprecated` before adding new consumers. For example, legacy bank transfers and modern Transfer have separate workflows. Do not replay financial operations against a replacement endpoint during migration.

## Read results

After [exchanging the public token](https://plaid.com/docs/api/items/#itempublic_tokenexchange), field access stays familiar.

```php
$exchange = $plaid->items->exchangeToken($publicToken);
$accessToken = $exchange->access_token;
$itemId = $exchange->item_id;
$accounts = $plaid->accounts->list($accessToken)->accounts;
```

- `tokens->create`, `items->exchangeToken` and `transactions->sync` return `LinkTokenResponse`, `ExchangeTokenResponse` and `TransactionSyncPage` under `ChkltLabs\Plaid\Responses`. Replace `stdClass` type checks and mutations. Map fields into your own model, or use `$result->raw()` for an additional field. Avoid forwarding or logging whole results.
- Other JSON calls keep object access. A successful response containing top-level `null`, a scalar, a list or malformed JSON now throws `InvalidResponseException`. An empty object is valid only when the endpoint has no required result fields. `reports->getAssetReportPdf` still returns a PSR-7 response.
- A [transaction sync](https://plaid.com/docs/api/products/transactions/#transactionssync) call still returns one page. Pass `cursor: null` on the first sync. Stage `added`, `modified` and `removed` across pages. While `has_more` is true, use `next_cursor` for the next call. Commit the changes and final cursor together. On a pagination failure, discard staged pages and restart from the saved starting cursor when retrying.

## Handle errors

3.0 keeps `ChkltLabs\Plaid\PlaidException` as the common base. All four new classes below live under `ChkltLabs\Plaid\Exceptions`.

| 2.1 handling | 3.0 exception | Application action |
| --- | --- | --- |
| Invalid request parameters or JSON encoding failures | `InvalidRequestException` | Correct the field identified by `fieldPath()`. |
| HTTP client or network exception | `TransportException` | Check the outcome before retrying a write. A timeout can leave the result unknown. |
| `PlaidRequestException` on non-2xx | `ApiException` | Use `httpStatus()`, `errorType()`, `errorCode()` and `requestId()`. Identifiers can be absent, including on a redirect or HTML error. |
| `UnexpectedValueException` or a coerced JSON value on success | `InvalidResponseException` | Inspect the endpoint and request ID. Keep the last known good data. |

**3.0 handler** — Replace `$e->getResponse()?->error_code` with `$e->errorCode()` and keep the existing `getLogContext()` logging pattern.

```php
use ChkltLabs\Plaid\Exceptions\ApiException;

try {
    $item = $plaid->items->get($accessToken);
} catch (ApiException $e) {
    $logger->warning('Plaid request failed', $e->getLogContext());

    if ($e->errorCode() === 'ITEM_LOGIN_REQUIRED') {
        return $startLinkRepair($itemId);
    }

    throw $e;
}
```

Here `$startLinkRepair` is application code. Route failures by [Plaid error code](https://plaid.com/docs/errors/). The API exception message is generic. Replace any reliance on `getMessage()` as user-facing copy or `getResponse()` as a raw error payload. Only log the allowlisted context. The SDK performs no automatic retries.

## Migrate workers and subclasses

The client and all 15 concrete resources are final and readonly. Replace `extends Plaid`, direct resource construction and protected field mutation with an application factory that creates a client for one environment and credential set. Resolve resources from that client. Create a new client after credential rotation. Keep clients and resources out of queued messages, caches and sessions.

1. On 2.1, change jobs to carry a tenant or Item reference. Resolve secrets inside the worker. Drain jobs containing serialized 2.x objects with 2.x workers.
2. Run the new code against sandbox fixtures and then a small deployment. Check request counts, redirects, timeouts, error codes, response shapes and sync cursors. Keep old and new workers from processing the same write.
3. To roll back, restore the previous application revision and lockfile together, run `composer install` and restart workers. Reconcile any uncertain writes before resuming them. Keep header and body redaction enabled in both versions.
