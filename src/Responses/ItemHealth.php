<?php

namespace ChkltLabs\Plaid\Responses;

use ChkltLabs\Plaid\Exceptions\ApiException;
use ChkltLabs\Plaid\Internal\RedactsDebugInfo;
use ChkltLabs\Plaid\Webhooks\Webhook;

final readonly class ItemHealth
{
	use RedactsDebugInfo;

	private function __construct(
		public bool $requiresReauthentication,
		public bool $consentExpiring,
		public bool $disconnected,
		public array $availableProducts,
		public ?\DateTimeImmutable $consentExpiresAt,
		public string $recommendedAction,
	) {
	}

	public static function fromWebhook(Webhook $event): self
	{
		if ($event->webhook_type !== 'ITEM') {
			throw new \InvalidArgumentException('Expected an Item webhook.');
		}
		return self::assess($event->raw(), $event->webhook_code);
	}

	public static function fromError(ApiException $error): self
	{
		return self::assess(new \stdClass(), null, $error);
	}

	/** @internal */
	public static function assess(#[\SensitiveParameter] \stdClass $item, ?string $code = null, ?ApiException $error = null): self
	{
		if (isset($item->error) && $item->error instanceof \stdClass) {
			$error = new ApiException('item/get', 200, $item->error);
		}
		$expiry = isset($item->consent_expiration_time) ? new \DateTimeImmutable($item->consent_expiration_time) : null;
		$disconnected = $code === 'USER_PERMISSION_REVOKED' || ($error !== null && ($error->isConsentRevoked()
			|| $error->errorCode() === 'ITEM_NOT_FOUND' || $error->errorCodeReason() === 'SANDBOX_ITEM_EXPIRED'));
		$reauth = !$disconnected && ($error?->requiresReauthentication() || ($expiry !== null && $expiry->getTimestamp() <= \time()));
		$expiring = !$disconnected && (\in_array($code, ['PENDING_EXPIRATION', 'PENDING_DISCONNECT'], true)
			|| ($expiry !== null && $expiry->getTimestamp() > \time() && $expiry->getTimestamp() <= \time() + 604800));
		$action = match (true) {
			$disconnected => 'stop_sync',
			$reauth, $expiring => 'update_link',
			$error !== null && $error->isTransient() => 'retry_later',
			$error !== null => 'investigate',
			$code !== null => 'refresh_item',
			default => 'none',
		};
		return new self($reauth, $expiring, $disconnected, $item->available_products ?? [], $expiry, $action);
	}
}
