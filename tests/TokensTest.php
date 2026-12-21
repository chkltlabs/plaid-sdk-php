<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Entities\AccountFilters;
use ChkltLabs\Plaid\Entities\User;
use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Requests\LinkTokenRequest;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers ChkltLabs\Plaid\Resources\Tokens
 * @covers ChkltLabs\Plaid\Requests\LinkTokenRequest
 * @covers ChkltLabs\Plaid\Responses\LinkTokenResponse
 */
final class TokensTest extends TestCase
{
	private const BASE = [
		'client_name' => 'Example', 'language' => 'en', 'country_codes' => ['US'],
		'user' => ['client_user_id' => 'uid'], 'products' => ['transactions'],
	];

	public function test_new_item_and_fluent_options_are_immutable(): void
	{
		$base = LinkTokenRequest::forNewItem(
			clientName: 'Example', user: new User('uid'), products: ['transactions'], countryCodes: ['US'], language: 'en',
		);
		$filters = new AccountFilters(['depository' => ['checking']]);
		$request = $base->withWebhook('https://example.com/hook')
			->withRedirectUri('https://example.com/return')
			->withAccountFilters($filters)
			->withMultiItemLink(false);
		$filters->setDepositoryFilters(['savings']);
		$this->assertSame(self::BASE, $base->toArray());
		$this->assertTrue($request->withMultiItemLink(true)->toArray()['enable_multi_item_link']);
		$this->assertEquals(self::BASE + [
			'webhook' => 'https://example.com/hook',
			'redirect_uri' => 'https://example.com/return',
			'account_filters' => ['depository' => ['account_subtypes' => ['checking']]],
			'enable_multi_item_link' => false,
		], $request->toArray());

		$result = $this->getPlaidClient()->tokens->create($request);
		$this->assertSame('link-test', $result->link_token);
		$this->assertSame('2025-01-01T00:00:00Z', $result->expiration);
		$this->assertSame('request-test', $result->request_id);
		$this->assertEquals(\json_decode(\json_encode($request->toArray())), $result->raw()->params);
		$this->assertFalse($result->raw()->params->enable_multi_item_link);
	}

	public function test_ordinary_repair_omits_products(): void
	{
		$request = LinkTokenRequest::forUpdate(
			clientName: 'Example', user: new User('uid'), accessToken: 'item-token', countryCodes: ['US'], language: 'en',
		);
		$body = $this->getPlaidClient()->tokens->create($request)->raw()->params;
		$this->assertObjectNotHasProperty('products', $body);
		$this->assertObjectNotHasProperty('enable_multi_item_link', $body);
		$this->assertSame('item-token', $body->access_token);
		$this->assertSame([], $request->__debugInfo());
	}

	public function test_user_update_preserves_false_and_future_fields(): void
	{
		$request = LinkTokenRequest::fromArray([
			'client_name' => '0', 'language' => 'en', 'country_codes' => ['US'],
			'user_id' => 'user-test', 'update' => ['user' => true, 'account_selection_enabled' => false],
			'future_field' => ['zero' => 0, 'empty_list' => [], 'empty_object' => new \stdClass],
		]);
		$body = $this->getPlaidClient()->tokens->create($request)->raw()->params;
		$this->assertFalse($body->update->account_selection_enabled);
		$this->assertSame('0', $body->client_name);
		$this->assertSame(0, $body->future_field->zero);
		$this->assertSame([], $body->future_field->empty_list);
		$this->assertEquals(new \stdClass, $body->future_field->empty_object);
	}

	public function test_advanced_objects_cannot_be_modified_after_validation(): void
	{
		$user = (object) ['client_user_id' => 'original'];
		$request = LinkTokenRequest::fromArray(['user' => $user] + self::BASE);
		$user->client_user_id = 'modified-input';
		$request->toArray()['user']->client_user_id = 'modified-output';
		$this->assertSame('original', $request->toArray()['user']->client_user_id);
	}

