<?php

namespace ChkltLabs\Plaid\Entities;

use ChkltLabs\Plaid\Internal\RedactsDebugInfo;

class AccountHolder
{
	use RedactsDebugInfo;

	/**
	 * Legal name of account holder.
	 *
	 * @var string
	 */
	protected $legal_name;

	/**
	 * Email address of account holder.
	 *
	 * @var string|null
	 */
	protected $email;

	public function __construct(
		#[\SensitiveParameter] string $legal_name,
		#[\SensitiveParameter] ?string $email = null
	)
	{
		$this->legal_name = $legal_name;
		$this->email = $email;
	}

	public function toArray(): array
	{
		return [
			"legal_name" => $this->legal_name,
			"email_address" => $this->email
		];
	}
}
