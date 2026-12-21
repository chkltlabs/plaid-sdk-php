<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Exceptions\ApiException;
use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Exceptions\InvalidResponseException;
use ChkltLabs\Plaid\Exceptions\TransportException;
use ChkltLabs\Plaid\Plaid;
use ChkltLabs\Plaid\PlaidException;
use Nimbly\Capsule\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Client\ClientInterface;

/**
 * @covers ChkltLabs\Plaid\Internal\ApiClient
 * @covers ChkltLabs\Plaid\PlaidException
 * @covers ChkltLabs\Plaid\Exceptions\ApiException
 * @covers ChkltLabs\Plaid\Exceptions\TransportException
 * @covers ChkltLabs\Plaid\Exceptions\InvalidRequestException
 * @covers ChkltLabs\Plaid\Exceptions\InvalidResponseException
 */
final class AbstractResourceTest extends TestCase
{
	public static function invalidJsonObjects(): array
	{
		return [['null'], ['[]'], ['true'], ['0'], ['"hello"'], [''], ['not json']];
	}

	#[DataProvider('invalidJsonObjects')]
	public function test_success_must_be_an_object(string $body): void
	{
		$client = $this->withResponses([new Response(200, $body)]);
		$this->expectException(InvalidResponseException::class);
		$client->items->get('token');
	}

	public function test_keeps_empty_objects_and_binary_responses(): void
	{
		$pdf = new Response(200, "%PDF-1.7\n\0");
		$client = $this->withResponses([new Response(200, '{}'), $pdf]);
		$this->assertEquals(new \stdClass, $client->items->get('token'));
		$this->assertSame($pdf, $client->reports->getAssetReportPdf('token'));
		$this->assertSame(0, $pdf->getBody()->tell());
	}

	public static function errorResponses(): array
	{
		return [
			[100, '{}'], [307, ''], [308, 'null'], [404, '<html>Missing</html>'],
			[500, '{"error_type":{},"request_id":"bad\nid","error_code":[]}'],
		];
	}

	#[DataProvider('errorResponses')]
	public function test_non_success_status_takes_precedence_over_decoding(int $status, string $body): void
	{
		$client = $this->withResponses([new Response($status, $body)]);
		try {
			$client->items->get('token');
			$this->fail('Expected HTTP error');
		} catch (ApiException $error) {
			$this->assertSame($status, $error->httpStatus());
			$this->assertSame($status, $error->getCode());
			$this->assertSame(['operation' => 'item/get', 'http_status' => $status], $error->getLogContext());
		}
	}

	public function test_only_diagnostic_identifiers_survive_an_api_error(): void
	{
		$client = $this->withResponses([new Response(400, \json_encode([
			'error_code' => 'ITEM_LOGIN_REQUIRED', 'error_type' => 'ITEM_ERROR', 'request_id' => 'req-123',
			'display_message' => 'sensitive', 'error_message' => 'sensitive', 'secret' => 'sensitive',
			'causes' => [['access_token' => 'sensitive']],
		]))]);
		try {
			$client->items->get('sensitive');
			$this->fail('Expected API error');
		} catch (ApiException $error) {
			$this->assertSame('ITEM_LOGIN_REQUIRED', $error->errorCode());
			$this->assertSame('ITEM_ERROR', $error->errorType());
			$this->assertSame('req-123', $error->requestId());
			$this->assertSame([
				'operation' => 'item/get', 'http_status' => 400, 'request_id' => 'req-123',
				'error_type' => 'ITEM_ERROR', 'error_code' => 'ITEM_LOGIN_REQUIRED',
			], $error->getLogContext());
			$this->assertRedacted($error);
		}
	}

	public function test_transport_failure_never_replays_a_write_or_chains_the_raw_exception(): void
	{
		$http = $this->createMock(ClientInterface::class);
		$http->expects($this->once())->method('sendRequest')->willThrowException(new \RuntimeException('sensitive'));
		$client = new Plaid('sensitive', 'sensitive', Environment::Sandbox, $http);
		try {
			$client->items->remove('sensitive');
			$this->fail('Expected transport error');
		} catch (TransportException $error) {
			$this->assertSame(['operation' => 'item/remove'], $error->getLogContext());
			$this->assertRedacted($error);
		}
	}

	private function assertRedacted(PlaidException $error): void
	{
		$this->assertNull($error->getPrevious());
		$this->assertStringNotContainsString('sensitive', $error->getMessage());
		$this->assertStringNotContainsString('sensitive', \json_encode($error->__debugInfo()));
	}

	public function test_invalid_json_input_is_rejected_before_io(): void
	{
		$http = $this->createMock(ClientInterface::class);
		$http->expects($this->never())->method('sendRequest');
		$client = new Plaid('id', 'secret', Environment::Sandbox, $http);
		$this->expectException(InvalidRequestException::class);
		$client->accounts->list('token', ['bad' => "\xff"]);
	}

	public function test_explicit_zero_values_are_preserved(): void
	{
		$params = $this->getPlaidClient()->bank_transfers->list(offset: 0, origination_account_id: '0')->params;
		$this->assertSame(0, $params->offset);
		$this->assertSame('0', $params->origination_account_id);
		$this->assertObjectNotHasProperty('count', $params);
		$this->assertSame(0, $this->getPlaidClient()->bank_transfers->listEvents(offset: 0)->params->offset);
	}
}
