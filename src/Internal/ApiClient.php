<?php

namespace ChkltLabs\Plaid\Internal;

use ChkltLabs\Plaid\AsyncClient;
use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Generated\OAuthScopes;
use ChkltLabs\Plaid\OAuth\Session;
use ChkltLabs\Plaid\PlaidException;
use ChkltLabs\Plaid\RequestEvent;
use ChkltLabs\Plaid\RetryPolicy;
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

	private ?self $verificationClient = null;
	private readonly bool $injected;
	private ?WebhookVerifier $webhookVerifier = null;
	private readonly RequestFactoryInterface $requestFactory;
	private readonly StreamFactoryInterface $streamFactory;

	public function __construct(
		#[\SensitiveParameter] private readonly string $clientId,
		#[\SensitiveParameter] private readonly string $secret,
		private readonly Environment $environment,
		private ?ClientInterface $httpClient,
		?RequestFactoryInterface $requestFactory,
		?StreamFactoryInterface $streamFactory,
		private readonly int $verificationTimeout = 5,
		private readonly ?RetryPolicy $retryPolicy = null,
		private readonly ?\Closure $observer = null,
		private readonly ?Session $session = null,
		private readonly bool $validateRequests = false,
	) {
		$this->injected = $httpClient !== null;
		if ($verificationTimeout < 1) {
			throw new InvalidRequestException('verificationTimeout');
		}
		foreach (['clientId' => $clientId, 'secret' => $secret] as $field => $value) {
			if (!\preg_match('/\A[!-~]+\z/', $value)) {
				throw new InvalidRequestException($field);
			}
		}

		$this->requestFactory = $requestFactory ?? new RequestFactory;
		$this->streamFactory = $streamFactory ?? new StreamFactory;
	}

	public function fork(?ClientInterface $http = null, ?Session $session = null): Plaid
	{
		return new Plaid(
			$this->clientId, $this->secret, $this->environment,
			$http ?? ($this->injected ? $this->httpClient : null), $this->requestFactory, $this->streamFactory,
			$this->verificationTimeout, $this->retryPolicy, $this->observer, $this->session ?? $session, $this->validateRequests,
		);
	}

	public function async(?\GuzzleHttp\ClientInterface $http): AsyncClient
	{
		if (!\class_exists(\GuzzleHttp\Client::class)) {
			throw new \LogicException('Install guzzlehttp/guzzle ^7.10 to make asynchronous requests.');
		}
		if ($http === null && $this->injected) {
			if (!$this->httpClient instanceof \GuzzleHttp\ClientInterface) {
				throw new \LogicException('Supply an async Guzzle client explicitly for this transport.');
			}
			$http = $this->httpClient;
		}
		return new AsyncClient($this, $http ?? new \GuzzleHttp\Client([
			'connect_timeout' => 5, 'timeout' => 20, 'verify' => true, 'allow_redirects' => false,
		]));
	}

	public function grantKey(#[\SensitiveParameter] string $tenant, #[\SensitiveParameter] array $grant): string
	{
		return \hash('sha256', \serialize([$this->environment->value, $this->clientId, $tenant, $grant]));
	}

	public function environment(): Environment
	{
		return $this->environment;
	}

	public function verificationClient(): self
	{
		if ($this->injected) {
			return $this;
		}
		return $this->verificationClient ??= new self(
			$this->clientId, $this->secret, $this->environment,
			Plaid::createNonRedirectingClient(\min(2, $this->verificationTimeout), $this->verificationTimeout),
			$this->requestFactory, $this->streamFactory, observer: $this->observer, session: $this->session, validateRequests: $this->validateRequests,
		);
	}

	public function webhookVerifier(): WebhookVerifier
	{
		return $this->webhookVerifier ??= new WebhookVerifier(
			$this->environment,
			\hash('sha256', 'plaid.webhook.' . $this->environment->value . '.' . $this->clientId),
		);
	}

	public function post(string $path, #[\SensitiveParameter] array $params = []): \stdClass
	{
		return $this->postWithStatus($path, $params)[0];
	}

	/** @return array{\stdClass, int} */
	public function postWithStatus(string $path, #[\SensitiveParameter] array $params): array
	{
		return $this->json('POST', $path, $params);
	}

	/** @return array{\stdClass, int} */
	public function json(
		string $method,
		string $path,
		#[\SensitiveParameter] ?array $body = null,
		#[\SensitiveParameter] array $pathParams = [],
		#[\SensitiveParameter] array $queryParams = [],
		#[\SensitiveParameter] array $headerParams = [],
	): array {
		[$response, $payload] = $this->execute($method, $path, $body, $pathParams, $queryParams, $headerParams, true);
		return [$payload ?? throw new InvalidResponseException($path, $response->getStatusCode()), $response->getStatusCode()];
	}

	public function postRaw(string $path, #[\SensitiveParameter] array $params): ResponseInterface
	{
		return $this->send('POST', $path, $params);
	}

	/**
	 * @param array<string,string> $pathParams
	 * @param array<string,string|null> $queryParams
	 * @param array<string,string|bool|null> $headerParams
	 */
	public function send(
		string $method,
		string $path,
		#[\SensitiveParameter] ?array $body = null,
		#[\SensitiveParameter] array $pathParams = [],
		#[\SensitiveParameter] array $queryParams = [],
		#[\SensitiveParameter] array $headerParams = [],
	): ResponseInterface {
		return $this->execute($method, $path, $body, $pathParams, $queryParams, $headerParams, false)[0];
	}

	/** @return array{ResponseInterface, ?\stdClass} */
	private function execute(
		string $method,
		string $path,
		#[\SensitiveParameter] ?array $body,
		#[\SensitiveParameter] array $pathParams,
		#[\SensitiveParameter] array $queryParams,
		#[\SensitiveParameter] array $headerParams,
		bool $decode,
	): array {
		if ($this->validateRequests && $body !== null) {
			\ChkltLabs\Plaid\RequestValidator::validate($path, $body);
		}
		$start = \hrtime(true);
		$attempt = 0;
		$error = $payload = $response = null;
		try {
			while (true) {
				++$attempt;
				try {
					$response = $this->attempt($method, $path, $body, $pathParams, $queryParams, $headerParams);
					$payload = $decode ? $this->decode($response) : null;
					return [$response, $payload];
				} catch (ApiException|TransportException $failure) {
					$delay = $this->retryPolicy?->delay($failure, $attempt, (float) (\hrtime(true) - $start) / 1e6);
					if ($delay === null) {
						throw $failure;
					}
					if ($this->httpClient instanceof AsyncTransport) {
						$this->httpClient->delay = $delay;
					} else {
						\usleep($delay * 1000);
					}
				}
			}
		} catch (PlaidException $failure) {
			$error = $failure;
			throw $failure;
		} finally {
			if ($this->observer !== null) {
				$id = $error?->requestId() ?? $payload->request_id ?? null;
				try {
					($this->observer)(new RequestEvent(
						$path, (float) (\hrtime(true) - $start) / 1e6, $error?->httpStatus() ?? $response?->getStatusCode(),
						\is_string($id) && \preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $id) ? $id : null,
						$error instanceof ApiException ? $error->errorCode() : null, $attempt,
					));
				} catch (\Throwable) {
					// Observability cannot change the outcome of an API call.
				}
			}
		}
	}

	/** @param array<string,string|bool|null> $headerParams */
	private function attempt(
		string $method,
		string $path,
		#[\SensitiveParameter] ?array $body,
		#[\SensitiveParameter] array $pathParams,
		#[\SensitiveParameter] array $queryParams,
		#[\SensitiveParameter] array $headerParams,
	): ResponseInterface {
		$bearer = null;
		if ($this->session !== null) {
			if (!isset(OAuthScopes::OPERATIONS[$path])) {
				throw new InvalidRequestException('oauth', $path);
			}
			$bearer = $this->session->bearer($this, $this->httpClient instanceof AsyncTransport ? $this->httpClient : null);
		}
		// Keep the route template, never the substituted URL, in diagnostics.
		$url = $this->environment->baseUrl() . $path;
		foreach ($pathParams as $key => $value) {
			if ($value === '' || $value === '.' || $value === '..') {
				throw new InvalidRequestException($key, $path);
			}
			$url = \str_replace('{' . $key . '}', \rawurlencode($value), $url);
		}
		$query = \http_build_query($queryParams, '', '&', PHP_QUERY_RFC3986);
		if ($query !== '') {
			$url .= '?' . $query;
		}
		foreach ($headerParams as $key => $value) {
			if (\is_string($value) && !\preg_match('/\A[!-~]+\z/', $value)) {
				throw new InvalidRequestException($key, $path);
			}
		}
		try {
			$json = $body === null ? null : \json_encode((object) $body, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			throw new InvalidRequestException('body', $path);
		}

		try {
			$request = $this->requestFactory
				->createRequest($method, $url)
				->withHeader('Plaid-Version', Plaid::API_VERSION);
			if ($json !== null) {
				$request = $request->withHeader('Content-Type', 'application/json')
					->withBody($this->streamFactory->createStream($json));
			}
			foreach ($headerParams as $key => $value) {
				if ($value !== null) {
					$request = $request->withHeader($key, \is_bool($value) ? ($value ? 'true' : 'false') : $value);
				}
			}

			if ($bearer !== null) {
				$request = $request->withHeader('Authorization', 'Bearer ' . $bearer);
			} elseif ($path !== 'categories/get') {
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
			if ($status === 401) {
				$this->session?->invalidate();
			}
			throw new ApiException($path, $status, $this->decode($response), $response->getHeaderLine('Retry-After'));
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
