<?php

namespace ChkltLabs\Plaid\Resources;

use ChkltLabs\Plaid\Exceptions\WebhookVerificationException;
use ChkltLabs\Plaid\PlaidException;
use ChkltLabs\Plaid\Webhooks\Webhook;
use Psr\Http\Message\RequestInterface;
use Psr\SimpleCache\CacheInterface;

final readonly class Webhooks extends AbstractResource
{
	/** Verify the exact request bytes and the Plaid-Verification JWT. */
	public function verify(
		#[\SensitiveParameter] string $body,
		#[\SensitiveParameter] string $signature,
		#[\SensitiveParameter] ?CacheInterface $cache = null,
	): Webhook {
		return $this->api->webhookVerifier()->verify($this, $body, $signature, $cache);
	}

	/** Verify a PSR-7 request before parsing or transforming its body. */
	public function verifyRequest(
		#[\SensitiveParameter] RequestInterface $request,
		#[\SensitiveParameter] ?CacheInterface $cache = null,
	): Webhook {
		$headers = $request->getHeader('Plaid-Verification');
		if (\count($headers) !== 1) {
			throw new WebhookVerificationException();
		}
		$stream = $request->getBody();
		try {
			$position = $stream->isSeekable() ? $stream->tell() : null;
			if ($position !== null) {
				$stream->rewind();
			}
			$body = $stream->getContents();
			if ($position !== null) {
				$stream->seek($position);
			}
		} catch (\RuntimeException) {
			throw new WebhookVerificationException();
		}
		return $this->verify($body, $headers[0], $cache);
	}

	/**
	 * Get public key corresponding to key id inside webhook request.
	 *
	 * @param string $key_id
	 * @throws PlaidException
	 * @return object
	 */
	public function getVerificationKey(string $key_id): object
	{
		$params = [
			"key_id" => $key_id,
		];

		return $this->api->post('webhook_verification_key/get', $params);
	}

	/**
	 * Update an Item webhook.
	 *
	 * @param string $access_token
	 * @param string $webhook
	 * @throws PlaidException
	 * @return object
	 */
	public function update(#[\SensitiveParameter] string $access_token, #[\SensitiveParameter] string $webhook): object
	{
		$params = [
			"access_token" => $access_token,
			"webhook" => $webhook
		];

		return $this->api->post('item/webhook/update', $params);
	}
}
