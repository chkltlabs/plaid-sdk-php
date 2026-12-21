<?php

namespace ChkltLabs\Plaid;

use ChkltLabs\Plaid\Exceptions\InvalidRequestException;
use ChkltLabs\Plaid\Internal\ApiClient;
use ChkltLabs\Plaid\Internal\PrivateState;
use Nimbly\Shuttle\Handler\CurlHandler;
use Nimbly\Shuttle\Shuttle;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

final readonly class Plaid
{
	use PrivateState;

	public const API_VERSION = '2020-09-14';

	private ApiClient $client;
	public OAuth\OAuth $oauth;
	public Generated\Api $api;
	public Pagination $pagination;
	public Resources\Accounts $accounts;
	public Resources\Auth $auth;
	public Resources\BankTransfers $bank_transfers;
	public Resources\Categories $categories;
	public Resources\Institutions $institutions;
	public Resources\Investments $investments;
	public Resources\Items $items;
	public Resources\Liabilities $liabilities;
	public Resources\Payments $payments;
	public Resources\Processors $processors;
	public Resources\Reports $reports;
	public Resources\Sandbox $sandbox;
	public Resources\Tokens $tokens;
	public Resources\Transactions $transactions;
	public Resources\Webhooks $webhooks;

	public function __construct(
		#[\SensitiveParameter] string $clientId,
		#[\SensitiveParameter] string $secret,
		Environment $environment,
		?ClientInterface $httpClient = null,
		?RequestFactoryInterface $requestFactory = null,
		?StreamFactoryInterface $streamFactory = null,
		int $verificationTimeout = 5,
		?RetryPolicy $retryPolicy = null,
		?callable $observer = null,
		?OAuth\Session $oauthSession = null,
		bool $validateRequests = false,
	) {
		$this->client = $api = new ApiClient(
			$clientId, $secret, $environment, $httpClient, $requestFactory, $streamFactory, $verificationTimeout,
			$retryPolicy, $observer === null ? null : \Closure::fromCallable($observer), $oauthSession, $validateRequests,
		);
		$this->oauth = new OAuth\OAuth($api);

		$this->api = new Generated\Api($api);
		$this->pagination = new Pagination($this->api);
		$this->accounts = new Resources\Accounts($api);
		$this->auth = new Resources\Auth($api);
		$this->bank_transfers = new Resources\BankTransfers($api);
		$this->categories = new Resources\Categories($api);
		$this->institutions = new Resources\Institutions($api);
		$this->investments = new Resources\Investments($api);
		$this->items = new Resources\Items($api);
		$this->liabilities = new Resources\Liabilities($api);
		$this->payments = new Resources\Payments($api);
		$this->processors = new Resources\Processors($api);
		$this->reports = new Resources\Reports($api);
		$this->sandbox = new Resources\Sandbox($api);
		$this->tokens = new Resources\Tokens($api);
		$this->transactions = new Resources\Transactions($api);
		$this->webhooks = new Resources\Webhooks($api);
	}

	/** Use the injected Guzzle client, an explicit async transport or the bundled async defaults. */
	public function async(?\GuzzleHttp\ClientInterface $httpClient = null): AsyncClient
	{
		return $this->client->async($httpClient);
	}

	/** Connection and total timeouts are in seconds. */
	public static function createNonRedirectingClient(int $connectTimeout = 5, int $timeout = 20): Shuttle
	{
		if ($connectTimeout < 1 || $timeout < 1) {
			throw new InvalidRequestException($connectTimeout < 1 ? 'connectTimeout' : 'timeout');
		}

		return new Shuttle(handler: new CurlHandler([
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_MAXREDIRS => 0,
			CURLOPT_CONNECTTIMEOUT => $connectTimeout,
			CURLOPT_TIMEOUT => $timeout,
			CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
		]));
	}
}
