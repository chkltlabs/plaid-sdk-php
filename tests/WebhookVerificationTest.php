<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Exceptions\ApiException;
use ChkltLabs\Plaid\Exceptions\InvalidWebhookException;
use ChkltLabs\Plaid\Exceptions\WebhookVerificationException;
use ChkltLabs\Plaid\Generated\Model;
use ChkltLabs\Plaid\Webhooks\UnknownWebhook;
use ChkltLabs\Plaid\Webhooks\WebhookRouter;
use Firebase\JWT\JWT;
use Nimbly\Capsule\Factory\StreamFactory;
use Nimbly\Capsule\Request;
use Nimbly\Capsule\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * @covers ChkltLabs\Plaid\Resources\Webhooks
 * @covers ChkltLabs\Plaid\Internal\WebhookVerifier
 * @covers ChkltLabs\Plaid\Internal\WebhookDecoder
 * @covers ChkltLabs\Plaid\Webhooks\WebhookRouter
 */
final class WebhookVerificationTest extends TestCase
{
	private \OpenSSLAsymmetricKey $key;
	private string $body;

	protected function setUp(): void
	{
		parent::setUp();
		$this->key = self::newKey();
		$this->body = \file_get_contents(__DIR__ . '/fixtures/webhooks/sync.json');
	}

	private static function newKey(): \OpenSSLAsymmetricKey
	{
		return \openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
	}

	private function signature(?string $body = null, array $claims = [], string $kid = 'key-1'): string
	{
		return JWT::encode($claims + [
			'iat' => \time(),
			'request_body_sha256' => \hash('sha256', $body ?? $this->body),
		], $this->key, 'ES256', $kid);
	}

