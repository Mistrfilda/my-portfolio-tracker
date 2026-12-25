<?php

declare(strict_types = 1);

namespace App\Stock\Asset\Watchlist\UI;

use App\Currency\CurrencyEnum;
use App\Stock\Asset\StockAsset;
use App\Stock\Asset\StockAssetExchange;

final class StockAssetWatchlistQuotes
{

	/** @var array<string, array<string, list<StockAsset>>> */
	private array $quotes = [];

	/** @param array<StockAsset> $assets */
	public function __construct(array $assets)
	{
		foreach ($assets as $asset) {
			if ($asset->getPriceDownloadedAt() === null || $asset->getAssetCurrentPrice()->getPrice() <= 0) {
				continue;
			}

			$currency = $asset->getAssetCurrentPrice()->getCurrency()->value;
			$ticker = strtoupper(trim($asset->getTicker()));
			$exchange = $asset->getExchange();
			$markets = match ($exchange) {
				StockAssetExchange::LSE => ['LSE', 'LON'],
				StockAssetExchange::XETRA => ['XETRA', 'ETR'],
				StockAssetExchange::EURONEXT_PARIS => ['PA', 'EPA'],
				default => [$exchange->value],
			};

			$this->quotes[$ticker][$currency][] = $asset;
			foreach ($markets as $market) {
				$this->quotes[$ticker . ':' . $market][$currency][] = $asset;
				$this->quotes[$market . ':' . $ticker][$currency][] = $asset;
			}
		}
	}

	/** @return list<StockAsset> */
	public function find(string $ticker, CurrencyEnum $currency): array
	{
		return $this->quotes[strtoupper(trim($ticker))][$currency->value] ?? [];
	}

}
