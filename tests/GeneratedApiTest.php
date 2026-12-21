<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Exceptions\ApiException;
use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Exceptions\InvalidResponseException;
use ChkltLabs\Plaid\Generated\Model;
use Nimbly\Capsule\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;

/**
 * @covers ChkltLabs\Plaid\Generated\Api
 * @covers ChkltLabs\Plaid\Internal\SchemaModel
 * @covers ChkltLabs\Plaid\Internal\ApiClient
 */
final class GeneratedApiTest extends TestCase
{
	public function test_named_factories_preserve_false_zero_and_nested_objects(): void
	{
		$api = $this->withResponses([function (RequestInterface $request) {
			$this->assertSame('POST', $request->getMethod());
			$this->assertSame('https://sandbox.plaid.com/transactions/sync', (string) $request->getUri());
			$this->assertSame('secret', $request->getHeaderLine('PLAID-SECRET'));
			$this->assertEquals((object) [
				'access_token' => 'sensitive',
				'cursor' => '0',
				'options' => (object) ['include_original_description' => false],
			], \json_decode((string) $request->getBody()));
			return new Response(200, '{"request_id":"r","next_cursor":"0","accounts":[],"added":[],"modified":[],
				"removed":[{"transaction_id":"tx","account_id":"a"}],"has_more":false,"transactions_update_status":"FUTURE","extra":0}');
		}])->api;
		$request = Model\TransactionsSyncRequest::create(
			access_token: 'sensitive',
			cursor: '0',
			options: Model\TransactionsSyncRequestOptions::create(include_original_description: false),
		);
		$this->assertFalse($request->options->include_original_description);
		$this->assertStringNotContainsString('sensitive', \print_r($request, true));
		$page = $api->transactionsSync($request);
		$this->assertInstanceOf(Model\TransactionsSyncResponse::class, $page);
		$this->assertInstanceOf(Model\RemovedTransaction::class, $page->removed[0]);
		$this->assertSame($page->removed[0], $page->removed[0]);
		$this->assertSame('tx', $page->removed[0]->transaction_id);
		$this->assertSame('FUTURE', $page->transactions_update_status);
		$this->assertSame(0, $page->raw()->extra);
	}

	public function test_arrays_keep_null_empty_lists_empty_objects_and_future_keys(): void
	{
		$api = $this->withResponses([function (RequestInterface $request) {
			$this->assertSame('{"query":"bank","products":null,"country_codes":["US"],"options":{},"future":[]}',
				(string) $request->getBody());
			return new Response(200, '{"institutions":[],"request_id":"r"}');
		}])->api;
		$api->institutionsSearch([
			'query' => 'bank', 'products' => null, 'country_codes' => ['US'], 'options' => [], 'future' => [],
		]);
	}

	public function test_get_put_query_and_headers(): void
	{
		$empty = new Response(204);
		$api = $this->withResponses([
			function (RequestInterface $request) {
				$this->assertSame('GET', $request->getMethod());
				$this->assertSame('', (string) $request->getBody());
				$this->assertSame('customerId=a%20b%26c&status=ACTIVE', $request->getUri()->getQuery());
				return new Response(200, '{"consent_grants":[]}');
			},
			function (RequestInterface $request) use ($empty) {
				$this->assertSame('PUT', $request->getMethod());
				$this->assertSame('/fdx/consents/a%2Fb%3Fc/revocation', $request->getUri()->getPath());
				$this->assertSame('{"initiator":"USER","reason":"OTHER"}', (string) $request->getBody());
				return $empty;
			},
			function (RequestInterface $request) {
				$this->assertSame('state', $request->getHeaderLine('OAUTH-STATE-ID'));
				return new Response(200, '{"recipient_id":"r","client_name":"name","third_party_legal_name":"corp"}');
			},
			function (RequestInterface $request) {
				$this->assertSame('false', $request->getHeaderLine('Plaid-New-User-API-Enabled'));
				return new Response(201, '{"user_id":"usr","request_id":"req"}');
			},
		])->api;

		$this->assertSame([], $api->fdxConsentsList('a b&c', 'ACTIVE')->consent_grants);
		$this->assertSame($empty, $api->fdxConsentsRevoke('a/b?c', ['initiator' => 'USER', 'reason' => 'OTHER']));
		$this->assertSame('r', $api->getRecipient('recipient', 'state')->recipient_id);
		$this->assertSame('usr', $api->userCreate(['client_user_id' => 'user'], false)->user_id);
	}

