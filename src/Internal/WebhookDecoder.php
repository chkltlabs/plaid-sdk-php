<?php

namespace ChkltLabs\Plaid\Internal;

use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Exceptions\InvalidWebhookException;
use ChkltLabs\Plaid\Exceptions\WebhookVerificationException;
use ChkltLabs\Plaid\Generated\WebhookMap;
use ChkltLabs\Plaid\Webhooks\UnknownWebhook;
use ChkltLabs\Plaid\Webhooks\Webhook;

/** @internal Only decode authenticated bytes. */
final class WebhookDecoder
{
	public static function decode(#[\SensitiveParameter] string $body, Environment $environment): Webhook
	{
		$payload = \json_decode($body);
		if (!$payload instanceof \stdClass) {
			throw new InvalidWebhookException();
		}
		if (\property_exists($payload, 'environment') && $payload->environment !== $environment->value) {
			throw new WebhookVerificationException();
		}
		$type = $payload->webhook_type ?? null;
		$code = $payload->webhook_code ?? null;
		if (!\is_string($type) || !\is_string($code) || \trim($type) === '' || \trim($code) === '') {
			throw new InvalidWebhookException();
		}

		$variants = WebhookMap::EVENTS["{$type}/{$code}"] ?? [];
		$class = $variants[''] ?? UnknownWebhook::class;
		if (isset($variants['Processor'], $payload->account_id) && !isset($payload->item_id)) {
			$class = $variants['Processor'];
		} elseif (isset($variants['Fallback']) && \is_string($payload->error ?? null)) {
			$class = $variants['Fallback'];
		}

		try {
			return $class::fromArray((array) $payload);
		} catch (InvalidRequestException) {
			throw new InvalidWebhookException();
		}
	}
}
