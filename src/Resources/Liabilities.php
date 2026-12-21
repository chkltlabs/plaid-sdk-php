<?php

namespace ChkltLabs\Plaid\Resources;

use ChkltLabs\Plaid\PlaidException;

final readonly class Liabilities extends AbstractResource
{
	/**
	 * Get Liabilities request.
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

		return $this->api->post('liabilities/get', $params);
	}
}
