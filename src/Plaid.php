<?php

namespace ChkltLabs\Plaid;

use Nimbly\Capsule\Factory\RequestFactory;
use Nimbly\Capsule\Factory\StreamFactory;
use Nimbly\Shuttle\Handler\CurlHandler;
use Nimbly\Shuttle\Shuttle;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use ChkltLabs\Plaid\Resources\AbstractResource;
use UnexpectedValueException;

/**
 * @property \ChkltLabs\Plaid\Resources\Accounts $accounts
 * @property \ChkltLabs\Plaid\Resources\Auth $auth
 * @property \ChkltLabs\Plaid\Resources\BankTransfers $bank_transfers
 * @property \ChkltLabs\Plaid\Resources\Categories $categories
 * @property \ChkltLabs\Plaid\Resources\Institutions $institutions
 * @property \ChkltLabs\Plaid\Resources\Investments	$investments
 * @property \ChkltLabs\Plaid\Resources\Items $items
 * @property \ChkltLabs\Plaid\Resources\Liabilities $liabilities
 * @property \ChkltLabs\Plaid\Resources\Tokens $tokens
 * @property \ChkltLabs\Plaid\Resources\Payments $payments
 * @property \ChkltLabs\Plaid\Resources\Processors $processors
 * @property \ChkltLabs\Plaid\Resources\Reports $reports
 * @property \ChkltLabs\Plaid\Resources\Sandbox $sandbox
 * @property \ChkltLabs\Plaid\Resources\Transactions $transactions
 * @property \ChkltLabs\Plaid\Resources\Webhooks $webhooks
 */
class Plaid
{
	const API_VERSION = "2020-09-14";

	/**
	 * Plaid client Id.
	 *
	 * @var string
	 */
	protected $client_id;

	/**
	 * Plaid client secret.
	 *
	 * @var string
	 */
	protected $client_secret;

	/**
	 * Plaid API host environment.
	 *
	 * @var string
	 */
	protected $environment = "production";

	/**
	 * Plaid API environments and matching hostname.
	 *
	 * @var array<string,string>
	 */
	protected $plaidEnvironments = [
		"production" => "https://production.plaid.com/",
		"development" => "https://development.plaid.com/",
		"sandbox" => "https://sandbox.plaid.com/",
	];

	/**
	 * ClientInterface instance.
	 *
	 * @var ClientInterface|null
	 */
	protected $httpClient;

	/**
	 * RequestFactoryInterface instance.
	 *
	 * @var RequestFactoryInterface|null
	 */
	protected $requestFactory;

	/**
	 * StreamFactoryInterface instance.
	 *
	 * @var StreamFactoryInterface|null
	 */
	protected $streamFactory;

	/**
	 * Resource instance cache.
	 *
	 * @var array<string,AbstractResource>
	 */
	protected $resource_cache = [];

	/** @var list<mixed> Constructor arguments used by cached resources on subclasses. */
	private array $resourceConfiguration = [];

	// Serialized 2.0.0 clients do not contain this field or run the constructor.
	private bool $strictResponses = false;

	/**
	 * @param string $client_id
	 * @param string $client_secret
	 * @param string $environment Possible values are: production, development, sandbox
	 * @param bool $strictResponses Reject non-object JSON instead of casting it to an object.
	 * @throws UnexpectedValueException
	 */
	public function __construct(
		#[\SensitiveParameter] string $client_id,
		#[\SensitiveParameter] string $client_secret,
		string $environment = "production",
		bool $strictResponses = false)
	{
		if( !\array_key_exists($environment, $this->plaidEnvironments) ){
			throw new UnexpectedValueException("Invalid environment. Environment must be one of: production, development, or sandbox.");
		}

		$this->client_id = $client_id;
		$this->client_secret = $client_secret;
		$this->environment = $environment;
		$this->strictResponses = $strictResponses;
		$this->clearResourceCache();
	}

