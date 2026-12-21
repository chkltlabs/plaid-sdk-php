<?php

namespace ChkltLabs\Plaid\Webhooks;

/** Dispatch a verified event to one application handler. Exceptions propagate. */
final class WebhookRouter
{
	/** @var array<class-string<Webhook>, callable> */
	private array $handlers = [];

	/**
	 * @template T of Webhook
	 * @param class-string<T> $eventClass
	 * @param callable(T):void $handler
	 */
	public function on(string $eventClass, callable $handler): self
	{
		$this->handlers[$eventClass] = $handler;
		return $this;
	}

	/** Returns false for unhandled events. */
	public function dispatch(#[\SensitiveParameter] Webhook $event): bool
	{
		$handler = $this->handlers[$event::class] ?? null;
		if ($handler === null) {
			return false;
		}
		$handler($event);
		return true;
	}
}
