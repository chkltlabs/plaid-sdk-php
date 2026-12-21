<?php

namespace ChkltLabs\Plaid\Resources;

use ChkltLabs\Plaid\Exceptions\WebhookVerificationException;
use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Exceptions\InvalidWebhookException;
use ChkltLabs\Plaid\Generated\Api;
use ChkltLabs\Plaid\Generated\Model\BetaWebhookEventsListRequest;
use ChkltLabs\Plaid\Internal\PageGuard;
use ChkltLabs\Plaid\Internal\WebhookDecoder;
use ChkltLabs\Plaid\Webhooks\HistoricalDelivery;
use ChkltLabs\Plaid\PlaidException;
use ChkltLabs\Plaid\Webhooks\Webhook;
use Psr\Http\Message\RequestInterface;
use Psr\SimpleCache\CacheInterface;

final readonly class Webhooks extends AbstractResource
{
	/**
	 * @param list<string> $statuses
	 * @param list<string> $itemIds
	 * @param list<string> $types
	 * @param list<string> $codes
	 * @return \Generator<int, HistoricalDelivery>
	 */
	public function history(
		?\DateTimeInterface $since = null,
		array $statuses = [],
		#[\SensitiveParameter] array $itemIds = [],
		array $types = [],
		array $codes = [],
		int $count = 100,
		int $maxPages = 1000,
		#[\SensitiveParameter] ?string $cursor = null,
	): \Generator {
		$path = 'beta/webhook_events/list';
		$guard = new PageGuard($path, $maxPages);
		if ($count < 1 || $count > 100) {
			throw new InvalidRequestException('count', $path);
		}
		foreach (['itemIds' => $itemIds, 'types' => $types, 'codes' => $codes] as $field => $filter) {
			if (\count($filter) > ($field === 'itemIds' ? 100 : 10)) {
				throw new InvalidRequestException($field, $path);
			}
		}
		$api = new Api($this->api);
		do {
			$guard->visit($cursor);
			$page = $api->betaWebhookEventsList(BetaWebhookEventsListRequest::create(
				cursor: $cursor, start_time: $cursor === null ? $since?->format(DATE_RFC3339_EXTENDED) : null,
				count: $count, webhook_types: $types ?: null, webhook_codes: $codes ?: null,
				item_ids: $itemIds ?: null, delivery_statuses: $statuses ?: null,
			));
			foreach ($page->webhook_events as $record) {
				$event = WebhookDecoder::decode(\json_encode($record->payload, JSON_THROW_ON_ERROR), $this->api->environment());
				if ($record->webhook_message_id === '' || $event->webhook_type !== $record->webhook_type
					|| $event->webhook_code !== $record->webhook_code) {
					throw new InvalidWebhookException();
				}
				yield new HistoricalDelivery($record, $event);
			}
			$cursor = $page->next_cursor;
		} while ($page->has_more);
	}

	/** Verify the exact request bytes and the Plaid-Verification JWT. */
	public function verify(
		#[\SensitiveParameter] string $body,
		#[\SensitiveParameter] string $signature,
		#[\SensitiveParameter] ?CacheInterface $cache = null,
	): Webhook {
		return $this->api->webhookVerifier()->verify($this->api, $body, $signature, $cache);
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
