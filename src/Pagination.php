<?php

namespace ChkltLabs\Plaid;

use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Exceptions\PaginationException;
use ChkltLabs\Plaid\Generated\Api;
use ChkltLabs\Plaid\Generated\PaginationMap;
use ChkltLabs\Plaid\Internal\PageGuard;
use ChkltLabs\Plaid\Internal\PrivateState;
use ChkltLabs\Plaid\Internal\SchemaModel;

final readonly class Pagination
{
	use PrivateState;

	/** @internal */
	public function __construct(private Api $api)
	{
	}

	/** @return \Generator<int, \stdClass> */
	public function iterate(string $operation, #[\SensitiveParameter] array $request = [], int $maxPages = 1000): \Generator
	{
		foreach ($this->pages($operation, $request, $maxPages) as $page) {
			$field = PaginationMap::OPERATIONS[$operation][2];
			foreach ($page->raw()->{$field} as $record) {
				if (!$record instanceof \stdClass) {
					throw new PaginationException(PaginationMap::OPERATIONS[$operation][0]);
				}
				yield $record;
			}
		}
	}

	/** @return \Generator<int, SchemaModel> */
	public function pages(string $operation, #[\SensitiveParameter] array $request = [], int $maxPages = 1000): \Generator
	{
		[$path, $key, $field, $continuation] = PaginationMap::OPERATIONS[$operation]
			?? throw new InvalidRequestException('operation');
		$guard = new PageGuard($path, $maxPages);
		if ($key === 'options.offset') {
			$options = $request['options'] ?? [];
			$request['options'] = (array) ($options instanceof SchemaModel ? $options->raw() : $options);
			$position = $request['options']['offset'] ?? 0;
		} elseif ($key !== 'cursor') {
			$position = $request[$key] ?? 0;
		} else {
			$position = $request['cursor'] ?? null;
		}

		while (true) {
			if ($key === 'cursor' ? ($position !== null && !\is_string($position)) : (!\is_int($position) || $position < 0)) {
				throw new InvalidRequestException($key, $path);
			}
			$guard->visit($position);
			if ($key === 'options.offset') {
				$request['options']['offset'] = $position;
			} elseif ($position !== null) {
				$request[$key] = $position;
			}
			/** @var SchemaModel $page */
			$page = $this->api->{$operation}($request);
			$data = $page->raw();
			$rows = $data->{$field};
			$more = $data->has_more ?? null;
			yield $page;
			if ($more === false) {
				return;
			}
			if ($key === 'cursor') {
				$position = $data->{$continuation} ?? null;
				if ($position === null || $position === '') {
					if ($more === true) {
						throw new PaginationException($path);
					}
					return;
				}
				continue;
			}

			$total = $continuation !== '' ? $data->{$continuation} : null;
			if ($rows === []) {
				if ($more === true || ($total !== null && $position < $total)) {
					throw new PaginationException($path);
				}
				return;
			}
			if ($key === 'after_id') {
				$last = $rows[\count($rows) - 1]->event_id ?? null;
				if (!\is_int($last) || $last <= $position) {
					throw new PaginationException($path);
				}
				$position = $last;
			} else {
				$position = (int) $position + \count($rows);
				if ($total !== null && $position >= $total) {
					return;
				}
			}
		}
	}
}
