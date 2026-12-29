<?php

declare(strict_types = 1);

namespace App\Goal\Resolver;

use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalTypeEnum;
use App\Statistic\Performance\PortfolioPerformanceCalculator;
use App\Statistic\Performance\PortfolioPerformanceMonth;
use App\Statistic\Performance\PortfolioPerformanceProvider;
use App\Statistic\Performance\PortfolioPerformanceUnableToCalculateException;
use App\Statistic\PortfolioStatisticRecordRepository;
use Doctrine\ORM\NoResultException;
use Mistrfilda\Datetime\DatetimeFactory;

class PortfolioGoalPerformanceResolver implements PortfolioGoalResolver
{

	public function __construct(
		private PortfolioPerformanceProvider $performance,
		private PortfolioStatisticRecordRepository $statistics,
		private DatetimeFactory $clock,
	)
	{
	}

	public function canResolveType(PortfolioGoal $portfolioGoal): bool
	{
		return in_array($portfolioGoal->getType(), [
			PortfolioGoalTypeEnum::ANNUAL_PERFORMANCE,
			PortfolioGoalTypeEnum::OWN_CONTRIBUTIONS,
		], true);
	}

	public function resolve(PortfolioGoal $portfolioGoal): float|null
	{
		$owner = $portfolioGoal->getAppAdmin();
		$start = $portfolioGoal->getStartDate();
		$end = min($this->clock->createNow(), $portfolioGoal->getEndDate());
		if ($end < $start) {
			return null;
		}

		// Start at the last valuation before the period to include first-day transactions.
		$previous = $this->statistics->findLastBetweenDates(
			$start->modify('-1 day'),
			$start->modify('-1 second'),
			$owner,
		);
		try {
			$months = $this->performance->getMonthsBetween($previous?->getCreatedAt() ?? $start, $end, $owner);
		} catch (PortfolioPerformanceUnableToCalculateException | NoResultException) {
			return null;
		}

		if ($months === []) {
			return null;
		}

		if ($portfolioGoal->getType() === PortfolioGoalTypeEnum::ANNUAL_PERFORMANCE) {
			// Remove floating-point noise at target and milestone boundaries.
			return round(PortfolioPerformanceCalculator::calculateTimeWeightedReturn($months), 10);
		}

		return array_sum(array_map(
			static fn (PortfolioPerformanceMonth $month): float => $month->getExternalContribution(),
			$months,
		));
	}

}
