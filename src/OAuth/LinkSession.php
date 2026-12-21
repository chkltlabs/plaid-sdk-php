<?php

namespace ChkltLabs\Plaid\OAuth;

use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Internal\PrivateState;

/** A single web Link redirect. Persist the original values in the user's server-side session. */
final readonly class LinkSession
{
	use PrivateState;

	public function __construct(
		#[\SensitiveParameter] public string $linkToken,
		public string $redirectUri,
		public \DateTimeImmutable $expiration,
	) {
		self::validateRedirect($redirectUri);
	}

	/** @internal */
	public static function validateRedirect(#[\SensitiveParameter] string $uri): void
	{
		if (!\filter_var($uri, FILTER_VALIDATE_URL) || \parse_url($uri, PHP_URL_SCHEME) !== 'https'
			|| \strpbrk($uri, "?#@\\") !== false) {
			throw new InvalidRequestException('redirect_uri');
		}
	}

	/** @return array{token:string, receivedRedirectUri:string} */
	public function resume(#[\SensitiveParameter] string $receivedRedirectUri): array
	{
		[$base, $query] = \array_pad(\explode('?', $receivedRedirectUri, 2), 2, '');
		if ($base !== $this->redirectUri || $this->expiration->getTimestamp() <= \time()
			|| !\preg_match('/\Aoauth_state_id=[A-Za-z0-9._~%+-]+\z/', $query)) {
			throw new InvalidRequestException('receivedRedirectUri');
		}
		return ['token' => $this->linkToken, 'receivedRedirectUri' => $receivedRedirectUri];
	}
}
