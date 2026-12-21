<?php

namespace ChkltLabs\Plaid\Resources;

use ChkltLabs\Plaid\PlaidException;
use ChkltLabs\Plaid\Responses\ExchangeTokenResponse;

final readonly class Items extends AbstractResource
{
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
	public function remove(#[\SensitiveParameter] string $access_token): object
	{
		$params = [
			"access_token" => $access_token
		];

		return $this->api->post('item/remove', $params);
	}

	/**
	 * Create a new Item public token.
	 *
	 * @param string $access_token
	 * @throws PlaidException
	 * @return object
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

	/**
	 * Get an Item's income information.
	 *
	 * @param string $access_token
	 * @throws PlaidException
	 * @return object
	 */
	public function getIncome(#[\SensitiveParameter] string $access_token): object
	{
		$params = [
			"access_token" => $access_token
		];

		return $this->api->post('income/get', $params);
	}
}
