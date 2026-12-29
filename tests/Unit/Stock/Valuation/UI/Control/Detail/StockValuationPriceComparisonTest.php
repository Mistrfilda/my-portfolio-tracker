<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\Valuation\UI\Control\Detail;

use App\Asset\Asset;
use App\Asset\Price\AssetPrice;
use App\Currency\CurrencyEnum;
use App\Stock\Valuation\UI\Control\Detail\StockValuationPriceComparison;
use PHPUnit\Framework\TestCase;
use const INF;

class StockValuationPriceComparisonTest extends TestCase
{

	public function testUsesOneScaleForEstimatesAboveAndBelowMarket(): void
	{
		$comparison = $this->createComparison(40);
		$comparison->add('Mean', 50, CurrencyEnum::EUR);
		$comparison->add('Consensus', 35, CurrencyEnum::EUR);
		$comparison->add('AI', 40, CurrencyEnum::EUR);

		self::assertSame([25.0, -12.5, 0.0], array_column($comparison->getRows(), 'difference'));
		self::assertSame(46.0, $comparison->getOffset(25));
		self::assertSame(-23.0, $comparison->getOffset(-12.5));
		self::assertSame(0.0, $comparison->getOffset(0));
	}

	public function testSkipsMissingAndInvalidValuesAndKeepsForeignCurrencyWithoutComparison(): void
	{
		$comparison = $this->createComparison(40);
		$comparison->add('Missing price', null, CurrencyEnum::EUR);
		$comparison->add('Missing currency', 40, null);
		$comparison->add('Zero', 0, CurrencyEnum::EUR);
		$comparison->add('Negative', -1, CurrencyEnum::EUR);
		$comparison->add('Invalid', INF, CurrencyEnum::EUR);
		$comparison->add('Analysts', 60, CurrencyEnum::USD);

		self::assertSame([[
			'label' => 'Analysts',
			'value' => 60.0,
			'currency' => CurrencyEnum::USD,
			'difference' => null,
		]], $comparison->getRows());
	}

	public function testShowsTheEstimateEvenWithoutAUsableMarketPrice(): void
	{
		$comparison = $this->createComparison(0);
		$comparison->add('Mean', 34, CurrencyEnum::EUR);

		self::assertNull($comparison->getRows()[0]['difference']);
		self::assertSame(0.0, $comparison->getOffset(0));
	}

	private function createComparison(float $price): StockValuationPriceComparison
	{
		return new StockValuationPriceComparison(
			new AssetPrice($this->createStub(Asset::class), $price, CurrencyEnum::EUR),
		);
	}

}
