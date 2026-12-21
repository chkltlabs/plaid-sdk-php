# Plaid SDK

[![Latest Stable Version](https://img.shields.io/packagist/v/chkltlabs/plaid-sdk-php.svg?style=flat-square)](https://packagist.org/packages/chkltlabs/plaid-sdk-php)
[![CI](https://github.com/chkltlabs/plaid-sdk-php/actions/workflows/ci.yml/badge.svg)](https://github.com/chkltlabs/plaid-sdk-php/actions/workflows/ci.yml)
[![License](https://img.shields.io/github/license/chkltlabs/plaid-sdk-php.svg?style=flat-square)](https://github.com/chkltlabs/plaid-sdk-php/blob/master/LICENSE)

Plaid PHP SDK supporting:
* Link tokens
* Auth
* Items
* Accounts
* Institutions
* Webhooks
* Identity
* Income
* Assets
* Balance
* Liabilities
* Investments
* Payment Initiation (UK only)
* Processors (including Stripe & Dwolla)
* Bank Transfers (US only)
* Sandbox

## Official Plaid API docs

For full description of request and response payloads and properties, please see the [official Plaid API docs](https://plaid.com/docs/).

## Requirements

* PHP 8.2+
* ext-curl
* ext-json

## Installation

```bash
composer require chkltlabs/plaid-sdk-php
```

> **Migrating from 1.x?** The original [`tomorrow-ideas/plaid-sdk-php`](https://packagist.org/packages/tomorrow-ideas/plaid-sdk-php) package is abandoned. See [UPGRADE.md](UPGRADE.md) for the 2.0 migration guide.

### Planning for 3.0

Review the [3.0 release plan](docs/3.0-release-plan.md) and [2.1 to 3.0 migration guide](docs/migration-to-3.0.md). The 3.0 API is a proposal. The examples below describe the current 2.x SDK.

## Configuration

Instantiate the Plaid client class with your credentials.

```php
$plaid = new \ChkltLabs\Plaid\Plaid($clientId, $secret, "sandbox");
```

### Environments

The Plaid client by default uses the **production** Plaid API hostname for all API calls. Pass the environment as the third constructor argument.

Possible environments:

* production
* development
* sandbox

### HTTP transport

For new integrations, disable redirects and set both connection and total timeouts. If your application already has a configured PSR-18 client such as Guzzle, pass that instance to `setHttpClient()`. The SDK uses the client as supplied.

```php
$plaid->setHttpClient($guzzle);
```

For the bundled Shuttle client, opt in to a five-second connection limit and a twenty-second total limit. A redirect reaches the SDK as an HTTP error. Both limits are configurable in whole seconds for endpoints that need more time.

```php
use ChkltLabs\Plaid\Plaid;

$plaid = new Plaid($clientId, $secret, "sandbox");
$plaid->setHttpClient(Plaid::createNonRedirectingClient(connectTimeout: 5, timeout: 20));
```

For compatibility, omitting `setHttpClient()` retains Shuttle's defaults. The version locked here follows up to ten redirects and has a 120-second connection timeout with no overall limit.

Each client reuses resource instances. Replacing the HTTP client or either factory clears that cache. If a subclass changes credentials, the API host, or HTTP dependencies directly, the next resource lookup picks up those changes. Fetch the resource again after reconfiguration because previously held references keep their original settings. Each method call still makes a fresh request.

### Options

Many methods allow the passing of options to the Plaid endpoint. These options should be an associative array of key/value pairs. The exact options supported are dependent on the endpoint being called. Please refer to the official Plaid documentation for more information.

```php
$options = [
	"foo" => "bar",
	"baz" => "bat"
];
```

### Custom PSR-17 factories

By default, the SDK uses Capsule PSR-17 factories to build outbound requests. You may substitute your own factories—for example, Guzzle's `HttpFactory` in a Laravel application:

```php
use ChkltLabs\Plaid\Plaid;
use GuzzleHttp\Psr7\HttpFactory;

$plaid = new Plaid($clientId, $secret, "sandbox");

$httpFactory = new HttpFactory;
$plaid->setRequestFactory($httpFactory);
$plaid->setStreamFactory($httpFactory);
```

## Example
```php
use ChkltLabs\Plaid\Plaid;

require __DIR__ . "/vendor/autoload.php";

$plaid = new Plaid(
	\getenv("PLAID_CLIENT_ID"),
	\getenv("PLAID_CLIENT_SECRET"),
	\getenv("PLAID_ENVIRONMENT")
);

$item = $plaid->items->get("itm_1234");
```

## Resources

For a full description of the response payload, please see the [official Plaid API docs](https://plaid.com/docs/).

### Accounts

Resource: `accounts`

Reference: https://plaid.com/docs/#accounts

Methods:

* `list(string $access_token, array $options = []): object`
* `getBalance(string $access_token, array $options = []): object`
* `getIdentity(string $access_token): object`


Example:
```php
$accounts = $plaid->accounts->list($access_token);
```

### Auth

Resource: `auth`

Reference: https://plaid.com/docs/#auth

Methods:

* `get(string $access_token, array $options = []): object`

Example:
```php
$auth = $plaid->auth->get($access_token);
```

### Bank Transfers (U.S. only)

Resource: `bank_transfers`

Reference: https://plaid.com/docs/bank-transfers/

Methods:

```php
create(
	string $access_token,
	string $idempotency_key,
	string $type,
	string $account_id,
	string $network,
	string $amount,
	string $currency_code,
	AccountHolder $account_holder,
	string $description,
	string $ach_class = null,
	string $custom_tag = null,
	array $metadata = [],
	string $origination_account_id = null): object
```

* `cancel(string $bank_transfer_id): object`
* `get(string $bank_transfer_id): object`
* `list(
		?DateTime $start_date = null,
		?DateTime $end_date = null,
		?int $count = null,
		?int $offset = null,
		?string $direction = null,
		?string $origination_account_id = null): object
`
* `getEventList(
		?DateTime $start_date = null,
		?DateTime $end_date = null,
		?string $bank_transfer_id = null,
		?string $account_id = null,
		?string $bank_transfer_type = null,
		array $event_type = [],
		?int $count = null,
		?int $offset = null,
		?string $direction = null,
		?string $origination_account_id = null): object
`
* `syncEvents(string $after_id, ?int $count = null): object`
* `migrateAccount(string $account_number, string $routing_number, string $account_type): object`
* `getOriginationAccountBalance(string $origination_account_id = null): object`

Example:
```php
$transfers = $plaid->bank_transfers->list();
```
### Categories

Resource: `categories`

Reference: https://plaid.com/docs/api/products/#categoriesget

Methods:

* `list(): object`

Example:
```php
$categories = $plaid->categories->list();
```

### Institutions

Resource: `institutions`

Reference: https://plaid.com/docs/api/institutions/

Methods:

* `get(string $institution_id, array $country_codes, array $options = []): object`
* `list(int $count, int $offset, array $country_codes, array $options = []): object`
* `find(string $query, array $country_codes, array $products = [], array $options = []): object`

Example:
```php
$institutions = $plaid->institutions->list(20, 0);
```

### Investments

Resource: `investments`

Reference: https://plaid.com/docs/api/products/#investments

Methods:

* `listHoldings(string $access_token, array $options = []): object`
* `listTransactions(string $access_token, DateTime $start_date, DateTime $end_date, array $options = []): object`

Example:
```php
$holdings = $plaid->investments->listHoldings($access_token);
```
### Tokens

Resource: `tokens`

Use named arguments for [Link token creation](https://plaid.com/docs/api/link/#linktokencreate) to skip unused options. Existing positional calls still work. See [Tokens::create](src/Resources/Tokens.php) for the full parameter list.

```php
use ChkltLabs\Plaid\Entities\User;

$token = $plaid->tokens->create(
	client_name: $clientName,
	language: "en",
	country_codes: ["US", "CA"],
	user: new User($userId),
	products: ["transactions"],
	enable_multi_item_link: false,
);

$details = $plaid->tokens->get($token->link_token);
```

An explicit `false` is sent to Plaid. Omit the argument or pass `null` to leave it out. Empty product lists remain omitted for update mode.

### Liabilities

Resource: `liabilities`

Reference: https://plaid.com/docs/api/products/#liabilities

Methods:

* `list(string $access_token, array $options = []): object`

Example:
```php
$liabilities = $plaid->liabilities->list($access_token);
```

### Items

Resource: `items`

Reference: https://plaid.com/docs/api/items/

Methods:

* `get(string $access_token): object`
* `remove(string $access_token): object`
* `getIncome(string $access_token): object`
* `createPublicToken(string $access_token): object`
* `exchangeToken(string $public_token): object`
* `rotateAccessToken(string $access_token): object`

```php
$item = $plaid->items->get($access_token);
```

### Webhooks

Resource: `webhooks`

Reference: https://plaid.com/docs/api/webhooks/

Methods:

* `getVerificationKey(string $key_id): object`
* `update(string $access_token, string $webhook): object`

Example:
```php
$verification_key = $plaid->webhooks->getVerificationKey($key_id);
```

### Transactions

Resource: `transactions`

Reference: https://plaid.com/docs/api/products/#transactions

Methods:

* `list(string $access_token, DateTime $start_date, DateTime $end_date, array $options = []): object`
* `refresh(string $access_token): object`
* `sync(string $access_token, ?string $cursor = null, ?int $count = null, array $options = []): object`
* `recurring(string $access_token, array $account_ids, array $options = []): object`

Example:
```php
$transactions = $plaid->transactions->list($access_token, $start_date, $end_date);
```

### Reports

Resource: `reports`

Reference: https://plaid.com/docs/assets/

Methods:

* `createAssetReport(array $access_tokens, int $days_requested, array $options = []): object`
* `refreshAssetReport(string $asset_report_token, int $days_requested, array $options = []): object`
* `filterAssetReport(string $asset_report_token, array $exclude_accounts): object`
* `getAssetReport(string $asset_report_token, bool $include_insights = false): object`
* `getAssetReportPdf(string $asset_report_token): ResponseInterface` **Note:** Because this endpoint returns PDF content in the repsponse body, this method returns an instance of a PSR-7 `ResponseInterface`. You may leverage the `Response` object to stream the PDF back to the requesting client and access response headers
* `removeAssetReport(string $asset_report_token): object`
* `createAssetReportAuditCopy(string $asset_report_token, string $auditor_id): object`
* `removeAssetReportAuditCopy(string $audit_copy_token): object`


### Payment Initiation (UK only)

Resource: `payments`

Reference: https://plaid.com/docs/#payment-initiation

Methods:

* `createRecipient(string $name, string $iban, RecipientAddress $address): object`
* `getRecipient(string $recipient_id): object`
* `listRecipients(): object`
* `create(string $recipient_id, string $reference, float $amount, string $currency, PaymentSchedule $payment_schedule = null): object`
* `createToken(string $payment_id): object`
* `get(string $payment_id): object`
* `list(array $options = []): object`

Example:
```php
$plaid->payments->createRecipient($name, $iban, $address);
```

### Processors

Resource: `processors`

Reference: https://plaid.com/docs/api/processors

Methods:

* `createToken(string $access_token, string $account_id, string $processor): object`
* `getAuth(string $processor_token): object`
* `getBalance(string $processor_token): object`
* `getIdentity(string $processor_token): object`
* `createStripeToken(string $access_token, string $account_id): object` [[?]](https://plaid.com/docs/stripe)
* `createDwollaToken(string $access_token, string $account_id): object` [[?]](https://plaid.com/docs/dwolla)

### Sandbox

Resource: `sandbox`

Reference: https://plaid.com/docs/api/sandbox/

Methods:
* `createPublicToken(string $institution_id, array $initial_products, array $options = []): object`
* `resetLogin(string $access_token): object`
* `setVerificationStatus(string $access_token, string $account_id, string $verification_status): object`
* `fireWebhook(string $access_token, string $webhook_code = "DEFAULT_UPDATE"): object`
* `simulateBankTransfer(string $bank_transfer_id, string $event_type, ?string $ach_return_code = null, ?string $failure_description = null): object`

Example:
```php
$response = $plaid->sandbox->fireWebhook($access_token);
```

## Entities

### User

The `ChkltLabs\Plaid\Entities\User` entity is used to represent your end user when creating a new link token.

Example:

```php
$token_user = new User(
	string $id,
	?string $name = null,
	?string $phone_number = null,
	?string $phone_number_verified_time = null,
	?string $email_address = null,
	?string $ssn = null,
	?string $date_of_birth = null
)
```

### RecipientAddress

The `ChkltLabs\Plaid\Entities\RecipientAddress` entity is used to represent an address object for the recipient of a payment request.

Example:

```php
$address = new ChkltLabs\Plaid\Entities\RecipientAddress("123 Elm St.", "Apt 1", "Anytown", "ABC 123", "GB");
```

### PaymentSchedule

Example:

The `ChkltLabs\Plaid\Entities\PaymnentSchedule` entity is used when creating a new payment that will be a recurring charge.
See `createPayment` method for more information.

```php
$payment_schedule = new ChkltLabs\Plaid\Entities\PaymnentSchedule(
    PaymentSchedule::INTERVAL_MONTHLY,
    15,
    new DateTime("2020-10-01")
);
```

## Errors

Non-2xx responses raise `PlaidRequestException`. Its code is the HTTP status. `getResponse()` returns the decoded error object when available. Use [Plaid error codes](https://plaid.com/docs/errors/) to decide how the application should respond. Display messages can change.

The SDK sends [client credentials](https://plaid.com/docs/api/#api-access) in JSON bodies. Disable body capture in HTTP middleware and tracing tools. Requests and responses can also contain access tokens and personal data. Avoid logging raw exceptions, traces, messages, or payloads.

```php
try {
	$item = $plaid->items->get($accessToken);
} catch (\ChkltLabs\Plaid\PlaidRequestException $e) {
	$logger->warning("Plaid request failed", $e->getLogContext());
	// Dispatch to your application's error handler.
	$handlePlaidError($e->getResponse()?->error_code, $e->getCode());
}
```

`getLogContext()` includes the HTTP status and, when present and well formed, `error_type`, `error_code`, and `request_id`. Transport exceptions may retain the entire request and should be handled separately.

### JSON response validation

Malformed JSON raises `UnexpectedValueException`. The default behavior casts valid JSON to an object, so a top-level `null` becomes an empty object. To reject `null`, arrays, and scalars on successful JSON responses, enable strict validation when constructing the client.

```php
$plaid = new \ChkltLabs\Plaid\Plaid($clientId, $secret, "sandbox", strictResponses: true);
```

Strict validation accepts an empty JSON object and leaves raw PDF responses unchanged.
