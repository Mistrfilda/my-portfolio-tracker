<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis\UI;

use App\Stock\AiAnalysis\ActionChecklist\StockAiAnalysisActionChecklistItem;
use App\Stock\AiAnalysis\StockAiAnalysisFollowUpQuestion;
use App\Stock\AiAnalysis\StockAiAnalysisRun;
use App\Stock\AiAnalysis\StockAiAnalysisStockResult;
use App\Stock\Broker\StockBrokerAccount;
use App\UI\Base\BaseAdminPresenterTemplate;

class StockAiAnalysisTemplate extends BaseAdminPresenterTemplate
{

	public StockAiAnalysisRun|null $run = null;

	/** @var array<int, StockBrokerAccount> */
	public array $activeBrokerAccounts = [];

	public bool $pdfExport = false;

	public StockAiAnalysisOverview $overview;

	/** @var array<string, string> */
	public array $portfolioTabs = [];

	/** @var list<StockAiAnalysisStockResult> */
	public array $companyResults = [];

	/** @var array<string, StockAiAnalysisValuationRange|null> */
	public array $valuationRanges = [];

	public string $generatedPromptForDisplay = '';

	public string $codexStartPrompt = '';

	public string $manualOpenPositionsPrompt = '';

	/** @var array<int, StockAiAnalysisStockResult> */
	public array $portfolioResults = [];

	/** @var array<int, StockAiAnalysisStockResult> */
	public array $watchlistResults = [];

	/** @var array<int, StockAiAnalysisStockResult> */
	public array $simpleWatchlistResults = [];

	/** @var array<int, StockAiAnalysisStockResult> */
	public array $singleStockResults = [];

	/** @var array<string, string> */
	public array $quickSummaries = [];

	/** @var array<int, StockAiAnalysisActionChecklistItem> */
	public array $dailyBriefActionChecklistItems = [];

	/** @var array<StockAiAnalysisFollowUpQuestion> */
	public array $followUpQuestions = [];

	/** @var array<string, string> */
	public array $portfolioPromptTypes = [];

	public string $stockAssetsDataJson;

}
