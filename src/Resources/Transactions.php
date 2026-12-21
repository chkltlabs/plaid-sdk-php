<?php

namespace ChkltLabs\Plaid\Resources;

use DateTime;
use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\PlaidException;
use ChkltLabs\Plaid\Responses\TransactionSyncPage;

final readonly class Transactions extends AbstractResource
{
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
