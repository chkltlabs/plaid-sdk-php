<?php

namespace ChkltLabs\Plaid\Exceptions;

use ChkltLabs\Plaid\PlaidException;

final class TransportException extends PlaidException
{
	public function __construct(string $operation)
	{
		parent::__construct('The Plaid HTTP request could not be completed.', $operation);
	}
}
