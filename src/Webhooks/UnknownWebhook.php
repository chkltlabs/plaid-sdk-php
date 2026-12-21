<?php

namespace ChkltLabs\Plaid\Webhooks;

/** A previously unseen type or code. Inspect raw() for additional fields. */
final readonly class UnknownWebhook extends Webhook
{
	protected const FIELDS = ['webhook_type' => 'string', 'webhook_code' => 'string'];
	protected const REQUIRED = ['webhook_type', 'webhook_code'];
}
