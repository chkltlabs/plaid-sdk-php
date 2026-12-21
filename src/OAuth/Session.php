<?php

namespace ChkltLabs\Plaid\OAuth;

use ChkltLabs\Plaid\Exceptions\ApiException;
use ChkltLabs\Plaid\Exceptions\InvalidResponseException;
use ChkltLabs\Plaid\Generated\Api;
use ChkltLabs\Plaid\Generated\Model\OAuthIntrospectResponse;
use ChkltLabs\Plaid\Internal\ApiClient;
use ChkltLabs\Plaid\Internal\PrivateState;
use ChkltLabs\Plaid\Plaid;

final class Session
{
	use PrivateState;

	private ?Token $current;
	private ?\GuzzleHttp\Promise\PromiseInterface $pending = null;
	private bool $closed = false;
	private bool $refreshing = false;

	/** @internal */
	public function __construct(
		private readonly ApiClient $client,
		#[\SensitiveParameter] private readonly array $grant,
		private readonly ?TokenStore $store,
		private readonly string $key,
	) {
		$this->current = $store?->load($key);
	}

	/** Obtain a client limited to operations declaring OAuth support. */
	public function client(): Plaid
	{
		return $this->client->fork(session: $this);
	}

	private function ensureOpen(): void
	{
		if ($this->closed) {
			throw new \LogicException('This OAuth session is closed.');
		}
	}

	public function token(int $leeway = 60): Token
	{
		$this->ensureOpen();
		if ($this->current === null || $this->current->expiresSoon($leeway)) {
			return $this->refresh();
		}
		return $this->current;
	}

	/** @internal Share a single async token grant among concurrent operations. */
	public function bearer(ApiClient $owner, ?\ChkltLabs\Plaid\Internal\AsyncTransport $transport): string
	{
		if ($owner->grantKey('', []) !== $this->client->grantKey('', [])) {
			throw new \LogicException('OAuth session belongs to a different Plaid client or environment.');
		}
		if ($transport === null || ($this->current !== null && !$this->current->expiresSoon())) {
			return $this->token()->accessToken();
		}
		$pending = $this->pending ??= $this->client->async($transport->client)
			->request(fn(Plaid $client): Token => $this->issue($client->api));
		try {
			/** @var Token $token */
			$token = \Fiber::suspend($pending);
			return $token->accessToken();
		} finally {
			if ($this->pending === $pending) {
				$this->pending = null;
			}
		}
	}

	public function refresh(): Token
	{
		return $this->issue(new Api($this->client));
	}

	private function issue(Api $api): Token
	{
		if ($this->closed || $this->refreshing) {
			throw new \LogicException('OAuth session closed or grant already in progress.');
		}
		$this->refreshing = true;
		$grant = $this->current === null ? $this->grant : [
			'grant_type' => 'refresh_token', 'refresh_token' => $this->current->refreshToken(),
		];
		try {
			$start = \time();
			$response = $api->oauthToken($grant);
			// The HTTP request may have suspended this fiber while another request invalidated it.
			$this->ensureOpen();
			if (\strcasecmp($response->token_type, 'Bearer') !== 0 || $response->expires_in < 1) {
				throw new InvalidResponseException('oauth/token', 200, $response->request_id);
			}
			try {
				$token = new Token($response->access_token, $response->refresh_token, $start + $response->expires_in);
			} catch (\InvalidArgumentException) {
				throw new InvalidResponseException('oauth/token', 200, $response->request_id);
			}
			$this->current = $token;
			$this->store?->save($this->key, $token);
			return $token;
		} catch (ApiException $error) {
			if ($error->errorCode() === 'invalid_grant') {
				$this->invalidate();
			}
			throw $error;
		} finally {
			$this->refreshing = false;
		}
	}

	public function introspect(bool $refreshToken = false): OAuthIntrospectResponse
	{
		$token = $this->current ?? $this->token();
		$result = (new OAuth($this->client))->introspect($refreshToken ? $token->refreshToken() : $token->accessToken());
		if (!$result->active) {
			$this->invalidate();
		}
		return $result;
	}

	public function revoke(bool $refreshToken = true): void
	{
		$token = $this->current ?? throw new \LogicException('No OAuth token to revoke.');
		(new OAuth($this->client))->revoke($refreshToken ? $token->refreshToken() : $token->accessToken());
		$this->invalidate();
	}

	public function invalidate(): void
	{
		$this->closed = true;
		$this->current = null;
		$this->store?->delete($this->key);
	}
}
