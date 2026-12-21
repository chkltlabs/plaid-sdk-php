<?php

namespace ChkltLabs\Plaid\OAuth;

/** Use encrypted storage. The key is opaque and includes the grant and tenant. */
interface TokenStore
{
	public function load(string $key): ?Token;

	public function save(string $key, #[\SensitiveParameter] Token $token): void;

	public function delete(string $key): void;
}
