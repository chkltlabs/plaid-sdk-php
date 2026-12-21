<?php

namespace ChkltLabs\Plaid\Webhooks;

/** Implement with durable storage scoped to your environment and tenant. */
interface DeliveryStore
{
	public function processed(string $messageId): bool;

	public function markProcessed(string $messageId): void;
}
