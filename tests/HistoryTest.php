<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Exceptions\PaginationException;
use ChkltLabs\Plaid\Generated\Model\TransactionsSyncUpdatesAvailable;
use ChkltLabs\Plaid\Webhooks\DeliveryStore;
use ChkltLabs\Plaid\Webhooks\WebhookRouter;
use Nimbly\Capsule\Response;

/** @covers ChkltLabs\Plaid\Resources\Webhooks */
final class HistoryTest extends TestCase
{
	private function page(bool $more): Response
	{
		$event = json_decode(file_get_contents(__DIR__ . '/fixtures/webhooks/sync.json'));
		return new Response(200, json_encode([
			'has_more' => $more, 'next_cursor' => 'next', 'request_id' => 'r',
			'webhook_events' => [[
				'webhook_message_id' => 'id', 'payload' => $event, 'item_id' => $event->item_id,
				'webhook_type' => $event->webhook_type, 'webhook_code' => $event->webhook_code,
				'sent_time' => '2026-01-01T00:00:00Z', 'destination_url' => 'https://example.org',
				'delivery_status' => 'FAILED', 'attempt_count' => 1,
				'last_attempt_time' => null, 'last_http_status_code' => 500,
			]],
		]));
	}

	public function test_paginated_reconciliation(): void
	{
		$client = $this->withResponses([$this->page(true), function ($request) {
			$body = json_decode((string) $request->getBody());
			$this->assertObjectNotHasProperty('start_time', $body);
			$this->assertSame('next', $body->cursor);
			$this->assertSame(['FAILED'], $body->delivery_statuses);
			return $this->page(false);
		}]);
		$store = new class implements DeliveryStore {
			public array $ids = [];
			public function processed(string $messageId): bool { return isset($this->ids[$messageId]); }
			public function markProcessed(string $messageId): void { $this->ids[$messageId] = true; }
		};
		$router = new WebhookRouter();
		[$a, $b] = iterator_to_array($client->webhooks->history(new \DateTimeImmutable('-1 day'), ['FAILED']));
		$this->assertFalse($a->reconcile($router, $store));
		$router->on(TransactionsSyncUpdatesAvailable::class, fn($event) => $this->assertSame('test-item', $event->item_id));
		$this->assertTrue($a->reconcile($router, $store));
		$this->assertFalse($b->reconcile($router, $store));
	}

	public function test_cursor_loop_stops(): void
	{
		$this->expectException(PaginationException::class);
		iterator_to_array($this->withResponses([$this->page(true), $this->page(true)])->webhooks->history());
	}

	public function test_verification_transport_is_separate_only_for_bundled_client(): void
	{
		$api = new \ReflectionProperty(\ChkltLabs\Plaid\Resources\Webhooks::class, 'api');
		$custom = $api->getValue($this->getPlaidClient()->webhooks);
		$this->assertSame($custom, $custom->verificationClient());
		$bundled = $api->getValue((new \ChkltLabs\Plaid\Plaid('id', 'secret', \ChkltLabs\Plaid\Environment::Sandbox, verificationTimeout: 3))->webhooks);
		$this->assertNotSame($bundled, $bundled->verificationClient());
		$this->assertSame($bundled->verificationClient(), $bundled->verificationClient());
	}
}
