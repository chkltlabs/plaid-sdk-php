<?php

namespace ChkltLabs\Plaid\Exceptions;

use ChkltLabs\Plaid\PlaidException;

final class WebhookVerificationException extends PlaidException
{
	public function __construct()
	{
		parent::__construct('Plaid webhook verification failed.', 'webhook/verify');
	}
}
