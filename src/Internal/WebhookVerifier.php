<?php

namespace ChkltLabs\Plaid\Internal;

use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Exceptions\ApiException;
use ChkltLabs\Plaid\Exceptions\WebhookVerificationException;
use ChkltLabs\Plaid\Webhooks\Webhook;
use Composer\InstalledVersions;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Psr\SimpleCache\CacheException;
use Psr\SimpleCache\CacheInterface;

/** @internal One bounded key cache per Plaid client. */
final class WebhookVerifier
{
	private const MAX_AGE = 300;
	private const KEY_TTL = 300;
	private const MAX_KEYS = 8;

	/** @var array<string, array{expires: int, key: array}> */
	private array $keys = [];

	public function __construct(private readonly Environment $environment, private readonly string $namespace)
	{
	}

	public function verify(
		ApiClient $client,
		#[\SensitiveParameter] string $body,
		#[\SensitiveParameter] string $signature,
		#[\SensitiveParameter] ?CacheInterface $cache,
	): Webhook {
		// Verification is opt-in. Do not silently use an unrelated application's older JWT library.
		if (!\extension_loaded('openssl') || !\class_exists(JWT::class)
			|| !InstalledVersions::isInstalled('firebase/php-jwt')
			|| \version_compare(InstalledVersions::getVersion('firebase/php-jwt') ?? '0', '7.3.1', '<')) {
			throw new \LogicException('Webhook verification requires firebase/php-jwt ^7.3.1 and ext-openssl.');
		}

		$kid = $this->keyId($signature);
		$id = \hash('sha256', $this->namespace . ':' . $kid);
		$entry = $this->cached($id, $cache);
		$key = $entry['key'] ?? $this->fetch($client, $kid);
		$this->authenticate($body, $signature, $key, $kid);
		if ($entry === null) {
			$entry = ['expires' => \time() + self::KEY_TTL, 'key' => $key];
			try {
				$cache?->set($id, $entry, self::KEY_TTL);
			} catch (CacheException) {
				// A failed cache write does not invalidate a verified signature.
			}
		}
		if (!isset($this->keys[$id]) && \count($this->keys) >= self::MAX_KEYS) {
			\array_shift($this->keys);
		}
		$this->keys[$id] = $entry;

		return WebhookDecoder::decode($body, $this->environment);
	}

	/** Read only a bounded key identifier before verifying. Never follow URLs from a JWT. */
	private function keyId(#[\SensitiveParameter] string $signature): string
	{
		if (\strlen($signature) > 8192 ||
			!\preg_match('/\A([a-zA-Z0-9_-]+)\.[a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]{86}\z/', $signature, $parts)) {
			throw new WebhookVerificationException();
		}
		try {
			$header = \json_decode(JWT::urlsafeB64Decode($parts[1]));
		} catch (\InvalidArgumentException) {
			throw new WebhookVerificationException();
		}
		if (!$header instanceof \stdClass || !\is_string($header->kid ?? null)) {
			throw new WebhookVerificationException();
		}
		$kid = $header->kid;
		if (($header->alg ?? null) !== 'ES256' || isset($header->crit)
			|| !\preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $kid)) {
			throw new WebhookVerificationException();
		}

		return $kid;
	}

	/** @return array{expires: int, key: array}|null */
	private function cached(string $id, #[\SensitiveParameter] ?CacheInterface $cache): ?array
	{
		$entry = $this->keys[$id] ?? null;
		if ($entry !== null && $entry['expires'] > \time()) {
			return $entry;
		}
		unset($this->keys[$id]);
		try {
			$entry = $cache?->get($id);
		} catch (CacheException) {
			return null;
		}
		if (!\is_array($entry) || !\is_array($entry['key'] ?? null) || !\is_int($entry['expires'] ?? null)
			|| $entry['expires'] <= \time() || $entry['expires'] > \time() + self::KEY_TTL) {
			return null;
		}

		return ['expires' => $entry['expires'], 'key' => $entry['key']];
	}

	private function fetch(ApiClient $client, string $kid): array
	{
		try {
			$key = $client->verificationClient()->post('webhook_verification_key/get', ['key_id' => $kid])->key ?? null;
		} catch (ApiException $error) {
			if (\in_array($error->httpStatus(), [400, 404], true)) {
				throw new WebhookVerificationException();
			}
			throw $error;
		}
		if (!$key instanceof \stdClass) {
			throw new WebhookVerificationException();
		}
		return (array) $key;
	}

	private function authenticate(
		#[\SensitiveParameter] string $body,
		#[\SensitiveParameter] string $signature,
		#[\SensitiveParameter] array $key,
		string $kid,
	): void {
		if (($key['kid'] ?? null) !== $kid || ($key['alg'] ?? null) !== 'ES256'
			|| ($key['kty'] ?? null) !== 'EC' || ($key['crv'] ?? null) !== 'P-256'
			|| ($key['use'] ?? null) !== 'sig' || !\array_key_exists('expired_at', $key) || $key['expired_at'] !== null) {
			throw new WebhookVerificationException();
		}

		foreach (['x', 'y'] as $coordinate) {
			$value = $key[$coordinate] ?? null;
			if (!\is_string($value) || !\preg_match('/\A[A-Za-z0-9_-]{43}\z/', $value)) {
				throw new WebhookVerificationException();
			}
		}

		try {
			$publicKey = JWK::parseKey($key);
			if ($publicKey === null) {
				throw new WebhookVerificationException();
			}
			$claims = JWT::decode($signature, $publicKey);
		} catch (\Throwable) {
			// Library exceptions can contain untrusted claims or key material.
			throw new WebhookVerificationException();
		}
		$issued = $claims->iat ?? null;
		$digest = $claims->request_body_sha256 ?? null;
		$now = \time();
		if (!\is_int($issued) || $issued > $now || $issued < $now - self::MAX_AGE ||
			!\is_string($digest) || !\hash_equals(\hash('sha256', $body), $digest)) {
			throw new WebhookVerificationException();
		}
	}
}
