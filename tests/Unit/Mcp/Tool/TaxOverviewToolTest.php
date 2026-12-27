<?php

declare(strict_types = 1);

namespace App\Test\Unit\Mcp\Tool;

use App\Admin\AppAdmin;
use App\Admin\CurrentAppAdminGetter;
use App\Mcp\Support\McpInvalidInputException;
use App\Mcp\Tool\TaxOverviewTool;
use App\Tax\Calculator\TaxYearCalculationOrchestrator;
use App\Tax\Rules\TaxYearRulesProvider;
use App\Tax\TaxYearDonationRepository;
use App\Tax\TaxYearProfileRepository;
use App\Tax\TaxYearReport;
use App\Tax\TaxYearReportRepository;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TaxOverviewToolTest extends TestCase
{

	public function testCurrentYearWithoutSnapshotShowsDefaultsAndRedactsInternalFailure(): void
	{
		$now = new ImmutableDateTime('2028-01-02 12:00:00');
		$owner = self::createStub(AppAdmin::class);
		$currentUser = self::createStub(CurrentAppAdminGetter::class);
		$currentUser->method('getAppAdmin')->willReturn($owner);
		$clock = self::createStub(DatetimeFactory::class);
		$clock->method('createNow')->willReturn($now);
		$failed = new TaxYearReport($owner, 2028, $now, $now);
		$failed->markFailed('Internal exception details', $now);

		$reports = $this->createMock(TaxYearReportRepository::class);
		$reports->expects(self::once())->method('findLatestForYear')->with(2028, $owner)->willReturn($failed);
		$reports->expects(self::once())->method('findLatestCompletedForYear')->with(2028, $owner)->willReturn(null);
		$profiles = $this->createMock(TaxYearProfileRepository::class);
		$profiles->expects(self::once())->method('findByYear')->with(2028, $owner)->willReturn(null);
		$donations = $this->createMock(TaxYearDonationRepository::class);
		$donations->expects(self::never())->method('findByProfile');
		$tool = new TaxOverviewTool(
			$currentUser,
			$clock,
			$profiles,
			$donations,
			$reports,
			new TaxYearRulesProvider(),
			self::createStub(TaxYearCalculationOrchestrator::class),
		);

		$result = $tool->execute();
		self::assertSame(2028, $result['year']);
		self::assertIsArray($result['availableYears']);
		self::assertContains(2028, $result['availableYears']);
		self::assertFalse($result['hasSnapshot']);
		self::assertNull($result['snapshot']);
		self::assertNull($result['completedReport']);
		self::assertIsArray($result['latestReport']);
		self::assertSame('failed', $result['latestReport']['status']);
		self::assertTrue($result['latestReport']['canRetry']);
		self::assertStringNotContainsString('Internal exception details', Json::encode($result));
		self::assertIsArray($result['profile']);
		self::assertFalse($result['profile']['isSaved']);
		self::assertSame('2029-02-01', $result['profile']['reserveTargetDate']);
		self::assertSame([], $result['manualDonations']);
	}

	/** @return iterable<string, array{int, int|null, string, int}> */
	public static function invalidRequests(): iterable
	{
		yield 'year too early' => [2019, null, 'summary', 0];
		yield 'year too late' => [2101, null, 'summary', 0];
		yield 'unknown section' => [2026, null, 'unknown', 0];
		yield 'negative offset' => [2026, null, 'dividends', -1];
		yield 'offset for overview' => [2026, null, 'all', 5];
		yield 'negative income' => [2026, -1, 'summary', 0];
		yield 'scenario for detail' => [2026, 0, 'payments', 0];
		yield 'scenario without report' => [2026, 0, 'summary', 0];
	}

	#[DataProvider('invalidRequests')]
	public function testRejectsInvalidRequests(int $year, int|null $income, string $section, int $offset): void
	{
		$clock = self::createStub(DatetimeFactory::class);
		$clock->method('createNow')->willReturn(new ImmutableDateTime('2026-01-01'));
		$tool = new TaxOverviewTool(
			self::createStub(CurrentAppAdminGetter::class),
			$clock,
			self::createStub(TaxYearProfileRepository::class),
			self::createStub(TaxYearDonationRepository::class),
			self::createStub(TaxYearReportRepository::class),
			new TaxYearRulesProvider(),
			self::createStub(TaxYearCalculationOrchestrator::class),
		);

		$this->expectException(McpInvalidInputException::class);
		$tool->execute($year, $income, $section, $offset);
	}

}
