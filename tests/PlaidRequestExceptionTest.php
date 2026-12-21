<?php

namespace ChkltLabs\Plaid\Tests;

use Nimbly\Capsule\Response;
use ChkltLabs\Plaid\PlaidRequestException;

/**
 * @covers ChkltLabs\Plaid\PlaidRequestException
 * @uses ChkltLabs\Plaid\PlaidException
 */
class PlaidRequestExceptionTest extends TestCase
{
	public function test_log_context_excludes_messages_and_credentials_without_modifying_payload(): void
	{
		$payload = [
			"error_type" => "ITEM_ERROR",
			"error_code" => "ITEM_LOGIN_REQUIRED",
			"request_id" => "req-123",
			"display_message" => "User-facing message",
			"error_message" => "Private diagnostic",
			"secret" => "private",
			"causes" => [["access_token" => "sensitive"]],
		];
		$exception = new PlaidRequestException(new Response(400, \json_encode($payload)));
		$this->assertSame([
			"http_status" => 400,
			"error_type" => "ITEM_ERROR",
			"error_code" => "ITEM_LOGIN_REQUIRED",
			"request_id" => "req-123",
		], $exception->getLogContext());
		$this->assertSame("User-facing message", $exception->getMessage());
		$this->assertSame("private", $exception->getResponse()->secret);
	}

	public function test_log_context_ignores_invalid_identifiers_and_non_json_responses(): void
	{
		foreach( ['{"error_code":[],"request_id":"line\nbreak","error_type":null}', "Bad Gateway"] as $body ){
			$exception = new PlaidRequestException(new Response(502, $body));
			$this->assertSame(["http_status" => 502], $exception->getLogContext());
		}
	}

	public function test_getting_code_from_exception(): void
	{
		$response = new Response(
			404,
			'{"display_message": "Foo not found"}'
		);

		$plaidRequestException = new PlaidRequestException($response);

		$this->assertEquals(404, $plaidRequestException->getCode());
	}

	public function test_getting_display_message_on_exception(): void
	{
		$response = new Response(
			404,
			'{"display_message": "Foo not found"}'
		);

		$plaidRequestException = new PlaidRequestException($response);

		$this->assertEquals("Foo not found", $plaidRequestException->getMessage());
	}

	public function test_getting_fallback_message(): void
	{
		$response = new Response(
			404,
			'{"error": "Foo not found"}'
		);

		$plaidRequestException = new PlaidRequestException($response);

		$this->assertEquals("Not Found", $plaidRequestException->getMessage());
	}

	public function test_getting_fallback_message_for_unknown_payload(): void
	{
		$response = new Response(
			404,
			"Foo not found"
		);

		$plaidRequestException = new PlaidRequestException($response);

		$this->assertEquals("Not Found", $plaidRequestException->getMessage());
	}

	public function test_getting_payload_from_exception(): void
	{
		$response = new Response(
			404,
			'{"display_message": "Foo not found"}'
		);

		$plaidRequestException = new PlaidRequestException($response);

		$this->assertEquals(
			(object) ["display_message" => "Foo not found"],
			$plaidRequestException->getResponse()
		);
	}
}
