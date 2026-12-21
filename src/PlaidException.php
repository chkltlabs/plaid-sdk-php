<?php

namespace ChkltLabs\Plaid;

abstract class PlaidException extends \RuntimeException
{
	protected function __construct(
		string $message,
		private readonly string $operation,
		private readonly ?int $status = null,
		private readonly ?string $requestId = null,
	) {
		parent::__construct($message, $status ?? 0);
	}

	public function operation(): string
	{
		return $this->operation;
	}

	public function httpStatus(): ?int
	{
		return $this->status;
	}

	public function requestId(): ?string
	{
		return $this->requestId;
	}

	protected static function identifier(#[\SensitiveParameter] mixed $value): ?string
	{
		return \is_string($value) && \preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $value) ? $value : null;
	}

	/** @return array<string,int|string> */
	public function getLogContext(): array
	{
		return \array_filter([
			'operation' => $this->operation,
			'http_status' => $this->status,
			'request_id' => $this->requestId,
		], static fn($value) => $value !== null);
	}

	final public function __debugInfo(): array
	{
		return $this->getLogContext();
	}
}
