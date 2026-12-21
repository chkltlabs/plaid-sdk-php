<?php

namespace ChkltLabs\Plaid\Resources;

use ChkltLabs\Plaid\PlaidException;

final readonly class Processors extends AbstractResource
{
	/**
	 * Create a processor token.
	 *
	 * @param string $access_token
	 * @param string $account_id
	 * @param string $processor
	 * @throws PlaidException
	 * @return object
	 */
	public function createToken(
		#[\SensitiveParameter] string $access_token,
		#[\SensitiveParameter] string $account_id,
		string $processor,
	): object
	{
		$params = [
			"access_token" => $access_token,
			"account_id" => $account_id,
			"processor" => $processor
		];

		return $this->api->post('processor/token/create', $params);
	}

	/**
	 * Get processor auth data.
	 *
	 * @param string $processor_token
	 * @throws PlaidException
	 * @return object
	 */
	public function getAuth(#[\SensitiveParameter] string $processor_token): object
	{
		$params = [
			"processor_token" => $processor_token
		];

		return $this->api->post('processor/auth/get', $params);
	}

	/**
	 * Get the balance of accounts from processor.
	 *
	 * @param string $processor_token
	 * @throws PlaidException
	 * @return object
	 */
	public function getBalance(
		#[\SensitiveParameter] string $processor_token,
		#[\SensitiveParameter] ?array $options = null,
	): object
	{
		$params = [
			"processor_token" => $processor_token
		];

		if ($options !== null) {
			$params["options"] = (object) $options;
		}

		return $this->api->post('processor/balance/get', $params);
	}

	/**
	 * Get account holder information from the processor.
	 *
	 * @param string $processor_token
	 * @throws PlaidException
	 * @return object
	 */
	public function getIdentity(#[\SensitiveParameter] string $processor_token): object
	{
		$params = [
			"processor_token" => $processor_token
		];

		return $this->api->post('processor/identity/get', $params);
	}

	/**
	 * Create Stripe token.
	 *
	 * @param string $access_token
	 * @param string $account_id
	 * @throws PlaidException
	 * @return object
	 * @deprecated Deprecated by Plaid.
	 */
	public function createStripeToken(
		#[\SensitiveParameter] string $access_token,
		#[\SensitiveParameter] string $account_id,
	): object
	{
		$params = [
			"access_token" => $access_token,
			"account_id" => $account_id
		];

		return $this->api->post('processor/stripe/bank_account_token/create', $params);
	}

	/**
	 * Create Dwolla token.
	 * @deprecated Use createToken with processor "dwolla".
	 *
	 * @param string $access_token
	 * @param string $account_id
	 * @throws PlaidException
	 * @return object
	 */
	public function createDwollaToken(
		#[\SensitiveParameter] string $access_token,
		#[\SensitiveParameter] string $account_id,
	): object
	{
		return $this->createToken($access_token, $account_id, 'dwolla');
	}
}
