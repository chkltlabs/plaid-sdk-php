<?php

namespace ChkltLabs\Plaid\Resources;

use ChkltLabs\Plaid\PlaidException;

final readonly class Auth extends AbstractResource
{
	/**
	 * Get Auth request.
	 *
	 * @param string $access_token
	 * @param array<string,mixed> $options
	 * @throws PlaidException
	 * @return object
	 */
	public function get(#[\SensitiveParameter] string $access_token, #[\SensitiveParameter] array $options = []): object
	{
		$params = [
			"access_token" => $access_token,
			"options" => (object) $options
		];

		return $this->api->post('auth/get', $params);
	}
}
