<?php

namespace ChkltLabs\Plaid;

use ChkltLabs\Plaid\Internal\ApiClient;
use ChkltLabs\Plaid\Internal\AsyncTransport;
use ChkltLabs\Plaid\Internal\PrivateState;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Promise\Coroutine;
use GuzzleHttp\Promise\EachPromise;
use GuzzleHttp\Promise\PromiseInterface;

final readonly class AsyncClient
{
	use PrivateState;

	/** @internal */
	public function __construct(private ApiClient $source, private ClientInterface $http)
	{
	}

	/** @param callable(Plaid):mixed $operation */
	public function request(#[\SensitiveParameter] callable $operation): PromiseInterface
	{
		$client = $this->source->fork(new AsyncTransport($this->http));
		$fiber = new \Fiber(static fn(): mixed => $operation($client));
		return Coroutine::of(static function () use ($fiber): \Generator {
			$pending = $fiber->start();
			while (!$fiber->isTerminated()) {
				if (!$pending instanceof PromiseInterface) {
					throw new \LogicException('Only HTTP requests may suspend the workflow.');
				}
				try {
					$response = yield $pending;
				} catch (\Throwable $failure) {
					$pending = $fiber->throw($failure instanceof PlaidException ? $failure : new \RuntimeException('Async request failed.'));
					continue;
				}
				$pending = $fiber->resume($response);
			}
			yield $fiber->getReturn();
		});
	}

	/**
	 * Resolve to a keyed array in input order. Failures are isolated per operation.
	 * @param array<array-key, callable(Plaid):mixed> $operations
	 */
	public function concurrent(#[\SensitiveParameter] array $operations, int $concurrency = 4): PromiseInterface
	{
		if ($concurrency < 1) {
			throw new \InvalidArgumentException('Concurrency must be positive.');
		}
		$results = \array_fill_keys(\array_keys($operations), null);
		$requests = function () use ($operations): \Generator {
			foreach ($operations as $key => $operation) {
				yield $key => $this->request($operation);
			}
		};
		$pool = new EachPromise($requests(), [
			'concurrency' => $concurrency,
			'fulfilled' => static function (mixed $value, int|string $key) use (&$results): void {
				$results[$key] = ['value' => $value];
			},
			'rejected' => static function (mixed $reason, int|string $key) use (&$results): void {
				$results[$key] = ['error' => $reason];
			},
		]);
		return $pool->promise()->then(static function () use (&$results): array {
			return $results;
		});
	}
}
