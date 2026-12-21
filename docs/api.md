# Using the generated Plaid API

Find a path in the [operation index](operations.md). Each row links to the model definitions and lists the method to call on `$plaid->api`. Methods use Plaid’s OpenAPI operation IDs, including capitalization. The [client setup](../README.md#create-a-link-token) works for both this interface and the existing resource shortcuts.

## Choose a request style

Use a named factory for IDE completion. Use Plaid’s field names, including underscores. The factory puts required fields first, so prefer named arguments when upgrading between releases.

```php
use ChkltLabs\Plaid\Generated\Model\TransactionsSyncRequest;
use ChkltLabs\Plaid\Generated\Model\TransactionsSyncRequestOptions;

$request = TransactionsSyncRequest::create(
    access_token: $accessToken,
    count: 100,
    options: TransactionsSyncRequestOptions::create(
        include_original_description: false,
        personal_finance_category_version: 'v2',
    ),
);

$page = $plaid->api->transactionsSync($request);
foreach ($page->added as $transaction) {
    $id = $transaction->transaction_id;
}
```

The same method accepts an associative array. The SDK converts known object fields to JSON objects, including empty options. It preserves empty lists, false, zero, and additional fields. Use `new stdClass()` for a new, unknown field that needs an empty object.

```php
$page = $plaid->api->transactionsSync([
    'access_token' => $accessToken,
    'count' => 100,
    'options' => [
        'include_original_description' => false,
        'personal_finance_category_version' => 'v2',
    ],
]);
```

- Factories omit optional arguments set to `null`. For an explicit JSON null on a nullable field, use an array or `ModelName::fromArray()`.
- Build payloads from trusted server-side values. The client supplies credentials in headers and rejects body credential overrides. It uses client ID and secret authentication. It does not negotiate OAuth grants automatically.
- The SDK checks required keys, known scalar types, lists and nested object structure. String enum values remain open for future additions. Enable [additional request validation](developer-tools.md#validate-before-sending) for formats and ranges. Plaid still determines eligibility and conditional rules. PHP itself enforces native method signatures. See [SDK exceptions](migration-to-3.0.md#handle-errors).
- JSON methods return generated models with read-only field access. Top-level fields are checked on receipt. Reading nested fields constructs and checks those models on demand. A malformed nested result can raise `InvalidResponseException` during iteration. Use `raw()` for the underlying field names and additional data. Treat that data as sensitive.
- PDF, ZIP and bodyless successes return the PSR-7 response with its stream untouched. For example, `$plaid->api->statementsDownload(['access_token' => $accessToken, 'statement_id' => $statementId])->getBody()` returns the statement stream.
- For GET and PUT operations, path and query arguments are separate from the body. For example, `$plaid->api->fdxConsentsList(customerId: $customerId, status: 'ACTIVE')` encodes the query. Use the [method signatures](../src/Generated/Api.php) for operation-specific headers.

## Scope of support

The pinned [Plaid specification](https://github.com/plaid/plaid-openapi/blob/92608f27be925d4ca7e22544db7a91348cb2732d/2020-09-14.yml) defines 348 POST, five GET and one PUT operation. All 280 non-hidden, non-deprecated operations are represented, including Transactions Enrich, Signal, Identity Match, Statements and Transfer. The index also flags 49 deprecated and 26 hidden operations, with one overlap. Avoid those for new integrations. Plaid controls availability, access approvals and retirement dates. Ten path entries have no HTTP operation and provide no callable contract.

The SDK covers the published request and success schemas. A method’s presence cannot establish that the account, institution, region or environment supports the operation. [Plaid’s product documentation](https://plaid.com/docs/api/) describes the requirements.

## Maintain the snapshot

Consumers need only Composer and PHP. Maintainers use Ruby 3.1+ and the project’s Composer development dependencies. The [generator](../tools/openapi/generate.rb) pins both the commit and SHA-256 digest. It does not load the spec at runtime.

```bash
ruby tools/openapi/generate.rb --check
ruby tools/openapi/generate.rb --upstream
```

The first command compares the generated tree and index byte for byte, then runs the [contract checks](../tools/openapi/verify.php). The checks build synthetic examples with optional fields, exercise each HTTP method against an in-memory client, read the published JSON success examples and check the resource fixtures. Combining all fields tests serialization, even where Plaid requires mutually exclusive options. Supply the pinned YAML file as the final argument for an offline check.

The weekly workflow compares upstream with the digest. A changed file triggers review, including documentation-only changes. Inspect the upstream diff, update the revision and digest, run `ruby tools/openapi/generate.rb`, and review the resulting method, field and deprecation changes. Remove obsolete generated files reported by the script after checking for breaking changes. Re-run both checks and the PHP suite before publishing.

## Test against Sandbox

Set `PLAID_SANDBOX_CLIENT_ID` and `PLAID_SANDBOX_SECRET` through your secret manager. Run the following in a trusted checkout.

```bash
PLAID_RUN_SANDBOX=1 vendor/bin/phpunit tests/SandboxIntegrationTest.php --fail-on-skipped
```

This opt-in test always targets Sandbox. It creates a Link token and a synthetic public token, exchanges the latter, reads accounts, requests one transactions page and removes the new Item in a finally block. The test requires Transactions access. The manual GitHub workflow can run it on the default branch with secrets of the same names. Pull requests and the weekly drift check use no Plaid secrets.
