<?php

namespace ChkltLabs\Plaid\Responses;

use ChkltLabs\Plaid\Exceptions\InvalidResponseException;

abstract readonly class JsonResponse
{
	public string $request_id;

	/** @internal */
	protected function __construct(
		#[\SensitiveParameter] private \stdClass $payload,
		private string $operation,
		private int $status,
	) {
		$this->request_id = $this->string('request_id');
	}

	final public function raw(): \stdClass
	{
		return $this->payload;
	}

	final public function __debugInfo(): array
	{
		return ['operation' => $this->operation];
	}

	protected function string(string $field): string
	{
		$value = $this->payload->{$field} ?? null;
		if (!\is_string($value) || $value === '') {
			$this->invalid();
		}
		return $value;
	}

	protected function invalid(): never
	{
		throw new InvalidResponseException($this->operation, $this->status, $this->payload->request_id ?? null);
	}
}
