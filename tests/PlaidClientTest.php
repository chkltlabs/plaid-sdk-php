<?php

namespace ChkltLabs\Plaid\Tests;

use Nimbly\Capsule\Factory\RequestFactory;
use Nimbly\Capsule\Factory\StreamFactory;
use Nimbly\Capsule\Request;
use Nimbly\Capsule\Response;
use Nimbly\Shuttle\Handler\MockHandler;
use Nimbly\Shuttle\Shuttle;
use ChkltLabs\Plaid\Plaid;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use ReflectionClass;
use UnexpectedValueException;

/**
 * @covers ChkltLabs\Plaid\Plaid
 * @covers ChkltLabs\Plaid\Resources\AbstractResource
 * @covers ChkltLabs\Plaid\Resources\Items
 */
class PlaidClientTest extends TestCase
{
	public function test_resources_are_reused_per_client(): void
	{
		$plaid = $this->getPlaidClient();
		$this->assertSame($plaid->items, $plaid->items);
		$this->assertSame($plaid->bank_transfers, $plaid->bank_transfers);
		$this->assertNotSame($plaid->items, $this->getPlaidClient()->items);
	}

	public function test_replacing_client_after_resource_access_routes_requests_to_new_client(): void
	{
		$plaid = $this->getPlaidClient();
		$items = $plaid->items;
		$plaid->setHttpClient(new Shuttle(handler: new MockHandler([
			new Response(200, '{"request_id":"first"}'),
			new Response(200, '{"request_id":"second"}'),
		])));

		$this->assertNotSame($items, $plaid->items);
		$this->assertSame("first", $plaid->items->get("access_token")->request_id);
		$this->assertSame("second", $plaid->items->get("access_token")->request_id);
	}

	public function test_replacing_factories_invalidates_cached_resources(): void
	{
		$plaid = $this->getPlaidClient();
		$plaid->items;
		$requestFactory = $this->createMock(RequestFactoryInterface::class);
		$requestFactory->expects($this->once())->method("createRequest")
			->with("POST", "https://production.plaid.com/item/get")
			->willReturn(new Request("POST", "https://example.com/item/get"));
		$plaid->setRequestFactory($requestFactory);
		$this->assertSame("example.com", $plaid->items->get("access_token")->host);

		$plaid = $this->getPlaidClient();
		$plaid->items;
		$streamFactory = $this->createMock(StreamFactoryInterface::class);
		$streamFactory->expects($this->once())->method("createStream")
			->willReturn(StreamFactory::createFromString('{"custom":true}'));
		$plaid->setStreamFactory($streamFactory);
		$this->assertTrue($plaid->items->get("access_token")->params->custom);
	}

	public function test_non_redirecting_client_has_explicit_timeouts(): void
	{
		$handler = Plaid::createNonRedirectingClient()->getHandler();
		$options = new \ReflectionProperty($handler, "options");
		$defaults = $options->getValue($handler);
		$this->assertFalse($defaults[CURLOPT_FOLLOWLOCATION]);
		$this->assertSame(0, $defaults[CURLOPT_MAXREDIRS]);
		$this->assertSame(5, $defaults[CURLOPT_CONNECTTIMEOUT]);
		$this->assertSame(20, $defaults[CURLOPT_TIMEOUT]);
		$this->assertTrue($defaults[CURLOPT_SSL_VERIFYPEER]);
		$this->assertSame(2, $defaults[CURLOPT_SSL_VERIFYHOST]);

		$custom = $options->getValue(Plaid::createNonRedirectingClient(3, 60)->getHandler());
		$this->assertSame(3, $custom[CURLOPT_CONNECTTIMEOUT]);
		$this->assertSame(60, $custom[CURLOPT_TIMEOUT]);
	}

	public function test_non_redirecting_client_rejects_unbounded_timeout(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		Plaid::createNonRedirectingClient(timeout: 0);
	}

	public function test_default_environment_is_production(): void
	{
		$plaid = new Plaid("client_id", "secret");

		$reflectionClass = new ReflectionClass($plaid);
		$reflectionProperty = $reflectionClass->getProperty("environment");

		$this->assertEquals("production", $reflectionProperty->getValue($plaid));
	}

	public function test_setting_invalid_environment_throws(): void
	{
		$this->expectException(UnexpectedValueException::class);
		$plaid = new Plaid("client_id", "secret", "invalid_environment");
	}

	public function test_production_host(): void
	{
		$plaidClient = $this->getPlaidClient("production");

		$response = $plaidClient->items->get("access_token");

		$this->assertEquals("https", $response->scheme);
		$this->assertEquals("production.plaid.com", $response->host);
	}

	public function test_development_host(): void
	{
		$plaidClient = $this->getPlaidClient("development");
		$response = $plaidClient->items->get("access_token");

		$this->assertEquals("https", $response->scheme);
		$this->assertEquals("development.plaid.com", $response->host);
	}

	public function test_sandbox_host(): void
	{
		$plaidClient = $this->getPlaidClient("sandbox");
		$response = $plaidClient->items->get("access_token");

		$this->assertEquals("https", $response->scheme);
		$this->assertEquals("sandbox.plaid.com", $response->host);
	}

	public function test_default_plaid_version(): void
	{
		$this->assertEquals("2020-09-14", Plaid::API_VERSION);
	}

	public function test_setting_http_client(): void
	{
		$httpClient = new Shuttle;

		$plaid = new Plaid("client_id", "secret");
		$plaid->setHttpClient($httpClient);

		$this->assertSame($httpClient, $plaid->getHttpClient());
	}

	public function test_getting_http_client_creates_default_client_if_none_set(): void
	{
		$plaid = new Plaid("client_id", "secret");

		$this->assertInstanceOf(Shuttle::class, $plaid->getHttpClient());
	}

	public function test_setting_request_factory(): void
	{
		$requestFactory = new RequestFactory;

		$plaid = new Plaid("client_id", "secret");
		$plaid->setRequestFactory($requestFactory);

		$this->assertSame($requestFactory, $plaid->getRequestFactory());
	}

	public function test_getting_request_factory_creates_default_factory_if_none_set(): void
	{
		$plaid = new Plaid("client_id", "secret");

		$this->assertInstanceOf(RequestFactory::class, $plaid->getRequestFactory());
	}

	public function test_setting_stream_factory(): void
	{
		$streamFactory = new StreamFactory;

		$plaid = new Plaid("client_id", "secret");
		$plaid->setStreamFactory($streamFactory);

		$this->assertSame($streamFactory, $plaid->getStreamFactory());
	}

	public function test_getting_stream_factory_creates_default_factory_if_none_set(): void
	{
		$plaid = new Plaid("client_id", "secret");

		$this->assertInstanceOf(StreamFactory::class, $plaid->getStreamFactory());
	}

	public function test_getting_unsupported_resource_throws_unexpected_value_exception(): void
	{
		$plaid = new Plaid("client_id", "secret");

		$this->expectException(UnexpectedValueException::class);
		$plaid->resource;
	}
}
