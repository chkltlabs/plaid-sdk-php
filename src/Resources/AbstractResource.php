<?php

namespace ChkltLabs\Plaid\Resources;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use ChkltLabs\Plaid\Plaid;
use ChkltLabs\Plaid\PlaidRequestException;
use UnexpectedValueException;

/** @psalm-consistent-constructor */
abstract class AbstractResource
{
	/**
	 * ClientInterface instance.
	 *
	 * @var ClientInterface
	 */
	protected $httpClient;

	/**
	 * RequestFactoryInterface instance.
	 *
	 * @var RequestFactoryInterface
	 */
	private $requestFactory;

	/**
	 * StreamFactoryInterface instance.
	 *
	 * @var StreamFactoryInterface
	 */
	private $streamFactory;

	/**
	 * Plaid client Id.
	 *
	 * @var string
	 */
	private $client_id;

	/**
	 * Plaid client secret.
	 *
	 * @var string
	 */
	private $client_secret;

	/**
	 * Plaid hostname to use.
	 *
	 * @var string
	 */
	private $hostname;

	// Serialized 2.0.0 resources predate strict response validation.
	private bool $strictResponses = false;

	/**
	 * @param ClientInterface $httpClient
	 * @param RequestFactoryInterface $requestFactory
	 * @param StreamFactoryInterface $streamFactory
	 * @param string $client_id
	 * @param string $client_secret
	 * @param string $hostname
	 * @param bool $strictResponses Reject non-object JSON responses.
	 */
	public function __construct(
		ClientInterface $httpClient,
		RequestFactoryInterface $requestFactory,
		StreamFactoryInterface $streamFactory,
		#[\SensitiveParameter] string $client_id,
		#[\SensitiveParameter] string $client_secret,
		string $hostname,
		bool $strictResponses = false)
	{
		$this->httpClient = $httpClient;
		$this->requestFactory = $requestFactory;
		$this->streamFactory = $streamFactory;
		$this->client_id = $client_id;
		$this->client_secret = $client_secret;
		$this->hostname = $hostname;
		$this->strictResponses = $strictResponses;
	}

	/**
	 * Build request body with client credentials.
	 *
	 * @param array<array-key,mixed> $params
	 * @return array
	 */
	protected function paramsWithClientCredentials(array $params = []): array
	{
		return \array_merge([
			"client_id" => $this->client_id,
			"secret" => $this->client_secret
		], $params);
	}

	/**
	 * Send a request and parse the response.
	 *
	 * @param string $method
	 * @param string $path
	 * @param array<array-key,mixed> $params
	 * @throws PlaidRequestException
	 * @throws UnexpectedValueException
	 * @return object
	 */
	protected function sendRequest(string $method, string $path, #[\SensitiveParameter] array $params = []): object
	{
		$response = $this->sendRequestRawResponse($method, $path, $params);

		$payload = \json_decode($response->getBody()->getContents());

		if( \json_last_error() !== JSON_ERROR_NONE ){
			throw new UnexpectedValueException("Invalid JSON response returned by Plaid");
		}

		if( $this->strictResponses && !\is_object($payload) ){
			throw new UnexpectedValueException("Expected a JSON object from Plaid");
		}

		return (object) $payload;
	}

	/**
	 * Make an HTTP request and get back the ResponseInterface instance.
	 *
	 * @param string $method
	 * @param string $path
	 * @param array<array-key,mixed> $params
	 * @throws PlaidRequestException
	 * @return ResponseInterface
	 */
	protected function sendRequestRawResponse(string $method, string $path, #[\SensitiveParameter] array $params = []): ResponseInterface
	{
		$response = $this->httpClient->sendRequest(
			$this->buildRequest($method, $path, $params)
		);

		if( $response->getStatusCode() < 200 || $response->getStatusCode() >= 300 ){
			throw new PlaidRequestException($response);
		}

		return $response;
	}

	/**
	 * Build the RequestInterface instance to be sent by the HttpClientInterface instance.
	 *
	 * @param string $method
	 * @param string $path
	 * @param array<array-key,mixed> $params
	 * @return RequestInterface
	 */
	protected function buildRequest(string $method, string $path, #[\SensitiveParameter] array $params = []): RequestInterface
	{
		$body = \json_encode((object) $params);

		if( $body === false ){
			throw new UnexpectedValueException("Failed to encode request parameters as JSON");
		}

		return $this->requestFactory
			->createRequest(\strtoupper($method), $this->hostname . \trim($path, "/"))
			->withHeader("Plaid-Version", Plaid::API_VERSION)
			->withHeader("Content-Type", "application/json")
			->withBody($this->streamFactory->createStream($body));
	}
}
