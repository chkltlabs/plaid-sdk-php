<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\OAuth\LinkSession;
use ChkltLabs\Plaid\OAuth\Token;
use ChkltLabs\Plaid\OAuth\TokenStore;
use Nimbly\Capsule\Response;

/** @covers ChkltLabs\Plaid\OAuth\Session */
final class OAuthTest extends TestCase
{
	private function token(string $name = 'first'): Response
	{
		return new Response(200, json_encode([
			'access_token' => $name, 'refresh_token' => 'refresh-' . $name,
			'token_type' => 'Bearer', 'expires_in' => 3600, 'request_id' => 'r',
		]));
	}

	public function test_automatic_rotation_and_bearer_only(): void
	{
		$client = $this->withResponses([
			function ($request) {
				$this->assertSame('secret', $request->getHeaderLine('PLAID-SECRET'));
				$this->assertSame(['grant_type' => 'client_credentials', 'scope' => 'item:read'], json_decode((string) $request->getBody(), true));
				return $this->token();
			},
			function ($request) {
				$this->assertSame('refresh-first', json_decode((string) $request->getBody())->refresh_token);
				return $this->token('second');
			},
			function ($request) {
				$this->assertSame('Bearer second', $request->getHeaderLine('Authorization'));
				$this->assertFalse($request->hasHeader('PLAID-CLIENT-ID'));
				$this->assertFalse($request->hasHeader('PLAID-SECRET'));
				return new Response(200, '{"request_id":"r"}');
			},
			new Response(200, '{"active":true,"request_id":"r"}'),
			function ($request) {
				$this->assertSame('refresh-second', json_decode((string) $request->getBody())->token);
				return new Response(200, '{"request_id":"r"}');
			},
		]);
		$session = $client->oauth->clientCredentials(['item:read']);
		$this->assertSame('first', $session->token()->accessToken());
		$this->assertSame('second', $session->token(4000)->accessToken());
		$this->assertSame('r', $session->client()->items->get('item-token')->request_id);
		$this->assertTrue($session->introspect()->active);
		$session->revoke();
		$this->expectException(\LogicException::class);
		$session->token();
	}

	public function test_session_cannot_fall_back_to_secret(): void
	{
		$this->expectException(InvalidRequestException::class);
		$this->getPlaidClient()->oauth->clientCredentials()->client()->items->remove('t');
	}

	public function test_store_and_tenant_isolation(): void
	{
		$store = new class implements TokenStore {
			public array $tokens = [];
			public function load(string $key): ?Token { return $this->tokens[$key] ?? null; }
			public function save(string $key, Token $token): void { $this->tokens[$key] = $token; }
			public function delete(string $key): void { unset($this->tokens[$key]); }
		};
		$oauth = $this->withResponses([$this->token(), $this->token('other')])->oauth;
		$session = $oauth->exchange('subject', 'urn:plaid:params:tokens:user', 'client_id', store: $store, tenant: 'a');
		$this->assertSame('first', $session->token()->accessToken());
		$this->assertSame('first', $oauth->exchange('subject', 'urn:plaid:params:tokens:user', 'client_id', store: $store, tenant: 'a')->token()->accessToken());
		$this->assertSame('other', $oauth->exchange('subject', 'urn:plaid:params:tokens:user', 'client_id', store: $store, tenant: 'b')->token()->accessToken());
		$session->invalidate();
		$this->assertCount(1, $store->tokens);
	}

	public function test_inactive_token_closes_session(): void
	{
		$session = $this->withResponses([$this->token(), new Response(200, '{"active":false,"request_id":"r"}')])->oauth->refresh('old');
		$this->assertFalse($session->introspect()->active);
		$this->expectException(\LogicException::class);
		$session->token();
	}

	public function test_link_redirect_preserves_exact_url_and_rejects_other_hosts(): void
	{
		$link = new LinkSession('token', 'https://example.org/link', new \DateTimeImmutable('+5 minutes'));
		$url = 'https://example.org/link?oauth_state_id=xyz';
		$this->assertSame(['token' => 'token', 'receivedRedirectUri' => $url], $link->resume($url));
		$this->expectException(InvalidRequestException::class);
		$link->resume('https://other.example.org/link?oauth_state_id=xyz');
	}
}
