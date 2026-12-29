<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\AiAnalysis\UI;

use App\Stock\AiAnalysis\StockAiAnalysisActionSuggestionEnum as Action;
use App\Stock\AiAnalysis\StockAiAnalysisRun;
use App\Stock\AiAnalysis\UI\StockAiAnalysisOverview;
use PHPUnit\Framework\TestCase;

final class StockAiAnalysisOverviewTest extends TestCase
{

	public function testPortfolioCountsIncludeMissingRecommendationsInTheSameOrderAsTheLegend(): void
	{
		$run = self::createStub(StockAiAnalysisRun::class);
		$run->method('includesPortfolio')->willReturn(true);
		$run->method('getStructuredData')->willReturn([
			'portfolioEvaluation' => ['summary' => 'Stabilní portfolio. Sledujte splatnost dluhů.'],
		]);

		$overview = new StockAiAnalysisOverview($run, [Action::HOLD, null, Action::ADD_MORE, Action::HOLD]);

		self::assertSame('Zhodnocení portfolia', $overview->title);
		self::assertSame('Stabilní portfolio.', $overview->summary);
		self::assertSame(4, $overview->total);
		self::assertNull($overview->singleAction);
		self::assertSame(['add_more', 'hold', 'unknown'], array_column($overview->segments, 'key'));
		self::assertSame([1, 2, 1], array_column($overview->segments, 'count'));
	}

	public function testSingleStockShowsItsOwnRecommendationAndReason(): void
	{
		$run = self::createStub(StockAiAnalysisRun::class);
		$run->method('getStockTicker')->willReturn('ABC');
		$overview = new StockAiAnalysisOverview($run, [Action::WAIT], 'Čekat na výsledky. Další text.');

		self::assertSame('ABC', $overview->title);
		self::assertSame(Action::WAIT, $overview->singleAction);
		self::assertSame('Čekat na výsledky.', $overview->summary);
	}

	public function testUnprocessedRunHasNoRecommendationOrSummary(): void
	{
		$overview = new StockAiAnalysisOverview(self::createStub(StockAiAnalysisRun::class), []);

		self::assertSame(0, $overview->total);
		self::assertSame([], $overview->segments);
		self::assertNull($overview->singleAction);
		self::assertNull($overview->summary);
	}

}
