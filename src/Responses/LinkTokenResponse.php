<?php

namespace ChkltLabs\Plaid\Responses;

final readonly class LinkTokenResponse extends JsonResponse
{
	public string $link_token;
	public string $expiration;

	/** @internal */
	public function __construct(#[\SensitiveParameter] \stdClass $payload, int $status)
	{
		parent::__construct($payload, 'link/token/create', $status);
		$this->link_token = $this->string('link_token');
		$this->expiration = $this->string('expiration');
	}
}
