<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Download;
use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Exceptions\TransportException;
use ChkltLabs\Plaid\Generated\CountryCode;
use ChkltLabs\Plaid\Generated\Enums;
use ChkltLabs\Plaid\Generated\Model\TransactionsSyncRequest;
use ChkltLabs\Plaid\Generated\Model\TransactionsSyncUpdatesAvailable;
use ChkltLabs\Plaid\Generated\Products;
use ChkltLabs\Plaid\Generated\WebhookCode;
use ChkltLabs\Plaid\RequestValidator;
use ChkltLabs\Plaid\Testing\Fixtures;
use ChkltLabs\Plaid\Testing\PlaidFake;
use Nimbly\Capsule\Response;

/**
 * @covers ChkltLabs\Plaid\Testing\PlaidFake
 * @covers ChkltLabs\Plaid\RequestValidator
 * @covers ChkltLabs\Plaid\Download
 */
final class DeveloperExperienceTest extends TestCase
{
	public function test_fake_sync_recovery_and_assertions(): void
	{
		$fake = (new PlaidFake())->syncPage('partial', true, [['transaction_id' => 'discard']])
			->mutation()->syncPage('end', added: [['transaction_id' => 'ok']]);
		$result = $fake->client()->transactions->syncAll('token', 'original');
		$this->assertSame('ok', $result->added[0]->transaction_id);
		$fake->assertSent('transactions/sync', 3);
		$fake->assertSent('transactions/sync', 2, fn($request) => json_decode((string) $request->getBody())->cursor === 'original');
		$fake->assertComplete();
	}

	public function test_signed_fixture_and_item(): void
	{
		$fake = new PlaidFake();
		$delivery = $fake->signedWebhook(Fixtures::syncWebhook());
		$fake->respond('item/get', Fixtures::item());
		$client = $fake->client();
		$this->assertInstanceOf(TransactionsSyncUpdatesAvailable::class, $client->webhooks->verifyRequest($delivery));
		$this->assertSame('fake-item', $client->api->itemGet(['access_token' => 'test'])->item->item_id);
		$fake->assertComplete();
	}

	public function test_timeout(): void
	{
		$this->expectException(TransportException::class);
		(new PlaidFake())->timeout('item/get')->client()->items->get('test');
	}

	public function test_unexpected_calls_always_fail(): void
	{
		$this->expectException(\AssertionError::class);
		(new PlaidFake())->client()->items->get('test');
	}

	public function test_open_enum_values(): void
	{
		$this->assertSame('US', CountryCode::US);
		$this->assertSame(Enums\Products::Transactions->value, Products::Transactions);
		$this->assertSame('SYNC_UPDATES_AVAILABLE', WebhookCode::SyncUpdatesAvailable);
		$this->assertNull(Enums\PlaidErrorCode::tryFrom('A_NEW_ERROR'));
		RequestValidator::validate('institutions/get', ['count' => 1, 'offset' => 0, 'country_codes' => ['ZZ'], 'future_field' => false]);
	}

	public function test_validation_is_opt_in_for_models_and_api_calls(): void
	{
		$fake = (new PlaidFake())->syncPage('next');
		$request = TransactionsSyncRequest::create('secret-token', options: ['days_requested' => 900]);
		$this->assertSame('next', $fake->client()->api->transactionsSync($request)->next_cursor);
		try {
			$fake->client(validateRequests: true)->api->transactionsSync($request);
			$this->fail('Invalid nested value was accepted');
		} catch (InvalidRequestException $error) {
			$this->assertSame('options.days_requested', $error->fieldPath());
			$this->assertStringNotContainsString('secret-token', $error->getMessage());
		}
		$fake->assertSent('transactions/sync', 1);
	}

	public function test_calendar_date_validation(): void
	{
		RequestValidator::validate('transactions/get', ['access_token' => 't', 'start_date' => '2024-02-29', 'end_date' => '2024-03-01']);
		$this->expectException(InvalidRequestException::class);
		RequestValidator::validate('transactions/get', ['access_token' => 't', 'start_date' => '2025-02-29', 'end_date' => '2025-03-01']);
	}

	public function test_download_to_open_stream_at_exact_limit(): void
	{
		$bytes = str_repeat("\0ab", 60000);
		$client = (new PlaidFake())->respond('statements/download', new Response(200, $bytes))->client();
		$response = $client->api->statementsDownload(['access_token' => 't', 'statement_id' => 'id']);
		$stream = fopen('php://temp', 'w+b');
		$this->assertSame(strlen($bytes), Download::toStream($response, $stream, strlen($bytes)));
		rewind($stream);
		$this->assertSame($bytes, stream_get_contents($stream));
		fclose($stream);
	}

	public function test_file_limit_cleanup_and_no_overwrite(): void
	{
		$dir = sys_get_temp_dir() . '/plaid-' . bin2hex(random_bytes(6));
		mkdir($dir, 0700);
		$path = $dir . '/report.pdf';
		try {
			try {
				Download::toFile(new Response(200, 'large'), $path, 4);
				$this->fail('Limit exceeded');
			} catch (\LengthException) {
				$this->assertSame(['.', '..'], scandir($dir));
			}
			$this->assertSame(4, Download::toFile(new Response(200, 'data'), $path));
			try {
				Download::toFile(new Response(200, 'new'), $path);
				$this->fail('Overwrite');
			} catch (\RuntimeException) {
				$this->assertSame('data', file_get_contents($path));
			}
		} finally {
			if (is_file($path)) {
				unlink($path);
			}
			rmdir($dir);
		}
	}
}
