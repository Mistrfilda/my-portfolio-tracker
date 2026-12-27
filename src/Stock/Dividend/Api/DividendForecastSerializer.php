<?php

declare(strict_types = 1);

namespace App\Stock\Dividend\Api;

use App\Currency\CurrencyConversionFacade;
use App\Stock\Asset\Api\StockAssetSerializer;
use App\Stock\Dividend\Forecast\StockAssetDividendForecast;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastCashflowProvider;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastRecord;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastTotals;
use const DATE_ATOM;

final readonly class DividendForecastSerializer
{

	public function __construct(
		private CurrencyConversionFacade $conversions,
		private StockAssetDividendForecastCashflowProvider $cashflow,
	)
	{
	}

	/** @return array<string, mixed> */
	public function scenario(StockAssetDividendForecast $forecast): array
	{
		return [
			'id' => $forecast->getId()->toString(),
			'year' => $forecast->getForYear(),
			'trend' => $forecast->getTrend()->format(),
			'trendCode' => $forecast->getTrend()->value,
			'state' => $forecast->getState()->value,
			'isDefault' => $forecast->isDefaultForYear(),
			'calculatedAt' => $forecast->getLastRecalculatedAt()?->format(DATE_ATOM),
		];
	}

	/** @return array<string, mixed> */
	public function detail(StockAssetDividendForecast $forecast): array
	{
		$totals = new StockAssetDividendForecastTotals($forecast, $this->conversions);
		$currencies = [];
		foreach ($totals->totalsByCurrency as $total) {
			$currencies[] = [
				'currency' => $total['currency']->value,
				'received' => $this->amount($total['alreadyReceived'], $total['alreadyReceivedBeforeTax']),
				'remaining' => $this->amount($total['remaining'], $total['remainingBeforeTax']),
				'annual' => $this->amount($total['totalYear'], $total['totalYearBeforeTax']),
			];
		}

		$months = [];
		foreach ($this->cashflow->getMonths($forecast) as $month) {
			$items = [];
			$missingRate = false;
			foreach ($month->getItems() as $item) {
				// The cashflow provider returns zero for an unavailable monthly exchange rate.
				if (
					($item->getGrossAmount() > 0 && $item->getGrossAmountInCzk() === 0.0)
					|| ($item->getNetAmount() > 0 && $item->getNetAmountInCzk() === 0.0)
				) {
					$missingRate = true;
				}

				$items[] = [
					'stock' => StockAssetSerializer::reference($item->getStockAsset()),
					'confirmed' => $item->isConfirmed(),
					'currency' => $item->getCurrency()->value,
					'amount' => $this->amount($item->getNetAmount(), $item->getGrossAmount()),
				];
			}

			$months[] = [
				'month' => $month->getMonth(),
				'totalCzk' => $missingRate ? null : $this->amount(
					$month->getNetAmountInCzk(),
					$month->getGrossAmountInCzk(),
				),
				'items' => $items,
			];
		}

		return [
			'scenario' => $this->scenario($forecast),
			'totalCzk' => [
				'currency' => 'CZK',
				'received' => $this->amount(
					$totals->czkTotalAlreadyReceived->getPrice(),
					$totals->czkTotalAlreadyReceivedBeforeTax->getPrice(),
				),
				'remaining' => $this->amount(
					$totals->czkTotalRemaining->getPrice(),
					$totals->czkTotalRemainingBeforeTax->getPrice(),
				),
				'annual' => $this->amount(
					$totals->czkTotalYear->getPrice(),
					$totals->czkTotalYearBeforeTax->getPrice(),
				),
			],
			'byCurrency' => $currencies,
			'months' => $months,
			'records' => array_values(array_map($this->record(...), $forecast->getRecords())),
		];
	}

	/** @return array<string, mixed> */
	private function record(StockAssetDividendForecastRecord $record): array
	{
		return [
			'recordId' => $record->getId()->toString(),
			'stock' => StockAssetSerializer::reference($record->getStockAsset()),
			'pieces' => $record->getPiecesCurrentlyHeld(),
			'usualMonths' => array_values($record->getDividendUsuallyPaidAtMonths()),
			'receivedMonths' => array_values($record->getReceivedDividendMonths()),
			'receivedPerShare' => $this->amount(
				$record->getAlreadyReceivedDividendPerStock(),
				$record->getAlreadyReceivedDividendPerStockBeforeTax(),
			),
			'remainingPerShare' => $this->amount(
				$record->getRemainingDividendPerStock(),
				$record->getRemainingDividendPerStockBeforeTax(),
			),
			'annualPerShare' => $this->amount(
				$record->getTotalYearDividendPerStock(),
				$record->getTotalYearDividendPerStockBeforeTax(),
			),
			'customNet' => $record->getCustomDividendUsedForCalculation(),
			'customGross' => $record->getCustomGrossDividendUsedForCalculation(),
			'special' => $record->getExpectedSpecialDividendThisYearPerStock(),
			'specialGross' => $record->getExpectedSpecialDividendThisYearPerStockBeforeTax(),
			'totals' => [
				'currency' => $record->getCurrency()->value,
				'received' => $this->amount(
					$record->getActualReceivedTotal(),
					$record->getActualReceivedTotalBeforeTax(),
				),
				'remaining' => $this->amount(
					$record->getRemainingDividendTotal(),
					$record->getRemainingDividendTotalBeforeTax(),
				),
				'annual' => $this->amount($record->getTotalYearDividend(), $record->getTotalYearDividendBeforeTax()),
			],
		];
	}

	/** @return array{net: float, gross: float} */
	private function amount(float $net, float $gross): array
	{
		return ['net' => $net, 'gross' => $gross];
	}

}
