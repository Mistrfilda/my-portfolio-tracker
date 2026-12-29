<?php

declare(strict_types = 1);

namespace App\Goal\Resolver;

use App\Asset\Price\AssetPriceSummaryFacade;
use App\Currency\CurrencyEnum;
use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalTypeEnum;
use App\Statistic\PortfolioStatisticRecordRepository;
use App\Statistic\PortolioStatisticType;
use Doctrine\ORM\NoResultException;
use Mistrfilda\Datetime\DatetimeFactory;

class PortfolioGoalValueResolver implements PortfolioGoalResolver
{

	public function __construct(
		private AssetPriceSummaryFacade $prices,
		private PortfolioStatisticRecordRepository $statistics,
		private DatetimeFactory $clock,
	)
	{
	}

	public function canResolveType(PortfolioGoal $portfolioGoal): bool
	{
		return $portfolioGoal->getType() === PortfolioGoalTypeEnum::PORTFOLIO_VALUE;
	}

	public function resolve(PortfolioGoal $portfolioGoal): float|null
	{
		$owner = $portfolioGoal->getAppAdmin();
		if ($this->clock->createNow() <= $portfolioGoal->getEndDate()) {
			try {
				return $this->prices->getCurrentValue(CurrencyEnum::CZK, $owner)->getPrice();
			} catch (NoResultException) {
				return null;
			}
		}

		// A scheduled rollover can run after prices have already moved in the next period.
		$record = $this->statistics->findLastBetweenDates(
			$portfolioGoal->getEndDate()->setTime(0, 0),
			$portfolioGoal->getEndDate(),
			$owner,
		);
		$value = $record?->getPortfolioStatisticByType(PortolioStatisticType::TOTAL_VALUE_IN_CZK)?->getValue();
		return $value !== null ? (float) str_replace(['CZK', ' '], '', $value) : null;
	}

}
