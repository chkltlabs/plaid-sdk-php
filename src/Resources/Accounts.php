<?php

namespace ChkltLabs\Plaid\Resources;

use ChkltLabs\Plaid\PlaidException;

final readonly class Accounts extends AbstractResource
{
	/**
	 * Get all Accounts.
	 *
	 * @param string $access_token
	 * @param array<string,mixed> $options
	 * @throws PlaidException
	 * @return object
	 */
	public function list(#[\SensitiveParameter] string $access_token, #[\SensitiveParameter] array $options = []): object
	{
		$params = [
			"access_token" => $access_token,
			"options" => (object) $options
		];

		return $this->api->post('accounts/get', $params);
	}

	/**
	 * Get Account balance.
	 *
	 * @param string $access_token
	 * @param array<string,mixed> $options
	 * @throws PlaidException
	 * @return object
	 */
	public function getBalance(
		#[\SensitiveParameter] string $access_token,
		#[\SensitiveParameter] array $options = [],
	): object
	{
		$params = [
			"access_token" => $access_token,
			"options" => (object) $options
		];

		return $this->api->post('accounts/balance/get', $params);
	}

	/**
	 * Get Account identity information.
	 *
	 * @param string $access_token
	 * @param array<string,mixed> $options
	 * @throws PlaidException
	 * @return object
	 */
	public function getIdentity(
		#[\SensitiveParameter] string $access_token,
		#[\SensitiveParameter] array $options = [],
	): object
	{
		$params = [
			"access_token" => $access_token,
			"options" => (object) $options
		];

		return $this->api->post('identity/get', $params);
	}
}
