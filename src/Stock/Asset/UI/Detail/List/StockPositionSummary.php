<?php

declare(strict_types = 1);

namespace App\Stock\Asset\UI\Detail\List;

use App\Asset\Price\SummaryPrice;
use App\Stock\Asset\StockAssetDetailDTO;
use App\Stock\Position\StockAssetPositionDetailDTO;
use App\UI\Filter\RuleOfThreeFilter;

final readonly class StockPositionSummary
{

	public float $currentPrice;

	public float $averagePrice;

	public float $differencePerShare;

	/** @var list<float> */
	public array $purchasePrices;

	public float $minimumPrice;

	public float $maximumPrice;

	public float $currentYield;

	public float $yieldOnCost;

	public function __construct(
		public StockAssetDetailDTO $holding,
		public SummaryPrice $grossDividendPerShare,
	)
	{
		$this->currentPrice = $holding->getStockAsset()->getAssetCurrentPrice()->getPrice();
		$this->averagePrice = $holding->getAveragePurchasePrice();
		$this->differencePerShare = $this->currentPrice - $this->averagePrice;
		$this->purchasePrices = array_map(
			static fn (StockAssetPositionDetailDTO $position): float => $position->getStockPosition()->getPricePerPiece()->getPrice(),
			array_values($holding->getPositions()),
		);

		// The latest price can be outside the range of all purchases.
		$this->minimumPrice = min($this->currentPrice, $this->averagePrice, ...$this->purchasePrices);
		$this->maximumPrice = max($this->currentPrice, $this->averagePrice, ...$this->purchasePrices);

		$dividend = $grossDividendPerShare->getPrice();
		$this->currentYield = $this->currentPrice > 0
			? RuleOfThreeFilter::getPercentage($dividend, $this->currentPrice)
			: 0.0;
		$this->yieldOnCost = $this->averagePrice > 0
			? RuleOfThreeFilter::getPercentage($dividend, $this->averagePrice)
			: 0.0;
	}

	public function getPriceOffset(float $price): float
	{
		$range = $this->maximumPrice - $this->minimumPrice;

		return $range > 0 ? ($price - $this->minimumPrice) / $range * 100 : 50.0;
	}

	public function getYieldBarWidth(float $yield): float
	{
		$maximum = max($this->currentYield, $this->yieldOnCost);

		return $maximum > 0 ? $yield / $maximum * 100 : 0.0;
	}

}
