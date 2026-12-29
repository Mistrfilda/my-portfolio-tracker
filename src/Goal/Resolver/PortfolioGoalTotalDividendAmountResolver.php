<?php

declare(strict_types = 1);

namespace App\Goal\Resolver;

use App\Asset\Price\SummaryPrice;
use App\Currency\CurrencyConversionFacade;
use App\Currency\CurrencyEnum;
use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalTypeEnum;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastCashflowProvider;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastRepository;
use App\Stock\Dividend\Forecast\StockAssetDividendRemainingForecastProvider;
use App\Stock\Dividend\Record\StockAssetDividendRecordRepository;
use Doctrine\ORM\NoResultException;

class PortfolioGoalTotalDividendAmountResolver implements PortfolioGoalResolver
{

	public function __construct(
		private StockAssetDividendRecordRepository $stockAssetDividendRecordRepository,
		private CurrencyConversionFacade $currencyConversionFacade,
		private StockAssetDividendForecastRepository $forecasts,
		private StockAssetDividendForecastCashflowProvider $cashflow,
		private StockAssetDividendRemainingForecastProvider $remaining,
	)
	{

	}

	public function resolve(PortfolioGoal $portfolioGoal): float
	{
		$totalDividendIncome = new SummaryPrice(CurrencyEnum::CZK);

		foreach ($this->stockAssetDividendRecordRepository->findBetweenDates(
			$portfolioGoal->getStartDate(),
			$portfolioGoal->getEndDate(),
			$portfolioGoal->getAppAdmin(),
		) as $stockAssetDividendRecord) {
			$recordPrice = $stockAssetDividendRecord->getSummaryPrice();
			if ($recordPrice->getCurrency() !== $totalDividendIncome->getCurrency()) {
				$recordPrice = $this->currencyConversionFacade->getConvertedSummaryPrice(
					$recordPrice,
					CurrencyEnum::CZK,
					$stockAssetDividendRecord->getStockAssetDividend()->getExDate(),
				);
			}

			$totalDividendIncome->addSummaryPrice($recordPrice);
		}

		$portfolioGoal->setDividendPlan($this->getPlan($portfolioGoal));
		return $totalDividendIncome->getPrice();
	}

	/** @return array{months: list<float>, remaining: float}|null */
	private function getPlan(PortfolioGoal $goal): array|null
	{
		if (!$goal->isCalendarYear()) {
			return null;
		}

		$year = $goal->getStartDate()->getYear();
		$owner = $goal->getAppAdmin();
		$forecast = $this->forecasts->findByDefaultForYear($year, $owner);
		if ($forecast === null) {
			return null;
		}

		try {
			$remaining = $this->remaining->getForYear($year, $owner);
		} catch (NoResultException) {
			return null;
		}

		if ($remaining === null) {
			return null;
		}

		$months = [];
		foreach ($this->cashflow->getMonths($forecast) as $month) {
			$months[] = $month->getNetAmountInCzk();
		}

		return [
			'months' => $months,
			'remaining' => $remaining->getSummaryPriceWithoutTax()->getPrice(),
		];
	}

	public function canResolveType(PortfolioGoal $portfolioGoal): bool
	{
		return $portfolioGoal->getType() === PortfolioGoalTypeEnum::TOTAL_DIVIDEND_AMOUNT;
	}

}
