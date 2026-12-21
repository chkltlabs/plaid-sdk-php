<?php

declare(strict_types=1);

use ChkltLabs\Plaid\Environment;
use ChkltLabs\Plaid\Internal\WebhookDecoder;
use ChkltLabs\Plaid\Generated\WebhookMap;
use ChkltLabs\Plaid\Webhooks\UnknownWebhook;
use ChkltLabs\Plaid\Generated\Api;
use ChkltLabs\Plaid\Plaid;
use Nimbly\Capsule\Response;
use PHPUnit\Framework\Assert;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

require __DIR__ . '/../../vendor/autoload.php';

// Build independent synthetic wire examples from the pinned document. Include
// optional properties, even if a product would disallow combining them live.
$input = stream_get_contents(STDIN);
$spec = json_decode($input, true, flags: JSON_THROW_ON_ERROR);
$paths = json_decode($input, flags: JSON_THROW_ON_ERROR)->paths;
$examples = 0;
$schemas = $spec['components']['schemas'];

function resolve(array $schema): array
{
	global $schemas;
	if (isset($schema['$ref'])) {
		return resolve($schemas[basename($schema['$ref'])]);
	}
	foreach (array_reverse($schema['allOf'] ?? []) as $part) {
		$base = resolve($part);
		$schema = array_replace_recursive($base, $schema);
	}
	return $schema;
}

function example(array $schema, int $depth = 0): mixed
{
	if ($depth > 40) {
		throw new LogicException('Recursive schema requires an explicit example');
	}
	$schema = resolve($schema);
	if (isset($schema['oneOf'])) {
		$object = example($schema['oneOf'][0], $depth + 1);
		$tag = $schema['discriminator'];
		$object->{$tag['propertyName']} = array_search($schema['oneOf'][0]['$ref'], $tag['mapping'], true);
		return $object;
	}
	switch ($schema['type'] ?? 'object') {
		case 'array':
			return [example($schema['items'], $depth + 1)];
		case 'string':
			return 'example';
		case 'integer':
			return 0;
		case 'number':
			return 0.25;
		case 'boolean':
			return false;
		default:
			$obj = new stdClass;
			foreach ($schema['properties'] ?? [] as $name => $field) {
				$obj->{$name} = example($field, $depth + 1);
			}
			return $obj;
	}
}

function verifyFields(mixed $expected, mixed $actual, string $where): void
{
	if (is_object($expected) || is_array($expected)) {
		foreach ($expected as $name => $value) {
			verifyFields($value, is_array($actual) ? $actual[$name] : $actual->{$name}, "$where.$name");
		}
	} else {
		Assert::assertSame($expected, $actual, $where);
	}
}

$http = new class implements ClientInterface {
	public RequestInterface $request;
	public ResponseInterface $response;
	public int $calls = 0;

	public function sendRequest(RequestInterface $request): ResponseInterface
	{
		$this->calls++;
		$this->request = $request;
		return $this->response;
	}
};
$api = (new Plaid('id', 'secret', Environment::Sandbox, $http))->api;
$count = 0;
foreach ($spec['paths'] as $path => $entry) {
	foreach ($entry as $method => $op) {
		if (!isset($op['operationId'])) {
			continue;
		}
		$name = $op['operationId'];
		$request = $op['requestBody']['content']['application/json']['schema'] ?? null;
		$params = [];
		$body = null;
		if ($request) {
			$body = example($request);
			unset($body->client_id, $body->secret, $body->client_secret);
			$model = 'ChkltLabs\\Plaid\\Generated\\Model\\' . basename($request['$ref']);
			$params['request'] = $model::create(...json_decode(json_encode($body, JSON_THROW_ON_ERROR), true));
		}
		foreach ($op['parameters'] ?? [] as $param) {
			if ($param['required'] ?? false) {
				$params[$param['name']] = 'test';
			}
		}
		foreach ($op['responses'] as $status => $response) {
			if ((int) $status < 200 || (int) $status >= 300) {
				continue;
			}
			$result = $response['content']['application/json']['schema'] ?? null;
			$expected = $result ? example($result) : null;
			$http->response = new Response((int) $status, $result ? json_encode($expected, JSON_THROW_ON_ERROR) : '');
			$calls = $http->calls;
			$actual = $api->{$name}(...$params);
			Assert::assertSame($calls + 1, $http->calls, $name);
			Assert::assertSame(strtoupper($method), $http->request->getMethod(), $name);
			Assert::assertSame(preg_replace('/\{[^}]+\}/', 'test', $path), $http->request->getUri()->getPath(), $name);
			Assert::assertSame(($op['security'] ?? $spec['security']) !== [], $http->request->hasHeader('PLAID-SECRET'), $name);
			Assert::assertEquals($body, json_decode((string) $http->request->getBody()), $name);
			if ($result) {
				Assert::assertSame(basename($result['$ref']), (new ReflectionClass($actual))->getShortName(), $name);
				verifyFields($expected, $actual, $name);
				$published = $paths->{$path}->{$method}->responses->{$status}->content->{'application/json'};
				foreach ($published->examples ?? [] as $example) {
					if (($example->value ?? null) instanceof stdClass) {
						$record = $actual::fromResponse($example->value, $path, (int) $status);
						foreach ($example->value as $key => $_) {
							$record->{$key};
						}
						$examples++;
					}
				}
			} else {
				Assert::assertSame($http->response, $actual, $name);
			}
		}
		$count++;
	}
}

