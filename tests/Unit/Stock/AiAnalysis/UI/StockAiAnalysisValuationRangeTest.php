<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\AiAnalysis\UI;

use App\Currency\CurrencyEnum;
use App\Stock\AiAnalysis\StockAiAnalysisResultTypeEnum as ResultType;
use App\Stock\AiAnalysis\StockAiAnalysisRun;
use App\Stock\AiAnalysis\StockAiAnalysisStockResult;
use App\Stock\AiAnalysis\UI\StockAiAnalysisValuationRange;
use PHPUnit\Framework\TestCase;

final class StockAiAnalysisValuationRangeTest extends TestCase
{

	public function testOnlyUsesTheOriginalPriceForTheRightAssetGroupAndCurrency(): void
	{
		$item = [
			'stockAssetId' => 'asset',
			'stockAssetTicker' => 'ABC',
			'currency' => 'EUR',
			'currentPrice' => 35.0,
			'priceDownloadedAt' => '2026-03-20T13:00:00+01:00',
		];
		$range = $this->getRange(ResultType::WATCHLIST, [
			'portfolio' => [['currentPrice' => 99.0] + $item],
			'watchlist' => [
				['stockAssetId' => 'other', 'currentPrice' => 50.0] + $item,
				['stockAssetTicker' => 'DEF', 'currentPrice' => 44.0] + $item,
				['currency' => 'USD', 'currentPrice' => 29.0] + $item,
				$item,
			],
		]);

		self::assertSame(35.0, $range->price);
		self::assertSame('2026-03-20', $range->downloadedAt?->format('Y-m-d'));
		self::assertSame(25.0, $range->pricePosition);
		self::assertSame(50.0, $range->fairPosition);
	}

	public function testPriceMarkerStaysOnTheScaleWhileTheActualPriceIsPreserved(): void
	{
		$range = $this->getRange(ResultType::SINGLE_STOCK, [
			'singleStock' => ['stockAssetId' => 'asset', 'stockAssetTicker' => 'ABC', 'currency' => 'EUR', 'currentPrice' => 77],
		]);

		self::assertSame(77.0, $range->price);
		self::assertSame(100.0, $range->pricePosition);
	}

	public function testNoPriceMarkerForMissingSnapshot(): void
	{
		$range = $this->getRange(ResultType::PORTFOLIO, []);

		self::assertNull($range->price);
		self::assertNull($range->pricePosition);
		self::assertNull($range->downloadedAt);
		self::assertSame(40.0, $range->fair);
	}

	public function testIncompleteValuationHasNoRange(): void
	{
		self::assertNull(
			StockAiAnalysisValuationRange::fromResult(self::createStub(StockAiAnalysisStockResult::class)),
		);
	}

	/** @param array<string, mixed> $snapshot */
	private function getRange(ResultType $type, array $snapshot): StockAiAnalysisValuationRange
	{
		$run = self::createStub(StockAiAnalysisRun::class);
		$run->method('getInputSnapshot')->willReturn($snapshot);
		$result = self::createStub(StockAiAnalysisStockResult::class);
		$result->method('getStockAiAnalysisRun')->willReturn($run);
		$result->method('getType')->willReturn($type);
		$result->method('getStockTicker')->willReturn('ABC');
		$result->method('getStructuredData')->willReturn(['stockAssetId' => 'asset']);
		$result->method('getFairPriceCurrency')->willReturn(CurrencyEnum::EUR);
		$result->method('getV2FairValueLow')->willReturn(30.0);
		$result->method('getFairPrice')->willReturn(40.0);
		$result->method('getV2FairValueHigh')->willReturn(50.0);

		$range = StockAiAnalysisValuationRange::fromResult($result);
		self::assertNotNull($range);

		return $range;
	}

}
