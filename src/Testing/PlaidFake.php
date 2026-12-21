<?php

namespace ChkltLabs\Plaid\Testing;

use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Internal\PrivateState;
use ChkltLabs\Plaid\Plaid;
use ChkltLabs\Plaid\RetryPolicy;
use Firebase\JWT\JWT;
use Nimbly\Capsule\Request;
use Nimbly\Capsule\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** An isolated, strict FIFO transport. Use synthetic inputs only. */
final class PlaidFake implements ClientInterface
{
	use PrivateState;

	/** @var list<array{string, ?ResponseInterface}> */
	private array $queue = [];
	/** @var list<RequestInterface> */
	private array $sent = [];

	public function client(?RetryPolicy $retryPolicy = null, bool $validateRequests = false): Plaid
	{
		return new Plaid('fake-id', 'fake-secret', Environment::Sandbox, $this,
			retryPolicy: $retryPolicy, validateRequests: $validateRequests);
	}

	public function respond(string $path, #[\SensitiveParameter] array|ResponseInterface $body, int $status = 200): self
	{
		$response = $body instanceof ResponseInterface ? $body : new Response($status, \json_encode((object) $body, JSON_THROW_ON_ERROR));
		$this->queue[] = [\ltrim($path, '/'), $response];
		return $this;
	}

	public function error(string $path, string $code, int $status = 400, string $type = 'ITEM_ERROR', ?string $reason = null): self
	{
		return $this->respond($path, [
			'error_code' => $code, 'error_type' => $type, 'error_code_reason' => $reason, 'request_id' => 'fake-error',
		], $status);
	}

	public function timeout(string $path): self
	{
		$this->queue[] = [\ltrim($path, '/'), null];
		return $this;
	}

	public function syncPage(string $cursor, bool $hasMore = false, array $added = [], array $modified = [], array $removed = []): self
	{
		return $this->respond('transactions/sync', Fixtures::syncPage($cursor, $hasMore, $added, $modified, $removed));
	}

	public function mutation(): self
	{
		return $this->error('transactions/sync', 'TRANSACTIONS_SYNC_MUTATION_DURING_PAGINATION', 400, 'TRANSACTIONS_ERROR');
	}

	/** Return a signed PSR-7 delivery and queue its matching public key. */
	public function signedWebhook(#[\SensitiveParameter] array $payload): RequestInterface
	{
		if (!\class_exists(JWT::class) || !\extension_loaded('openssl')) {
			throw new \LogicException('Signed fixtures require firebase/php-jwt ^7.3.1 and OpenSSL.');
		}
		$key = \openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
		if ($key === false) {
			throw new \RuntimeException('Cannot generate test key.');
		}
		$ec = \openssl_pkey_get_details($key)['ec'] ?? throw new \RuntimeException('Cannot read public key.');
		$kid = 'fixture-' . \bin2hex(\random_bytes(12));
		$body = \json_encode((object) $payload, JSON_THROW_ON_ERROR);
		$jwt = JWT::encode(['iat' => \time(), 'request_body_sha256' => \hash('sha256', $body)], $key, 'ES256', $kid);
		$this->respond('webhook_verification_key/get', ['key' => [
			'kid' => $kid, 'alg' => 'ES256', 'crv' => 'P-256', 'kty' => 'EC', 'use' => 'sig',
			'x' => JWT::urlsafeB64Encode(\str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)),
			'y' => JWT::urlsafeB64Encode(\str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)),
			'expired_at' => null, 'created_at' => \time(),
		], 'request_id' => 'fake-request']);
		return new Request('POST', 'https://receiver.invalid/', $body, ['Plaid-Verification' => $jwt]);
	}

	#[\Override]
	public function sendRequest(#[\SensitiveParameter] RequestInterface $request): ResponseInterface
	{
		$this->sent[] = $request;
		$next = \array_shift($this->queue);
		if ($next === null || $request->getUri()->getPath() !== '/' . $next[0]) {
			throw new \AssertionError('Unexpected Plaid request. Check fixture order and path.');
		}
		return $next[1] ?? throw new \RuntimeException('Simulated timeout.');
	}

	/** @param null|callable(RequestInterface):bool $matches */
	public function assertSent(string $path, int $times = 1, ?callable $matches = null): void
	{
		$count = 0;
		foreach ($this->sent as $request) {
			if ($request->getUri()->getPath() === '/' . \ltrim($path, '/') && ($matches === null || $matches($request))) {
				++$count;
			}
		}
		if ($count !== $times) {
			throw new \AssertionError("Expected {$times} matching Plaid requests, observed {$count}.");
		}
	}

	public function assertComplete(): void
	{
		if ($this->queue !== []) {
			throw new \AssertionError('Unused Plaid responses remain.');
		}
	}
}
