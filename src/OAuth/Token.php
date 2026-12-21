<?php

namespace ChkltLabs\Plaid\OAuth;

use ChkltLabs\Plaid\Internal\PrivateState;

final readonly class Token
{
	use PrivateState;

	public function __construct(
		#[\SensitiveParameter] private string $accessToken,
		#[\SensitiveParameter] private string $refreshToken,
		public int $expiresAt,
	) {
		if (!\preg_match('/\A[A-Za-z0-9._~+\/-]+=*\z/', $accessToken) || $refreshToken === '') {
			throw new \InvalidArgumentException('Invalid OAuth credentials.');
		}
	}

	public function accessToken(): string
	{
		return $this->accessToken;
	}

	public function refreshToken(): string
	{
		return $this->refreshToken;
	}

	public function expiresSoon(int $leeway = 60): bool
	{
		return $this->expiresAt <= \time() + \max(0, $leeway);
	}
}
