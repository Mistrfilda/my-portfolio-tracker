<?php

declare(strict_types = 1);

namespace App\Asset\Api;

use App\Asset\Position\AssetPosition;
use App\Asset\Price\SummaryPrice;
use App\Asset\Price\SummaryPriceService;
use App\Currency\CurrencyEnum;

final readonly class PortfolioAmountsSerializer
{

	public function __construct(private SummaryPriceService $prices)
	{
	}

	/**
	 * @param array<AssetPosition> $positions
	 * @return array<string, float>
	 */
	public function positions(array $positions, CurrencyEnum $currency, bool $brokerCost): array
	{
		return $this->serialize(
			$brokerCost
				? $this->prices->getSummaryPriceForTotalInvestedAmountInBrokerCurrency($currency, $positions)
				: $this->prices->getSummaryPriceForTotalInvestedAmount($currency, $positions),
			$this->prices->getSummaryPriceForPositions($currency, $positions),
		);
	}

	/** @return array<string, float> */
	public function serialize(SummaryPrice $invested, SummaryPrice $current): array
	{
		$diff = $this->prices->getSummaryPriceDiff($current, $invested);
		return [
			'investedAmount' => $invested->getPrice(),
			'currentValue' => $current->getPrice(),
			'profit' => $diff->getPriceDifference(),
			'profitPercent' => $diff->getPercentageDifference(),
		];
	}

}
