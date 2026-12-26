<?php

declare(strict_types = 1);

namespace App\Dashboard;

use App\Admin\AppAdmin;
use App\Statistic\Performance\PortfolioPerformanceProvider;
use App\Statistic\Performance\PortfolioPerformanceUnableToCalculateException;
use App\Statistic\PortfolioStatisticCache;
use App\Statistic\PortfolioStatisticRecordRepository;
use const ARRAY_FILTER_USE_KEY;

/**
 * @phpstan-type DailyRange array{label: string, days: list<array{string, float, float}>, twr: float|null}
 */
final readonly class DashboardDailyHistoryProvider
{

	public function __construct(
		private PortfolioStatisticRecordRepository $records,
		private PortfolioPerformanceProvider $performance,
		private PortfolioStatisticCache $cache,
	)
	{
	}

	/** @return list<DailyRange> */
	public function getRanges(AppAdmin $appAdmin): array
	{
		return $this->cache->load(
			$appAdmin,
			'dashboard-daily-ranges-v1',
			fn (): array => $this->buildRanges($appAdmin),
		);
	}

	/** @return list<DailyRange> */
	private function buildRanges(AppAdmin $appAdmin): array
	{
		$end = $this->records->findLast($appAdmin)?->getCreatedAt();
		if ($end === null) {
			return [];
		}

		// Clamp the day to the previous month, e.g. March 31 starts on February 28 or 29.
		$previous = $end->modify('last day of previous month');
		$monthStart = $previous->setDate(
			$previous->getYear(),
			$previous->getMonth(),
			min($end->getDay(), $previous->getDay()),
		)->setTime(0, 0);
		$weekStart = $end->modify('-7 days')->format('Y-m-d');

		// The repository orders snapshots chronologically. Keep the closing value for each day.
		$points = [];
		$dates = [];
		foreach ($this->records->findDailyPerformanceValuesBetweenDates($monthStart, $end, $appAdmin) as $record) {
			$date = $record['date']->format('Y-m-d');
			$points[$date] = [$date, $record['portfolioValue'], $record['amount']];
			$dates[$date] = $record['date'];
		}

		if (count($points) < 2) {
			return [];
		}

		$ranges = [];
		$last = $dates[array_key_last($dates)];
		$week = array_filter($points, static fn (string $date): bool => $date >= $weekStart, ARRAY_FILTER_USE_KEY);
		foreach (['1T' => $week, '1M' => $points] as $label => $series) {
			if (count($series) < 2 || ($label === '1M' && $series === $week)) {
				continue;
			}

			$start = $dates[array_key_first($series)];
			try {
				$twr = $this->performance->getSummaryBetween($start, $last, $appAdmin)?->getTimeWeightedReturn();
			} catch (PortfolioPerformanceUnableToCalculateException) {
				$twr = null;
			}

			$ranges[] = ['label' => $label, 'days' => array_values($series), 'twr' => $twr];
		}

		return $ranges;
	}

}
