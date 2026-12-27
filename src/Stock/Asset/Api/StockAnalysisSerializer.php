<?php

declare(strict_types = 1);

namespace App\Stock\Asset\Api;

use App\Stock\AiAnalysis\StockAiAnalysisResultTypeEnum;
use App\Stock\AiAnalysis\StockAiAnalysisStockResult;
use App\Utils\TypeValidator;
use const DATE_ATOM;

class StockAnalysisSerializer
{

	/** @return array<string, mixed> */
	public function serialize(StockAiAnalysisStockResult $result): array
	{
		$run = $result->getStockAiAnalysisRun();
		$data = $result->getStructuredData();
		$valuation = TypeValidator::validateArray($data['valuation'] ?? []);
		$dividend = TypeValidator::validateArray($data['dividend'] ?? []);
		$recommendation = TypeValidator::validateArray($data['recommendation'] ?? []);
		$input = $this->companyInput($result, TypeValidator::validateNullableString($data['stockAssetId'] ?? null));
		$price = TypeValidator::validateNullableFloat($input['currentPrice'] ?? null);
		$currency = TypeValidator::validateNullableString($input['currency'] ?? null);
		$sections = [];
		foreach ([
			'Shrnutí' => $data['summary'] ?? $result->getAiOpinion(),
			'Zdůvodnění' => $result->getReasoning(),
			'Co sledovat' => implode("\n", array_map(
				TypeValidator::validateString(...),
				TypeValidator::validateArray($recommendation['watchConditions'] ?? []),
			)),
			'Podnikání' => $data['businessSummary'] ?? $result->getBusinessSummary(),
			'Konkurenční výhoda' => $data['moatAnalysis'] ?? $result->getMoatAnalysis(),
			'Finanční zdraví' => $data['financialHealth'] ?? $result->getFinancialHealth(),
			'Ocenění' => $valuation['summary'] ?? $result->getValuationAssessment(),
			'Výsledky' => TypeValidator::validateArray(
				$data['earnings'] ?? [],
			)['summary'] ?? $result->getEarningsCommentary(),
			'Dividendy' => $dividend['summary'] ?? $result->getDividendAnalysis(),
			'Růstové faktory' => $this->points($data['catalysts'] ?? []) ?? $result->getGrowthCatalysts(),
			'Rizika' => $this->points($data['risks'] ?? []) ?? $result->getRisks(),
			'Události' => $this->points($data['materialEvents'] ?? []) ?? $result->getNews(),
			'Pozitivní zprávy' => $result->getPositiveNews(),
			'Negativní zprávy' => $result->getNegativeNews(),
			'Další zprávy' => $result->getInterestingNews(),
			'Závěr' => $data['conclusion'] ?? $result->getConclusion(),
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
			'assessment' => TypeValidator::validateNullableString($valuation['assessment'] ?? null),
			'marginOfSafetyPercent' => $result->getV2MarginOfSafetyPercent(),
			'snapshotPrice' => $price !== null && $price > 0 && $currency !== null
				? ['price' => $price, 'currency' => $currency]
				: null,
			'dividendYieldPercent' => TypeValidator::validateNullableFloat($input['dividendYield'] ?? null),
			'dividendStatus' => TypeValidator::validateNullableString($dividend['status'] ?? null),
			'sections' => $sections,
		];
	}

	/** @return array<mixed> */
	private function companyInput(StockAiAnalysisStockResult $result, string|null $id): array
	{
		if ($id === null) {
			return [];
		}

		// A run may contain the same stock in several scopes. Never match by ticker or use today's quote.
		$snapshot = $result->getStockAiAnalysisRun()->getInputSnapshot();
		$items = match ($result->getType()) {
			StockAiAnalysisResultTypeEnum::PORTFOLIO => $snapshot['portfolio'] ?? [],
			StockAiAnalysisResultTypeEnum::WATCHLIST => $snapshot['watchlist'] ?? [],
			StockAiAnalysisResultTypeEnum::SIMPLE_WATCHLIST => $snapshot['simpleWatchlist'] ?? [],
			StockAiAnalysisResultTypeEnum::SINGLE_STOCK => [$snapshot['singleStock'] ?? []],
		};
		foreach (TypeValidator::validateArray($items) as $item) {
			if (is_array($item) && ($item['stockAssetId'] ?? null) === $id) {
				return $item;
			}
		}

		return [];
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
