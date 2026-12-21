<?php

namespace ChkltLabs\Plaid\Exceptions;

use ChkltLabs\Plaid\PlaidException;

final class ApiException extends PlaidException
{
	private readonly ?string $reason;
	private readonly ?int $retryAfter;
	private readonly ?string $errorType;
	private readonly ?string $errorCode;

	/** @internal */
	public function __construct(string $operation, int $status, #[\SensitiveParameter] ?object $payload = null, ?string $retryAfter = null)
	{
		$reason = $payload->error_code_reason ?? null;
		$this->reason = \in_array($reason, [
			'OAUTH_INVALID_TOKEN', 'OAUTH_CONSENT_EXPIRED', 'OAUTH_USER_REVOKED', 'SANDBOX_ITEM_EXPIRED',
		], true) ? $reason : null;
		$this->retryAfter = self::parseRetryAfter($retryAfter);
		$this->errorType = self::identifier($payload->error_type ?? null);
		$this->errorCode = self::identifier($payload->error_code ?? (\str_starts_with($operation, 'oauth/') ? ($payload->error ?? null) : null));
		parent::__construct('Plaid rejected the request.', $operation, $status, self::identifier($payload->request_id ?? null));
	}

	private static function parseRetryAfter(?string $value): ?int
	{
		if ($value === null || $value === '') {
			return null;
		}
		if (\preg_match('/\A[0-9]+\z/', $value)) {
			return (int) $value;
		}
		if (!\preg_match('/\A[A-Za-z]{3}, \d{2} [A-Za-z]{3} \d{4} \d\d:\d\d:\d\d GMT\z/', $value)) {
			return null;
		}
		$date = \strtotime($value);
		return $date === false ? null : \max(0, $date - \time());
	}

	public function retryAfter(): ?int
	{
		return $this->retryAfter;
	}

	public function errorCodeReason(): ?string
	{
		return $this->reason;
	}

	public function isRateLimited(): bool
	{
		return $this->httpStatus() === 429 || $this->errorType === 'RATE_LIMIT_EXCEEDED';
	}

	public function requiresReauthentication(): bool
	{
		return !$this->isConsentRevoked() && ($this->errorCode === 'ITEM_LOGIN_REQUIRED'
			|| \in_array($this->reason, ['OAUTH_CONSENT_EXPIRED', 'OAUTH_INVALID_TOKEN'], true));
	}

	public function isProductNotReady(): bool
	{
		return $this->errorCode === 'PRODUCT_NOT_READY';
	}

	public function isInstitutionUnavailable(): bool
	{
		return \in_array($this->errorCode, ['INSTITUTION_DOWN', 'INSTITUTION_NOT_RESPONDING', 'INSTITUTION_NOT_AVAILABLE'], true);
	}

	public function isConsentRevoked(): bool
	{
		return $this->reason === 'OAUTH_USER_REVOKED' || $this->errorCode === 'USER_PERMISSION_REVOKED';
	}

	public function isPaginationMutation(): bool
	{
		return $this->errorCode === 'TRANSACTIONS_SYNC_MUTATION_DURING_PAGINATION';
	}

	public function isInvalidAccessToken(): bool
	{
		return $this->errorCode === 'INVALID_ACCESS_TOKEN';
	}

	public function isTransient(): bool
	{
		return $this->isRateLimited() || $this->isInstitutionUnavailable() || $this->isProductNotReady()
			|| \in_array($this->httpStatus(), [408, 500, 502, 503, 504], true);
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
