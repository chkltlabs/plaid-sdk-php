<?php

namespace ChkltLabs\Plaid\Internal;

use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Exceptions\PaginationException;

/** @internal */
final class PageGuard
{
	private array $seen = [];

	public function __construct(private readonly string $path, private readonly int $maxPages)
	{
		if ($maxPages < 1) {
			throw new InvalidRequestException('maxPages', $path);
		}
	}

	public function visit(#[\SensitiveParameter] string|int|null $cursor): void
	{
		$key = (string) $cursor;
		if (isset($this->seen[$key]) || \count($this->seen) >= $this->maxPages || ($key === '' && $this->seen !== [])) {
			throw new PaginationException($this->path);
		}
		$this->seen[$key] = true;
	}
}
