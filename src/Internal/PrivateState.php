<?php

namespace ChkltLabs\Plaid\Internal;

/** @internal Clients and resources hold credentials and live HTTP dependencies. */
trait PrivateState
{
	use RedactsDebugInfo;

	final public function __serialize(): never
	{
		throw new \LogicException('Create a Plaid client inside the worker instead of serializing it.');
	}

	final public function __unserialize(#[\SensitiveParameter] array $data): never
	{
		throw new \LogicException('Serialized Plaid clients and resources cannot be restored.');
	}
}