	private function keyResponse(array $override = []): Response
	{
		$ec = \openssl_pkey_get_details($this->key)['ec'];
		$key = $override + [
			'kid' => 'key-1', 'alg' => 'ES256', 'crv' => 'P-256', 'kty' => 'EC', 'use' => 'sig',
			'x' => JWT::urlsafeB64Encode(\str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)),
			'y' => JWT::urlsafeB64Encode(\str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)),
			'created_at' => \time() - 600, 'expired_at' => null,
		];
		return new Response(200, \json_encode(['key' => $key, 'request_id' => 'request-test']));
	}

	public function test_psr_request_with_a_read_stream_and_lowercase_header(): void
	{
		$stream = (new StreamFactory)->createStream($this->body);
		$request = new Request('POST', 'https://example.com', $stream, ['plaid-verification' => $this->signature()]);
		$stream->read(10);
		$client = $this->withResponses([function (RequestInterface $lookup) {
			$this->assertSame('https://sandbox.plaid.com/webhook_verification_key/get', (string) $lookup->getUri());
			$this->assertSame('{"key_id":"key-1"}', (string) $lookup->getBody());
			return $this->keyResponse();
		}]);

		$event = $client->webhooks->verifyRequest($request);
		$this->assertSame(10, $stream->tell());
		$this->assertInstanceOf(Model\TransactionsSyncUpdatesAvailable::class, $event);
		$this->assertSame('test-item', $event->item_id);
		$this->assertFalse($event->historical_update_complete);
		$this->assertStringNotContainsString('test-item', \print_r($event, true));
	}

	public function test_non_seekable_body_must_be_unread(): void
	{
		$request = new Request('POST', 'https://example.com', $this->body, ['Plaid-Verification' => $this->signature()]);
		$webhooks = $this->withResponses([$this->keyResponse()])->webhooks;
		$this->assertInstanceOf(Model\TransactionsSyncUpdatesAvailable::class, $webhooks->verifyRequest($request));
		$this->expectException(WebhookVerificationException::class);
		$webhooks->verifyRequest($request);
	}

	public function test_multiple_headers_rejected_without_fetching_a_key(): void
	{
		$request = (new Request('POST', 'https://example.com', $this->body))
			->withHeader('Plaid-Verification', [$this->signature(), $this->signature()]);
		$this->expectException(WebhookVerificationException::class);
		$this->withResponses([])->webhooks->verifyRequest($request);
	}

	public function test_routes_known_and_future_events_and_reuses_the_key(): void
	{
		$webhooks = $this->withResponses([$this->keyResponse()])->webhooks;
		$router = (new WebhookRouter)->on(Model\ItemError::class, function (Model\ItemError $event) {
			$this->assertSame('ITEM_LOGIN_REQUIRED', $event->error->error_code);
		});
		$body = \file_get_contents(__DIR__ . '/fixtures/webhooks/item-error.json');
		$this->assertTrue($router->dispatch($webhooks->verify($body, $this->signature($body))));

		$body = '{"webhook_type":"ITEM","webhook_code":"FUTURE","additional":false,"environment":"sandbox"}';
		$event = $webhooks->verify($body, $this->signature($body));
		$this->assertInstanceOf(UnknownWebhook::class, $event);
		$this->assertFalse($event->raw()->additional);
		$this->assertFalse($router->dispatch($event));
	}

	public function test_distinguishes_processor_and_item_deliveries(): void
	{
		$body = \str_replace('item_id', 'account_id', $this->body);
		$event = $this->withResponses([$this->keyResponse()])->webhooks->verify($body, $this->signature($body));
		$this->assertInstanceOf(Model\ProcessorTransactionsSyncUpdatesAvailable::class, $event);
		$this->assertSame('test-item', $event->account_id);
	}

	public function test_new_key_id_triggers_rotation_and_each_signature_is_verified(): void
	{
		$first = $this->keyResponse();
		$signature = $this->signature();
		$this->key = self::newKey();
		$webhooks = $this->withResponses([$first, $this->keyResponse(['kid' => 'key-2'])])->webhooks;
		$webhooks->verify($this->body, $signature);
		$webhooks->verify($this->body, $this->signature(kid: 'key-2'));
		$this->expectException(WebhookVerificationException::class);
		$webhooks->verify($this->body, $this->signature());
	}

	public function test_shared_cache_is_bounded_and_isolated_between_environments(): void
	{
		$stored = [];
		$cache = $this->createMock(CacheInterface::class);
		$cache->method('get')->willReturnCallback(static function ($id) use (&$stored) {
			return $stored[$id] ?? null;
		});
		$cache->expects($this->exactly(3))->method('set')->willReturnCallback(
			function ($id, $value, $ttl) use (&$stored) {
				$this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $id);
				$this->assertSame(300, $ttl);
				$stored[$id] = $value;
				return true;
			}
		);
		$this->withResponses([$this->keyResponse()])->webhooks->verify($this->body, $this->signature(), $cache);
		$this->withResponses([])->webhooks->verify($this->body, $this->signature(), $cache);
		$stored[\array_key_first($stored)]['expires'] = \time() - 1;
		$this->withResponses([$this->keyResponse()])->webhooks->verify($this->body, $this->signature(), $cache);
		$production = \str_replace('sandbox', 'production', $this->body);
		$this->withResponses([$this->keyResponse()], Environment::Production)
			->webhooks->verify($production, $this->signature($production), $cache);
		$this->assertCount(2, $stored);
	}

	public static function badKeys(): array
	{
		return [
			[['kid' => 'other']], [['expired_at' => 123]], [['kty' => 'RSA']], [['alg' => 'RS256']],
			[['crv' => 'P-384']], [['use' => 'enc']], [['x' => null]],
		];
	}

	#[DataProvider('badKeys')]
	public function test_rejects_expired_mismatched_and_malformed_keys(array $key): void
	{
		$this->expectException(WebhookVerificationException::class);
		$this->withResponses([$this->keyResponse($key)])->webhooks->verify($this->body, $this->signature());
	}

	public function test_malformed_headers_fail_before_io(): void
	{
		$webhooks = $this->withResponses([])->webhooks;
		foreach (['', 'not-a-token', $this->signature(kid: 'bad kid'),
			JWT::encode(['iat' => \time()], \random_bytes(64), 'HS512', 'key-1')] as $signature) {
			try {
				$webhooks->verify($this->body, $signature);
				$this->fail('Invalid signature accepted');
			} catch (WebhookVerificationException $error) {
				$this->assertSame(['operation' => 'webhook/verify'], $error->getLogContext());
			}
		}
	}

	public function test_rejects_altered_bytes_wrong_environment_and_invalid_claims(): void
	{
		$webhooks = $this->withResponses([$this->keyResponse()])->webhooks;
		$webhooks->verify($this->body, $this->signature());
		$wrong = \str_replace('sandbox', 'production', $this->body);
		foreach ([
			[$this->body . "\n", $this->signature()],
			[$wrong, $this->signature($wrong)],
			[$this->body, $this->signature(claims: ['iat' => \time() - 301])],
			[$this->body, $this->signature(claims: ['iat' => \time() + 60])],
			[$this->body, $this->signature(claims: ['iat' => (string) \time()])],
			[$this->body, $this->signature(claims: ['request_body_sha256' => 'wrong'])],
			[$this->body, JWT::encode([], $this->key, 'ES256', 'key-1')],
		] as [$body, $signature]) {
			try {
				$webhooks->verify($body, $signature);
				$this->fail('Invalid delivery accepted');
			} catch (WebhookVerificationException $error) {
				$this->assertNull($error->getPrevious());
				$this->assertStringNotContainsString($signature, $error->getMessage());
			}
		}
	}

	public function test_failed_signature_is_not_cached(): void
	{
		$cache = $this->createMock(CacheInterface::class);
		$cache->expects($this->never())->method('set');
		$this->expectException(WebhookVerificationException::class);
		$this->withResponses([$this->keyResponse()])->webhooks->verify('changed', $this->signature(), $cache);
	}

	public function test_key_service_errors_stay_retriable(): void
	{
		$this->expectException(ApiException::class);
		$this->withResponses([new Response(503, '{}')])->webhooks->verify($this->body, $this->signature());
	}

	public function test_signed_malformed_payloads_fail_closed(): void
	{
		$webhooks = $this->withResponses([$this->keyResponse()])->webhooks;
		foreach (['malformed', '[]', '{}', '{"webhook_type":"ITEM","webhook_code":"ERROR"}',
			\str_replace('false', '"false"', $this->body)] as $body) {
			try {
				$webhooks->verify($body, $this->signature($body));
				$this->fail('Malformed payload accepted');
			} catch (InvalidWebhookException $error) {
				$this->assertSame(['operation' => 'webhook/decode'], $error->getLogContext());
			}
		}
	}
}
