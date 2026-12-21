<?php

namespace ChkltLabs\Plaid\Internal;

/** @internal Keep credentials and personal information out of var_dump and print_r. */
trait RedactsDebugInfo
{
	public function __debugInfo(): array
	{
		return [];
	}
}
