<?php

namespace ChkltLabs\Plaid;

use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Generated\RequestRules;
use ChkltLabs\Plaid\Internal\SchemaModel;

final class RequestValidator
{
	/** Validate a request body locally. Unknown fields and enum strings remain open. */
	public static function validate(string $path, #[\SensitiveParameter] SchemaModel|array $request): void
	{
		$path = \ltrim($path, '/');
		$model = RequestRules::MODELS[$path] ?? throw new InvalidRequestException('operation');
		$model::validateConstraints($model::body($request, $path), $path);
	}

	/** @internal */
	public static function field(#[\SensitiveParameter] mixed $value, array $rules, string $key, string $path): void
	{
		if ($rules === [] || $value === null) {
			return;
		}
		$valid = true;
		if (\is_int($value) || \is_float($value)) {
			$valid = $value >= ($rules['minimum'] ?? -INF) && $value <= ($rules['maximum'] ?? INF);
		} elseif (\is_array($value)) {
			$count = \count($value);
			$valid = $count >= ($rules['minItems'] ?? 0) && $count <= ($rules['maxItems'] ?? PHP_INT_MAX);
			if ($rules['uniqueItems'] ?? false) {
				$valid = $valid && \count(\array_unique($value, SORT_REGULAR)) === $count;
			}
			if (isset($rules['items'])) {
				foreach ($value as $index => $item) {
					self::field($item, $rules['items'], "{$key}.{$index}", $path);
				}
			}
		} elseif (\is_string($value)) {
			if (isset($rules['minLength']) || isset($rules['maxLength'])) {
				$length = \preg_match_all('/./us', $value);
				$valid = $length !== false && $length >= ($rules['minLength'] ?? 0) && $length <= ($rules['maxLength'] ?? PHP_INT_MAX);
			}
			if (isset($rules['pattern'])) {
				$valid = $valid && \preg_match('~' . $rules['pattern'] . '~D', $value) === 1;
			}
			$valid = $valid && match ($rules['format'] ?? '') {
				'date' => self::date($value),
				'date-time' => self::date(\substr($value, 0, 10))
					&& \preg_match('/\A.{10}T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d+)?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)\z/i', $value) === 1,
				'url' => \filter_var($value, FILTER_VALIDATE_URL) !== false,
				'uri' => \preg_match('/\A[a-z][a-z0-9+.-]*:[^\s]+\z/i', $value) === 1,
				'uuid' => \preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/i', $value) === 1,
				'email' => \filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
				default => true,
			};
		}
		if (!$valid) {
			throw new InvalidRequestException($key, $path);
		}
	}

	private static function date(#[\SensitiveParameter] string $date): bool
	{
		return \preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $parts) === 1
			&& \checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
	}
}
