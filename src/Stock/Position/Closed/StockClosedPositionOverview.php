<?php

declare(strict_types = 1);

namespace App\Stock\Position\Closed;

use App\Asset\Price\PriceDiff;
use App\Asset\Price\SummaryPrice;
use App\Asset\Price\SummaryPriceService;
use App\Currency\CurrencyConversionFacade;
use App\Currency\CurrencyEnum;
use App\Stock\Dividend\Record\StockAssetDividendRecord;

final readonly class StockClosedPositionOverview
{

	/** @var list<StockClosedPositionRow> */
	public array $rows;

	/** @var array<int, float> */
	public array $yearlyGains;

	public float $chartMaximum;

	public SummaryPrice $cost;

	public SummaryPrice $proceeds;

	public PriceDiff $salesGain;

	public SummaryPrice $dividends;

	public PriceDiff $result;

	public int $profitable;

	public int $profitableWithoutDividends;

	/**
	 * @param array<StockAssetClossedPositionDTO> $holdings
	 * @param array<StockAssetDividendRecord> $yearPayments
	 */
	public function __construct(
		array $holdings,
		public int|null $year,
		public bool $historical,
		array $yearPayments,
		CurrencyConversionFacade $currencyConversion,
		SummaryPriceService $prices,
	)
	{
		$payments = [];
		foreach ($yearPayments as $record) {
			$payments[$record->getStockAssetDividend()->getStockAssetId()->toString()][] = $record;
		}

		$this->cost = new SummaryPrice(CurrencyEnum::CZK);
		$this->dividends = new SummaryPrice(CurrencyEnum::CZK);
		$this->proceeds = new SummaryPrice(CurrencyEnum::CZK);
		$yearlyGains = [];
		$rows = [];
		$profitable = 0;
		$profitableWithoutDividends = 0;
		foreach ($holdings as $holding) {
			$sales = [];
			foreach ($holding->getPositions() as $position) {
				$close = $position->getStockClosedPosition();
				if ($close === null) {
					continue;
				}

				$sale = new StockClosedPositionSale($position, $close, $currencyConversion, $historical);
				$saleYear = (int) $close->getDate()->format('Y');
				$yearlyGains[$saleYear] = ($yearlyGains[$saleYear] ?? 0.0) + $sale->getGainInCzk();
				if ($year === null || $saleYear === $year) {
					$sales[] = $sale;
				}
			}

			if ($sales === []) {
				continue;
			}

			$dividends = new SummaryPrice(CurrencyEnum::CZK);
			if ($year === null) {
				$summary = $holding->getDividendsSummary();
				if ($summary !== null) {
					$dividends = $currencyConversion->getConvertedSummaryPrice($summary, CurrencyEnum::CZK);
				}
			} else {
				foreach ($payments[$holding->getStockAsset()->getId()->toString()] ?? [] as $payment) {
					$dividend = $payment->getStockAssetDividend();
					$dividends->addSummaryPrice($currencyConversion->getConvertedSummaryPrice(
						$payment->getSummaryPriceInBrokerCurrency(),
						CurrencyEnum::CZK,
						$dividend->getPaymentDate() ?? $dividend->getExDate(),
					));
				}
			}

			$row = new StockClosedPositionRow($holding, $sales, $dividends, $year === null, $prices);
			$rows[] = $row;
			$this->cost->addSummaryPrice($row->costInCzk);
			$this->proceeds->addSummaryPrice($row->proceedsInCzk);
			$this->dividends->addSummaryPrice($dividends);
			if (round($row->gainInCzk->getPriceDifference(), 2) > 0) {
				$profitableWithoutDividends++;
			}

			if (round($row->result->getPriceDifference(), 2) > 0) {
				$profitable++;
			}
		}

		usort($rows, static fn (StockClosedPositionRow $a, StockClosedPositionRow $b): int =>
			$b->result->getPriceDifference() <=> $a->result->getPriceDifference());
		$this->rows = $rows;
		krsort($yearlyGains);
		$this->yearlyGains = $yearlyGains;
		$this->chartMaximum = max([1.0, ...array_map('abs', $yearlyGains)]);

		$this->profitable = $profitable;
		$this->profitableWithoutDividends = $profitableWithoutDividends;
		$this->salesGain = $prices->getSummaryPriceDiff($this->proceeds, $this->cost);

		// Dividends belong to an asset, not to an individual sale in the selected year.
		$total = clone $this->proceeds;
		if ($year === null) {
			$total->addSummaryPrice($this->dividends);
		}

		$this->result = $prices->getSummaryPriceDiff($total, $this->cost);
	}

}
