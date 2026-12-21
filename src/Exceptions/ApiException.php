<?php

namespace ChkltLabs\Plaid\Exceptions;

use ChkltLabs\Plaid\PlaidException;

final class ApiException extends PlaidException
{
	private readonly ?string $errorType;
	private readonly ?string $errorCode;

	/** @internal */
	public function __construct(string $operation, int $status, #[\SensitiveParameter] ?object $payload = null)
	{
		$this->errorType = self::identifier($payload->error_type ?? null);
		$this->errorCode = self::identifier($payload->error_code ?? null);
		parent::__construct('Plaid rejected the request.', $operation, $status, self::identifier($payload->request_id ?? null));
	}

	public function errorType(): ?string
	{
		return $this->errorType;
	}

	public function errorCode(): ?string
	{
		return $this->errorCode;
	}

	#[\Override]
	public function httpStatus(): int
	{
		return $this->getCode();
	}

	/** @return array<string,int|string> */
	#[\Override]
	public function getLogContext(): array
	{
		return parent::getLogContext() + \array_filter([
			'error_type' => $this->errorType,
			'error_code' => $this->errorCode,
		], static fn($value) => $value !== null);
	}
}