	public function test_binary_body_is_untouched(): void
	{
		$pdf = new Response(200, "%PDF-1.6\n\0");
		$api = $this->withResponses([$pdf])->api;
		$this->assertSame($pdf, $api->statementsDownload(['access_token' => 't', 'statement_id' => 's']));
		$this->assertSame(0, $pdf->getBody()->tell());
	}

	public static function invalidRequests(): array
	{
		return [
			['getRecipient', ['..']], ['getRecipient', ['id', "x\r\nsensitive"]],
			['itemGet', [[]]], ['itemGet', [['access_token' => false]]],
			['itemGet', [['access_token' => 't', 'secret' => 'sensitive']]],
			['itemGet', [['access_token' => 't', 'PLAID-CLIENT-ID' => 'sensitive']]],
			['transactionsSync', [['access_token' => 't', 'options' => ['days_requested' => 'sensitive']]]],
			['transactionsEnrich', [['account_type' => 'depository', 'transactions' => [['id' => 'sensitive']]]]],
			['transactionsEnrich', [['account_type' => 'depository', 'transactions' => ['key' => 'sensitive']]]],
		];
	}

	#[DataProvider('invalidRequests')]
	public function test_invalid_parameters_fail_before_http(string $method, array $arguments): void
	{
		$this->expectException(InvalidRequestException::class);
		$this->withResponses([])->api->{$method}(...$arguments);
	}

	public function test_http_error_does_not_log_path_arguments(): void
	{
		try {
			$this->withResponses([new Response(400, '{"request_id":"r"}')])->api->fdxConsentsGet('sensitive');
			$this->fail('Expected error');
		} catch (ApiException $error) {
			$this->assertSame('fdx/consents/{consentId}', $error->operation());
			$this->assertStringNotContainsString('sensitive', \json_encode($error->getLogContext()));
		}
	}

	public function test_nested_result_validation_keeps_the_request_id(): void
	{
		$api = $this->withResponses([new Response(200, '{"request_id":"req","accounts":[{}],"item":{}}')])->api;
		$result = $api->accountsGet(['access_token' => 't']);
		try {
			$result->accounts;
			$this->fail('Expected invalid account');
		} catch (InvalidResponseException $error) {
			$this->assertSame('req', $error->requestId());
		}
	}

	public function test_invalid_success_is_rejected(): void
	{
		$this->expectException(InvalidResponseException::class);
		$this->withResponses([new Response(200, '{"request_id":"r"}')])->api->userCreate(['client_user_id' => 'u']);
	}

	public function test_updated_shortcut_arguments_use_plaid_field_names(): void
	{
		$reasons = $this->getPlaidClient()->items->remove('t', 'reason', 'note')->params;
		$this->assertSame('reason', $reasons->reason_code);
		$this->assertSame('note', $reasons->reason_note);
		$filters = ['count' => 10, 'cursor' => '0', 'consent_id' => 'consent'];
		$this->assertEquals((object) $filters, $this->getPlaidClient()->payments->list($filters)->params);
		$this->assertEquals((object) ['count' => 10, 'cursor' => '0'], $this->getPlaidClient()->payments->listRecipients(10, '0')->params);
		$params = $this->getPlaidClient()->reports->getAssetReport(user_token: 'u', fast_report: false, options: [])->params;
		$this->assertFalse($params->fast_report);
		$this->assertEquals(new \stdClass, $params->options);
		$this->assertSame('u', $params->user_token);
		$this->assertObjectNotHasProperty('asset_report_token', $params);
		$this->assertSame('u', $this->getPlaidClient()->sandbox->createPublicToken('ins', ['auth'], user_id: 'u')->params->user_id);
		$params = $this->getPlaidClient()->sandbox->fireWebhook('t', webhook_type: 'TRANSACTIONS', options: ['new_transactions' => 0])->params;
		$this->assertSame('TRANSACTIONS', $params->webhook_type);
		$this->assertSame(0, $params->options->new_transactions);
		$this->assertEquals(new \stdClass, $this->getPlaidClient()->processors->getBalance('pt', [])->params->options);
	}
}
