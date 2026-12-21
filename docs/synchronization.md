# Transaction sync and pagination

Call [Transactions Sync](https://plaid.com/docs/api/products/transactions/#transactionssync) when an Item is linked and again after `SYNC_UPDATES_AVAILABLE`. Serialize work for each Item and cursor scope. Start with null. An account-specific sync needs its own cursor per account from the first request.

```php
$result = $plaid->transactions->syncAll(
    accessToken: $accessToken,
    cursor: $savedCursor,
    count: 500,
    options: ['account_id' => $accountId],
    maxPages: 1000,
    maxChanges: 100000,
    maxRestarts: 2,
);
```

Commit added, modified and removed records with `$result->nextCursor` in one database transaction. Upsert by transaction ID and handle removal of pending transactions that are replaced by posted records with a new ID. The SDK leaves storage to you. The result includes accounts by latest ID, page count, `transactionsUpdateStatus`, `initialUpdateComplete()` and `historicalUpdateComplete()`. An empty first response can mean data is still loading.

A pagination mutation discards the entire partial result and restarts at the original cursor within the restart budget. Other failures propagate. Always resume from the last committed cursor. Cyclic cursors, page limits and aggregate change limits raise PaginationException. The limits bound record counts, not bytes.

## Large histories

```php
foreach ($plaid->transactions->syncPages($accessToken, $savedCursor, count: 500) as $page) {
    $staging->append($page);
}
$staging->commit($page->next_cursor);
```

This lazy iterator exposes one attempt. On **any** exception or early exit discard staged records, then retry from the original cursor as appropriate. Automatic replay here could duplicate effects. Keep using `sync()` for single pages.

## Collections

```php
foreach ($plaid->transactions->iterate($accessToken, $startDate, $endDate) as $transaction) {
    $store->upsert($transaction);
}
foreach ($plaid->pagination->iterate('transferList', ['count' => 50]) as $transfer) {
    $store->recordTransfer($transfer);
}
```

See the [generated list of operations](../src/Generated/PaginationMap.php). Pass a generated operation name and its normal request array. Use `pages()` for full models and `iterate()` for raw record objects. Shortcuts include `institutions->iterate()`, `investments->iterateTransactions()`, `payments->iterate()` and `bank_transfers->iterate()`. All iterators default to 1,000 pages. Collections without totals or continuation flags may request one final empty page. Offset-based lists can change during traversal, so apply updates idempotently.
