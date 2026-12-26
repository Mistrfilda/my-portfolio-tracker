<?php

declare(strict_types = 1);

namespace App\Dashboard;

use App\Statistic\Performance\PortfolioPerformanceCalculator;
use App\Statistic\Performance\PortfolioPerformanceMonth;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Json;

/**
 * @phpstan-import-type DailyRange from DashboardDailyHistoryProvider
 */
final readonly class DashboardHistory
{

	public float|null $yearReturn;

	public float|null $monthReturn;

	public ImmutableDateTime|null $from;

	public ImmutableDateTime|null $to;

	public string|null $chart;

	/** @var list<array{string, float, float}> */
	public array $points;

	/** @var list<DailyRange|array{label: string, start: int, twr: float}> */
	public array $ranges;

	/**
	 * @param array<PortfolioPerformanceMonth> $months Chronological performance periods of one portfolio.
	 * @param list<DailyRange> $dailyRanges
	 */
	public function __construct(array $months, ImmutableDateTime $now, array $dailyRanges = [])
	{
		$currentYear = array_filter(
			$months,
			static fn (PortfolioPerformanceMonth $month): bool => $month->getPeriodEndAt()->getYear() === $now->getYear(),
		);
		$this->yearReturn = $currentYear !== []
			? PortfolioPerformanceCalculator::calculateTimeWeightedReturn($currentYear)
			: null;

		$last = $months !== [] ? $months[array_key_last($months)] : null;
		$first = $months !== [] ? $months[array_key_first($months)] : null;
		$this->from = $first?->getPeriodStartAt();
		$this->to = $last?->getPeriodEndAt();
		$this->monthReturn = $last?->getPeriodEndAt()->format('Y-m') === $now->format('Y-m')
			? PortfolioPerformanceCalculator::calculateTimeWeightedReturn([$last])
			: null;
		if ($first === null || $last === null) {
			$this->points = [];
			$this->ranges = $dailyRanges;
			$this->chart = $dailyRanges !== [] ? Json::encode(['points' => [], 'ranges' => $dailyRanges]) : null;
			return;
		}

		$points = [[
			$first->getPeriodStartAt()->format('Y-m-d'),
			$first->getValueAtStart(),
			$first->getInvestedAtStart(),
		]];
		foreach ($months as $month) {
			$points[] = [
				$month->getPeriodEndAt()->format('Y-m-d'),
				$month->getValueAtEnd(),
				$month->getInvestedAtEnd(),
			];
		}

		$ranges = $dailyRanges;
		$end = $last->getPeriodEndAt()->modify('first day of this month');
		foreach ([6 => '6M', 12 => '1R', 36 => '3R'] as $length => $label) {
			$start = $end->modify(sprintf('-%d months', $length - 1))->format('Y-m');
			$period = array_slice($months, -$length);
			if (count($period) < $length || $period[0]->getPeriodEndAt()->format('Y-m') !== $start) {
				continue;
			}

			$ranges[] = [
				'label' => $label,
				'start' => count($months) - $length,
				'twr' => PortfolioPerformanceCalculator::calculateTimeWeightedReturn($period),
			];
		}

		$ranges[] = [
			'label' => 'Vše',
			'start' => 0,
			'twr' => PortfolioPerformanceCalculator::calculateTimeWeightedReturn($months),
		];
		$this->points = $points;
		$this->ranges = $ranges;
		$this->chart = Json::encode(['points' => $points, 'ranges' => $ranges]);
	}

}
