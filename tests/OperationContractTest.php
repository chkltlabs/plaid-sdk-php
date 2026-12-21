<?php

namespace ChkltLabs\Plaid\Tests;

use ChkltLabs\Plaid\Entities\AccountHolder;
use ChkltLabs\Plaid\Entities\User;
use ChkltLabs\Plaid\Plaid;
use ChkltLabs\Plaid\Requests\LinkTokenRequest;
use ChkltLabs\Plaid\Responses\JsonResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use ReflectionClass;
use ReflectionMethod;

/**
 * @covers ChkltLabs\Plaid\Plaid
 * @covers ChkltLabs\Plaid\Internal\ApiClient
 */
final class OperationContractTest extends TestCase
{
	/** 3.0 shortcut fixtures, adapted from the 448c53c baseline with synthetic arguments. */
	public static function operations(): array
	{
		$fixtures = \json_decode(\file_get_contents(__DIR__ . '/fixtures/operations.json'), flags: JSON_THROW_ON_ERROR);
		$cases = [];
		foreach ($fixtures as $id => $fixture) {
			$cases[$id] = [...\explode('.', $id), $fixture];
		}
		return $cases;
	}

	public function test_every_operation_has_a_fixture(): void
	{
		$operations = [];
		foreach ((new ReflectionClass(Plaid::class))->getProperties() as $property) {
			$this->assertTrue($property->isReadOnly());
			if (\in_array($property->name, ['api', 'pagination', 'client', 'oauth'], true)) {
				continue;
			}
			$class = new ReflectionClass($property->getType()->getName());
			foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
				// 3.1 helpers have separate workflow tests.
				if (\in_array($property->name . '.' . $method->name, [
					'items.health', 'transactions.syncAll', 'transactions.syncPages', 'transactions.iterate',
					'investments.iterateTransactions', 'institutions.iterate', 'payments.iterate', 'bank_transfers.iterate',
				], true)) {
					continue;
				}
				if ($property->name === 'webhooks' && \in_array($method->name, ['verify', 'verifyRequest', 'history'], true)) {
					continue;
				}
				if ($method->class === $class->name) {
					$operations[] = $property->name . '.' . $method->name;
				}
			}
		}

		$this->assertEqualsCanonicalizing(\array_keys(self::operations()), $operations);
	}

	#[DataProvider('operations')]
	public function test_operation_contract(string $resource, string $method, object $fixture): void
	{
		$endpoint = $this->getPlaidClient()->{$resource};
		$operation = new ReflectionMethod($endpoint, $method);
		$arguments = [];
		$signature = [];

		foreach ($operation->getParameters() as $parameter) {
			$signature[] = $parameter->name . ($parameter->isOptional() ? '=' . \json_encode($parameter->getDefaultValue()) : '');
			if ($parameter->isOptional() && !($method === 'getAssetReport' && $parameter->name === 'asset_report_token')) {
				continue;
			}
			$arguments[] = match ((string) $parameter->getType()) {
				'int' => 1,
				'float' => 2.5,
				'DateTime' => new \DateTime('2025-01-01T00:00:00Z'),
				AccountHolder::class => new AccountHolder('Test'),
				LinkTokenRequest::class => LinkTokenRequest::forNewItem('Example', new User('uid'), ['transactions'], ['US'], 'en'),
				'array' => ['US'],
				default => $parameter->name,
			};
		}

		$expected = $fixture->signature;
		$this->assertSame($expected, \implode(',', $signature));
		$type = $operation->getReturnType()->getName();
		$this->assertSame($fixture->result, $type === 'object' ? $type : (new ReflectionClass($type))->getShortName());

		$result = $operation->invokeArgs($endpoint, $arguments);
		$record = match (true) {
			$result instanceof JsonResponse => $result->raw(),
			$result instanceof ResponseInterface => \json_decode((string) $result->getBody(), flags: JSON_THROW_ON_ERROR),
			default => $result,
		};
		$this->assertSame('POST', $record->method);
		$this->assertSame('2020-09-14', $record->version);
		$this->assertSame($fixture->path, $record->path);
		$this->assertSame($fixture->auth, $record->authenticated);
		$this->assertEquals($fixture->body, $record->params);
	}
}
