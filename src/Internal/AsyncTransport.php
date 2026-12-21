<?php

namespace ChkltLabs\Plaid\Internal;

use GuzzleHttp\ClientInterface as Guzzle;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** @internal Suspend a single SDK workflow at each HTTP boundary. */
final class AsyncTransport implements ClientInterface
{
	use PrivateState;

	public int $delay = 0;

	public function __construct(public readonly Guzzle $client)
	{
	}

	#[\Override]
	public function sendRequest(#[\SensitiveParameter] RequestInterface $request): ResponseInterface
	{
		if (\Fiber::getCurrent() === null) {
			throw new \LogicException('An async client can only run inside its workflow.');
		}
		$options = ['allow_redirects' => false, 'http_errors' => false, 'delay' => $this->delay];
		$this->delay = 0;
		try {
			return \Fiber::suspend($this->client->sendAsync($request, $options));
		} catch (\Throwable) {
			throw new \RuntimeException('Async request failed.');
		}
	}
}
