<?php

namespace ChkltLabs\Plaid\Resources;

use ChkltLabs\Plaid\Internal\ApiClient;
use ChkltLabs\Plaid\Internal\PrivateState;

/** @internal Obtain resources from the Plaid client. */
abstract readonly class AbstractResource
{
	use PrivateState;

	final public function __construct(protected ApiClient $api)
	{
	}
}
