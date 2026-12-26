<?php

declare(strict_types = 1);

namespace App\Stock\Asset\Api;

use App\Stock\AiAnalysis\StockAiAnalysisStockResult;
use App\Utils\TypeValidator;
use const DATE_ATOM;

class StockAnalysisSerializer
{

	/** @return array<string, mixed> */
	public function serialize(StockAiAnalysisStockResult $result): array
	{
		$run = $result->getStockAiAnalysisRun();
		// Select only this company's narrative fields. Run-level data can contain the entire portfolio.
		$data = $result->getStructuredData();
		$sections = [];
		foreach ([
			'Shrnutí' => $data['summary'] ?? $result->getAiOpinion(),
			'Zdůvodnění' => $result->getReasoning(),
			'Podnikání' => $data['businessSummary'] ?? $result->getBusinessSummary(),
			'Konkurenční výhoda' => $data['moatAnalysis'] ?? $result->getMoatAnalysis(),
			'Finanční zdraví' => $data['financialHealth'] ?? $result->getFinancialHealth(),
			'Ocenění' => TypeValidator::validateArray(
				$data['valuation'] ?? [],
			)['summary'] ?? $result->getValuationAssessment(),
			'Výsledky' => TypeValidator::validateArray(
				$data['earnings'] ?? [],
			)['summary'] ?? $result->getEarningsCommentary(),
			'Dividendy' => TypeValidator::validateArray(
				$data['dividend'] ?? [],
			)['summary'] ?? $result->getDividendAnalysis(),
			'Růstové faktory' => $this->points($data['catalysts'] ?? []) ?? $result->getGrowthCatalysts(),
			'Rizika' => $this->points($data['risks'] ?? []) ?? $result->getRisks(),
			'Události' => $this->points($data['materialEvents'] ?? []) ?? $result->getNews(),
			'Pozitivní zprávy' => $result->getPositiveNews(),
			'Negativní zprávy' => $result->getNegativeNews(),
			'Další zprávy' => $result->getInterestingNews(),
			'Závěr' => $result->getConclusion(),
		] as $label => $value) {
			$text = TypeValidator::validateNullableString($value);
			if ($text !== null && trim($text) !== '') {
				$sections[] = ['label' => $label, 'text' => $text];
			}
		}

		return [
			'createdAt' => $run->getCreatedAt()->format(DATE_ATOM),
			'processedAt' => $run->getProcessedAt()?->format(DATE_ATOM),
			'source' => $run->getProcessingSource()?->getLabel(),
			'action' => $result->getActionSuggestion()?->value,
			'confidence' => $result->getConfidenceLevel()?->value,
			'currency' => $result->getFairPriceCurrency()?->value,
			'fairPrice' => $result->getFairPrice(),
			'low' => $result->getV2FairValueLow(),
			'high' => $result->getV2FairValueHigh(),
			'sections' => $sections,
		];
	}

	private function points(mixed $items): string|null
	{
		$lines = [];
		foreach (TypeValidator::validateArray($items) as $item) {
			$point = TypeValidator::validateArray($item);
			$lines[] = TypeValidator::validateString($point['title'] ?? $point['headline'] ?? null)
				. ' – ' . TypeValidator::validateString($point['rationale'] ?? $point['impact'] ?? null);
		}

		return $lines === [] ? null : implode("\n", $lines);
	}

}
