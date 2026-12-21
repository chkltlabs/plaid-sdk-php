<?php

namespace ChkltLabs\Plaid\Responses;

final readonly class TransactionSyncPage extends JsonResponse
{
	/** @var list<\stdClass> */
	public array $accounts;
	public string $transactions_update_status;
	/** @var list<\stdClass> */
	public array $added;
	/** @var list<\stdClass> */
	public array $modified;
	/** @var list<\stdClass> */
	public array $removed;
	public string $next_cursor;
	public bool $has_more;

	/** @internal */
	public function __construct(#[\SensitiveParameter] \stdClass $payload, int $status)
	{
		parent::__construct($payload, 'transactions/sync', $status);
		$this->accounts = $this->records('accounts');
		$this->transactions_update_status = $this->string('transactions_update_status');
		$this->added = $this->records('added');
		$this->modified = $this->records('modified');
		$this->removed = $this->records('removed');

		if (!\is_bool($payload->has_more ?? null) || !\is_string($payload->next_cursor ?? null)) {
			$this->invalid();
		}
		$this->has_more = $payload->has_more;
		$this->next_cursor = $payload->next_cursor;
	}

	/** @return list<\stdClass> */
	private function records(string $field): array
	{
		$records = $this->raw()->{$field} ?? null;
		if (!\is_array($records) || !\array_is_list($records)) {
			$this->invalid();
		}
		foreach ($records as $record) {
			if (!$record instanceof \stdClass) {
				$this->invalid();
			}
		}
		return $records;
	}
}
