<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\Asset\Watchlist;

use App\Asset\Price\AssetPrice;
use App\Currency\CurrencyEnum;
use App\Stock\Asset\StockAsset;
use App\Stock\Asset\StockAssetExchange;
use App\Stock\Asset\Watchlist\UI\StockAssetWatchlistQuotes;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\TestCase;

class StockAssetWatchlistQuotesTest extends TestCase
{

	public function testOffersOnlyMatchingMarketAndCurrency(): void
	{
		$asset = $this->createStub(StockAsset::class);
		$asset->method('getPriceDownloadedAt')->willReturn(new ImmutableDateTime('2026-03-01'));
		$asset->method('getTicker')->willReturn('ABC');
		$asset->method('getExchange')->willReturn(StockAssetExchange::XETRA);
		$asset->method('getAssetCurrentPrice')->willReturn(new AssetPrice($asset, 100, CurrencyEnum::EUR));
		$quotes = new StockAssetWatchlistQuotes([$asset]);

		self::assertSame([$asset], $quotes->find('abc:etr', CurrencyEnum::EUR));
		self::assertSame([$asset], $quotes->find('XETRA:ABC', CurrencyEnum::EUR));
		self::assertSame([$asset], $quotes->find('ABC', CurrencyEnum::EUR));
		self::assertSame([], $quotes->find('ABC:NYSE', CurrencyEnum::EUR));
		self::assertSame([], $quotes->find('XETRA:ABC', CurrencyEnum::USD));
		self::assertSame([], $quotes->find('AB', CurrencyEnum::EUR));
	}

}
