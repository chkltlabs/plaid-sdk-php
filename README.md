# Plaid PHP SDK 3.1

[![Latest Stable Version](https://img.shields.io/packagist/v/chkltlabs/plaid-sdk-php.svg?style=flat-square)](https://packagist.org/packages/chkltlabs/plaid-sdk-php)
[![CI](https://github.com/chkltlabs/plaid-sdk-php/actions/workflows/ci.yml/badge.svg)](https://github.com/chkltlabs/plaid-sdk-php/actions/workflows/ci.yml)
[![License](https://img.shields.io/github/license/chkltlabs/plaid-sdk-php.svg?style=flat-square)](https://github.com/chkltlabs/plaid-sdk-php/blob/master/LICENSE)

**Development branch.** This branch targets 3.1. See the [3.0.0 release](https://github.com/chkltlabs/plaid-sdk-php/tree/3.0.0) for the published SDK. For production on 2.x, see the [2.x README](https://github.com/chkltlabs/plaid-sdk-php/blob/448c53c644ff47a03c9a845187bb3474bc27ec2b/README.md).

[API guide](docs/api.md) · [Webhook guide](docs/webhooks.md) · [Sync and pagination](docs/synchronization.md) · [Reliability and async](docs/reliability.md) · [OAuth](docs/oauth.md) · [Developer tools](docs/developer-tools.md) · [Operation index](docs/operations.md) · [Migration from 2.1](docs/migration-to-3.0.md) · [Release plan](docs/3.0-release-plan.md) · [Earlier 1.x migration](UPGRADE.md) · [Plaid API reference](https://plaid.com/docs/api/)

## Try the development branch

Use PHP 8.2 or newer with `ext-curl`, `ext-json` and Composer. Inside this checkout run `composer install`. To try the branch from a separate test application before the 3.1 tag, run

```bash
composer require 'chkltlabs/plaid-sdk-php:dev-codex/developer-experience-3-1'
```

## Adopt 3.1 from 3.0

Keep your current client construction and existing calls. Production dependencies and the default single-attempt policy are unchanged. Add features independently.

| Task | Entry point |
| --- | --- |
| Verify a webhook or reconcile delivery history | [Webhooks](docs/webhooks.md) |
| Apply a transaction update or iterate collections | [Sync and pagination](docs/synchronization.md) |
| Interpret errors, check Item health, retry reads or observe requests | [Reliability](docs/reliability.md) |
| Run independent requests concurrently | [Async client](docs/reliability.md#async-and-concurrent-requests) |
| Rotate OAuth credentials or resume Link | [OAuth](docs/oauth.md) |
| Test offline, use enums, validate inputs or save a PDF | [Developer tools](docs/developer-tools.md) |

## Create a Link token

Set `PLAID_CLIENT_ID` and `PLAID_SECRET` to sandbox credentials on your server. Place this example beside `vendor/` in a PHP file that begins with `<?php`. Use an opaque ID unique to the current user in place of `sandbox-user-42`.

```php
use ChkltLabs\Plaid\Entities\User;
use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Plaid;
use ChkltLabs\Plaid\Requests\LinkTokenRequest;

require __DIR__ . '/vendor/autoload.php';

$clientId = getenv('PLAID_CLIENT_ID') ?: throw new RuntimeException('Missing PLAID_CLIENT_ID');
$secret = getenv('PLAID_SECRET') ?: throw new RuntimeException('Missing PLAID_SECRET');
$plaid = new Plaid($clientId, $secret, Environment::Sandbox);

$request = LinkTokenRequest::forNewItem(
    clientName: 'Example',
    user: new User('sandbox-user-42'),
    products: ['transactions'],
    countryCodes: ['US'],
    language: 'en',
);

$linkToken = $plaid->tokens->create($request)->link_token;
```

Send only `$linkToken` to [Plaid Link](https://plaid.com/docs/link/). For the standard single-Item flow, exchange the public token returned after success on your server. Store the access token and Item ID together. Use the access token when fetching accounts.

```php
$exchange = $plaid->items->exchangeToken($publicToken);
$accessToken = $exchange->access_token;
$itemId = $exchange->item_id;
$accounts = $plaid->accounts->list($accessToken)->accounts;
```

For an existing Item, see [repair mode](docs/migration-to-3.0.md#repair-an-existing-item). For product-specific fields, see [advanced Link requests](docs/migration-to-3.0.md#migrate-advanced-link-options). Request builders return new instances. Chain `withWebhook()`, `withRedirectUri()`, `withAccountFilters()` or `withMultiItemLink()` and keep the result.

## Call any published operation

The [operation index](docs/operations.md) maps all 354 operations in the pinned Plaid specification to `$plaid->api` methods. Use named request factories for completion or pass a Plaid-shaped array. Both interfaces share your HTTP client, credentials and error handling.

```php
use ChkltLabs\Plaid\Generated\Model\TransactionsSyncRequest;

$page = $plaid->api->transactionsSync(TransactionsSyncRequest::create(
    access_token: $accessToken,
    count: 100,
));

$status = $page->transactions_update_status;
$accounts = $page->accounts;
```

See the [API guide](docs/api.md) for nested models, downloads, optional fields and access limits. The index marks hidden and deprecated operations. Existing resource shortcuts remain available below.

## Receive webhooks in 3.1

Enable OpenSSL and run `composer require 'firebase/php-jwt:^7.3.1'` in the receiving application. Pass the original body and the single `Plaid-Verification` header, or use `verifyRequest()` with a PSR-7 request.

```php
$event = $plaid->webhooks->verify(body: $rawRequestBody, signature: $plaidVerificationHeader);
```

See the [webhook guide](docs/webhooks.md) for Laravel, routing, PSR-16 key caching, retries and Sandbox testing. The [event index](docs/webhook-events.md) lists the typed payloads. Outbound calls keep their 3.0 dependencies.

## HTTP configuration

The constructor requires `Environment::Sandbox` or `Environment::Production`. Reuse a client for one environment and credential set. Create a fresh client after rotating credentials or switching tenants. Resolve clients inside workers and keep them out of serialized jobs.

The bundled Shuttle transport uses verified HTTPS, disables redirects, and allows 5 seconds to connect and 20 seconds total. Adjust the limits in seconds for slower calls.

```php
use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Plaid;

$plaid = new Plaid(
    $clientId,
    $secret,
    Environment::Sandbox,
    httpClient: Plaid::createNonRedirectingClient(connectTimeout: 5, timeout: 60),
);
```

To keep an application's existing HTTP stack, inject its PSR-18 client and optionally its PSR-17 factories [at construction](docs/migration-to-3.0.md#construct-the-client). The injected transport controls timeouts, redirects, TLS verification, middleware and retry behavior. Each HTTP operation makes one attempt by default. The opt-in retry policy never retries writes.

Default authentication uses `PLAID-CLIENT-ID` and `PLAID-SECRET` headers. Scoped OAuth clients use `Authorization`. Redact all three headers in proxies and monitoring tools. Keep request and response body logging disabled. Item tokens, personal information and financial data still appear in payloads.

## Results and errors

[Link creation](src/Responses/LinkTokenResponse.php), [token exchange](src/Responses/ExchangeTokenResponse.php) and [transaction sync](src/Responses/TransactionSyncPage.php) return typed results. Read their readonly properties using Plaid field names. Call `raw()` for the full decoded object, including additional fields. Other shortcut JSON operations return objects. Generated JSON methods return named models. `reports->getAssetReportPdf()` returns the original PSR-7 response for streaming.

```php
use ChkltLabs\Plaid\Exceptions\ApiException;
use ChkltLabs\Plaid\PlaidException;

try {
    $page = $plaid->transactions->sync($accessToken, cursor: $savedCursor);
} catch (ApiException $error) {
    $logger->warning('Plaid API request failed', $error->getLogContext());
    throw $error;
} catch (PlaidException $error) {
    $logger->warning('Plaid SDK request failed', $error->getLogContext());
    throw $error;
}
```

Pass `null` for the first cursor. Each call returns one page. Stage changes until `has_more` is false and commit the final `next_cursor` with them. See [pagination and recovery](docs/migration-to-3.0.md#read-results) and the [exception reference](docs/migration-to-3.0.md#handle-errors). Use `errorCode()` for application decisions and `getLogContext()` for diagnostics. Avoid logging raw objects or exceptions.

## Resource reference

The 15 shortcut resources are readonly properties. Follow a resource link for exact argument names, defaults and return types. Options use [Plaid's JSON field names](https://plaid.com/docs/api/). This SDK sends `Plaid-Version: 2020-09-14`.

| Property on `$plaid` | Methods |
| --- | --- |
| [`accounts`](src/Resources/Accounts.php) | `list`, `getBalance`, `getIdentity` |
| [`auth`](src/Resources/Auth.php) | `get` |
| [`bank_transfers`](src/Resources/BankTransfers.php) | `create`, `cancel`, `get`, `list`, `listEvents`, `syncEvents`, `migrateAccount`, `getOriginationAccountBalance` |
| [`categories`](src/Resources/Categories.php) | `list` |
| [`institutions`](src/Resources/Institutions.php) | `get`, `list`, `find` |
| [`investments`](src/Resources/Investments.php) | `listHoldings`, `listTransactions` |
| [`items`](src/Resources/Items.php) | `get`, `remove`, `createPublicToken`, `exchangeToken`, `rotateAccessToken` |
| [`liabilities`](src/Resources/Liabilities.php) | `list` |
| [`payments`](src/Resources/Payments.php) | `createRecipient`, `getRecipient`, `listRecipients`, `create`, `createToken`, `get`, `list` |
| [`processors`](src/Resources/Processors.php) | `createToken`, `getAuth`, `getBalance`, `getIdentity`, `createStripeToken`, `createDwollaToken` |
| [`reports`](src/Resources/Reports.php) | `createAssetReport`, `refreshAssetReport`, `filterAssetReport`, `getAssetReport`, `getAssetReportPdf`, `removeAssetReport`, `createAssetReportAuditCopy`, `removeAssetReportAuditCopy` |
| [`sandbox`](src/Resources/Sandbox.php) | `createPublicToken`, `resetLogin`, `setVerificationStatus`, `fireWebhook`, `simulateBankTransfer` |
| [`tokens`](src/Resources/Tokens.php) | `create`, `get` |
| [`transactions`](src/Resources/Transactions.php) | `list`, `refresh`, `sync`, `recurring` |
| [`webhooks`](src/Resources/Webhooks.php) | `getVerificationKey`, `update`, `verify`, `verifyRequest` |

## Development

```bash
composer install
vendor/bin/phpunit
vendor/bin/psalm --no-cache
```

The default suite uses synthetic data and fake transports. See [OpenAPI verification](docs/api.md#maintain-the-snapshot) and [opt-in Sandbox testing](docs/api.md#test-against-sandbox). The [operation fixtures](tests/fixtures/operations.json) cover every outbound resource method.
