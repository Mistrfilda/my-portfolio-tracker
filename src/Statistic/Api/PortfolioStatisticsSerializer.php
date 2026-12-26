<?php

declare(strict_types = 1);

namespace App\Statistic\Api;

use App\Statistic\PeriodStatistic\DTO\PortfolioPeriodStatisticAssetDTO;
use App\Statistic\PeriodStatistic\DTO\PortfolioPeriodStatisticChartSectionDTO;
use App\Statistic\PeriodStatistic\DTO\PortfolioPeriodStatisticDividendDTO;
use App\Statistic\PeriodStatistic\PortfolioPeriodStatistic;
use App\Statistic\Total\PortfolioStatisticTotalValue;
use const DATE_ATOM;

final class PortfolioStatisticsSerializer
{

	/** @return array<string, mixed> */
	public function period(int $year, PortfolioStatisticTotalValue $value): array
	{
		$start = $value->getStartDate();
		$end = $value->getEndDate();
		assert($start !== null && $end !== null);

		return [
			'year' => $year,
			'month' => $value->getMonth(),
			'from' => $start->format('Y-m-d'),
			'to' => $end->format('Y-m-d'),
			'summary' => [
				'investedAtStart' => $value->getInvestedAtStart(),
				'investedAtEnd' => $value->getInvestedAtEnd(),
				'valueAtStart' => $value->getValueAtStart(),
				'valueAtEnd' => $value->getValueAtEnd(),
				'periodProfit' => $value->getPeriodProfit(),
				'realizedProfit' => $value->getClosedPositionsProfitInPeriod(),
				'netDividends' => $value->getDividendsInPeriod(),
				'totalProfit' => $value->getPeriodProfitWithClosedPositionsAndDividends(),
				'timeWeightedReturnPercent' => $value->getTimeWeightedReturn(),
				'annualizedTimeWeightedReturnPercent' => $value->getAnnualizedTwr(),
				'moneyWeightedReturnPercent' => $value->getMoneyWeightedReturn(),
				'xirrPercent' => $value->getXirr(),
			],
		];
	}

	/** @return array<string, string> */
	public function header(PortfolioPeriodStatistic $report): array
	{
		return [
			'id' => $report->getId()->toString(),
			'requestedFrom' => $report->getRequestedStartAt()->format('Y-m-d'),
			'requestedTo' => $report->getRequestedEndAt()->format('Y-m-d'),
			'createdAt' => $report->getCreatedAt()->format(DATE_ATOM),
			'status' => $report->getStatus()->value,
		];
	}

	/** @return array<string, mixed>|null */
	public function detail(PortfolioPeriodStatistic $report): array|null
	{
		$start = $report->getEffectiveStartAt();
		$end = $report->getEffectiveEndAt();
		$finished = $report->getProcessingFinishedAt();
		$summary = $report->getSummary();
		$assets = $report->getAssetSection();
		$dividends = $report->getDividendSection();
		if (
			$start === null || $end === null || $finished === null
			|| $summary === null || $assets === null || $dividends === null
		) {
			return null;
		}

		return [
			'currency' => 'CZK',
			'report' => $this->header($report),
			'from' => $start->format('Y-m-d'),
			'to' => $end->format('Y-m-d'),
			'finishedAt' => $finished->format(DATE_ATOM),
			'summary' => [
				'investedAtStart' => $summary->investedAtStart,
				'investedAtEnd' => $summary->investedAtEnd,
				'valueAtStart' => $summary->valueAtStart,
				'valueAtEnd' => $summary->valueAtEnd,
				'periodProfit' => $summary->periodProfit,
				'realizedProfit' => $summary->closedPositionsProfit,
				'netDividends' => $summary->netDividends,
				'totalProfit' => $summary->totalPeriodProfit,
				'timeWeightedReturnPercent' => $summary->timeWeightedReturn,
				'annualizedTimeWeightedReturnPercent' => $summary->annualizedTimeWeightedReturn,
				'moneyWeightedReturnPercent' => $summary->moneyWeightedReturn,
				'xirrPercent' => $summary->xirr,
			],
			'partial' => $summary->partial || $dividends->partial,
			'warnings' => array_values(array_unique([
				...$summary->warnings,
				...$assets->warnings,
				...$dividends->warnings,
			])),
			'history' => $this->history($report->getChartSection()),
			'assets' => array_values(array_map($this->asset(...), $assets->assets)),
			'dividends' => [
				'gross' => $dividends->grossTotalCzk,
				'net' => $dividends->netTotalCzk,
				'tax' => $dividends->taxTotalCzk,
				'items' => array_values(array_map($this->dividend(...), $dividends->dividends)),
			],
		];
	}

	/** @return list<array{date: string, currentValue: float, investedAmount: float}> */
	private function history(PortfolioPeriodStatisticChartSectionDTO|null $chart): array
	{
		if ($chart === null) {
			return [];
		}

		$invested = [];
		foreach ($chart->investedValues as $point) {
			$invested[$point->label] = $point->value;
		}

		$history = [];
		foreach ($chart->portfolioValues as $point) {
			if (isset($invested[$point->label])) {
				$history[$point->label] = [
					'date' => $point->label,
					'currentValue' => $point->value,
					'investedAmount' => $invested[$point->label],
				];
			}
		}

		ksort($history);
		return array_values($history);
	}

	/** @return array<string, mixed> */
	private function asset(PortfolioPeriodStatisticAssetDTO $asset): array
	{
		return [
			'name' => $asset->name,
			'ticker' => $asset->ticker,
			'kind' => $asset->assetType,
			'priceChangePercent' => $asset->marketPerformancePercentage,
			'valueAtStart' => $asset->valueAtStartCzk,
			'valueAtEnd' => $asset->valueAtEndCzk,
			'purchases' => $asset->purchasesCzk,
			'sales' => $asset->salesCzk,
			'netDividends' => $asset->netDividendsCzk,
			'contribution' => $asset->totalContributionCzk,
			'warnings' => array_values($asset->warnings),
		];
	}

	/** @return array<string, mixed> */
	private function dividend(PortfolioPeriodStatisticDividendDTO $dividend): array
	{
		return [
			'name' => $dividend->stockAssetName,
			'ticker' => $dividend->ticker,
			'exDate' => $dividend->exDate,
			'paymentDate' => $dividend->paymentDate,
			'pieces' => $dividend->pieces,
			'currency' => $dividend->currency,
			'grossAmount' => $dividend->grossAmount,
			'netAmount' => $dividend->netAmount,
			'netAmountCzk' => $dividend->netAmountCzk,
		];
	}

}
