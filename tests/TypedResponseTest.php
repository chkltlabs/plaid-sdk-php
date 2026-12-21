<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Entities\User;
use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Exceptions\InvalidResponseException;
use ChkltLabs\Plaid\Requests\LinkTokenRequest;
use Nimbly\Capsule\Response;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers ChkltLabs\Plaid\Responses\JsonResponse
 * @covers ChkltLabs\Plaid\Responses\ExchangeTokenResponse
 * @covers ChkltLabs\Plaid\Responses\LinkTokenResponse
 * @covers ChkltLabs\Plaid\Responses\TransactionSyncPage
 */
final class TypedResponseTest extends TestCase
{
	public function test_exchange_preserves_additional_fields(): void
	{
		$client = $this->withResponses([new Response(200,
			'{"access_token":"sensitive","item_id":"item","request_id":"req","new_field":"future"}'
		)]);
		$result = $client->items->exchangeToken('public');
		$this->assertSame('sensitive', $result->access_token);
		$this->assertSame('item', $result->item_id);
		$this->assertSame('req', $result->request_id);
		$this->assertSame('future', $result->raw()->new_field);
		$this->assertStringNotContainsString('sensitive', \json_encode($result->__debugInfo()));
	}

	public function test_sync_returns_one_page_including_unspecified_fields(): void
	{
		$client = $this->withResponses([new Response(200,
			'{"accounts":[],"transactions_update_status":"FUTURE","added":[{"amount":0}],"modified":[],"removed":[{"transaction_id":"id"}],
			"has_more":true,"next_cursor":"0","request_id":"req","status":"NEW_ENUM_VALUE"}'
		)]);
		$page = $client->transactions->sync('token');
		$this->assertTrue($page->has_more);
		$this->assertSame('FUTURE', $page->transactions_update_status);
		$this->assertSame([], $page->accounts);
		$this->assertSame('0', $page->next_cursor);
		$this->assertSame(0, $page->added[0]->amount);
		$this->assertSame([], $page->modified);
		$this->assertSame('id', $page->removed[0]->transaction_id);
		$this->assertSame('NEW_ENUM_VALUE', $page->raw()->status);
		$this->assertSame($page->added[0], $page->raw()->added[0]);
		$this->assertSame('0', $this->getPlaidClient()->transactions->sync('token', '0')->raw()->params->cursor);
	}

	public static function invalidResults(): array
	{
		$sync = ['accounts' => [], 'transactions_update_status' => 'NOT_READY', 'added' => [], 'removed' => [], 'modified' => [], 'has_more' => false, 'next_cursor' => 'next'];
		return [
			['link', ['link_token' => 'link']],
			['link', ['link_token' => false, 'expiration' => 'date']],
			['exchange', ['access_token' => 'token']],
			['exchange', ['access_token' => [], 'item_id' => 'id']],
			['sync', ['accounts' => [null]] + $sync],
			['sync', ['transactions_update_status' => false] + $sync],
			['sync', ['has_more' => 0] + $sync],
			['sync', ['added' => [null]] + $sync],
			['sync', ['removed' => (object) []] + $sync],
			['sync', ['next_cursor' => null] + $sync],
			['sync', []],
		];
	}

	#[DataProvider('invalidResults')]
	public function test_malformed_typed_result_preserves_request_id(string $type, array $fields): void
	{
		$client = $this->withResponses([new Response(201, \json_encode($fields + ['request_id' => 'req']))]);
		try {
			match ($type) {
				'link' => $client->tokens->create(LinkTokenRequest::forUpdate('Example', new User('id'), 'access', ['US'], 'en')),
				'exchange' => $client->items->exchangeToken('token'),
				'sync' => $client->transactions->sync('token'),
			};
			$this->fail('Expected malformed result');
		} catch (InvalidResponseException $error) {
			$this->assertSame('req', $error->requestId());
			$this->assertSame(201, $error->httpStatus());
		}
	}

	public function test_request_id_is_required(): void
	{
		$client = $this->withResponses([new Response(200, '{"access_token":"token","item_id":"item"}')]);
		$this->expectException(InvalidResponseException::class);
		$client->items->exchangeToken('token');
	}

	public function test_invalid_count_is_rejected(): void
	{
		$this->expectException(InvalidRequestException::class);
		$this->withResponses([])->transactions->sync('token', count: 501);
	}
}
