<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis\UI;

use App\Currency\CurrencyEnum;
use App\Stock\AiAnalysis\StockAiAnalysisResultTypeEnum;
use App\Stock\AiAnalysis\StockAiAnalysisStockResult;
use App\Utils\TypeValidator;
use DateTimeImmutable;
use function is_array;
use const DATE_ATOM;

final readonly class StockAiAnalysisValuationRange
{

	public float|null $pricePosition;

	public float|null $fairPosition;

	public function __construct(
		public float $low,
		public float $fair,
		public float $high,
		public CurrencyEnum $currency,
		public float|null $price,
		public DateTimeImmutable|null $downloadedAt,
	)
	{
		$width = $high - $low;
		$this->fairPosition = $width > 0 ? ($fair - $low) / $width * 100 : null;
		$this->pricePosition = $width > 0 && $price !== null
			? max(0.0, min(100.0, ($price - $low) / $width * 100))
			: null;
	}

	public static function fromResult(StockAiAnalysisStockResult $result): self|null
	{
		$low = $result->getV2FairValueLow();
		$fair = $result->getFairPrice();
		$high = $result->getV2FairValueHigh();
		$currency = $result->getFairPriceCurrency();
		if ($low === null || $fair === null || $high === null || $currency === null) {
			return null;
		}

		$snapshot = $result->getStockAiAnalysisRun()->getInputSnapshot();
		$items = match ($result->getType()) {
			StockAiAnalysisResultTypeEnum::SINGLE_STOCK => [$snapshot['singleStock'] ?? null],
			StockAiAnalysisResultTypeEnum::PORTFOLIO => $snapshot['portfolio'] ?? [],
			StockAiAnalysisResultTypeEnum::WATCHLIST => $snapshot['watchlist'] ?? [],
			StockAiAnalysisResultTypeEnum::SIMPLE_WATCHLIST => $snapshot['simpleWatchlist'] ?? [],
		};
		$price = null;
		$downloadedAt = null;
		$stockId = $result->getStructuredData()['stockAssetId'] ?? null;
		foreach (is_array($items) ? $items : [] as $item) {
			if (
				!is_array($item)
				|| ($item['stockAssetId'] ?? null) !== $stockId
				|| ($item['stockAssetTicker'] ?? null) !== $result->getStockTicker()
				|| ($item['currency'] ?? null) !== $currency->value
			) {
				continue;
			}

			$price = TypeValidator::validateNullableFloat($item['currentPrice'] ?? null);
			if (is_string($item['priceDownloadedAt'] ?? null)) {
				$date = DateTimeImmutable::createFromFormat(DATE_ATOM, $item['priceDownloadedAt']);
				$downloadedAt = $date !== false ? $date : null;
			}

			break;
		}

		return new self($low, $fair, $high, $currency, $price, $downloadedAt);
	}

}
