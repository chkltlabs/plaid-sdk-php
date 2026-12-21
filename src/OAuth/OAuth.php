<?php

namespace ChkltLabs\Plaid\OAuth;

use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Generated\Api;
use ChkltLabs\Plaid\Generated\Model\OAuthIntrospectResponse;
use ChkltLabs\Plaid\Generated\Model\OAuthRevokeResponse;
use ChkltLabs\Plaid\Internal\ApiClient;
use ChkltLabs\Plaid\Internal\PrivateState;

final readonly class OAuth
{
	use PrivateState;

	private Api $api;

	/** @internal */
	public function __construct(private ApiClient $client)
	{
		$this->api = new Api($client);
	}

	public function startLink(\ChkltLabs\Plaid\Requests\LinkTokenRequest $request, string $redirectUri): LinkSession
	{
		LinkSession::validateRedirect($redirectUri);
		$tokens = new \ChkltLabs\Plaid\Resources\Tokens($this->client);
		$result = $tokens->create($request->withRedirectUri($redirectUri));
		return new LinkSession($result->link_token, $redirectUri, new \DateTimeImmutable($result->expiration));
	}

	public function clientCredentials(
		array $scopes = [],
		?string $resource = null,
		?TokenStore $store = null,
		#[\SensitiveParameter] string $tenant = '',
	): Session {
		return $this->session(['grant_type' => 'client_credentials'], $scopes, $resource, $store, $tenant);
	}

	public function exchange(
		#[\SensitiveParameter] string $subjectToken,
		string $subjectTokenType,
		string $audience,
		array $scopes = [],
		?string $resource = null,
		?TokenStore $store = null,
		#[\SensitiveParameter] string $tenant = '',
	): Session {
		if ($subjectToken === '' || $subjectTokenType === '' || $audience === '') {
			throw new InvalidRequestException('subject_token', 'oauth/token');
		}
		return $this->session([
			'grant_type' => 'urn:ietf:params:oauth:grant-type:token-exchange',
			'subject_token' => $subjectToken, 'subject_token_type' => $subjectTokenType, 'audience' => $audience,
		], $scopes, $resource, $store, $tenant);
	}

	public function refresh(
		#[\SensitiveParameter] string $refreshToken,
		?TokenStore $store = null,
		#[\SensitiveParameter] string $tenant = '',
	): Session {
		if ($refreshToken === '') {
			throw new InvalidRequestException('refresh_token', 'oauth/token');
		}
		return $this->session(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken], [], null, $store, $tenant);
	}

	private function session(#[\SensitiveParameter] array $grant, array $scopes, ?string $resource, ?TokenStore $store, #[\SensitiveParameter] string $tenant): Session
	{
		foreach ($scopes as $scope) {
			if (!\is_string($scope) || !\preg_match('/\A[!#-\[\]-~]+\z/', $scope)) {
				throw new InvalidRequestException('scope', 'oauth/token');
			}
		}
		if ($scopes !== []) {
			\sort($scopes, SORT_STRING);
			$grant['scope'] = \implode(' ', \array_unique($scopes));
		}
		if ($resource !== null) {
			$grant['resource'] = $resource;
		}
		return new Session($this->client, $grant, $store, $this->client->grantKey($tenant, $grant));
	}

	public function introspect(#[\SensitiveParameter] string $token): OAuthIntrospectResponse
	{
		return $this->api->oauthIntrospect(['token' => $token]);
	}

	public function revoke(#[\SensitiveParameter] string $token): OAuthRevokeResponse
	{
		return $this->api->oauthRevoke(['token' => $token]);
	}

	/** Payment Initiation only. */
	public function exchangeLinkCorrelationId(#[\SensitiveParameter] string $id): string
	{
		return $this->api->linkOauthCorrelationIdExchange(['link_correlation_id' => $id])->link_token;
	}
}
