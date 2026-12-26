<?php

declare(strict_types = 1);

namespace App\Test\Unit\Dashboard;

use App\Admin\AppAdmin;
use App\Dashboard\DashboardDailyHistoryProvider;
use App\Dashboard\UI\DashboardHistory;
use App\Statistic\Performance\PortfolioPerformanceProvider;
use App\Statistic\Performance\PortfolioPerformanceSummary;
use App\Statistic\Performance\PortfolioPerformanceUnableToCalculateException;
use App\Statistic\PortfolioStatisticCache;
use App\Statistic\PortfolioStatisticRecord;
use App\Statistic\PortfolioStatisticRecordRepository;
use Doctrine\DBAL\Connection;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Caching\Storages\MemoryStorage;
use Nette\Utils\Json;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

class DashboardDailyHistoryProviderTest extends TestCase
{

	public function testCalendarRangesUseClosingSnapshotsAndTheirExactReturnPeriods(): void
	{
		$owner = $this->owner();
		$end = new ImmutableDateTime('2024-03-31 16:00');
		$month = new ImmutableDateTime('2024-02-29 17:00');
		$week = new ImmutableDateTime('2024-03-24 18:00');
		$records = $this->createMock(PortfolioStatisticRecordRepository::class);
		$records->expects(self::once())->method('findLast')->with($owner)
			->willReturn(new PortfolioStatisticRecord($owner, $end));
		$records->expects(self::once())->method('findDailyPerformanceValuesBetweenDates')
			->with($month->setTime(0, 0), $end, $owner)
			->willReturn([
				['date' => $month, 'portfolioValue' => 100.0, 'amount' => 90.0],
				['date' => $week->setTime(9, 0), 'portfolioValue' => 102.0, 'amount' => 90.0],
				['date' => $week, 'portfolioValue' => 105.0, 'amount' => 91.0],
				['date' => $end, 'portfolioValue' => 104.0, 'amount' => 91.0],
			]);
		$performance = $this->createMock(PortfolioPerformanceProvider::class);
		$performance->expects(self::exactly(2))->method('getSummaryBetween')
			->with(self::anything(), $end, $owner)
			->willReturnCallback(
				static function (ImmutableDateTime $start) use ($week, $month, $end): PortfolioPerformanceSummary {
					$return = match ($start) {
						$week => -1.0,
						$month => 3.0,
					};

					return new PortfolioPerformanceSummary($start, $end, $return, null, null, null);
				},
			);

		$provider = new DashboardDailyHistoryProvider($records, $performance, $this->cache());
		$ranges = $provider->getRanges($owner);
		self::assertSame($ranges, $provider->getRanges($owner));
		self::assertSame(['1T', '1M'], array_column($ranges, 'label'));
		self::assertSame([-1.0, 3.0], array_column($ranges, 'twr'));
		self::assertSame([['2024-03-24', 105.0, 91.0], ['2024-03-31', 104.0, 91.0]], $ranges[0]['days']);
		self::assertSame([['2024-02-29', 100.0, 90.0], ...$ranges[0]['days']], $ranges[1]['days']);
	}

	public function testShortHistoryWithoutMonthlyDataOrCalculableReturnStillShowsTheAvailableDays(): void
	{
		$owner = $this->owner();
		$end = new ImmutableDateTime('2026-01-03');
		$records = $this->createStub(PortfolioStatisticRecordRepository::class);
		$records->method('findLast')->willReturn(new PortfolioStatisticRecord($owner, $end));
		$records->method('findDailyPerformanceValuesBetweenDates')->willReturn([
			['date' => new ImmutableDateTime('2025-12-27'), 'portfolioValue' => 0.0, 'amount' => 0.0],
			['date' => $end, 'portfolioValue' => 10.0, 'amount' => 0.0],
		]);
		$performance = $this->createStub(PortfolioPerformanceProvider::class);
		$performance->method('getSummaryBetween')->willThrowException(
			new PortfolioPerformanceUnableToCalculateException(),
		);

		$provider = new DashboardDailyHistoryProvider($records, $performance, $this->cache());
		$history = new DashboardHistory([], $end, $provider->getRanges($owner));
		self::assertNotNull($history->chart);
		/** @var array{ranges: list<array{label: string, twr: float|null}>} $data */
		$data = Json::decode($history->chart, forceArrays: true);
		self::assertSame(['1T'], array_column($data['ranges'], 'label'));
		self::assertNull($data['ranges'][0]['twr']);
	}

	private function cache(): PortfolioStatisticCache
	{
		return new PortfolioStatisticCache(new MemoryStorage(), $this->createStub(Connection::class));
	}

	private function owner(): AppAdmin
	{
		$owner = $this->createStub(AppAdmin::class);
		$owner->method('getId')->willReturn(Uuid::uuid4());
		return $owner;
	}

}
