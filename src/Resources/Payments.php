<?php

namespace ChkltLabs\Plaid\Resources;

use ChkltLabs\Plaid\Entities\BacsAccount;
use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Entities\PaymentSchedule;
use ChkltLabs\Plaid\Entities\RecipientAddress;
use ChkltLabs\Plaid\PlaidException;

final readonly class Payments extends AbstractResource
{
	/**
	 * Create a recipient request for payment initiation.
	 *
	 * @param string $name
	 * @param mixed $account BacsAccount or IBAN string.
	 * @param RecipientAddress|null $address
	 * @throws PlaidException
	 * @return object
	 */
	public function createRecipient(
		#[\SensitiveParameter] string $name,
		#[\SensitiveParameter] $account,
		#[\SensitiveParameter] ?RecipientAddress $address = null,
	): object
	{
		$params = [
			"name" => $name
		];

		if ($address !== null) {
			$params["address"] = (object) $address->toArray();
		}

		if (\is_string($account)) {
			$params["iban"] = $account;
		} elseif ($account instanceof BacsAccount) {
			$params["bacs"] = $account->toArray();
		} else {
			throw new InvalidRequestException('account', 'payment_initiation/recipient/create');
		}

		return $this->api->post('payment_initiation/recipient/create', $params);
	}

	/**
	 * Get a recipient request from a payment inititiation.
	 *
	 * @param string $recipient_id
	 * @throws PlaidException
	 * @return object
	 */
	public function getRecipient(#[\SensitiveParameter] string $recipient_id): object
	{
		$params = [
			"recipient_id" => $recipient_id
		];

		return $this->api->post('payment_initiation/recipient/get', $params);
	}

	/**
	 * List out all recipients for payment initiations.
	 *
	 * @throws PlaidException
	 * @return object
	 */
	public function listRecipients(): object
	{
		return $this->api->post('payment_initiation/recipient/list');
	}

	/**
	 * Create a payment request.
	 *
	 * @param string $recipient_id
	 * @param string $reference
	 * @param float $amount
	 * @param string $currency
	 * @param PaymentSchedule|null $payment_schedule
	 * @throws PlaidException
	 * @return object
	 */
	public function create(
		#[\SensitiveParameter] string $recipient_id,
		#[\SensitiveParameter] string $reference,
		float $amount,
		string $currency,
		?PaymentSchedule $payment_schedule = null,
	): object
	{
		$params = [
			"recipient_id" => $recipient_id,
			"reference" => $reference,
			"amount" => [
				"value" => $amount,
				"currency" => $currency
			]
		];

		if ($payment_schedule !== null) {
			$params["schedule"] = [
				"interval" => $payment_schedule->getInterval(),
				"interval_execution_day" => $payment_schedule->getIntervalExecutionDay(),
				"start_date" => $payment_schedule->getStartDate()->format("Y-m-d")
			];
		}

		return $this->api->post('payment_initiation/payment/create', $params);
	}

	/**
	 * Create a payment token.
	 *
	 * @param string $payment_id
	 * @throws PlaidException
	 * @return object
	 */
	public function createToken(#[\SensitiveParameter] string $payment_id): object
	{
		$params = [
			"payment_id" => $payment_id
		];

		return $this->api->post('payment_initiation/payment/token/create', $params);
	}

	/**
	 * Get payment details.
	 *
	 * @param string $payment_id
	 * @throws PlaidException
	 * @return object
	 */
	public function get(#[\SensitiveParameter] string $payment_id): object
	{
		$params = [
			"payment_id" => $payment_id
		];

		return $this->api->post('payment_initiation/payment/get', $params);
	}

	/**
	 * List all payments.
	 *
	 * @param array $options
	 * @throws PlaidException
	 * @return object
	 */
	public function list(#[\SensitiveParameter] array $options = []): object
	{
		$params = [
			"options" => (object) $options
		];

		return $this->api->post('payment_initiation/payment/list', $params);
	}
}
