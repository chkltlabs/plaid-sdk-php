<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Plaid;
use Nimbly\Capsule\Factory\StreamFactory;
use Nimbly\Capsule\Request;
use Nimbly\Capsule\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * @covers ChkltLabs\Plaid\Plaid
 * @covers ChkltLabs\Plaid\Internal\ApiClient
 * @covers ChkltLabs\Plaid\Environment
 */
final class PlaidClientTest extends TestCase
{
	public function test_environment_is_explicit(): void
	{
		foreach (Environment::cases() as $environment) {
			$result = $this->getPlaidClient($environment)->items->get('token');
			$this->assertSame('https', $result->scheme);
			$this->assertSame($environment->value . '.plaid.com', $result->host);
		}
		$this->expectException(\ValueError::class);
		Environment::from('development');
	}

	public function test_clients_reuse_resources_and_isolate_credentials(): void
	{
		$http = $this->createMock(ClientInterface::class);
		$requests = [];
		$http->expects($this->exactly(3))->method('sendRequest')
			->willReturnCallback(static function (RequestInterface $request) use (&$requests) {
				$requests[] = [
					$request->getUri()->getHost(),
					$request->getHeaderLine('PLAID-CLIENT-ID'),
					$request->getHeaderLine('PLAID-SECRET'),
				];
				return new Response(200, '{}');
			});
		$a = new Plaid('id-a', 'secret-a', Environment::Sandbox, $http);
		$b = new Plaid('id-b', 'secret-b', Environment::Production, $http);
		$this->assertSame($a->items, $a->items);
		$this->assertSame($a->bank_transfers, $a->bank_transfers);
		$this->assertNotSame($a->items, $b->items);

		$a->items->get('token');
		$b->items->get('token');
		$a->accounts->list('token');

		$this->assertSame([
			['sandbox.plaid.com', 'id-a', 'secret-a'],
			['production.plaid.com', 'id-b', 'secret-b'],
			['sandbox.plaid.com', 'id-a', 'secret-a'],
		], $requests);
	}

	public function test_injected_factories_and_psr_client_are_used(): void
	{
		$factory = $this->createMock(RequestFactoryInterface::class);
		$factory->expects($this->once())->method('createRequest')
			->with('POST', 'https://sandbox.plaid.com/item/get')
			->willReturn(new Request('POST', 'https://sandbox.plaid.com/item/get'));
		$streams = $this->createMock(StreamFactoryInterface::class);
		$streams->expects($this->once())->method('createStream')
			->with('{"access_token":"token"}')->willReturn(StreamFactory::createFromString('custom'));
		$http = $this->createMock(ClientInterface::class);
		$http->expects($this->once())->method('sendRequest')
			->with($this->callback(fn($request) => (string) $request->getBody() === 'custom'))
			->willReturn(new Response(200, '{}'));

		$client = new Plaid('id', 'secret', Environment::Sandbox, $http, $factory, $streams);
		$client->items->get('token');
	}

	public function test_bundled_client_is_lazy_and_reused(): void
	{
		$client = new Plaid('id', 'secret', Environment::Sandbox);
		$api = (new \ReflectionProperty($client->items, 'api'))->getValue($client->items);
		$this->assertSame($api, (new \ReflectionProperty($client->accounts, 'api'))->getValue($client->accounts));
		$this->assertNull((new \ReflectionProperty($api, 'httpClient'))->getValue($api));

		$handler = Plaid::createNonRedirectingClient()->getHandler();
		$options = new \ReflectionProperty($handler, 'options');
		$defaults = $options->getValue($handler);
		$this->assertFalse($defaults[CURLOPT_FOLLOWLOCATION]);
		$this->assertSame(0, $defaults[CURLOPT_MAXREDIRS]);
		$this->assertSame(5, $defaults[CURLOPT_CONNECTTIMEOUT]);
		$this->assertSame(20, $defaults[CURLOPT_TIMEOUT]);
		$this->assertSame(CURLPROTO_HTTPS, $defaults[CURLOPT_PROTOCOLS]);
		$this->assertTrue($defaults[CURLOPT_SSL_VERIFYPEER]);
		$this->assertSame(2, $defaults[CURLOPT_SSL_VERIFYHOST]);

		$custom = $options->getValue(Plaid::createNonRedirectingClient(3, 60)->getHandler());
		$this->assertSame(3, $custom[CURLOPT_CONNECTTIMEOUT]);
		$this->assertSame(60, $custom[CURLOPT_TIMEOUT]);
	}

	public function test_non_positive_timeout_is_rejected(): void
	{
		$this->expectException(InvalidRequestException::class);
		Plaid::createNonRedirectingClient(timeout: 0);
	}

	public static function invalidCredentials(): array
	{
		return [['', 'secret'], ['id', " \t "], ["bad\nheader", 'secret'], ['id', "bad\0secret"]];
	}

	#[DataProvider('invalidCredentials')]
	public function test_invalid_credentials_are_rejected(string $id, string $secret): void
	{
		$this->expectException(InvalidRequestException::class);
		new Plaid($id, $secret, Environment::Production);
	}

	public function test_clients_and_resources_cannot_be_serialized_or_dumped_with_credentials(): void
	{
		$client = new Plaid('sensitive-id', 'sensitive-secret', Environment::Sandbox);
		foreach ([$client, $client->items] as $object) {
			$this->assertSame([], $object->__debugInfo());
			try {
				\serialize($object);
				$this->fail('Serialization succeeded');
			} catch (\LogicException $e) {
				$this->assertStringNotContainsString('sensitive', $e->getMessage());
			}
		}
		$this->expectException(\LogicException::class);
		\unserialize('O:21:"ChkltLabs\Plaid\Plaid":0:{}');
	}
}
