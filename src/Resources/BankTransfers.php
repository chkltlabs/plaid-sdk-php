<?php

namespace ChkltLabs\Plaid\Resources;

use DateTime;
use ChkltLabs\Plaid\Entities\AccountHolder;
use ChkltLabs\Plaid\PlaidException;

final readonly class BankTransfers extends AbstractResource
{
	/** @return \Generator<int, \stdClass> */
	public function iterate(#[\SensitiveParameter] array $request = [], int $maxPages = 1000): \Generator
	{
		$pagination = new \ChkltLabs\Plaid\Pagination(new \ChkltLabs\Plaid\Generated\Api($this->api));
		return $pagination->iterate('bankTransferList', $request, $maxPages);
	}

	/**
	 * Create a new bank transfer.
	 *
	 * @param string $access_token
	 * @param string $idempotency_key
	 * @param string $type
	 * @param string $account_id
	 * @param string $network
	 * @param string $amount
	 * @param string $currency_code
	 * @param AccountHolder $account_holder
	 * @param string $description
	 * @param string|null $ach_class
	 * @param string|null $custom_tag
	 * @param array $metadata
	 * @param string|null $origination_account_id
	 * @throws PlaidException
	 * @return object
	 * @deprecated Deprecated by Plaid.
	 */
	public function create(
		#[\SensitiveParameter] string $access_token,
		#[\SensitiveParameter] string $idempotency_key,
		string $type,
		#[\SensitiveParameter] string $account_id,
		string $network,
		string $amount,
		string $currency_code,
		#[\SensitiveParameter] AccountHolder $account_holder,
		#[\SensitiveParameter] string $description,
		?string $ach_class = null,
		#[\SensitiveParameter] ?string $custom_tag = null,
		#[\SensitiveParameter] array $metadata = [],
		#[\SensitiveParameter] ?string $origination_account_id = null): object
	{
		$params = [
			"access_token" => $access_token,
			"idempotency_key" => $idempotency_key,
			"type" => $type,
			"account_id" => $account_id,
			"network" => $network,
			"amount" => $amount,
			"iso_currency_code" => $currency_code,
			"description" => \substr($description, 0, 10),
			"user" => $account_holder->toArray(),
			"metadata" => $metadata !== [] ? (object) $metadata : null
		];

		if ($ach_class !== null) {
			$params["ach_class"] = $ach_class;
		}

		if ($custom_tag !== null) {
			$params["custom_tag"] = $custom_tag;
		}

		if ($origination_account_id !== null) {
			$params["origination_account_id"] = $origination_account_id;
		}

		return $this->api->post('bank_transfer/create', $params);
	}

	/**
	 * Cancel a bank transfer.
	 *
	 * @param string $bank_transfer_id
	 * @return object
	 * @deprecated Deprecated by Plaid.
	 */
	public function cancel(#[\SensitiveParameter] string $bank_transfer_id): object
	{
		$params = [
			"bank_transfer_id" => $bank_transfer_id
		];

		return $this->api->post('bank_transfer/cancel', $params);
	}

	/**
	 * Get details about a bank transfer.
	 *
	 * @param string $bank_transfer_id
	 * @return object
	 * @deprecated Deprecated by Plaid.
	 */
	public function get(#[\SensitiveParameter] string $bank_transfer_id): object
	{
		$params = [
			"bank_transfer_id" => $bank_transfer_id
		];

		return $this->api->post('bank_transfer/get', $params);
	}

	/**
	 * Get list of bank transfers.
	 *
	 * @param DateTime|null $start_date
	 * @param DateTime|null $end_date
	 * @param integer|null $count
	 * @param integer|null $offset
	 * @param string|null $direction
	 * @param string|null $origination_account_id
	 * @return object
	 * @deprecated Deprecated by Plaid.
	 */
	public function list(
		?DateTime $start_date = null,
		?DateTime $end_date = null,
		?int $count = null,
		?int $offset = null,
		?string $direction = null,
		#[\SensitiveParameter] ?string $origination_account_id = null): object
	{
		$params = [];

		if ($start_date !== null) {
			$params["start_date"] = $start_date->format("c");
		}

		if ($end_date !== null) {
			$params["end_date"] = $end_date->format("c");
		}

		if ($count !== null) {
			$params["count"] = $count;
		}

		if ($offset !== null) {
			$params["offset"] = $offset;
		}

		if ($direction !== null) {
			$params["direction"] = $direction;
		}

		if ($origination_account_id !== null) {
			$params["origination_account_id"] = $origination_account_id;
		}

		return $this->api->post('bank_transfer/list', $params);
	}

	/**
	 * Get list of bank transfer events.
	 *
	 * @param DateTime|null $start_date
	 * @param DateTime|null $end_date
	 * @param string|null $bank_transfer_id
	 * @param string|null $account_id
	 * @param string|null $bank_transfer_type
	 * @param array<string> $event_type
	 * @param integer|null $count
	 * @param integer|null $offset
	 * @param string|null $direction
	 * @param string|null $origination_account_id
	 * @return object
	 */
	public function listEvents(
		?DateTime $start_date = null,
		?DateTime $end_date = null,
		#[\SensitiveParameter] ?string $bank_transfer_id = null,
		#[\SensitiveParameter] ?string $account_id = null,
		?string $bank_transfer_type = null,
		array $event_type = [],
		?int $count = null,
		?int $offset = null,
		?string $direction = null,
		#[\SensitiveParameter] ?string $origination_account_id = null): object
	{
		$params = [];

		if ($start_date !== null) {
			$params["start_date"] = $start_date->format("c");
		}

		if ($end_date !== null) {
			$params["end_date"] = $end_date->format("c");
		}

		if ($bank_transfer_id !== null) {
			$params["bank_transfer_id"] = $bank_transfer_id;
		}

		if ($account_id !== null) {
			$params["account_id"] = $account_id;
		}

		if ($bank_transfer_type !== null) {
			$params["bank_transfer_type"] = $bank_transfer_type;
		}

		if ($event_type !== []) {
			$params["event_types"] = $event_type;
		}

		if ($count !== null) {
			$params["count"] = $count;
		}

		if ($offset !== null) {
			$params["offset"] = $offset;
		}

		if ($direction !== null) {
			$params["direction"] = $direction;
		}

		if ($origination_account_id !== null) {
			$params["origination_account_id"] = $origination_account_id;
		}

		return $this->api->post('bank_transfer/event/list', $params);
	}

	/**
	 * Sync bank transfer events.
	 *
	 * @param int $after_id
	 * @param integer|null $count
	 * @return object
	 */
	public function syncEvents(#[\SensitiveParameter] int $after_id, ?int $count = null): object
	{
		$params = [
			"after_id" => $after_id
		];

		if ($count !== null) {
			$params["count"] = $count;
		}

		return $this->api->post('bank_transfer/event/sync', $params);
	}

	/**
	 * Migrate an account.
	 *
	 * @param string $account_number
	 * @param string $routing_number
	 * @param string $account_type
	 * @return object
	 * @deprecated Deprecated by Plaid.
	 */
	public function migrateAccount(
		#[\SensitiveParameter] string $account_number,
		#[\SensitiveParameter] string $routing_number,
		string $account_type,
		#[\SensitiveParameter] ?string $wire_routing_number = null,
	): object
	{
		$params = [
			"account_number" => $account_number,
			"routing_number" => $routing_number,
			"account_type" => $account_type
		];

		if ($wire_routing_number !== null) {
			$params["wire_routing_number"] = $wire_routing_number;
		}

		return $this->api->post('bank_transfer/migrate_account', $params);
	}

	/**
	 * Get the origination account balance.
	 *
	 * @param string|null $origination_account_id
	 * @return object
	 * @deprecated Deprecated by Plaid.
	 */
	public function getOriginationAccountBalance(#[\SensitiveParameter] ?string $origination_account_id = null): object
	{
		$params = [];

		if ($origination_account_id !== null) {
			$params["origination_account_id"] = $origination_account_id;
		}

		return $this->api->post('bank_transfer/balance/get', $params);
	}
}
