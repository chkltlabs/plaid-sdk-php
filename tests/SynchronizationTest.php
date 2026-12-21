<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Exceptions\ApiException;
use ChkltLabs\Plaid\Exceptions\PaginationException;
use ChkltLabs\Plaid\Generated\PaginationMap;
use Nimbly\Capsule\Response;

/**
 * @covers ChkltLabs\Plaid\Resources\Transactions
 * @covers ChkltLabs\Plaid\Pagination
 */
final class SynchronizationTest extends TestCase
{
	private function page(string $cursor, bool $more = true): Response
	{
		return new Response(200, json_encode([
			'added' => [['transaction_id' => $cursor]], 'modified' => [], 'removed' => [],
			'accounts' => [['account_id' => 'a']], 'transactions_update_status' => 'HISTORICAL_UPDATE_COMPLETE',
			'next_cursor' => $cursor, 'has_more' => $more, 'request_id' => 'r',
		]));
	}

	public function test_restarts_from_original_cursor_and_discards_failed_attempt(): void
	{
		$api = $this->withResponses([
			$this->page('discard'),
			new Response(400, '{"error_code":"TRANSACTIONS_SYNC_MUTATION_DURING_PAGINATION"}'),
			function ($request) {
				$body = json_decode((string) $request->getBody());
				$this->assertSame('saved', $body->cursor);
				$this->assertSame('a', $body->options->account_id);
				$this->assertFalse($body->options->include_original_description);
				return $this->page('first');
			},
			$this->page('final', false),
		]);
		$result = $api->transactions->syncAll('token', 'saved', 100, ['account_id' => 'a', 'include_original_description' => false]);
		$this->assertSame(['first', 'final'], array_column($result->added, 'transaction_id'));
		$this->assertSame('final', $result->nextCursor);
		$this->assertSame(2, $result->pages);
		$this->assertCount(1, $result->accounts);
		$this->assertTrue($result->initialUpdateComplete());
		$this->assertTrue($result->historicalUpdateComplete());
	}

	public function test_mutation_limit(): void
	{
		$this->expectException(ApiException::class);
		$this->withResponses([new Response(400, '{"error_code":"TRANSACTIONS_SYNC_MUTATION_DURING_PAGINATION"}')])
			->transactions->syncAll('token', maxRestarts: 0);
	}

	public function test_change_limit(): void
	{
		$this->expectException(PaginationException::class);
		$this->withResponses([$this->page('a'), $this->page('b', false)])->transactions->syncAll('token', maxChanges: 1);
	}

	public function test_cursor_loop(): void
	{
		$this->expectException(PaginationException::class);
		$this->withResponses([$this->page('a'), $this->page('a')])->transactions->syncAll('token');
	}

	public function test_streaming_and_page_limit(): void
	{
		$pages = $this->withResponses([$this->page('a')])->transactions->syncPages('token', maxPages: 1);
		$this->assertSame('a', $pages->current()->next_cursor);
		$this->expectException(PaginationException::class);
		$pages->next();
	}

	public function test_offset_uses_actual_row_count(): void
	{
		$page = '{"transactions":[{}],"accounts":[],"item":{},"total_transactions":2,"request_id":"r"}';
		$api = $this->withResponses([new Response(200, $page), function ($request) use ($page) {
			$this->assertSame(1, json_decode((string) $request->getBody())->options->offset);
			return new Response(200, $page);
		}]);
		$day = new \DateTimeImmutable();
		$this->assertCount(2, iterator_to_array($api->transactions->iterate('token', $day, $day)));
	}

	public function test_cursor_and_event_id(): void
	{
		$this->assertCount(42, PaginationMap::OPERATIONS);
		$api = $this->withResponses([
			new Response(200, '{"payments":[{}],"next_cursor":"page2","request_id":"r"}'),
			new Response(200, '{"payments":[{}],"next_cursor":null,"request_id":"r"}'),
			new Response(200, '{"transfer_events":[{"event_id":42}],"has_more":true,"request_id":"r"}'),
			function ($request) {
				$this->assertSame(42, json_decode((string) $request->getBody())->after_id);
				return new Response(200, '{"transfer_events":[],"has_more":false,"request_id":"r"}');
			},
		]);
		$this->assertCount(2, iterator_to_array($api->payments->iterate()));
		$this->assertCount(1, iterator_to_array($api->pagination->iterate('transferEventSync')));
	}
}
