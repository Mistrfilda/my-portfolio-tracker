<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis;

use Nette\Utils\Json;

class StockAiAnalysisFollowUpPromptGenerator
{

	public function __construct(private readonly StockAiAnalysisSettingsFacade $settingsFacade)
	{
	}

	public function generate(StockAiAnalysisRun $run, string $question): string
	{
		if ($run->isV2()) {
			return $this->generateV2($run, $question);
		}

		$context = [
			'analysisMetadata' => [
				'includesPortfolio' => $run->includesPortfolio(),
				'includesWatchlist' => $run->includesWatchlist(),
				'includesMarketOverview' => $run->includesMarketOverview(),
				'portfolioPromptType' => $run->getPortfolioPromptType()?->value,
				'isDailyBrief' => $run->isDailyBrief(),
				'stockTicker' => $run->getStockTicker(),
				'stockName' => $run->getStockName(),
			],
			'originalGeneratedPrompt' => $run->getGeneratedPrompt(),
			'storedSummaries' => $this->buildStoredSummaries($run),
			'stockResults' => $this->buildStockResults($run),
		];

		if ($run->getRawResponse() !== null) {
			$context['rawResponse'] = $run->getRawResponse();
		}

		return implode("\n\n", [
			'Navazuješ na již hotovou investiční AI analýzu. Odpověz pouze na doplňující dotaz uživatele '
				. 'a používej přiložený kontext původní analýzy.',
			'Pokud kontext nestačí k jednoznačnému závěru, jasně uveď, co chybí. Nevracej JSON, odpověz běžným textem.',
			$this->generateInvestorInstructions($run),
			'Kontext původní analýzy:',
			Json::encode($context, pretty: true),
			'Doplňující dotaz uživatele:',
			$question,
		]);
	}

	private function generateV2(StockAiAnalysisRun $run, string $question): string
	{
		$context = [
			'analysisMetadata' => [
				'schemaVersion' => $run->getAnalysisSchemaVersion(),
				'processingSource' => $run->getProcessingSource()?->value,
			],
			'inputSnapshot' => StockAiAnalysisInvestorPrompt::withoutInvestorContext($run->getInputSnapshot() ?? []),
			'runAnalysis' => $run->getStructuredData(),
			'stockResults' => $this->buildStockResults($run),
		];

		return implode("\n\n", [
			'Continue from the completed investment analysis. Answer only the user follow-up using the persisted structured context.',
			'If the context is insufficient, state exactly what is missing. Return normal Czech prose, not JSON.',
			$this->generateInvestorInstructions($run),
			'Original analysis context:',
			Json::encode($context, pretty: true),
			'User follow-up question:',
			$question,
		]);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function buildStoredSummaries(StockAiAnalysisRun $run): array
	{
		return array_filter([
			'marketOverviewSummary' => $run->getMarketOverviewSummary(),
			'marketOverviewSentiment' => $run->getMarketOverviewSentiment()?->value,
			'marketOverviewGeopoliticalContext' => $run->getMarketOverviewGeopoliticalContext(),
			'portfolioEvaluationSummary' => $run->getPortfolioEvaluationSummary(),
			'portfolioPerformance7DaysSummary' => $run->getPortfolioPerformance7DaysSummary(),
			'dailyBriefSummary' => $run->getDailyBriefSummary(),
			'dailyBriefMarketPulse' => $run->getDailyBriefMarketPulse(),
			'dailyBriefPortfolioImpactSummary' => $run->getDailyBriefPortfolioImpactSummary(),
			'dailyBriefWatchlistSummary' => $run->getDailyBriefWatchlistSummary(),
			'dailyBriefImportantAlerts' => $run->getDailyBriefImportantAlerts(),
			'dailyBriefNextDaysChecklist' => $run->getDailyBriefNextDaysChecklist(),
			'dailyBriefActionNeeded' => $run->getDailyBriefActionNeeded()?->value,
		], static fn (mixed $value): bool => $value !== null);
	}

	private function generateInvestorInstructions(StockAiAnalysisRun $run): string
	{
		return 'The following investor profile and instructions are current for this follow-up and supersede any older investor '
			. "preferences in the original context. They do not change the original analysis.\n"
			. StockAiAnalysisInvestorPrompt::generate(
				$this->settingsFacade->getInvestorInstructions($run->getAppAdmin()),
				$this->settingsFacade->getInvestorProfile($run->getAppAdmin()),
			);
	}

	/**
	 * @return array<array<string, mixed>>
	 */
	private function buildStockResults(StockAiAnalysisRun $run): array
	{
		$stockResults = [];
		foreach ($run->getResults() as $result) {
			if ($run->isV2() && $result->getStructuredData() !== null) {
				$stockResults[] = [
					'type' => $result->getType()->value,
					'analysis' => $result->getStructuredData(),
				];
				continue;
			}

			$stockResults[] = array_filter([
				'type' => $result->getType()->value,
				'stockTicker' => $result->getStockTicker(),
				'stockName' => $result->getStockName(),
				'positiveNews' => $result->getPositiveNews(),
				'negativeNews' => $result->getNegativeNews(),
				'interestingNews' => $result->getInterestingNews(),
				'aiOpinion' => $result->getAiOpinion(),
				'actionSuggestion' => $result->getActionSuggestion()?->value,
				'reasoning' => $result->getReasoning(),
				'news' => $result->getNews(),
				'businessSummary' => $result->getBusinessSummary(),
				'moatAnalysis' => $result->getMoatAnalysis(),
				'financialHealth' => $result->getFinancialHealth(),
				'growthCatalysts' => $result->getGrowthCatalysts(),
				'valuationAssessment' => $result->getValuationAssessment(),
				'conclusion' => $result->getConclusion(),
				'risks' => $result->getRisks(),
				'earningsCommentary' => $result->getEarningsCommentary(),
				'dividendAnalysis' => $result->getDividendAnalysis(),
				'performance7DaysComment' => $result->getPerformance7DaysComment(),
				'performance1DayComment' => $result->getPerformance1DayComment(),
				'confidenceLevel' => $result->getConfidenceLevel()?->value,
				'fairPrice' => $result->getFairPrice(),
				'fairPriceCurrency' => $result->getFairPriceCurrency()?->value,
			], static fn (mixed $value): bool => $value !== null);
		}

		return $stockResults;
	}

}
