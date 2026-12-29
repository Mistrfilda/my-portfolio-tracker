<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis\UI;

use App\Stock\AiAnalysis\StockAiAnalysisActionSuggestionEnum as Action;
use App\Stock\AiAnalysis\StockAiAnalysisRun;

final readonly class StockAiAnalysisOverview
{

	public string $title;

	public string|null $summary;

	public int $total;

	public Action|null $singleAction;

	/** @var list<array{key: string, label: string, color: string, count: int}> */
	public array $segments;

	public string $gradient;

	/**
	 * @param list<Action|null> $actions
	 */
	public function __construct(StockAiAnalysisRun $run, array $actions, string|null $reason = null)
	{
		$this->title = match (true) {
			$run->getStockTicker() !== null => $run->getStockName() ?? $run->getStockTicker(),
			$run->isDailyBrief() => 'Denní briefing',
			$run->includesPortfolio() => 'Zhodnocení portfolia',
			$run->includesWatchlist() => 'Rozbor watchlistu',
			$run->includesMarketOverview() => 'Přehled trhu',
			default => 'AI analýza',
		};
		$data = $run->getStructuredData();
		$section = $data['dailyBrief'] ?? $data['portfolioEvaluation'] ?? $data['marketOverview'] ?? null;
		$text = is_array($section) ? ($section['summary'] ?? null) : null;
		$this->summary = StockAiAnalysisQuickSummary::firstSentence(
			$reason,
			is_string($text) ? $text : null,
			$run->getDailyBriefSummary(),
			$run->getPortfolioEvaluationSummary(),
			$run->getMarketOverviewSummary(),
		);

		$this->total = count($actions);
		$this->singleAction = $run->getStockTicker() !== null ? ($actions[0] ?? null) : null;
		$segments = [];
		$stops = [];
		$offset = 0;
		foreach ([
			[Action::CONSIDER_SELLING, 'rose-500'],
			[Action::ADD_MORE, 'emerald-600'],
			[Action::CONSIDER_BUYING, 'teal-400'],
			[Action::HOLD, 'blue-500'],
			[Action::WATCH_CLOSELY, 'violet-500'],
			[Action::WAIT, 'slate-400'],
			[Action::NOT_INTERESTING, 'slate-600'],
			[null, 'slate-200'],
		] as [$action, $shade]) {
			$count = count(array_keys($actions, $action, true));
			if ($count === 0) {
				continue;
			}

			$color = sprintf('var(--color-%s)', $shade);
			$segments[] = [
				'key' => $action->value ?? 'unknown',
				'label' => $action?->getLabel() ?? 'Bez doporučení',
				'color' => $color,
				'count' => $count,
			];
			$end = $offset + $count * 100 / $this->total;
			$stops[] = sprintf('%s %.3F%% %.3F%%', $color, $offset, $end);
			$offset = $end;
		}

		$this->segments = $segments;
		$this->gradient = implode(', ', $stops);
	}

}
