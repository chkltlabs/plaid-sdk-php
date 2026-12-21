<?php

namespace ChkltLabs\Plaid\Internal;

use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Generated\RequestRules;
use ChkltLabs\Plaid\RequestValidator;
use ChkltLabs\Plaid\Exceptions\InvalidResponseException;

/** Shared implementation for generated models. Only schema constants select classes. */
abstract readonly class SchemaModel
{
	use RedactsDebugInfo;

	/** @var array<string,string> */
	protected const FIELDS = [];
	/** @var list<string> */
	protected const REQUIRED = [];
	protected const DISCRIMINATOR = '';
	/** @var array<string,class-string<self>> */
	protected const VARIANTS = [];

	private \stdClass $loaded;

	final private function __construct(
		#[\SensitiveParameter] private \stdClass $payload,
		private string $operation,
		private ?int $status,
		#[\SensitiveParameter] private mixed $requestId = null,
	) {
		$this->loaded = new \stdClass;
		foreach (static::REQUIRED as $key) {
			if (!\property_exists($payload, $key)) {
				$this->invalid($key);
			}
		}

		foreach (static::FIELDS as $key => $type) {
			if (!\property_exists($payload, $key)) {
				continue;
			}
			$value = $payload->{$key};
			if ($status === null) {
				$payload->{$key} = $this->convert($value, $type, $key);
			} elseif ($value !== null || \in_array($key, static::REQUIRED, true)) {
				$this->check($value, $type, $key);
			}
		}
	}

	private static function asObject(#[\SensitiveParameter] array $fields): \stdClass
	{
		/** @var \stdClass $payload */
		$payload = (object) $fields;
		return $payload;
	}

	/** @internal Named factories omit optional nulls. fromArray preserves them. */
	final protected static function fromArguments(#[\SensitiveParameter] array $fields): static
	{
		foreach ($fields as $key => $value) {
			if ($value === null && !\in_array($key, static::REQUIRED, true)) {
				unset($fields[$key]);
			}
		}
		return static::fromArray($fields);
	}

	final public static function fromArray(#[\SensitiveParameter] array $fields): static
	{
		return new static(self::asObject($fields), static::class, null);
	}

	/** @internal */
	final public static function body(#[\SensitiveParameter] self|array $request, string $operation): array
	{
		$fields = $request instanceof self ? (array) $request->payload : $request;
		foreach (\array_keys($fields) as $key) {
			$key = \strtolower((string) $key);
			if (\in_array($key, ['client_id', 'secret', 'client_secret', 'plaid-client-id', 'plaid-secret'], true)) {
				throw new InvalidRequestException($key, $operation);
			}
		}
		if ($request instanceof static && $request->status === null) {
			return $fields;
		}
		return (array) (new static(self::asObject($fields), $operation, null))->payload;
	}

	/** @internal */
	final public static function fromResponse(#[\SensitiveParameter] \stdClass $payload, string $operation, int $status): static
	{
		return new static($payload, $operation, $status, $payload->request_id ?? null);
	}

	/** @internal Additional constraints on an already normalized request. */
	final public static function validateConstraints(#[\SensitiveParameter] array $fields, string $path, string $prefix = ''): void
	{
		$rules = RequestRules::FIELDS[static::class] ?? [];
		foreach (static::FIELDS as $key => $type) {
			$value = $fields[$key] ?? null;
			if ($value === null) {
				continue;
			}
			$field = $prefix . $key;
			RequestValidator::field($value, $rules[$key] ?? [], $field, $path);
			$type = \ltrim($type, '?');
			$list = \str_starts_with($type, 'list:');
			$name = $list ? \ltrim(\substr($type, 5), '?') : $type;
			if (\in_array($name, ['string', 'int', 'float', 'bool', 'object', 'mixed'], true)) {
				continue;
			}
			/** @var class-string<SchemaModel> $model */
			$model = 'ChkltLabs\\Plaid\\Generated\\Model\\' . $name;
			foreach ($list ? $value : [$value] as $index => $record) {
				if (!$record instanceof \stdClass) {
					continue;
				}
				$variant = $model::DISCRIMINATOR;
				$nested = $variant === '' ? $model : $model::VARIANTS[$record->{$variant}];
				$nested::validateConstraints((array) $record, $path, $field . ($list ? ".{$index}." : '.'));
			}
		}
	}

	final public function raw(): \stdClass
	{
		return clone $this->payload;
	}

	final public function __isset(string $name): bool
	{
		return isset($this->payload->{$name});
	}

	/** Materialize nested models only for fields the caller reads. */
	final public function __get(string $name): mixed
	{
		$value = $this->payload->{$name} ?? null;
		$type = static::FIELDS[$name] ?? null;
		if ($value === null || $type === null) {
			return $value;
		}
		if (\is_scalar($value)) {
			return \ltrim($type, '?') === 'float' ? (float) $value : $value;
		}
		return $this->loaded->{$name} ??= $this->convert($value, $type, $name, true);
	}

	private function check(#[\SensitiveParameter] mixed $value, string $type, string $key): void
	{
		if ($value === null && \str_starts_with($type, '?')) {
			return;
		}

		$type = \ltrim($type, '?');
		$valid = match (true) {
			\str_starts_with($type, 'list:') => \is_array($value) && \array_is_list($value),
			$type === 'string' => \is_string($value),
			$type === 'int' => \is_int($value),
			$type === 'bool' => \is_bool($value),
			$type === 'float' => \is_float($value) || \is_int($value),
			$type === 'mixed' => true,
			default => $value instanceof \stdClass || ($this->status === null &&
				($value instanceof self || (\is_array($value) && ($value === [] || !\array_is_list($value))))),
		};
		if (!$valid) {
			$this->invalid($key);
		}
	}

	private function convert(#[\SensitiveParameter] mixed $value, string $type, string $key, bool $read = false): mixed
	{
		$this->check($value, $type, $key);
		if ($value === null) {
			return null;
		}
		$type = \ltrim($type, '?');
		if (\str_starts_with($type, 'list:')) {
			$result = [];
			foreach ($value as $index => $item) {
				$result[] = $this->convert($item, \substr($type, 5), "{$key}.{$index}", $read);
			}
			return $result;
		}
		if ($type === 'float') {
			return (float) $value;
		}
		if (\in_array($type, ['string', 'bool', 'int', 'mixed'], true)) {
			return $value;
		}

		$data = $value instanceof self ? $value->payload : (object) $value;
		if ($type === 'object') {
			return $data;
		}
		/** @var class-string<SchemaModel> $class */
		$class = 'ChkltLabs\\Plaid\\Generated\\Model\\' . $type;
		if ($class::DISCRIMINATOR !== '') {
			$tag = $data->{$class::DISCRIMINATOR} ?? null;
			if (!\is_string($tag) || !isset($class::VARIANTS[$tag])) {
				$this->invalid($key);
			}
			$class = $class::VARIANTS[$tag];
		}
		if ($value instanceof self && !$value instanceof $class) {
			$this->invalid($key);
		}

		$model = new $class($this->status === null ? clone $data : $data, $this->operation, $this->status, $this->requestId);
		return $read ? $model : $model->payload;
	}

	private function invalid(string $field): never
	{
		if ($this->status === null) {
			throw new InvalidRequestException($field, $this->operation);
		}
		throw new InvalidResponseException($this->operation, $this->status, $this->requestId);
	}
}
