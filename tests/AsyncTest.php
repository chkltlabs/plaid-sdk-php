<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Exceptions\ApiException;
use ChkltLabs\Plaid\Exceptions\TransportException;
use ChkltLabs\Plaid\Plaid;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\Promise;
use GuzzleHttp\Promise\RejectedPromise;
use GuzzleHttp\Promise\Utils;
use GuzzleHttp\Psr7\Response;

/** @covers ChkltLabs\Plaid\AsyncClient */
final class AsyncTest extends TestCase
{
	public function test_bounded_pool_keeps_order_and_isolates_errors(): void
	{
		$pending = [];
		$http = new Client(['handler' => function ($request, $options) use (&$pending) {
			$this->assertFalse($options['allow_redirects']);
			$this->assertFalse($options['http_errors']);
			$this->assertSame('secret', $request->getHeaderLine('PLAID-SECRET'));
			return $pending[] = new Promise();
		}]);
		$async = (new Plaid('id', 'secret', Environment::Sandbox, $http))->async();
		$job = fn(Plaid $client) => $client->items->get('a');
		$pool = $async->concurrent(['one' => $job, 'two' => $job, 'three' => $job], 2);
		$this->assertCount(2, $pending);
		$pending[1]->resolve(new Response(429, [], '{"request_id":"r"}'));
		Utils::queue()->run();
		$this->assertCount(3, $pending);
		$pending[0]->resolve(new Response(200, [], '{"n":1}'));
		$pending[2]->resolve(new Response(200, [], '{"n":3}'));
		$data = $pool->wait();
		$this->assertSame(['one', 'two', 'three'], array_keys($data));
		$this->assertSame(1, $data['one']['value']->n);
		$this->assertInstanceOf(ApiException::class, $data['two']['error']);
		$this->assertSame(3, $data['three']['value']->n);
	}

	public function test_transport_failure_has_no_request_or_cause(): void
	{
		$http = new Client(['handler' => fn() => new RejectedPromise(new \RuntimeException('private'))]);
		$async = $this->getPlaidClient()->async($http);
		try {
			$async->request(fn(Plaid $p) => $p->items->get('t'))->wait();
			$this->fail();
		} catch (TransportException $error) {
			$this->assertNull($error->getPrevious());
			$this->assertStringNotContainsString('private', $error->getMessage());
		}
	}

	public function test_cannot_bypass_custom_transport(): void
	{
		$this->expectException(\LogicException::class);
		$this->getPlaidClient()->async();
	}

	public function test_async_oauth_shares_cold_grant(): void
	{
		$pending = [];
		$http = new Client(['handler' => function ($request) use (&$pending) {
			if ($request->getUri()->getPath() === '/oauth/token') {
				return $pending[] = new Promise();
			}
			$this->assertSame('Bearer granted', $request->getHeaderLine('Authorization'));
			return new \GuzzleHttp\Promise\FulfilledPromise(new Response(200, [], '{"request_id":"r"}'));
		}]);
		$session = (new Plaid('id', 'secret', Environment::Sandbox, $http))->oauth->clientCredentials(['item:read']);
		$job = fn(Plaid $client) => $client->items->get('a');
		$pool = $session->client()->async()->concurrent([$job, $job]);
		$this->assertCount(1, $pending);
		$pending[0]->resolve(new Response(200, [], '{"access_token":"granted","refresh_token":"next","token_type":"Bearer","expires_in":3600,"request_id":"r"}'));
		$this->assertSame('r', $pool->wait()[1]['value']->request_id);
	}

	public function test_multiple_awaits_in_one_workflow(): void
	{
		$http = new Client(['handler' => new \GuzzleHttp\Handler\MockHandler([
			new Response(200, [], '{"id":1}'), new Response(200, [], '{"id":2}'),
		])]);
		$async = $this->getPlaidClient()->async($http);
		$this->assertSame(3, $async->request(fn(Plaid $p) => $p->items->get('t')->id + $p->items->get('u')->id)->wait());
	}
}
