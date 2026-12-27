<?php

declare(strict_types = 1);

namespace App\Test\Integration\Tax\Api;

use App\Admin\AppAdmin;
use App\Cash\Bank\Account\BankAccount;
use App\Cash\Bank\Account\BankAccountTypeEnum;
use App\Cash\Bank\BankSourceEnum;
use App\Cash\Bank\BankTransactionType;
use App\Cash\Expense\Bank\BankExpense;
use App\Cash\Income\WorkMonthlyIncome\WorkMonthlyIncome;
use App\Currency\CurrencyEnum;
use App\Tax\Payment\TaxPaymentRoleEnum;
use App\Tax\TaxYearDonation;
use App\Tax\TaxYearProfileRepository;
use App\Tax\TaxYearReport;
use App\Tax\TaxYearReportBuilder;
use App\Tax\TaxYearReportRepository;
use App\Test\Integration\Api\ApiTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Nette\Utils\Json;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use const DATE_ATOM;

class TaxOverviewMcpTest extends ApiTestCase
{

	public function testReturnsSavedSnapshotAndPreviewOnlyToItsOwnerWhileNewerReportIsPending(): void
	{
		$em = $this->getService(EntityManagerInterface::class);
		$owner = $this->legacyApiAdmin;
		$now = $this->createDatetime('2026-06-15 12:00:00');
		$other = new AppAdmin('tax-mcp-other', 'Other', 'tax-mcp@example.test', 'unused', $now, false, false);
		$em->persist($other);
		$em->persist(new WorkMonthlyIncome($owner, 2026, 1, 120.5, 1_000, $now));
		$em->flush();

		$report = new TaxYearReport($owner, 2026, $now, $now);
		$snapshot = $this->getService(TaxYearReportBuilder::class)->build($report);
		$report->complete($snapshot, $now);
		$em->persist($report);

		$profiles = $this->getService(TaxYearProfileRepository::class);
		$profile = $profiles->findByYear(2026, $owner);
		self::assertNotNull($profile);
		$later = $now->addMinutesToDatetime(5);
		$profile->updateForecast(true, 900_000, $later);
		$em->persist(new TaxYearDonation($owner, $profile, 'New donation', 2_500, null, 'Receipt', $later));
		$em->persist(new TaxYearReport($owner, 2026, $later, $later));
		$em->flush();

		$token = $this->getUserOAuthAccessToken($owner, ['mcp:read']);
		$otherToken = $this->getUserOAuthAccessToken($other, ['mcp:read']);
		$summary = $this->callOverview($token, ['year' => 2026, 'scenarioIncomeCzk' => 1_500_000]);
		self::assertSame('summary', $summary['section']);
		self::assertIsArray($summary['latestReport']);
		self::assertTrue($summary['latestReport']['isPending']);
		self::assertIsArray($summary['completedReport']);
		self::assertSame($now->format(DATE_ATOM), $summary['completedReport']['processedAt']);
		self::assertIsArray($summary['snapshot']);
		self::assertSame($snapshot->warnings, $summary['snapshot']['warnings']);
		self::assertArrayNotHasKey('payments', $summary['snapshot']);
		self::assertIsArray($summary['snapshot']['businessIncome']);
		self::assertSame(120_500, $summary['snapshot']['businessIncome']['actualReceivedIncomeCzk']);
		self::assertFalse($summary['snapshot']['businessIncome']['useCustomForecast']);
		self::assertIsArray($summary['profile']);
		self::assertSame(900_000, $summary['profile']['customForecastAnnualIncomeCzk']);
		self::assertIsArray($summary['manualDonations']);
		self::assertSame(['New donation'], array_column($summary['manualDonations'], 'recipientName'));
		self::assertIsArray($summary['scenarioComparison']);
		self::assertSame(600_000, $summary['scenarioComparison']['section7TaxBaseCzk']);

		$empty = $this->callOverview($otherToken, ['year' => 2026, 'section' => 'all']);
		self::assertNull($empty['snapshot']);
		self::assertNull($empty['latestReport']);
		self::assertSame([], $empty['manualDonations']);
		self::assertNull($profiles->findByYear(2026, $other));

		$all = $this->callOverview($token, ['year' => 2026, 'section' => 'all']);
		self::assertEquals(Json::decode(Json::encode($snapshot), forceArrays: true), $all['snapshot']);
		self::assertNull($all['scenarioComparison']);
		self::assertSame(900_000, $profile->getCustomForecastAnnualIncomeCzk());
		self::assertCount(
			2,
			$this->getService(TaxYearReportRepository::class)->findRecentForYear(2026, appAdmin: $owner),
		);
	}

