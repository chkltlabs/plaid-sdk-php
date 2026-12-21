<?php

namespace ChkltLabs\Plaid\Resources;

use ChkltLabs\Plaid\Requests\LinkTokenRequest;
use ChkltLabs\Plaid\Responses\LinkTokenResponse;

final readonly class Tokens extends AbstractResource
{
	public function create(#[\SensitiveParameter] LinkTokenRequest $request): LinkTokenResponse
	{
		return new LinkTokenResponse(...$this->api->postWithStatus('link/token/create', $request->toArray()));
	}

	public function get(#[\SensitiveParameter] string $link_token): object
	{
		return $this->api->post('link/token/get', ['link_token' => $link_token]);
	}
}
