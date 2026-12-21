<?php

namespace ChkltLabs\Plaid\Webhooks;

use ChkltLabs\Plaid\Generated\Model\WebhookEvent;
use ChkltLabs\Plaid\Internal\RedactsDebugInfo;

/** Retrieved over the Plaid API. This is not a signed inbound request. */
final readonly class HistoricalDelivery
{
	use RedactsDebugInfo;

	/** @internal */
	public function __construct(public WebhookEvent $delivery, public Webhook $event)
	{
	}

	public function reconcile(WebhookRouter $router, ?DeliveryStore $store = null): bool
	{
		$id = $this->delivery->webhook_message_id;
		if (($store !== null && $store->processed($id)) || !$router->dispatch($this->event)) {
			return false;
		}
		$store?->markProcessed($id);
		return true;
	}
}
