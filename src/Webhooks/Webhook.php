<?php

namespace ChkltLabs\Plaid\Webhooks;

use ChkltLabs\Plaid\Internal\SchemaModel;

/**
 * Obtain trusted events through Webhooks::verify() or verifyRequest().
 * Like other generated models, fromArray() alone does not authenticate data.
 *
 * @property-read string $webhook_type
 * @property-read string $webhook_code
 */
abstract readonly class Webhook extends SchemaModel
{
}
