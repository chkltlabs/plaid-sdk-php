<?php

namespace ChkltLabs\Plaid\Testing;

/** Synthetic values for offline SDK tests. */
final class Fixtures
{
	public static function syncPage(
		string $cursor,
		bool $hasMore = false,
		array $added = [],
		array $modified = [],
		array $removed = [],
		array $accounts = [],
		string $status = 'HISTORICAL_UPDATE_COMPLETE',
	): array {
		return [
			'added' => $added, 'modified' => $modified, 'removed' => $removed, 'accounts' => $accounts,
			'next_cursor' => $cursor, 'has_more' => $hasMore, 'transactions_update_status' => $status,
			'request_id' => 'fake-request',
		];
	}

	public static function syncWebhook(string $itemId = 'fake-item'): array
	{
		return [
			'webhook_type' => 'TRANSACTIONS', 'webhook_code' => 'SYNC_UPDATES_AVAILABLE',
			'item_id' => $itemId, 'environment' => 'sandbox',
			'initial_update_complete' => true, 'historical_update_complete' => false,
		];
	}

	public static function item(?string $errorCode = null): array
	{
		return [
			'item' => [
				'item_id' => 'fake-item', 'available_products' => ['transactions'], 'products' => [],
				'billed_products' => [], 'consent_expiration_time' => null, 'webhook' => null,
				'update_type' => 'background',
				'error' => $errorCode === null ? null : [
					'error_type' => 'ITEM_ERROR', 'error_code' => $errorCode,
					'error_message' => 'Synthetic error', 'display_message' => null,
				],
			],
			'status' => null, 'request_id' => 'fake-request',
		];
	}
}
