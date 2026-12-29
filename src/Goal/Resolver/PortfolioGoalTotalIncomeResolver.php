<?php

declare(strict_types = 1);

namespace App\Goal\Resolver;

use App\Asset\Price\SummaryPrice;
use App\Cash\Income\WorkMonthlyIncome\WorkMonthlyIncomeRepository;
use App\Currency\CurrencyEnum;
use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalTypeEnum;

class PortfolioGoalTotalIncomeResolver implements PortfolioGoalResolver
{

	public function __construct(
		private WorkMonthlyIncomeRepository $workMonthlyIncomeRepository,
	)
	{

	}

	public function resolve(PortfolioGoal $portfolioGoal): float
	{
		$start = $portfolioGoal->getStartDate();
		$end = $portfolioGoal->getEndDate();
		$totalSummaryPrice = new SummaryPrice(CurrencyEnum::CZK);
		for ($year = $start->getYear(); $year <= $end->getYear(); $year++) {
			$incomeRows = $this->workMonthlyIncomeRepository->findAllForAppAdmin($portfolioGoal->getAppAdmin(), $year);
			foreach ($incomeRows as $incomeRow) {
				if (
					($year === $start->getYear() && $incomeRow->getMonth() < $start->getMonth())
					|| ($year === $end->getYear() && $incomeRow->getMonth() > $end->getMonth())
				) {
					continue;
				}

				$totalSummaryPrice->addSummaryPrice($incomeRow->getSummaryPrice());
			}
		}

		return $totalSummaryPrice->getPrice();
	}

	public function canResolveType(PortfolioGoal $portfolioGoal): bool
	{
		return $portfolioGoal->getType() === PortfolioGoalTypeEnum::TOTAL_INCOME;
	}

}
