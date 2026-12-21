<?php

namespace ChkltLabs\Plaid\Exceptions;

use ChkltLabs\Plaid\PlaidException;

final class InvalidResponseException extends PlaidException
{
	public function __construct(string $operation, int $status, #[\SensitiveParameter] mixed $requestId = null)
	{
		parent::__construct('Unexpected response from Plaid.', $operation, $status, self::identifier($requestId));
	}
}
