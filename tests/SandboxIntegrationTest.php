<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Generated\Model;
use ChkltLabs\Plaid\Plaid;
use PHPUnit\Framework\Attributes\Group;

/** @covers ChkltLabs\Plaid\Generated\Api */
#[Group('sandbox')]
final class SandboxIntegrationTest extends TestCase
{
	public function test_sandbox_item_lifecycle(): void
	{
		if (\getenv('PLAID_RUN_SANDBOX') !== '1') {
			$this->markTestSkipped('Set PLAID_RUN_SANDBOX=1 to run against Plaid Sandbox.');
		}

		$id = \getenv('PLAID_SANDBOX_CLIENT_ID') ?: throw new \RuntimeException('Missing PLAID_SANDBOX_CLIENT_ID');
		$secret = \getenv('PLAID_SANDBOX_SECRET') ?: throw new \RuntimeException('Missing PLAID_SANDBOX_SECRET');
		$api = (new Plaid($id, $secret, Environment::Sandbox))->api;
		$link = $api->linkTokenCreate(Model\LinkTokenCreateRequest::create(
			client_name: 'SDK smoke test',
			language: 'en',
			country_codes: ['US'],
			products: ['transactions'],
			user: ['client_user_id' => 'sdk-' . \bin2hex(\random_bytes(12))],
		));
		$this->assertTrue($link->link_token !== '');

		$public = $api->sandboxPublicTokenCreate(Model\SandboxPublicTokenCreateRequest::create(
			institution_id: 'ins_109508',
			initial_products: ['transactions'],
		));
		$item = $api->itemPublicTokenExchange(['public_token' => $public->public_token]);
		$request = ['access_token' => $item->access_token];
		try {
			$accounts = $api->accountsGet($request);
			$this->assertTrue($accounts->item->item_id === $item->item_id);
			$this->assertTrue(\count($accounts->accounts) > 0);
			$page = $api->transactionsSync($request);
			$this->assertIsBool($page->has_more);
			$this->assertTrue($page->request_id !== '');
		} finally {
			$this->assertTrue($api->itemRemove($request)->request_id !== '');
		}
	}
}
