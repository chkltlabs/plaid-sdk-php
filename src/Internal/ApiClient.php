<?php

namespace ChkltLabs\Plaid\Internal;

use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Exceptions\ApiException;
use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Exceptions\InvalidResponseException;
use ChkltLabs\Plaid\Exceptions\TransportException;
use ChkltLabs\Plaid\Plaid;
use Nimbly\Capsule\Factory\RequestFactory;
use Nimbly\Capsule\Factory\StreamFactory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/** @internal Shared by every resource of one Plaid client. */
final class ApiClient
{
	use PrivateState;

	private readonly RequestFactoryInterface $requestFactory;
	private readonly StreamFactoryInterface $streamFactory;

	public function __construct(
		#[\SensitiveParameter] private readonly string $clientId,
		#[\SensitiveParameter] private readonly string $secret,
		private readonly Environment $environment,
		private ?ClientInterface $httpClient,
		?RequestFactoryInterface $requestFactory,
		?StreamFactoryInterface $streamFactory,
	) {
		foreach (['clientId' => $clientId, 'secret' => $secret] as $field => $value) {
			if (!\preg_match('/\A[!-~]+\z/', $value)) {
				throw new InvalidRequestException($field);
			}
		}

		$this->requestFactory = $requestFactory ?? new RequestFactory;
		$this->streamFactory = $streamFactory ?? new StreamFactory;
	}

	public function post(string $path, #[\SensitiveParameter] array $params = []): \stdClass
	{
		return $this->postWithStatus($path, $params)[0];
	}

	/** @return array{\stdClass, int} */
	public function postWithStatus(string $path, #[\SensitiveParameter] array $params): array
	{
		$response = $this->postRaw($path, $params);
		$payload = $this->decode($response);
		if ($payload === null) {
			throw new InvalidResponseException($path, $response->getStatusCode());
		}

		return [$payload, $response->getStatusCode()];
	}

	public function postRaw(string $path, #[\SensitiveParameter] array $params): ResponseInterface
	{
		try {
			$body = \json_encode((object) $params, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			throw new InvalidRequestException('body', $path);
		}

		try {
			$request = $this->requestFactory
				->createRequest('POST', $this->environment->baseUrl() . $path)
				->withHeader('Plaid-Version', Plaid::API_VERSION)
				->withHeader('Content-Type', 'application/json')
				->withBody($this->streamFactory->createStream($body));

			if ($path !== 'categories/get') {
				$request = $request->withHeader('PLAID-CLIENT-ID', $this->clientId)
					->withHeader('PLAID-SECRET', $this->secret);
			}

			$this->httpClient ??= Plaid::createNonRedirectingClient();
			$response = $this->httpClient->sendRequest($request);
		} catch (\Exception) {
			// A PSR exception can retain the complete credential-bearing request.
			throw new TransportException($path);
		}

		$status = $response->getStatusCode();
		if ($status < 200 || $status >= 300) {
			throw new ApiException($path, $status, $this->decode($response));
		}

		return $response;
	}

	private function decode(#[\SensitiveParameter] ResponseInterface $response): ?\stdClass
	{
		try {
			$data = \json_decode($response->getBody()->getContents());
		} catch (\RuntimeException) {
			// Preserve the HTTP status even when an error body cannot be read.
			return null;
		}

		return $data instanceof \stdClass ? $data : null;
	}
}