$public = (new ReflectionClass(Api::class))->getMethods(ReflectionMethod::IS_PUBLIC);
Assert::assertCount($count, array_filter($public, fn($method) => !str_starts_with($method->name, '__')));

$shortcuts = json_decode(file_get_contents(__DIR__ . '/../../tests/fixtures/operations.json'), flags: JSON_THROW_ON_ERROR);
foreach ($shortcuts as $name => $shortcut) {
	$schema = $spec['paths'][$shortcut->path]['post']['requestBody']['content']['application/json']['schema'];
	$model = 'ChkltLabs\\Plaid\\Generated\\Model\\' . basename($schema['$ref']);
	$fields = (array) $shortcut->body;
	Assert::assertSame([], array_diff(array_keys($fields), array_keys(resolve($schema)['properties'] ?? [])), $name);
	Assert::assertEquals($fields, $model::body($fields, $shortcut->path), $name);
}
printf("Verified %d operations, %d success responses, %d published examples and %d shortcuts.\n", $count, $http->calls, $examples, count((array) $shortcuts));

$webhooks = $deliveries = 0;
$decoded = [];
foreach ($schemas as $schemaName => $schema) {
	$properties = $schema['properties'] ?? [];
	if (!isset($properties['webhook_type'], $properties['webhook_code'])
		|| str_ends_with($schemaName, 'Request') || $schemaName === 'WebhookEvent') {
		continue;
	}
	$webhooks++;
	$examples = $schema['x-examples'] ?? [];
	if (!$examples) {
		$sample = example($schema);
		foreach (['webhook_type', 'webhook_code'] as $field) {
			$sample->{$field} = trim($properties[$field]['description'], chr(96) . '"');
		}
		if (isset($sample->environment)) {
			$sample->environment = 'sandbox';
		}
		$examples[] = $sample;
	}
	foreach ($examples as $payload) {
		$payload = (object) $payload;
		try {
			$event = WebhookDecoder::decode(
				json_encode($payload, JSON_THROW_ON_ERROR),
				Environment::from($payload->environment ?? 'sandbox'),
			);
		} catch (Throwable $e) {
			throw new RuntimeException("Cannot decode $schemaName", previous: $e);
		}
		Assert::assertNotInstanceOf(UnknownWebhook::class, $event, $schemaName);
		Assert::assertSame($payload->webhook_code, $event->webhook_code);
		Assert::assertSame($payload->webhook_type, $event->webhook_type);
		$decoded[$event::class] = true;
		$deliveries++;
	}
}
$mapped = [];
foreach (WebhookMap::EVENTS as $variants) {
	foreach ($variants as $class) {
		$mapped[] = $class;
	}
}
Assert::assertEqualsCanonicalizing($mapped, array_keys($decoded));
printf("Verified %d webhook schemas with %d deliveries.\n", $webhooks, $deliveries);