	public function test_payload_path_covers_every_legacy_parameter(): void
	{
		$fixture = \json_decode(\file_get_contents(__DIR__ . '/fixtures/operations.json'))->{'tokens.create'};
		$names = \array_map(fn($part) => \explode('=', $part)[0], \explode(',', $fixture->legacy_signature));
		$fields = self::BASE + [
			'required_if_supported_products' => ['identity'], 'optional_products' => ['auth'],
			'additional_consented_products' => ['assets'], 'webhook' => 'https://example.com/webhook',
			'access_token' => 'access', 'link_customization_name' => 'custom', 'redirect_uri' => 'https://example.com',
			'android_package_name' => 'com.example', 'institution_data' => ['name' => 'Bank'],
			'account_filters' => ['depository' => ['account_subtypes' => ['checking']]],
			'eu_config' => ['language' => 'en'], 'institution_id' => 'ins_1',
			'payment_initiation' => ['payment_id' => 'payment'], 'income_verification' => ['flow_types' => ['bank']],
			'cra_options' => ['days_requested' => 30], 'consumer_report_permissible_purpose' => 'purpose',
			'auth' => ['auth_type_select_enabled' => false], 'transfer' => ['intent_id' => 'intent'],
			'update' => ['account_selection_enabled' => false], 'identity_verification' => ['template_id' => 'template'],
			'statements' => ['start_date' => '2025-01-01'], 'user_token' => 'user-token',
			'investments' => ['days_requested' => 90], 'investments_auth' => ['enabled' => true],
			'hosted_link' => ['completion_redirect_uri' => 'https://example.com'],
			'transactions' => ['days_requested' => 180], 'identity' => ['is_document_upload' => false],
			'enable_multi_item_link' => false, 'user_id' => 'user',
		];
		$this->assertSame($names, \array_keys($fields));

		// Isolate each option so the test does not combine mutually exclusive Plaid products.
		foreach ($fields as $key => $value) {
			$payload = [$key => $value] + self::BASE;
			$result = $this->getPlaidClient()->tokens->create(LinkTokenRequest::fromArray($payload));
			$this->assertEquals(\json_decode(\json_encode($payload)), $result->raw()->params, $key);
		}
	}

	public static function invalidFields(): array
	{
		return [
			[['client_id' => null], 'client_id'], [['secret' => 'sensitive'], 'secret'],
			[['Plaid-Secret' => 'sensitive'], 'plaid-secret'], [['user' => []], 'user'],
			[['client_name' => ' '], 'client_name'], [['country_codes' => []], 'country_codes'],
			[['user' => ['client_user_id' => null]], 'user.client_user_id'],
			[['products' => []], 'products'], [['products' => ['auth', 0]], 'products.1'],
			[['enable_multi_item_link' => 'false'], 'enable_multi_item_link'],
			[['update' => ['user' => 1]], 'update.user'], [['identity' => false], 'identity'],
		];
	}

	#[DataProvider('invalidFields')]
	public function test_rejects_bad_fields_without_echoing_values(array $override, string $path): void
	{
		try {
			LinkTokenRequest::fromArray($override + self::BASE);
			$this->fail('Invalid request accepted');
		} catch (InvalidRequestException $e) {
			$this->assertSame($path, $e->fieldPath());
			$this->assertSame(['operation' => 'link/token/create'], $e->getLogContext());
			$this->assertStringNotContainsString('sensitive', $e->getMessage());
		}
	}

	public function test_new_item_needs_products(): void
	{
		$payload = self::BASE;
		unset($payload['products']);
		$this->expectException(InvalidRequestException::class);
		LinkTokenRequest::fromArray($payload);
	}

	public function test_get_token(): void
	{
		$result = $this->getPlaidClient()->tokens->get('link-test');
		$this->assertSame('link-test', $result->params->link_token);
	}
}
