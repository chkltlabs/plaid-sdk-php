<?php

namespace ChkltLabs\Plaid\Exceptions;

use ChkltLabs\Plaid\PlaidException;

final class InvalidWebhookException extends PlaidException
{
	public function __construct()
	{
		parent::__construct('Unexpected Plaid webhook payload.', 'webhook/decode');
	}
}
