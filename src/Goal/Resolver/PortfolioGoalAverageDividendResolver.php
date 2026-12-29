<?php

declare(strict_types = 1);

namespace App\Goal\Resolver;

use App\Currency\CurrencyConversionFacade;
use App\Currency\CurrencyEnum;
use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalTypeEnum;
use App\Stock\Dividend\Record\StockAssetDividendRecordRepository;
use Doctrine\ORM\NoResultException;
use Mistrfilda\Datetime\DatetimeFactory;

class PortfolioGoalAverageDividendResolver implements PortfolioGoalResolver
{

	public function __construct(
		private StockAssetDividendRecordRepository $records,
		private CurrencyConversionFacade $conversion,
		private DatetimeFactory $clock,
	)
	{
	}

	public function canResolveType(PortfolioGoal $portfolioGoal): bool
	{
		return $portfolioGoal->getType() === PortfolioGoalTypeEnum::AVERAGE_MONTHLY_DIVIDEND;
	}

	public function resolve(PortfolioGoal $portfolioGoal): float|null
	{
		// After rollover include the last month if it ended on the goal's closing date.
		$cutoff = min($this->clock->createNow(), $portfolioGoal->getEndDate()->modify('+1 second'));
		$until = $cutoff->modify('first day of this month')->setTime(0, 0);
		$total = 0.0;
		foreach ($this->records->findCashReceivedBetweenDates(
			$until->deductMonthsFromDatetime(12),
			$until->modify('-1 second'),
			$portfolioGoal->getAppAdmin(),
		) as $record) {
			$event = $record->getStockAssetDividend();
			$amount = $record->getSummaryPriceInBrokerCurrency(true);
			try {
				$total += $amount->getCurrency() === CurrencyEnum::CZK
					? $amount->getPrice()
					: $this->conversion->getConvertedSummaryPrice(
						$amount,
						CurrencyEnum::CZK,
						$event->getPaymentDate() ?? $event->getExDate(),
					)->getPrice();
			} catch (NoResultException) {
				return null;
			}
		}

		return $total / 12;
	}

}
