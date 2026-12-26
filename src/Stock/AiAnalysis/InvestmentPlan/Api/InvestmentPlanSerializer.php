<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis\InvestmentPlan\Api;

use App\Stock\AiAnalysis\InvestmentPlan\StockAiInvestmentPlan;
use App\Utils\TypeValidator;
use const DATE_ATOM;

final class InvestmentPlanSerializer
{

	/** @return array<string, mixed> */
	public function header(StockAiInvestmentPlan $plan): array
	{
		$amount = $plan->getRequestedAmount();
		$processedAt = $plan->getProcessedAt();
		$tickers = [];
		if ($processedAt !== null) {
			foreach ($plan->getAllocations() as $allocation) {
				$tickers[] = TypeValidator::validateString($allocation['stockAssetTicker'] ?? null);
			}
		}

		return [
			'id' => $plan->getId()->toString(),
			'createdAt' => $plan->getCreatedAt()->format(DATE_ATOM),
			'processedAt' => $processedAt?->format(DATE_ATOM),
			'requestedAmount' => ['amount' => $amount->getPrice(), 'currency' => $amount->getCurrency()->value],
			'budgetCzk' => $plan->getRequestedAmountInCzk()->getPrice(),
			'deployment' => $processedAt === null
				? null
				: TypeValidator::validateString($plan->getDecision()['deployment'] ?? null),
			'tickers' => $tickers,
		];
	}

	/** @return array<string, mixed> */
	public function detail(StockAiInvestmentPlan $plan): array
	{
		$data = $plan->getStructuredData();
		$calculated = TypeValidator::validateArray($data['calculated'] ?? null);
		$decision = $plan->getDecision();
		$impact = $plan->getPortfolioImpact();

		return [
			'plan' => $this->header($plan),
			'analysisAsOf' => TypeValidator::validateString($data['analysisAsOf'] ?? null),
			'referenceAnalysisProcessedAt' => $plan->getReferenceAnalysisRun()->getProcessedAt()?->format(DATE_ATOM),
			'processingSource' => $plan->getProcessingSource()?->value,
			'portfolioValueCzk' => $plan->getPortfolioValue()->getPrice(),
			'requestedAmountToPortfolioPercent' => $plan->getRequestedAmountToPortfolioPercent(),
			'requestedAmountToProjectedPortfolioPercent' => $plan->getRequestedAmountToProjectedPortfolioPercent(),
			'projectedStockPortfolioValueCzk' => TypeValidator::validateFloat(
				$calculated['projectedStockPortfolioValueCzk'] ?? null,
			),
			'decision' => [
				'confidence' => TypeValidator::validateString($decision['confidence'] ?? null),
				'summary' => TypeValidator::validateString($decision['summary'] ?? null),
				'deployAmountCzk' => TypeValidator::validateFloat($decision['deployAmountCzk'] ?? null),
				'cashReserveCzk' => TypeValidator::validateFloat($decision['cashReserveCzk'] ?? null),
				'stagingPlan' => TypeValidator::validateNullableString($decision['stagingPlan'] ?? null),
				'deployedPercentOfBudget' => TypeValidator::validateFloat(
					$calculated['deployedPercentOfBudget'] ?? null,
				),
			],
			'allocations' => array_map($this->allocation(...), $plan->getAllocations()),
			'portfolioImpact' => [
				'summary' => TypeValidator::validateString($impact['summary'] ?? null),
				'diversificationAssessment' => TypeValidator::validateString(
					$impact['diversificationAssessment'] ?? null,
				),
				'concentrationRisksAfter' => $this->strings($impact['concentrationRisksAfter'] ?? null),
			],
			'keyRisks' => $plan->getKeyRisks(),
			'alternatives' => array_map($this->alternative(...), $plan->getAlternatives()),
		];
	}

