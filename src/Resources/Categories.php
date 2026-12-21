<?php

namespace ChkltLabs\Plaid\Resources;

use ChkltLabs\Plaid\PlaidException;

final readonly class Categories extends AbstractResource
{
	/**
	 * Get all Plaid categories.
	 *
	 * @throws PlaidException
	 * @return object
	 */
	public function list(): object
	{
		return $this->api->post('categories/get');
	}
}
