<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\Asset\UI\Detail\List;

use App\Asset\Price\AssetPrice;
use App\Asset\Price\SummaryPrice;
use App\Currency\CurrencyEnum;
use App\Stock\Asset\StockAsset;
use App\Stock\Asset\StockAssetDetailDTO;
use App\Stock\Asset\UI\Detail\List\StockPositionSummary;
use App\Stock\Position\StockAssetPositionDetailDTO;
use App\Stock\Position\StockPosition;
use PHPUnit\Framework\TestCase;

class StockPositionSummaryTest extends TestCase
{

	public function testUsesWeightedCostAndAllPurchasesForThePriceScale(): void
	{
		$summary = $this->summary(24, 15, [10, 30, 10], 3);

		self::assertSame(9.0, $summary->differencePerShare);
		self::assertSame(10.0, $summary->minimumPrice);
		self::assertSame(30.0, $summary->maximumPrice);
		self::assertSame(25.0, $summary->getPriceOffset($summary->averagePrice));
		self::assertSame(70.0, $summary->getPriceOffset($summary->currentPrice));
		self::assertSame(12.5, $summary->currentYield);
		self::assertSame(20.0, $summary->yieldOnCost);
		self::assertSame(62.5, $summary->getYieldBarWidth($summary->currentYield));
		self::assertSame(100.0, $summary->getYieldBarWidth($summary->yieldOnCost));
	}

	public function testIncludesCurrentPriceOutsidePurchaseRange(): void
	{
		$summary = $this->summary(80, 100, [100], 4);

		self::assertSame(-20.0, $summary->differencePerShare);
		self::assertSame(0.0, $summary->getPriceOffset($summary->currentPrice));
		self::assertSame(100.0, $summary->getPriceOffset($summary->averagePrice));
		self::assertSame(100.0, $summary->getYieldBarWidth($summary->currentYield));
		self::assertSame(80.0, $summary->getYieldBarWidth($summary->yieldOnCost));
	}

	public function testIdenticalPricesAndNoDividends(): void
	{
		$summary = $this->summary(20, 20, [20], 0);

		self::assertSame(50.0, $summary->getPriceOffset(20));
		self::assertSame(0.0, $summary->getYieldBarWidth($summary->currentYield));
	}

	public function testZeroPriceDoesNotProduceAnInfiniteYield(): void
	{
		$summary = $this->summary(0, 100, [100], 4);

		self::assertSame(0.0, $summary->currentYield);
		self::assertSame(4.0, $summary->yieldOnCost);
	}

	/**
	 * @param list<float> $prices
	 */
	private function summary(float $current, float $average, array $prices, float $dividend): StockPositionSummary
	{
		$asset = $this->createStub(StockAsset::class);
		$asset->method('getAssetCurrentPrice')->willReturn(new AssetPrice($asset, $current, CurrencyEnum::USD));
		$orders = [];
		foreach ($prices as $price) {
			$position = $this->createStub(StockPosition::class);
			$position->method('getPricePerPiece')->willReturn(new AssetPrice($asset, $price, CurrencyEnum::USD));
			$order = $this->createStub(StockAssetPositionDetailDTO::class);
			$order->method('getStockPosition')->willReturn($position);
			$orders[] = $order;
		}

		$holding = $this->createStub(StockAssetDetailDTO::class);
		$holding->method('getStockAsset')->willReturn($asset);
		$holding->method('getAveragePurchasePrice')->willReturn($average);
		$holding->method('getPositions')->willReturn($orders);

		return new StockPositionSummary($holding, new SummaryPrice(CurrencyEnum::USD, $dividend));
	}

}
