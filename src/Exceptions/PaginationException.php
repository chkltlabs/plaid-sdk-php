<?php

namespace ChkltLabs\Plaid\Exceptions;

use ChkltLabs\Plaid\PlaidException;

final class PaginationException extends PlaidException
{
	public function __construct(string $operation)
	{
		parent::__construct('Pagination stopped at a configured limit or an invalid continuation.', $operation);
	}
}
