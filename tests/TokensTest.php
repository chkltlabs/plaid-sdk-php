<?php

use ChkltLabs\Plaid\Entities\AccountFilters;
use ChkltLabs\Plaid\Entities\User;
use ChkltLabs\Plaid\Tests\TestCase;

/**
 * @covers ChkltLabs\Plaid\Plaid
 * @covers ChkltLabs\Plaid\Resources\AbstractResource
 * @covers ChkltLabs\Plaid\Resources\tokens
 * @covers ChkltLabs\Plaid\Entities\AccountFilters
 * @covers ChkltLabs\Plaid\Entities\User
 */
class TokensTest extends TestCase
{
	public function test_explicit_booleans_survive_update_mode_filtering(): void
	{
		foreach( [false, true] as $enabled ){
			$params = $this->getPlaidClient()->tokens->create(
				"client_name", "en", ["US"], new User("usr_12345"),
				access_token: "access_token",
				update: ["account_selection_enabled" => false],
				enable_multi_item_link: $enabled
			)->params;

			$this->assertSame($enabled, $params->enable_multi_item_link);
			$this->assertFalse($params->update->account_selection_enabled);
			$this->assertObjectNotHasProperty("products", $params);
			$this->assertObjectNotHasProperty("optional_products", $params);
			$this->assertObjectNotHasProperty("webhook", $params);
		}
	}

	public function test_null_link_options_remain_omitted(): void
	{
		$params = $this->getPlaidClient()->tokens->create(
			"client_name", "en", ["US"], new User("usr_12345"),
			products: null, webhook: "", enable_multi_item_link: null
		)->params;

		$this->assertObjectNotHasProperty("products", $params);
		$this->assertObjectNotHasProperty("webhook", $params);
		$this->assertObjectNotHasProperty("enable_multi_item_link", $params);
	}

	public function test_required_parameters(): void
	{
		$response = $this->getPlaidClient()->tokens->create(
			"client_name",
			"en",
			["US"],
			new User("usr_12345"),
			["transactions", "auth"]
		);

		$this->assertEquals("POST", $response->method);
		$this->assertEquals("2020-09-14", $response->version);
		$this->assertEquals("application/json", $response->content);
		$this->assertEquals("/link/token/create", $response->path);
		$this->assertEquals("client_id", $response->params->client_id);
		$this->assertEquals("secret", $response->params->secret);
		$this->assertEquals("client_name", $response->params->client_name);
		$this->assertEquals("en", $response->params->language);
		$this->assertEquals(["US"], $response->params->country_codes);
		$this->assertEquals((object) ["client_user_id" => "usr_12345"], $response->params->user);
		$this->assertEquals(["transactions", "auth"], $response->params->products);
	}

	public function test_webhook(): void
	{
		$response = $this->getPlaidClient()->tokens->create(
			"client_name",
			"en",
			["US"],
			new User("usr_12345"),
			[],
			webhook: "http://webhook.url"
		);

		$this->assertEquals("http://webhook.url", $response->params->webhook);
	}

	public function test_link_customization_name(): void
	{
		$response = $this->getPlaidClient()->tokens->create(
			"client_name",
			"en",
			["US"],
			new User("usr_12345"),
			[],
			link_customization_name: "link customization name"
		);

		$this->assertEquals("link customization name", $response->params->link_customization_name);
	}

	public function test_account_filters(): void
	{
		$account_filters = new AccountFilters;
		$account_filters->setDepositoryFilters(["auth", "transactions"]);

		$response = $this->getPlaidClient()->tokens->create(
			"client_name",
			"en",
			["US"],
			new User("usr_12345"),
			[],
			account_filters: $account_filters
		);

		$this->assertEquals(
			\json_decode(
				\json_encode(
					[
						"depository" => [
							"account_subtypes" => ["auth", "transactions"]
						]
					]
				)
			),
			$response->params->account_filters
		);
	}

	public function test_access_token(): void
	{
		$response = $this->getPlaidClient()->tokens->create(
			"client_name",
			"en",
			["US"],
			new User("usr_12345"),
			[],
			access_token: "access_token"
		);

		$this->assertEquals("access_token", $response->params->access_token);
	}

	public function test_redirect_uri(): void
	{
		$response = $this->getPlaidClient()->tokens->create(
			"client_name",
			"en",
			["US"],
			new User("usr_12345"),
			[],
			redirect_uri: "http://redirect.uri"
		);

		$this->assertEquals(
			"http://redirect.uri",
			$response->params->redirect_uri
		);
	}

	public function test_android_package_name(): void
	{
		$response = $this->getPlaidClient()->tokens->create(
			"client_name",
			"en",
			["US"],
			new User("usr_12345"),
			[],
			android_package_name: "android_package_name"
		);

		$this->assertEquals("android_package_name", $response->params->android_package_name);
	}

	public function test_payment_id(): void
	{
		$response = $this->getPlaidClient()->tokens->create(
			"client_name",
			"en",
			["US"],
			new User("usr_12345"),
			[],
			payment_initiation: ["payment_id" => "pmt_12345"]
		);

		$this->assertEquals(
			(object) ["payment_id" => "pmt_12345"],
			$response->params->payment_initiation
		);
	}

	public function test_institution_id(): void
	{
		$response = $this->getPlaidClient()->tokens->create(
			"client_name",
			"en",
			["US"],
			new User("usr_12345"),
			[],
			institution_id: "institution_id"
		);

		$this->assertEquals("institution_id", $response->params->institution_id);
	}


	public function test_auth(): void
	{
		$response = $this->getPlaidClient()->tokens->create(
			"client_name",
			"en",
			["US"],
			new User("usr_12345"),
			[],
			auth: [
				"auth_type_select_enabled" => true,
				"automated_microdeposits_enabled" => true,
			]
		);

		$this->assertEquals(
			\json_decode(
				\json_encode([
					"auth_type_select_enabled" => true,
					"automated_microdeposits_enabled" => true,
				])
			),
			$response->params->auth
		);
	}

	public function test_get_token(): void
	{
		$response = $this->getPlaidClient()->tokens->get("link_token");

		$this->assertEquals("POST", $response->method);
		$this->assertEquals("2020-09-14", $response->version);
		$this->assertEquals("application/json", $response->content);
		$this->assertEquals("/link/token/get", $response->path);
		$this->assertEquals("client_id", $response->params->client_id);
		$this->assertEquals("secret", $response->params->secret);
		$this->assertEquals("link_token", $response->params->link_token);
	}
}
