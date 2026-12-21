<?php

namespace ChkltLabs\Plaid\Responses;

final readonly class ExchangeTokenResponse extends JsonResponse
{
	public string $access_token;
	public string $item_id;

	/** @internal */
	public function __construct(#[\SensitiveParameter] \stdClass $payload, int $status)
	{
		parent::__construct($payload, 'item/public_token/exchange', $status);
		$this->access_token = $this->string('access_token');
		$this->item_id = $this->string('item_id');
	}
}
