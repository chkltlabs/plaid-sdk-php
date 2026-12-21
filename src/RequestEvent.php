<?php

namespace ChkltLabs\Plaid;

use Psr\Log\LoggerInterface;

final readonly class RequestEvent
{
	/** @internal */
	public function __construct(
		public string $endpoint,
		public float $durationMs,
		public ?int $statusCode,
		public ?string $requestId,
		public ?string $errorCode,
		public int $attempts,
	) {
	}

	public static function logger(LoggerInterface $logger): \Closure
	{
		return static function (self $event) use ($logger): void {
			$logger->info('Plaid HTTP request', (array) $event);
		};
	}
}
