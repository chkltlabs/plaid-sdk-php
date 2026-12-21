<?php

namespace ChkltLabs\Plaid\Resources;

use DateTime;
use ChkltLabs\Plaid\PlaidException;

final readonly class Investments extends AbstractResource
{
	/**
	 * Get investment holdings.
	 *
	 * @param string $access_token
	 * @param array<string,mixed> $options
	 * @throws PlaidException
	 * @return object
	 */
	public function listHoldings(
		#[\SensitiveParameter] string $access_token,
		#[\SensitiveParameter] array $options = [],
	): object
	{
		$params = [
			"access_token" => $access_token,
			"options" => (object) $options
		];

		return $this->api->post('investments/holdings/get', $params);
	}

	/**
	 * Get investment transactions.
	 *
	 * @param string $access_token
	 * @param DateTime $start_date
	 * @param DateTime $end_date
	 * @param array<string,mixed> $options
	 * @throws PlaidException
	 * @return object
	 */
	public function listTransactions(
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

		return $this->api->post('investments/transactions/get', $params);
	}
}