	public function testPaymentPagesCoverTheEntireReportAndBankDonationTotals(): void
	{
		$owner = $this->legacyApiAdmin;
		$em = $this->getService(EntityManagerInterface::class);
		$now = $this->createDatetime('2026-06-15 12:00:00');
		$account = new BankAccount($owner, 'Personal', 'KB', BankAccountTypeEnum::PERSONAL);
		$em->persist($account);
		for ($i = 1; $i <= 21; $i++) {
			$expense = new BankExpense(
				'tax-mcp-' . $i,
				BankSourceEnum::KOMERCNI_BANKA,
				BankTransactionType::TRANSACTION,
				-100.0,
				CurrencyEnum::CZK,
				$now,
				$now,
				'Donation ' . $i,
				$now,
				$account,
			);
			$expense->updateTaxClassification(TaxPaymentRoleEnum::CHARITY_DONATION, null, $now);
			$em->persist($expense);
		}

		$em->flush();
		$report = new TaxYearReport($owner, 2026, $now, $now);
		$snapshot = $this->getService(TaxYearReportBuilder::class)->build($report);
		$report->complete($snapshot, $now);
		$em->persist($report);
		$em->flush();

		$token = $this->getUserOAuthAccessToken($owner, ['mcp:read']);
		$summary = $this->callOverview($token, ['year' => 2026]);
		self::assertSame(21, $summary['bankDonationsCount']);
		self::assertSame(2_100, $summary['bankDonationsTotalCzk']);
		foreach (['payments', 'donations'] as $section) {
			$arguments = ['year' => 2026, 'section' => $section];
			$first = $this->callOverview($token, $arguments);
			self::assertSame(21, $first['totalCount']);
			self::assertSame(20, $first['nextOffset']);
			$last = $this->callOverview($token, [...$arguments, 'offset' => $first['nextOffset']]);
			self::assertNull($last['nextOffset']);
			self::assertIsArray($first['items']);
			self::assertIsArray($last['items']);
			self::assertSame(
				Json::decode(Json::encode($snapshot->$section), forceArrays: true),
				[...$first['items'], ...$last['items']],
			);
		}
	}

	/**
	 * @param array<string, int|string> $arguments
	 * @return array<mixed>
	 */
	private function callOverview(string $token, array $arguments): array
	{
		$request = new ServerRequestFactory()->createServerRequest('POST', 'http://localhost/api/mcp')
			->withHeader('Authorization', 'Bearer ' . $token)
			->withHeader('Content-Type', 'application/json')
			->withHeader('Accept', 'application/json, text/event-stream')
			->withBody(new StreamFactory()->createStream(Json::encode([
				'jsonrpc' => '2.0',
				'id' => 1,
				'method' => 'tools/call',
				'params' => ['name' => 'get_tax_overview', 'arguments' => $arguments],
			])));
		$response = $this->app->handle($request);
		self::assertSame(200, $response->getStatusCode());
		self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
		$body = Json::decode((string) $response->getBody(), forceArrays: true);
		self::assertIsArray($body);
		self::assertIsArray($body['result']);
		self::assertFalse($body['result']['isError'] ?? false);
		self::assertIsArray($body['result']['structuredContent']);

		return $body['result']['structuredContent'];
	}

}
