<?php

namespace ChkltLabs\Plaid\Responses;

final readonly class LinkTokenResponse extends JsonResponse
{
	public string $link_token;
	public string $expiration;
	public ?string $hosted_link_url;
	public ?string $user_id;

	/** @internal */
	public function __construct(#[\SensitiveParameter] \stdClass $payload, int $status)
	{
		parent::__construct($payload, 'link/token/create', $status);
		$this->link_token = $this->string('link_token');
		$this->expiration = $this->string('expiration');
		$this->hosted_link_url = isset($payload->hosted_link_url) ? $this->string('hosted_link_url') : null;
		$this->user_id = isset($payload->user_id) ? $this->string('user_id') : null;
	}
}
