<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Plaid;
use ChkltLabs\Plaid\Resources\AbstractResource;
use Nimbly\Capsule\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use UnexpectedValueException;

/**
 * @covers ChkltLabs\Plaid\Plaid
 * @covers ChkltLabs\Plaid\Resources\AbstractResource
 * @covers ChkltLabs\Plaid\Resources\Items
 */
class ClientCompatibilityTest extends TestCase
{
	public function test_client_serialized_before_strict_responses_uses_legacy_defaults(): void
	{
		$client = new Plaid("test-id", "test-secret", "sandbox");
		$restored = $this->restoreLegacyObject($client, Plaid::class);
		$restored->setHttpClient($this->getPlaidClient()->getHttpClient());

		$response = $restored->items->get("access_token");
		$this->assertSame("sandbox.plaid.com", $response->host);
		$this->assertSame("test-id", $response->params->client_id);
		$this->assertSame("test-secret", $response->params->secret);
	}

	public function test_resource_serialized_before_strict_responses_accepts_json_null(): void
	{
		$client = new Plaid("test-id", "test-secret");
		$client->setHttpClient(new NullResponseClient);
		$items = $this->restoreLegacyObject($client->items, AbstractResource::class);

		$this->assertEquals(new \stdClass, $items->get("access_token"));
	}

	public function test_strict_mode_survives_serialization(): void
	{
		$client = new Plaid("test-id", "test-secret", strictResponses: true);
		$restored = \unserialize(\serialize($client));
		$restored->setHttpClient(new NullResponseClient);

		$this->expectException(UnexpectedValueException::class);
		$restored->items->get("access_token");
	}

	public function test_subclass_changes_invalidate_all_resources_before_the_next_request(): void
	{
		$client = new class("old-id", "old-secret", "sandbox") extends Plaid {
			public function change(string $field, string $value): void
			{
				$this->{$field} = $value;
			}

			public function changeHost(string $host): void
			{
				$this->plaidEnvironments[$this->environment] = $host;
			}
		};
		$client->setHttpClient($this->getPlaidClient()->getHttpClient());
		$items = $client->items;
		$accounts = $client->accounts;
		$this->assertSame($items, $client->items);

		$client->change("client_secret", "new-secret");
		$this->assertNotSame($items, $client->items);
		$this->assertNotSame($accounts, $client->accounts);

		$items = $client->items;
		$client->change("client_id", "new-id");
		$this->assertNotSame($items, $client->items);

		$items = $client->items;
		$client->change("environment", "production");
		$this->assertNotSame($items, $client->items);

		$client->changeHost("https://example.com/");
		$response = $client->items->get("access_token");
		$this->assertSame("example.com", $response->host);
		$this->assertSame("new-id", $response->params->client_id);
		$this->assertSame("new-secret", $response->params->secret);
		$this->assertSame($client->items, $client->items);
	}

	public function test_subclass_can_replace_the_transport_without_a_setter(): void
	{
		$client = new class("test-id", "test-secret") extends Plaid {
			public function replaceTransport(ClientInterface $transport): void
			{
				$this->httpClient = $transport;
			}
		};
		$client->setHttpClient(new NullResponseClient);
		$client->items;
		$client->replaceTransport($this->getPlaidClient()->getHttpClient());
		$this->assertSame("/item/get", $client->items->get("access_token")->path);
	}

	private function restoreLegacyObject(object $instance, string $scope): object
	{
		// 2.0.0 serialized these objects without a strictResponses property.
		$omitStrictResponses = \Closure::bind(function () {
			unset($this->strictResponses);
		}, $instance, $scope);
		$omitStrictResponses();

		return \unserialize(\serialize($instance));
	}
}

final class NullResponseClient implements ClientInterface
{
	public function sendRequest(RequestInterface $request): ResponseInterface
	{
		return new Response(200, "null");
	}
}
