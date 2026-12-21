<?php

namespace ChkltLabs\Plaid\Resources;

use ChkltLabs\Plaid\PlaidException;
use ChkltLabs\Plaid\Responses\ExchangeTokenResponse;

final readonly class Items extends AbstractResource
{
	public function health(#[\SensitiveParameter] string $accessToken): \ChkltLabs\Plaid\Responses\ItemHealth
	{
		[$response, $status] = $this->api->postWithStatus('item/get', ['access_token' => $accessToken]);
		$item = $response->item ?? null;
		if (!$item instanceof \stdClass || !\is_array($item->available_products ?? null)
			|| (isset($item->error) && !$item->error instanceof \stdClass)
			|| (isset($item->consent_expiration_time) && (!\is_string($item->consent_expiration_time)
				|| \strtotime($item->consent_expiration_time) === false))) {
			throw new \ChkltLabs\Plaid\Exceptions\InvalidResponseException('item/get', $status, $response->request_id ?? null);
		}
		return \ChkltLabs\Plaid\Responses\ItemHealth::assess($item);
	}

	/**
	 * Get an Item.
	 *
	 * @param string $access_token
	 * @throws PlaidException
	 * @return object
	 */
	public function get(#[\SensitiveParameter] string $access_token): object
	{
		$params = [
			"access_token" => $access_token
		];

		return $this->api->post('item/get', $params);
	}

	/**
	 * Remove an Item.
	 *
	 * @param string $access_token
	 * @throws PlaidException
	 * @return object
	 */
	public function remove(
		#[\SensitiveParameter] string $access_token,
		#[\SensitiveParameter] ?string $reason_code = null,
		#[\SensitiveParameter] ?string $reason_note = null,
	): object
	{
		$params = [
			"access_token" => $access_token
		];

		if ($reason_code !== null) {
			$params["reason_code"] = $reason_code;
		}

		if ($reason_note !== null) {
			$params["reason_note"] = $reason_note;
		}

		return $this->api->post('item/remove', $params);
	}

	/**
	 * Create a new Item public token.
	 *
	 * @param string $access_token
	 * @throws PlaidException
	 * @return object
	 * @deprecated Deprecated by Plaid.
	 */
	public function createPublicToken(#[\SensitiveParameter] string $access_token): object
	{
		$params = [
			"access_token" => $access_token
		];

		return $this->api->post('item/public_token/create', $params);
	}

	/**
	 * Exchange an Item public token for an access token.
	 *
	 * @param string $public_token
	 * @throws PlaidException
	 * @return ExchangeTokenResponse
	 */
	public function exchangeToken(#[\SensitiveParameter] string $public_token): ExchangeTokenResponse
	{
		$params = [
			"public_token" => $public_token
		];

		return new ExchangeTokenResponse(...$this->api->postWithStatus('item/public_token/exchange', $params));
	}

	/**
	 * Rotate an Item's access token.
	 *
	 * @param string $access_token
	 * @throws PlaidException
	 * @return object
	 */
	public function rotateAccessToken(#[\SensitiveParameter] string $access_token): object
	{
		$params = [
			"access_token" => $access_token
		];

		return $this->api->post('item/access_token/invalidate', $params);
	}
}