	/**
	 * Magic getter for resources.
	 *
	 * @param string $resource
	 * @throws UnexpectedValueException
	 * @return AbstractResource
	 */
	public function __get(string $resource): AbstractResource
	{
		// Subclasses can change protected settings without calling the setters.
		if( static::class === self::class && isset($this->resource_cache[$resource]) ){
			return $this->resource_cache[$resource];
		}

		$name = \str_replace(" ", "", \ucwords(\str_replace("_", " ", $resource)));
		$resource_class = "\\ChkltLabs\\Plaid\\Resources\\" . $name;

		if( !\is_subclass_of($resource_class, AbstractResource::class) ){
			throw new UnexpectedValueException("Unknown Plaid resource: {$name}");
		}

		$configuration = [
			$this->getHttpClient(),
			$this->getRequestFactory(),
			$this->getStreamFactory(),
			$this->client_id,
			$this->client_secret,
			$this->plaidEnvironments[$this->environment],
			$this->strictResponses
		];

		if( static::class !== self::class && $configuration !== $this->resourceConfiguration ){
			$this->resource_cache = [];
			$this->resourceConfiguration = $configuration;
		}

		return $this->resource_cache[$resource] ??= new $resource_class(...$configuration);
	}

	private function clearResourceCache(): void
	{
		$this->resource_cache = [];
		$this->resourceConfiguration = [];
	}

	/**
	 * Build a Shuttle client with redirects disabled and timeouts in seconds.
	 */
	public static function createNonRedirectingClient(int $connectTimeout = 5, int $timeout = 20): Shuttle
	{
		if( $connectTimeout < 1 || $timeout < 1 ){
			throw new \InvalidArgumentException("Timeouts must be positive seconds.");
		}

		return new Shuttle(handler: new CurlHandler([
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_MAXREDIRS => 0,
			CURLOPT_CONNECTTIMEOUT => $connectTimeout,
			CURLOPT_TIMEOUT => $timeout,
		]));
	}

	/**
	 * Set a specific ClientInterface instance to be used to make HTTP calls.
	 *
	 * @param ClientInterface $httpClient
	 * @return void
	 */
	public function setHttpClient(ClientInterface $httpClient): void
	{
		$this->httpClient = $httpClient;
		$this->clearResourceCache();
	}

	/**
	 * Get the ClientInterface instance being used to make HTTP calls.
	 *
	 * @return ClientInterface
	 */
	public function getHttpClient(): ClientInterface
	{
		if( empty($this->httpClient) ){
			$this->httpClient = new Shuttle;
		}

		return $this->httpClient;
	}

	/**
	 * Set a specific RequestFactoryInterface instance for building HTTP requests.
	 *
	 * @param RequestFactoryInterface $requestFactory
	 * @return void
	 */
	public function setRequestFactory(RequestFactoryInterface $requestFactory): void
	{
		$this->requestFactory = $requestFactory;
		$this->clearResourceCache();
	}

	/**
	 * Get the RequestFactoryInterface instance used to build HTTP requests.
	 *
	 * @return RequestFactoryInterface
	 */
	public function getRequestFactory(): RequestFactoryInterface
	{
		if( empty($this->requestFactory) ){
			$this->requestFactory = new RequestFactory;
		}

		return $this->requestFactory;
	}

	/**
	 * Set a specific StreamFactoryInterface instance for building HTTP request bodies.
	 *
	 * @param StreamFactoryInterface $streamFactory
	 * @return void
	 */
	public function setStreamFactory(StreamFactoryInterface $streamFactory): void
	{
		$this->streamFactory = $streamFactory;
		$this->clearResourceCache();
	}

	/**
	 * Get the StreamFactoryInterface instance used to build HTTP request bodies.
	 *
	 * @return StreamFactoryInterface
	 */
	public function getStreamFactory(): StreamFactoryInterface
	{
		if( empty($this->streamFactory) ){
			$this->streamFactory = new StreamFactory;
		}

		return $this->streamFactory;
	}
}
