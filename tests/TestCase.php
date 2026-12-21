<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Plaid;
use Nimbly\Capsule\Response;
use Nimbly\Shuttle\Handler\MockHandler;
use Nimbly\Shuttle\Shuttle;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;
use Psr\Http\Message\RequestInterface;

abstract class TestCase extends PHPUnitTestCase
{
	protected function getPlaidClient(Environment $environment = Environment::Production): Plaid
	{
		return $this->withResponses([function (RequestInterface $request) {
			$path = $request->getUri()->getPath();
			$params = \json_decode((string) $request->getBody(), false, flags: JSON_THROW_ON_ERROR);
			$this->assertObjectNotHasProperty('client_id', $params);
			$this->assertObjectNotHasProperty('secret', $params);
			if ($path === '/categories/get') {
				$this->assertFalse($request->hasHeader('PLAID-CLIENT-ID'));
				$this->assertFalse($request->hasHeader('PLAID-SECRET'));
				$this->assertSame('{}', (string) $request->getBody());
			} else {
				$this->assertSame(['client_id'], $request->getHeader('PLAID-CLIENT-ID'));
				$this->assertSame(['secret'], $request->getHeader('PLAID-SECRET'));
			}

			$fields = match ($path) {
				'/link/token/create' => ['link_token' => 'link-test', 'expiration' => '2025-01-01T00:00:00Z'],
				'/item/public_token/exchange' => ['access_token' => 'access-test', 'item_id' => 'item-test'],
				'/transactions/sync' => [
					'accounts' => [], 'transactions_update_status' => 'NOT_READY',
					'added' => [], 'modified' => [], 'removed' => [], 'has_more' => false, 'next_cursor' => 'next',
				],
				default => [],
			};

			return new Response(200, \json_encode($fields + [
				'request_id' => 'request-test',
				'authenticated' => $request->hasHeader('PLAID-SECRET'),
				'method' => $request->getMethod(),
				'version' => $request->getHeaderLine('Plaid-Version'),
				'content' => $request->getHeaderLine('Content-Type'),
				'scheme' => $request->getUri()->getScheme(),
				'host' => $request->getUri()->getHost(),
				'path' => $path,
				'params' => $params,
			], JSON_THROW_ON_ERROR));
		}], $environment);
	}

	protected function withResponses(array $responses, Environment $environment = Environment::Sandbox): Plaid
	{
		return new Plaid('client_id', 'secret', $environment, new Shuttle(handler: new MockHandler($responses)));
	}
}
