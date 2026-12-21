<?php

namespace ChkltLabs\Plaid\Resources;

use ChkltLabs\Plaid\PlaidException;

final readonly class Sandbox extends AbstractResource
{
	/**
	 * Create a new public token.
	 *
	 * @param string $institution_id
	 * @param array $initial_products
	 * @param array $options
	 * @throws PlaidException
	 * @return object
	 */
	public function createPublicToken(
		string $institution_id,
		array $initial_products,
		#[\SensitiveParameter] array $options = [],
		#[\SensitiveParameter] ?string $user_id = null,
		#[\SensitiveParameter] ?string $user_token = null,
	): object
	{
		$params = [
			"institution_id" => $institution_id,
			"initial_products" => $initial_products,
			"options" => (object) $options
		];

		if ($user_id !== null) {
			$params["user_id"] = $user_id;
		}

		if ($user_token !== null) {
			$params["user_token"] = $user_token;
		}

		return $this->api->post('sandbox/public_token/create', $params);
	}

	/**
	 * Reset an Item's login status.
	 *
	 * @param string $access_token
	 * @throws PlaidException
	 * @return object
	 */
	public function resetLogin(#[\SensitiveParameter] string $access_token): object
	{
		$params = [
			"access_token" => $access_token
		];

		return $this->api->post('sandbox/item/reset_login', $params);
	}

	/**
	 * Set an Item's verification status.
	 *
	 * @param string $access_token
	 * @param string $account_id
	 * @param string $verification_status
	 * @throws PlaidException
	 * @return object
	 */
	public function setVerificationStatus(
		#[\SensitiveParameter] string $access_token,
		#[\SensitiveParameter] string $account_id,
		string $verification_status): object
	{
		$params = [
			"access_token" => $access_token,
			"account_id" => $account_id,
			"verification_status" => $verification_status
		];

		return $this->api->post('sandbox/item/set_verification_status', $params);
	}

	/**
	 * Fire off a webhook event for an Item.
	 *
	 * @param string $access_token
	 * @param string $webhook_code
	 * @throws PlaidException
	 * @return object
	 */
	public function fireWebhook(
		#[\SensitiveParameter] string $access_token,
		string $webhook_code = "DEFAULT_UPDATE",
		#[\SensitiveParameter] ?string $webhook_type = null,
		#[\SensitiveParameter] ?array $options = null,
	): object
	{
		$params = [
			"access_token" => $access_token,
			"webhook_code" => $webhook_code
		];

		if ($webhook_type !== null) {
			$params["webhook_type"] = $webhook_type;
		}

		if ($options !== null) {
			$params["options"] = (object) $options;
		}

		return $this->api->post('sandbox/item/fire_webhook', $params);
	}

	/**
	 * Simulate a Bank Transfer.
	 *
	 * @param string $bank_transfer_id
	 * @param string $event_type
	 * @param string|null $ach_return_code
	 * @param string|null $failure_description
	 * @throws PlaidException
	 * @return object
	 * @deprecated Deprecated by Plaid.
	 */
	public function simulateBankTransfer(
		#[\SensitiveParameter] string $bank_transfer_id,
		string $event_type,
		?string $ach_return_code = null,
		#[\SensitiveParameter] ?string $failure_description = null): object
	{
		$params = [
			"bank_transfer_id" => $bank_transfer_id,
			"event_type" => $event_type
		];

		if ($ach_return_code !== null || $failure_description !== null) {
			$params["failure_reason"] = [
				"ach_return_code" => $ach_return_code,
				"description" => $failure_description
			];
		}

		return $this->api->post('sandbox/bank_transfer/simulate', $params);
	}
}
