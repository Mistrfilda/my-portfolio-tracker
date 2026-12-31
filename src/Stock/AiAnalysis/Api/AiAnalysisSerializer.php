<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis\Api;

use App\Stock\AiAnalysis\StockAiAnalysisRun;
use App\Stock\AiAnalysis\UI\StockAiAnalysisOverview;
use App\Stock\AiAnalysis\UI\StockAiAnalysisQuickSummary;
use App\Stock\Asset\Api\StockAnalysisSerializer;
use App\Utils\TypeValidator;
use const DATE_ATOM;

final readonly class AiAnalysisSerializer
{

	public function __construct(private StockAnalysisSerializer $stocks)
	{
	}

	/** @return array<string, mixed> */
	public function header(StockAiAnalysisRun $run): array
	{
		$scope = $run->isDailyBrief() ? 'Denní přehled' : $run->getScopeLabel();
		return [
			'id' => $run->getId()->toString(),
			'summary' => $run->getProcessedAt() !== null ? (new StockAiAnalysisOverview($run, []))->summary : null,
			'scope' => $scope === '---' ? 'Analýza akcií' : $scope,
			'createdAt' => $run->getCreatedAt()->format(DATE_ATOM),
			'processedAt' => $run->getProcessedAt()?->format(DATE_ATOM),
			'source' => $run->getProcessingSource()?->getLabel(),
		];
	}

	/** @return array<string, mixed> */
	public function detail(StockAiAnalysisRun $run): array
	{
		$companies = [];
		foreach ($run->getResults() as $result) {
			$companies[] = [
				'id' => $result->getId()->toString(),
				'name' => $result->getStockName() ?? $result->getStockAsset()?->getName() ?? $run->getStockName(),
				'ticker' => $result->getStockTicker() ?? $result->getStockAsset()?->getTicker() ?? $run->getStockTicker(),
				'type' => $result->getType()->value,
				'summary' => StockAiAnalysisQuickSummary::fromResult($result),
				'analysis' => $this->stocks->serialize($result),
			];
		}

		return [
			'run' => $this->header($run),
			'sections' => $this->sections($run),
			'companies' => $companies,
		];
	}

	/** @return list<array{label: string, text: string}> */
	private function sections(StockAiAnalysisRun $run): array
	{
		$data = $run->getStructuredData();
		$portfolio = TypeValidator::validateArray($data['portfolioEvaluation'] ?? []);
		$market = TypeValidator::validateArray($data['marketOverview'] ?? []);
		$daily = TypeValidator::validateArray($data['dailyBrief'] ?? []);
		$sections = [];
		foreach ([
			'Denní souhrn' => $daily['summary'] ?? $run->getDailyBriefSummary(),
			'Dění na trzích' => $daily['marketPulse'] ?? $run->getDailyBriefMarketPulse(),
			'Dopad na portfolio' => $daily['portfolioImpactSummary'] ?? $run->getDailyBriefPortfolioImpactSummary(),
			'Watchlist' => $daily['watchlistSummary'] ?? $run->getDailyBriefWatchlistSummary(),
			'Upozornění' => $this->points(
				$daily['alerts'] ?? [],
				'title',
				'detail',
			) ?? $run->getDailyBriefImportantAlerts(),
			'Další kroky' => $this->points(
				$daily['checklist'] ?? [],
				'action',
				'reason',
			) ?? $run->getDailyBriefNextDaysChecklist(),
			'Doporučený postup' => match ($daily['actionNeeded'] ?? $run->getDailyBriefActionNeeded()?->value) {
				'none' => 'Bez nutnosti zásahu',
				'monitor' => 'Sledovat vývoj',
				'review_positions' => 'Zkontrolovat pozice',
				'review_watchlist' => 'Zkontrolovat watchlist',
				default => null,
			},
			'Zhodnocení portfolia' => $portfolio['summary'] ?? $run->getPortfolioEvaluationSummary(),
			'Posledních 7 dní' => $portfolio['performance7DaysSummary'] ?? $run->getPortfolioPerformance7DaysSummary(),
			'Rizika koncentrace' => $this->points($portfolio['concentrationRisks'] ?? [], 'sector', 'assessment'),
			'Navržené kroky' => $this->points($portfolio['actions'] ?? [], 'action', 'rationale'),
			'Přehled trhů' => $market['summary'] ?? $run->getMarketOverviewSummary(),
			'Nálada na trzích' => match ($market['sentiment'] ?? $run->getMarketOverviewSentiment()?->value) {
				'bullish' => 'Optimistická',
				'bearish' => 'Pesimistická',
				'neutral' => 'Neutrální',
				default => null,
			},
			'Hlavní vlivy' => $this->points($market['keyDrivers'] ?? [], 'title', 'impact'),
			'Nadcházející události' => $this->points($market['upcomingEvents'] ?? [], 'title', 'relevance'),
			'Geopolitická rizika' => $this->points($market['geopoliticalRisks'] ?? [], 'title', 'impact')
				?? $run->getMarketOverviewGeopoliticalContext(),
		] as $label => $value) {
			$text = TypeValidator::validateNullableString($value);
		if ($text !== null && trim($text) !== '') {
			$sections[] = ['label' => $label, 'text' => $text];
		}
		}

		return $sections;
	}

	private function points(mixed $items, string $title, string $detail): string|null
	{
		$lines = [];
		foreach (TypeValidator::validateArray($items) as $item) {
			$point = TypeValidator::validateArray($item);
			$lines[] = TypeValidator::validateString($point[$title] ?? null)
				. ' – ' . TypeValidator::validateString($point[$detail] ?? null);
		}

		return $lines === [] ? null : implode("\n", $lines);
	}

}
