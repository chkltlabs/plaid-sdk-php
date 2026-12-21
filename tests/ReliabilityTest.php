<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Exceptions\ApiException;
use ChkltLabs\Plaid\Generated\Model\ItemError;
use ChkltLabs\Plaid\Plaid;
use ChkltLabs\Plaid\RequestEvent;
use ChkltLabs\Plaid\Responses\ItemHealth;
use ChkltLabs\Plaid\RetryPolicy;
use Nimbly\Capsule\Response;
use Nimbly\Shuttle\Handler\MockHandler;
use Nimbly\Shuttle\Shuttle;

/**
 * @covers ChkltLabs\Plaid\RetryPolicy
 * @covers ChkltLabs\Plaid\Responses\ItemHealth
 * @covers ChkltLabs\Plaid\Exceptions\ApiException
 */
final class ReliabilityTest extends TestCase
{
	public function test_retry_read_and_sanitized_observer(): void
	{
		$events = [];
		$http = new Shuttle(handler: new MockHandler([
			new Response(503, '{"error_message":"sensitive"}'), new Response(200, '{"request_id":"r","data":"sensitive"}'),
		]));
		$api = new Plaid('client', 'secret', Environment::Sandbox, $http, retryPolicy: RetryPolicy::conservative(),
			observer: function (RequestEvent $event) use (&$events) {
				$events[] = $event;
				throw new \RuntimeException('logging outage');
			});
		$this->assertSame('r', $api->items->get('sensitive')->request_id);
		$this->assertCount(1, $events);
		$this->assertSame(2, $events[0]->attempts);
		$this->assertSame(200, $events[0]->statusCode);
		$this->assertSame('r', $events[0]->requestId);
		$this->assertStringNotContainsString('sensitive', json_encode($events));
	}

	public function test_retries_default_off_and_never_repeat_writes(): void
	{
		foreach (['get', 'remove', 'exchangeToken'] as $method) {
			$http = new Shuttle(handler: new MockHandler([new Response(503, '{}'), new Response(200, '{}')]));
			$client = new Plaid('id', 'secret', Environment::Sandbox, $http, retryPolicy: $method === 'get' ? null : RetryPolicy::conservative());
			try {
				$client->items->{$method}('t');
				$this->fail('Unexpected replay');
			} catch (ApiException $error) {
				$this->assertTrue($error->isTransient());
			}
		}
	}

	public function test_retry_after_and_budget(): void
	{
		$client = $this->withResponses([(new Response(429, '{}'))->withHeader('Retry-After', '120')]);
		try {
			$client->items->get('t');
			$this->fail();
		} catch (ApiException $error) {
			$this->assertSame(120, $error->retryAfter());
			$this->assertTrue($error->isRateLimited());
			$this->assertNull(RetryPolicy::conservative()->delay($error, 1, 0));
		}
		$date = new ApiException('item/get', 429, null, gmdate('D, d M Y H:i:s \G\M\T', time() + 120));
		$this->assertGreaterThan(115, $date->retryAfter());
		$this->assertNull((new ApiException('item/get', 429, null, 'tomorrow'))->retryAfter());
	}

	public function test_item_health_and_webhook(): void
	{
		$response = new Response(200, json_encode(['item' => [
			'available_products' => ['transactions'], 'error' => null,
			'consent_expiration_time' => gmdate(DATE_ATOM, time() + 86400),
		]]));
		$health = $this->withResponses([$response])->items->health('token');
		$this->assertTrue($health->consentExpiring);
		$this->assertSame('update_link', $health->recommendedAction);
		$this->assertSame(['transactions'], $health->availableProducts);
		$body = json_decode(file_get_contents(__DIR__ . '/fixtures/webhooks/item-error.json'));
		$this->assertTrue(ItemHealth::fromWebhook(ItemError::fromArray((array) $body))->requiresReauthentication);
		$body->error->error_code_reason = 'OAUTH_USER_REVOKED';
		$error = new ApiException('item/get', 400, $body->error);
		$this->assertTrue($error->isConsentRevoked());
		$this->assertFalse($error->requiresReauthentication());
		$this->assertSame('stop_sync', ItemHealth::fromError($error)->recommendedAction);
		$body->error->error_code_reason = 'unknown';
		$this->assertNull((new ApiException('item/get', 400, $body->error))->errorCodeReason());
	}
}
