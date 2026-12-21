<?php

namespace ChkltLabs\Plaid;

use Psr\Http\Message\ResponseInterface;

class PlaidRequestException extends PlaidException
{
	/**
	 * Get the response payload.
	 *
	 * @var object|null
	 */
	protected $response;

	/**
	 * PlaidRequestException constructor.
	 *
	 * @param ResponseInterface $responseInterface
	 */
	public function __construct(#[\SensitiveParameter] ResponseInterface $responseInterface)
	{
		$response = \json_decode($responseInterface->getBody()->getContents());

		$this->code = $responseInterface->getStatusCode();

		if( \is_object($response) ){
			$this->response = $response;
			$this->message = (string) ($this->response->display_message ?? $responseInterface->getReasonPhrase());
		}

		else {
			$this->message = $responseInterface->getReasonPhrase();
		}
	}

	/**
	 * Get the Plaid specific error payload.
	 *
	 * @return object|null
	 */
	public function getResponse(): ?object
	{
		return $this->response;
	}

	/**
	 * Limit log context to the HTTP status and Plaid diagnostic identifiers.
	 *
	 * @return array<string,int|string>
	 */
	public function getLogContext(): array
	{
		$context = ["http_status" => $this->getCode()];

		foreach( ["error_type", "error_code", "request_id"] as $field ){
			$value = $this->response->{$field} ?? null;
			if( \is_string($value) && \preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $value) ){
				$context[$field] = $value;
			}
		}

		return $context;
	}
}
