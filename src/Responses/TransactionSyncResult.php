<?php

namespace ChkltLabs\Plaid\Responses;

use ChkltLabs\Plaid\Internal\RedactsDebugInfo;

/** A single completed update. Save the cursor with the changes. */
final readonly class TransactionSyncResult
{
	use RedactsDebugInfo;

	/**
	 * @internal
	 * @param list<\stdClass> $added
	 * @param list<\stdClass> $modified
	 * @param list<\stdClass> $removed
	 * @param list<\stdClass> $accounts
	 */
	public function __construct(
		public array $added,
		public array $modified,
		public array $removed,
		public array $accounts,
		public string $nextCursor,
		public int $pages,
		public string $transactionsUpdateStatus,
	) {
	}

	public function initialUpdateComplete(): bool
	{
		return $this->historicalUpdateComplete() || $this->transactionsUpdateStatus === 'INITIAL_UPDATE_COMPLETE';
	}

	public function historicalUpdateComplete(): bool
	{
		return $this->transactionsUpdateStatus === 'HISTORICAL_UPDATE_COMPLETE';
	}
}