	/**
	 * @param array<string, mixed> $item
	 * @return array<string, mixed>
	 */
	private function allocation(array $item): array
	{
		$calculated = TypeValidator::validateArray($item['calculated'] ?? null);
		$quality = TypeValidator::validateArray($item['dataQuality'] ?? null);
		$safety = TypeValidator::validateArray($item['dividendSafety'] ?? null);
		$valuation = TypeValidator::validateArray($item['valuation'] ?? null);

		return [
			'stockAssetName' => TypeValidator::validateString($item['stockAssetName'] ?? null),
			'stockAssetTicker' => TypeValidator::validateString($item['stockAssetTicker'] ?? null),
			'source' => TypeValidator::validateString($item['source'] ?? null),
			'stockAssetId' => TypeValidator::validateNullableString($item['stockAssetId'] ?? null),
			'exchange' => TypeValidator::validateNullableString($item['exchange'] ?? null),
			'currency' => TypeValidator::validateString($item['currency'] ?? null),
			'investmentThesis' => TypeValidator::validateString($item['investmentThesis'] ?? null),
			'whyNow' => TypeValidator::validateString($item['whyNow'] ?? null),
			'allocationAmountCzk' => TypeValidator::validateFloat($item['allocationAmountCzk'] ?? null),
			'estimatedWholeShares' => TypeValidator::validateNullableInt($item['estimatedWholeShares'] ?? null),
			'priceUsed' => TypeValidator::validateNullableFloat($item['priceUsed'] ?? null),
			'maxBuyPrice' => TypeValidator::validateNullableFloat($item['maxBuyPrice'] ?? null),
			'allocationPercentOfBudget' => TypeValidator::validateFloat(
				$calculated['allocationPercentOfBudget'] ?? null,
			),
			'beforePortfolioPercent' => TypeValidator::validateFloat($calculated['beforePortfolioPercent'] ?? null),
			'projectedPortfolioPercent' => TypeValidator::validateFloat(
				$calculated['projectedPortfolioPercent'] ?? null,
			),
			'dataQuality' => [
				'status' => TypeValidator::validateString($quality['status'] ?? null),
				'issues' => $this->strings($quality['issues'] ?? null),
			],
			'dividendSafety' => [
				'status' => TypeValidator::validateString($safety['status'] ?? null),
				'summary' => TypeValidator::validateString($safety['summary'] ?? null),
				'dividendHistory' => TypeValidator::validateString($safety['dividendHistory'] ?? null),
				'debtAssessment' => TypeValidator::validateString($safety['debtAssessment'] ?? null),
				'sectorAppropriateCoverage' => TypeValidator::validateString(
					$safety['sectorAppropriateCoverage'] ?? null,
				),
				'dividendYieldPercent' => TypeValidator::validateNullableFloat($safety['dividendYieldPercent'] ?? null),
				'earningsPayoutRatioPercent' => TypeValidator::validateNullableFloat(
					$safety['earningsPayoutRatioPercent'] ?? null,
				),
				'cashFlowPayoutRatioPercent' => TypeValidator::validateNullableFloat(
					$safety['cashFlowPayoutRatioPercent'] ?? null,
				),
			],
			'valuation' => [
				'assessment' => TypeValidator::validateString($valuation['assessment'] ?? null),
				'summary' => TypeValidator::validateString($valuation['summary'] ?? null),
				'fairValueLow' => TypeValidator::validateNullableFloat($valuation['fairValueLow'] ?? null),
				'fairValueBase' => TypeValidator::validateNullableFloat($valuation['fairValueBase'] ?? null),
				'fairValueHigh' => TypeValidator::validateNullableFloat($valuation['fairValueHigh'] ?? null),
				'currency' => TypeValidator::validateNullableString($valuation['currency'] ?? null),
				'method' => TypeValidator::validateNullableString($valuation['method'] ?? null),
			],
			'keyRisks' => $this->strings($item['keyRisks'] ?? null),
		];
	}

	/**
	 * @param array<string, mixed> $item
	 * @return array<string, string>
	 */
	private function alternative(array $item): array
	{
		return [
			'stockAssetName' => TypeValidator::validateString($item['stockAssetName'] ?? null),
			'stockAssetTicker' => TypeValidator::validateString($item['stockAssetTicker'] ?? null),
			'source' => TypeValidator::validateString($item['source'] ?? null),
			'reasonRejected' => TypeValidator::validateString($item['reasonRejected'] ?? null),
			'watchCondition' => TypeValidator::validateString($item['watchCondition'] ?? null),
		];
	}

	/** @return list<string> */
	private function strings(mixed $value): array
	{
		return array_map(TypeValidator::validateString(...), array_values(TypeValidator::validateArray($value)));
	}

}
