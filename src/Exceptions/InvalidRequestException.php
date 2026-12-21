<?php

namespace ChkltLabs\Plaid\Exceptions;

use ChkltLabs\Plaid\PlaidException;

final class InvalidRequestException extends PlaidException
{
	public function __construct(private readonly string $fieldPath, string $operation = 'configuration')
	{
		parent::__construct("Invalid Plaid request field: {$fieldPath}", $operation);
	}

	public function fieldPath(): string
	{
		return $this->fieldPath;
	}
}
