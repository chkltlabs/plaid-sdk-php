<?php

namespace ChkltLabs\Plaid\Requests;

use ChkltLabs\Plaid\Entities\AccountFilters;
use ChkltLabs\Plaid\Entities\User;
use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Internal\RedactsDebugInfo;

/** An immutable request for /link/token/create. */
final readonly class LinkTokenRequest
{
	use RedactsDebugInfo;

	private const OPERATION = 'link/token/create';

	/** @param array<string,mixed> $fields */
	private function __construct(#[\SensitiveParameter] private array $fields)
	{
	}

	/**
	 * @param list<string> $products
	 * @param list<string> $countryCodes
	 */
	public static function forNewItem(
		string $clientName,
		#[\SensitiveParameter] User $user,
		array $products,
		array $countryCodes,
		string $language,
	): self {
		return self::fromArray([
			'client_name' => $clientName,
			'language' => $language,
			'country_codes' => $countryCodes,
			'user' => $user->toArray(),
			'products' => $products,
		]);
	}

	/** @param list<string> $countryCodes */
	public static function forUpdate(
		string $clientName,
		#[\SensitiveParameter] User $user,
		#[\SensitiveParameter] string $accessToken,
		array $countryCodes,
		string $language,
	): self {
		return self::fromArray([
			'client_name' => $clientName,
			'language' => $language,
			'country_codes' => $countryCodes,
			'user' => $user->toArray(),
			'access_token' => $accessToken,
		]);
	}

	/**
	 * Accept additional Plaid fields without requiring a new SDK release.
	 *
	 * @param array<string,mixed> $fields
	 * @throws InvalidRequestException
	 */
	public static function fromArray(#[\SensitiveParameter] array $fields): self
	{
		self::requireString($fields['client_name'] ?? null, 'client_name');
		self::requireString($fields['language'] ?? null, 'language');
		self::requireList($fields['country_codes'] ?? null, 'country_codes');

		foreach ($fields as $field => $value) {
			$key = \strtolower($field);
			if (\in_array($key, ['client_id', 'client_secret', 'secret', 'plaid-client-id', 'plaid-secret'], true)) {
				throw new InvalidRequestException($key, self::OPERATION);
			}

			match ($field) {
				'access_token', 'user_id', 'user_token', 'institution_id', 'android_package_name',
				'link_customization_name', 'consumer_report_permissible_purpose', 'webhook', 'redirect_uri'
					=> self::requireString($value, $field),
				'products', 'access_tokens', 'optional_products', 'required_if_supported_products', 'additional_consented_products'
					=> self::requireList($value, $field),
				'user', 'account_filters', 'institution_data', 'eu_config', 'payment_initiation',
				'income_verification', 'cra_options', 'auth', 'transfer', 'update', 'identity_verification',
				'statements', 'investments', 'investments_auth', 'hosted_link', 'transactions', 'identity'
					=> self::requireObject($value, $field),
				'enable_multi_item_link' => self::requireBool($value, $field),
				default => null,
			};
		}

		if (isset($fields['user']) || !isset($fields['user_id'])) {
			$user = (array) ($fields['user'] ?? []);
			self::requireString($user['client_user_id'] ?? null, 'user.client_user_id');
		}

		$update = (array) ($fields['update'] ?? []);
		foreach (['user', 'account_selection_enabled'] as $field) {
			if (\array_key_exists($field, $update)) {
				self::requireBool($update[$field], "update.{$field}");
			}
		}
		if (!isset($fields['products']) && !isset($fields['access_token']) && !isset($fields['access_tokens']) && !($update['user'] ?? false)) {
			throw new InvalidRequestException('products', self::OPERATION);
		}

		return new self(self::snapshot($fields));
	}

	public function withWebhook(#[\SensitiveParameter] string $webhook): self
	{
		self::requireString($webhook, 'webhook');
		return new self(['webhook' => $webhook] + $this->fields);
	}

	public function withRedirectUri(#[\SensitiveParameter] string $redirectUri): self
	{
		self::requireString($redirectUri, 'redirect_uri');
		return new self(['redirect_uri' => $redirectUri] + $this->fields);
	}

	public function withAccountFilters(AccountFilters $filters): self
	{
		return self::fromArray(['account_filters' => $filters->toArray()] + $this->fields);
	}

	public function withMultiItemLink(bool $enabled): self
	{
		return new self(['enable_multi_item_link' => $enabled] + $this->fields);
	}

	/** @return array<string,mixed> */
	public function toArray(): array
	{
		return self::snapshot($this->fields);
	}

	/**
	 * Detach object and reference values while preserving JSON lists and objects.
	 *
	 * @template TKey of array-key
	 * @param array<TKey, mixed> $values
	 * @return array<TKey, mixed>
	 */
	private static function snapshot(#[\SensitiveParameter] array $values, int $depth = 0): array
	{
		if ($depth >= 64) {
			throw new InvalidRequestException('body', self::OPERATION);
		}
		$copy = [];
		foreach ($values as $key => $value) {
			$copy[$key] = match (true) {
				$value instanceof \stdClass => (object) self::snapshot((array) $value, $depth + 1),
				\is_array($value) => self::snapshot($value, $depth + 1),
				\is_scalar($value), $value === null => $value,
				default => throw new InvalidRequestException('body', self::OPERATION),
			};
		}
		return $copy;
	}

	private static function requireBool(#[\SensitiveParameter] mixed $value, string $field): void
	{
		if (!\is_bool($value)) {
			throw new InvalidRequestException($field, self::OPERATION);
		}
	}

	private static function requireObject(#[\SensitiveParameter] mixed $value, string $field): void
	{
		if (!($value instanceof \stdClass) && (!\is_array($value) || \array_is_list($value))) {
			throw new InvalidRequestException($field, self::OPERATION);
		}
	}

	private static function requireString(#[\SensitiveParameter] mixed $value, string $field): void
	{
		if (!\is_string($value) || \trim($value) === '') {
			throw new InvalidRequestException($field, self::OPERATION);
		}
	}

	private static function requireList(#[\SensitiveParameter] mixed $value, string $field): void
	{
		if (!\is_array($value) || !\array_is_list($value) || $value === []) {
			throw new InvalidRequestException($field, self::OPERATION);
		}

		foreach ($value as $index => $entry) {
			self::requireString($entry, "{$field}.{$index}");
		}
	}
}
