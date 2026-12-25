<?php

declare(strict_types = 1);

namespace App\Stock\Position\Closed;

use App\Asset\Price\AssetPrice;
use App\Currency\CurrencyConversionFacade;
use App\Currency\CurrencyEnum;
use App\Stock\Position\StockPosition;

final readonly class StockClosedPositionSale
{

	public AssetPrice $proceeds;

	public AssetPrice $costInCzk;

	public AssetPrice $proceedsInCzk;

	public function __construct(
		public StockPosition $position,
		public StockClosedPosition $close,
		CurrencyConversionFacade $currencyConversion,
		bool $historical,
	)
	{
		$this->proceeds = $close->getCloseTotalAmount();

		// The default matches the dashboard, which values both amounts at the closing rate.
		$this->costInCzk = $currencyConversion->getConvertedAssetPrice(
			$position->getTotalInvestedAmountInBrokerCurrency(),
			CurrencyEnum::CZK,
			$historical ? $position->getOrderDate() : $close->getDate(),
		);
		$this->proceedsInCzk = $currencyConversion->getConvertedAssetPrice(
			$close->getTotalCloseAmountInBrokerCurrency(),
			CurrencyEnum::CZK,
			$close->getDate(),
		);
	}

	public function getHoldingDays(): int
	{
		$start = $this->position->getOrderDate()->setTime(0, 0);
		$end = $this->close->getDate()->setTime(0, 0);

		return (int) $start->diff($end)->days;
	}

	public function getGain(): float
	{
		return $this->proceeds->getPrice() - $this->position->getTotalInvestedAmount()->getPrice();
	}

	public function getGainInCzk(): float
	{
		return $this->proceedsInCzk->getPrice() - $this->costInCzk->getPrice();
	}

}
