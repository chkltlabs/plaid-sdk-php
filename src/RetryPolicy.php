<?php

namespace ChkltLabs\Plaid;

use ChkltLabs\Plaid\Exceptions\ApiException;
use ChkltLabs\Plaid\Exceptions\TransportException;

final readonly class RetryPolicy
{
	// Explicit, reviewed reads. Some Plaid reads incur charges or initiate work.
	private const READS = [
		'accounts/get', 'item/get', 'institutions/get', 'institutions/get_by_id',
		'institutions/search', 'categories/get', 'transactions/get', 'transfer/list',
		'transfer/event/list', 'beta/webhook_events/list',
	];

	private function __construct(private int $maxAttempts, private int $maxElapsedMs)
	{
	}

	public static function conservative(int $maxAttempts = 3, int $maxElapsedMs = 3000): self
	{
		if ($maxAttempts < 1 || $maxAttempts > 10 || $maxElapsedMs < 1 || $maxElapsedMs > 60000) {
			throw new \InvalidArgumentException('Use 1–10 attempts and a 1–60000 ms retry budget.');
		}
		return new self($maxAttempts, $maxElapsedMs);
	}

	/** @internal Return milliseconds before the next attempt, or null to stop. */
	public function delay(PlaidException $error, int $attempt, float $elapsedMs): ?int
	{
		if ($attempt >= $this->maxAttempts || !\in_array($error->operation(), self::READS, true)) {
			return null;
		}
		$minimum = 0;
		if ($error instanceof ApiException) {
			if (!$error->isTransient() || $error->requiresReauthentication() || $error->isConsentRevoked()
				|| $error->isInvalidAccessToken() || $error->isPaginationMutation()) {
				return null;
			}
			$minimum = ($error->retryAfter() ?? 0) * 1000;
		} elseif (!$error instanceof TransportException) {
			return null;
		}
		$delay = \max($minimum, \random_int(1, \min(2000, 100 * (2 ** ($attempt - 1)))));
		return (float) $delay + $elapsedMs < (float) $this->maxElapsedMs ? $delay : null;
	}
}
