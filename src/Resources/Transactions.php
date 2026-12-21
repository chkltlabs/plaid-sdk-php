<?php

namespace ChkltLabs\Plaid\Resources;

use DateTime;
use ChkltLabs\Plaid\Exceptions\ApiException;
use ChkltLabs\Plaid\Exceptions\PaginationException;
use ChkltLabs\Plaid\Internal\PageGuard;
use ChkltLabs\Plaid\Responses\TransactionSyncResult;
use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\PlaidException;
use ChkltLabs\Plaid\Responses\TransactionSyncPage;

final readonly class Transactions extends AbstractResource
{
	/** @return \Generator<int, \stdClass> */
	public function iterate(
		#[\SensitiveParameter] string $accessToken,
		\DateTimeInterface $startDate,
		\DateTimeInterface $endDate,
		#[\SensitiveParameter] array $options = [],
		int $maxPages = 1000,
	): \Generator
	{
		$pagination = new \ChkltLabs\Plaid\Pagination(new \ChkltLabs\Plaid\Generated\Api($this->api));
		return $pagination->iterate('transactionsGet', [
			'access_token' => $accessToken, 'start_date' => $startDate->format('Y-m-d'),
			'end_date' => $endDate->format('Y-m-d'), 'options' => $options,
		], $maxPages);
	}

	/**
	 * Get all transactions for a particular Account.
	 *
	 * @param string $access_token
	 * @param DateTime $start_date
	 * @param DateTime $end_date
	 * @param array<string,mixed> $options
	 * @throws PlaidException
	 * @return object
	 */
	public function list(
		#[\SensitiveParameter] string $access_token,
		DateTime $start_date,
		DateTime $end_date,
		#[\SensitiveParameter] array $options = [],
	): object
	{
		$params = [
			"access_token" => $access_token,
			"start_date" => $start_date->format("Y-m-d"),
			"end_date" => $end_date->format("Y-m-d"),
			"options" => (object) $options
		];

		return $this->api->post('transactions/get', $params);
	}

	/**
	 * Refresh transactions for a particular Account.
	 *
	 * @param string $access_token
	 * @throws PlaidException
	 * @return object
	 */
	public function refresh(#[\SensitiveParameter] string $access_token): object
	{
		$params = [
			"access_token" => $access_token
		];

		return $this->api->post('transactions/refresh', $params);
	}

	/**
	 * Get transactions for a Plaid Item since the last sync.
	 *
	 * @see https://plaid.com/docs/api/products/transactions/#transactionssync
	 *
	 * @param string $access_token
	 * @param string|null $cursor The "cursor" (or page identifier) provided from the
	 *               last sync request. Do not provide cursor for the first-ever
	 *               sync request for an item.
	 * @param int|null $count Number of transactions per response (or page size)
	 * @param array<string,mixed> $options
	 * @throws PlaidException
	 * @return TransactionSyncPage
	 */
	public function sync(
		#[\SensitiveParameter] string $access_token,
		#[\SensitiveParameter] ?string $cursor = null,
		?int $count = null,
		#[\SensitiveParameter] array $options = [],
	): TransactionSyncPage
	{
		$params = [
			"access_token" => $access_token,
			"options" => (object) $options
		];

		if ($cursor !== null) {
			$params["cursor"] = $cursor;
		}

		if ($count !== null) {
			if ($count < 1 || $count > 500) {
				throw new InvalidRequestException('count', 'transactions/sync');
			}
			$params["count"] = $count;
		}

		return new TransactionSyncPage(...$this->api->postWithStatus('transactions/sync', $params));
	}

	/**
	 * Stream one attempt. Stage changes until completion and discard them on any failure.
	 * @return \Generator<int, TransactionSyncPage>
	 */
	public function syncPages(
		#[\SensitiveParameter] string $accessToken,
		#[\SensitiveParameter] ?string $cursor = null,
		?int $count = null,
		#[\SensitiveParameter] array $options = [],
		int $maxPages = 1000,
	): \Generator {
		$guard = new PageGuard('transactions/sync', $maxPages);
		do {
			$guard->visit($cursor);
			$page = $this->sync($accessToken, $cursor, $count, $options);
			yield $page;
			$cursor = $page->next_cursor;
		} while ($page->has_more);
	}

	/** Restart the whole update on a pagination mutation. Never persist an intermediate cursor. */
	public function syncAll(
		#[\SensitiveParameter] string $accessToken,
		#[\SensitiveParameter] ?string $cursor = null,
		?int $count = null,
		#[\SensitiveParameter] array $options = [],
		int $maxPages = 1000,
		int $maxRestarts = 2,
		int $maxChanges = 100000,
	): TransactionSyncResult {
		if ($maxRestarts < 0 || $maxChanges < 1) {
			throw new InvalidRequestException($maxRestarts < 0 ? 'maxRestarts' : 'maxChanges', 'transactions/sync');
		}
		for ($attempt = 0; ; ++$attempt) {
			$added = $modified = $removed = $accounts = [];
			$pages = 0;
			try {
				foreach ($this->syncPages($accessToken, $cursor, $count, $options, $maxPages) as $page) {
					++$pages;
					if (\count($added) + \count($modified) + \count($removed)
						+ \count($page->added) + \count($page->modified) + \count($page->removed) > $maxChanges) {
						throw new PaginationException('transactions/sync');
					}
					\array_push($added, ...$page->added);
					\array_push($modified, ...$page->modified);
					\array_push($removed, ...$page->removed);
					foreach ($page->accounts as $account) {
						$id = $account->account_id ?? null;
						if (\is_string($id)) {
							$accounts[$id] = $account;
						} else {
							$accounts[] = $account;
						}
					}
					if (!$page->has_more) {
						return new TransactionSyncResult(
							$added, $modified, $removed, \array_values($accounts),
							$page->next_cursor, $pages, $page->transactions_update_status,
						);
					}
				}
			} catch (ApiException $error) {
				if ($error->errorCode() !== 'TRANSACTIONS_SYNC_MUTATION_DURING_PAGINATION' || $attempt >= $maxRestarts) {
					throw $error;
				}
			}
		}
	}

	/**
	 * Get all recurring transactions (deposit and debit.)
	 *
	 * @see https://plaid.com/docs/api/products/transactions/#transactionsrecurringget
	 *
	 * @param string $access_token
	 * @param array<string> $account_ids
	 * @param array<string,mixed> $options
	 * @return object
	 */
	public function recurring(
		#[\SensitiveParameter] string $access_token,
		#[\SensitiveParameter] array $account_ids,
		#[\SensitiveParameter] array $options = [],
	): object
	{
		$params = [
			"access_token" => $access_token,
			"account_ids" => $account_ids,
			"options" => (object) $options
		];

		return $this->api->post('transactions/recurring/get', $params);
	}
}
