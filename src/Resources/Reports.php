<?php

namespace ChkltLabs\Plaid\Resources;

use Psr\Http\Message\ResponseInterface;
use ChkltLabs\Plaid\PlaidException;

final readonly class Reports extends AbstractResource
{
	/**
	 * Create an Asset Report.
	 *
	 * @param array<string> $access_tokens
	 * @param integer $days_requested
	 * @param array<string,mixed> $options
	 * @throws PlaidException
	 * @return object
	 */
	public function createAssetReport(
		#[\SensitiveParameter] array $access_tokens,
		int $days_requested,
		#[\SensitiveParameter] array $options = [],
	): object
	{
		$params = [
			"access_tokens" => $access_tokens,
			"days_requested" => $days_requested,
			"options" => (object) $options
		];

		return $this->api->post('asset_report/create', $params);
	}

	/**
	 * Refresh an Asset Report.
	 *
	 * @param string $asset_report_token
	 * @param integer $days_requested
	 * @param array<string,mixed> $options
	 * @throws PlaidException
	 * @return object
	 */
	public function refreshAssetReport(
		#[\SensitiveParameter] string $asset_report_token,
		int $days_requested,
		#[\SensitiveParameter] array $options = [],
	): object
	{
		$params = [
			"asset_report_token" => $asset_report_token,
			"days_requested" => $days_requested,
			"options" => (object) $options
		];

		return $this->api->post('asset_report/refresh', $params);
	}

	/**
	 * Filter an Asset Report by specifying which Accounts to exclude.
	 *
	 * @param string $asset_report_token
	 * @param array<string> $exclude_accounts
	 * @throws PlaidException
	 * @return object
	 */
	public function filterAssetReport(
		#[\SensitiveParameter] string $asset_report_token,
		#[\SensitiveParameter] array $exclude_accounts,
	): object
	{
		$params = [
			"asset_report_token" => $asset_report_token,
			"account_ids_to_exclude" => $exclude_accounts
		];

		return $this->api->post('asset_report/filter', $params);
	}

	/**
	 * Get an Asset report.
	 *
	 * @param string|null $asset_report_token
	 * @param boolean $include_insights
	 * @throws PlaidException
	 * @return object
	 */
	public function getAssetReport(
		#[\SensitiveParameter] ?string $asset_report_token = null,
		bool $include_insights = false,
		?bool $fast_report = null,
		#[\SensitiveParameter] ?array $options = null,
		#[\SensitiveParameter] ?string $user_token = null,
	): object
	{
		$params = [
			"include_insights" => $include_insights
		];

		if ($asset_report_token === null && $user_token === null) {
			throw new \ChkltLabs\Plaid\Exceptions\InvalidRequestException('asset_report_token', 'asset_report/get');
		}

		if ($asset_report_token !== null) {
			$params["asset_report_token"] = $asset_report_token;
		}

		if ($fast_report !== null) {
			$params["fast_report"] = $fast_report;
		}

		if ($options !== null) {
			$params["options"] = (object) $options;
		}

		if ($user_token !== null) {
			$params["user_token"] = $user_token;
		}

		return $this->api->post('asset_report/get', $params);
	}

	/**
	 * Get an Asset report in PDF format.
	 *
	 * @param string $asset_report_token
	 * @throws PlaidException
	 * @return ResponseInterface
	 */
	public function getAssetReportPdf(
		#[\SensitiveParameter] string $asset_report_token,
		#[\SensitiveParameter] ?array $options = null,
	): ResponseInterface
	{
		$params = [
			"asset_report_token" => $asset_report_token
		];

		if ($options !== null) {
			$params["options"] = (object) $options;
		}

		return $this->api->postRaw('asset_report/pdf/get', $params);
	}

	/**
	 * Remove an Asset Report.
	 *
	 * @param string $asset_report_token
	 * @throws PlaidException
	 * @return object
	 */
	public function removeAssetReport(#[\SensitiveParameter] string $asset_report_token): object
	{
		$params = [
			"asset_report_token" => $asset_report_token
		];

		return $this->api->post('asset_report/remove', $params);
	}

	/**
	 * Create an Audit Copy of an Asset Report.
	 *
	 * @param string $asset_report_token
	 * @param string $auditor_id
	 * @throws PlaidException
	 * @return object
	 */
	public function createAssetReportAuditCopy(
		#[\SensitiveParameter] string $asset_report_token,
		string $auditor_id,
	): object
	{
		$params = [
			"asset_report_token" => $asset_report_token,
			"auditor_id" => $auditor_id
		];

		return $this->api->post('asset_report/audit_copy/create', $params);
	}

	/**
	 * Remove an Audit Copy.
	 *
	 * @param string $audit_copy_token
	 * @throws PlaidException
	 * @return object
	 */
	public function removeAssetReportAuditCopy(#[\SensitiveParameter] string $audit_copy_token): object
	{
		$params = [
			"audit_copy_token" => $audit_copy_token
		];

		return $this->api->post('asset_report/audit_copy/remove', $params);
	}
}
