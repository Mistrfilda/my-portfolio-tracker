<?php

declare(strict_types = 1);

namespace App\Stock\Dividend\Forecast;

use App\Asset\Price\SummaryPrice;
use App\Currency\CurrencyConversionFacade;
use App\Currency\CurrencyEnum;

final readonly class StockAssetDividendForecastTotals
{

	/**
	 * @var array<string, array{
	 *     currency: CurrencyEnum,
	 *     alreadyReceived: float,
	 *     totalYear: float,
	 *     remaining: float,
	 *     alreadyReceivedBeforeTax: float,
	 *     totalYearBeforeTax: float,
	 *     remainingBeforeTax: float,
	 * }>
	 */
	public array $totalsByCurrency;

	public SummaryPrice $czkTotalAlreadyReceived;

	public SummaryPrice $czkTotalRemaining;

	public SummaryPrice $czkTotalYear;

	public SummaryPrice $czkTotalAlreadyReceivedBeforeTax;

	public SummaryPrice $czkTotalRemainingBeforeTax;

	public SummaryPrice $czkTotalYearBeforeTax;

	public function __construct(StockAssetDividendForecast $forecast, CurrencyConversionFacade $conversions)
	{
		$totalsByCurrency = [];
		$forYear = $forecast->getForYear();
		$czkTotalAlreadyReceived = new SummaryPrice(CurrencyEnum::CZK);
		$czkTotalRemaining = new SummaryPrice(CurrencyEnum::CZK);
		$czkTotalYear = new SummaryPrice(CurrencyEnum::CZK);
		$czkTotalAlreadyReceivedBeforeTax = new SummaryPrice(CurrencyEnum::CZK);
		$czkTotalRemainingBeforeTax = new SummaryPrice(CurrencyEnum::CZK);
		$czkTotalYearBeforeTax = new SummaryPrice(CurrencyEnum::CZK);

		foreach ($forecast->getRecords() as $record) {
			$currency = $record->getCurrency()->value;

			if (!isset($totalsByCurrency[$currency])) {
				$totalsByCurrency[$currency] = [
					'currency' => $record->getCurrency(),
					'alreadyReceived' => 0.0,
					'totalYear' => 0.0,
					'remaining' => 0.0,
					'alreadyReceivedBeforeTax' => 0.0,
					'totalYearBeforeTax' => 0.0,
					'remainingBeforeTax' => 0.0,
				];
			}

			// Get actual received from dividend records for this stock asset
			$actualReceivedForStock = 0.0;
			$actualReceivedForStockBeforeTax = 0.0;
			foreach ($record->getStockAsset()->getDividends() as $dividend) {
				if ($dividend->getExDate()->getYear() !== $forYear) {
					continue;
				}

				foreach ($dividend->getRecordsForAppAdmin(
					$forecast->getAppAdmin(),
				) as $dividendRecord) {
					$actualReceivedForStock += $dividendRecord->getSummaryPrice()->getPrice();
					$actualReceivedForStockBeforeTax += $dividendRecord->getSummaryPrice(false)->getPrice();

					// Add to CZK total - use ex-date for conversion
					$amountToConvert = $dividendRecord->getSummaryPrice();
					$amountToConvertBeforeTax = $dividendRecord->getSummaryPrice(false);
					$currencyToConvert = $dividendRecord->getCurrency();

					if ($currencyToConvert !== CurrencyEnum::CZK) {
						$converted = $conversions->getConvertedSummaryPrice(
							$amountToConvert,
							CurrencyEnum::CZK,
							$dividend->getExDate(),
						);
						$czkTotalAlreadyReceived->addSummaryPrice($converted);
						$convertedBeforeTax = $conversions->getConvertedSummaryPrice(
							$amountToConvertBeforeTax,
							CurrencyEnum::CZK,
							$dividend->getExDate(),
						);
						$czkTotalAlreadyReceivedBeforeTax->addSummaryPrice($convertedBeforeTax);
					} else {
						$czkTotalAlreadyReceived->addFlat($amountToConvert->getPrice(), 0);
						$czkTotalAlreadyReceivedBeforeTax->addFlat($amountToConvertBeforeTax->getPrice(), 0);
					}
				}
			}

			$remainingForStock = $record->getRemainingDividendTotal();
			$remainingForStockBeforeTax = $record->getRemainingDividendTotalBeforeTax();
			$totalYearForStock = $actualReceivedForStock + $remainingForStock;
			$totalYearForStockBeforeTax = $actualReceivedForStockBeforeTax + $remainingForStockBeforeTax;

			$totalsByCurrency[$currency]['alreadyReceived'] += $actualReceivedForStock;
			$totalsByCurrency[$currency]['totalYear'] += $totalYearForStock;
			$totalsByCurrency[$currency]['remaining'] += $remainingForStock;
			$totalsByCurrency[$currency]['alreadyReceivedBeforeTax'] += $actualReceivedForStockBeforeTax;
			$totalsByCurrency[$currency]['totalYearBeforeTax'] += $totalYearForStockBeforeTax;
			$totalsByCurrency[$currency]['remainingBeforeTax'] += $remainingForStockBeforeTax;

			if ($remainingForStock > 0) {
				if ($record->getCurrency() !== CurrencyEnum::CZK) {
					$convertedRemaining = $conversions->getConvertedSummaryPrice(
						new SummaryPrice($record->getCurrency(), $remainingForStock),
						CurrencyEnum::CZK,
					);
					$czkTotalRemaining->addSummaryPrice($convertedRemaining);
				} else {
					$czkTotalRemaining->addFlat($remainingForStock, 0);
				}
			}

			if ($remainingForStockBeforeTax > 0) {
				if ($record->getCurrency() !== CurrencyEnum::CZK) {
					$convertedRemainingBeforeTax = $conversions->getConvertedSummaryPrice(
						new SummaryPrice($record->getCurrency(), $remainingForStockBeforeTax),
						CurrencyEnum::CZK,
					);
					$czkTotalRemainingBeforeTax->addSummaryPrice($convertedRemainingBeforeTax);
				} else {
					$czkTotalRemainingBeforeTax->addFlat($remainingForStockBeforeTax, 0);
				}
			}
		}

		$czkTotalYear->addSummaryPrice($czkTotalAlreadyReceived);
		$czkTotalYear->addSummaryPrice($czkTotalRemaining);
		$czkTotalYearBeforeTax->addSummaryPrice($czkTotalAlreadyReceivedBeforeTax);
		$czkTotalYearBeforeTax->addSummaryPrice($czkTotalRemainingBeforeTax);

		$this->totalsByCurrency = $totalsByCurrency;
		$this->czkTotalAlreadyReceived = $czkTotalAlreadyReceived;
		$this->czkTotalRemaining = $czkTotalRemaining;
		$this->czkTotalYear = $czkTotalYear;
		$this->czkTotalAlreadyReceivedBeforeTax = $czkTotalAlreadyReceivedBeforeTax;
		$this->czkTotalRemainingBeforeTax = $czkTotalRemainingBeforeTax;
		$this->czkTotalYearBeforeTax = $czkTotalYearBeforeTax;
	}

}
