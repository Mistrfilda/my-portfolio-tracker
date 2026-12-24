<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis;

use App\Admin\AppAdmin;
use App\Admin\CurrentAppAdminGetter;
use App\Stock\Asset\StockAsset;
use App\Stock\Asset\StockAssetRepository;
use App\Stock\Asset\UI\Detail\List\StockAssetListDetailControlEnum;
use App\Stock\Broker\StockBrokerAllocation;
use App\Stock\Position\StockPositionFacade;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\Json;
use RuntimeException;

class StockAiAnalysisPromptGenerator
{

	private const string PROMPT_DIR = __DIR__ . '/prompt';

	public function __construct(
		private StockAssetRepository $stockAssetRepository,
		private readonly StockAiAnalysisCompanyDataProvider $companyDataProvider,
		private StockPositionFacade $stockPositionFacade,
		private DatetimeFactory $datetimeFactory,
		private readonly StockAiAnalysisSettingsFacade $settingsFacade,
		private readonly CurrentAppAdminGetter $currentAppAdminGetter,
	)
	{
	}

	public function generate(
		bool $includesPortfolio,
		bool $includesWatchlist,
		bool $includesMarketOverview,
		StockAiAnalysisPortfolioPromptTypeEnum|null $portfolioPromptType = null,
		string|null $stockTicker = null,
		string|null $stockName = null,
	): string
	{
		$parts = [];

		if ($includesMarketOverview) {
			$parts[] = $this->loadPrompt('common/market_overview');
		}

		$portfolioData = [];
		if ($includesPortfolio) {
			$portfolioData = $this->getAutomaticPortfolioData();

			if ($portfolioPromptType === StockAiAnalysisPortfolioPromptTypeEnum::DAILY_BRIEF) {
				$parts[] = $this->loadPrompt('portfolio/daily_portfolio');
				$parts[] = $this->loadPrompt('portfolio/daily_brief');
			} else {
				$parts[] = $this->loadPrompt('portfolio/portfolio');
				$parts[] = $this->loadPrompt('portfolio/portfolio_evaluation');
			}
		}

		$watchlistData = [];
		if ($includesWatchlist) {
			$watchlistData = $this->getWatchlistData();

			if ($portfolioPromptType === StockAiAnalysisPortfolioPromptTypeEnum::DAILY_BRIEF) {
				$parts[] = $this->loadPrompt('portfolio/daily_watchlist');
			} else {
				$parts[] = $this->loadPrompt('portfolio/watchlist');
			}
		}

		if ($stockTicker !== null && $stockName !== null) {
			$parts[] = sprintf($this->loadPrompt('stock/stock_analysis'), $stockName, $stockTicker);
		}

		$parts[] = $this->loadPrompt('common/output_format');
		$parts[] = Json::encode(
			$this->buildJsonSchema(
				$includesPortfolio,
				$includesWatchlist,
				$includesMarketOverview,
				$portfolioPromptType,
				$stockTicker !== null && $stockName !== null,
			),
			pretty: true,
		);

		$parts[] = 'Data k analýze:';

		$data = [];
		if ($includesPortfolio) {
			$data['portfolio'] = $portfolioData;

			/** @var array<string, float> $sectorAllocation */
			$sectorAllocation = [];
			foreach ($portfolioData as $item) {
				assert(is_array($item));
				$sector = is_string($item['sector'] ?? null) ? $item['sector'] : 'Unknown';
				$portfolioPercentage = is_float(
					$item['portfolioPercentage'] ?? null,
				)
					? $item['portfolioPercentage']
					: 0.0;
				$sectorAllocation[$sector] = ($sectorAllocation[$sector] ?? 0) + $portfolioPercentage;
			}

			arsort($sectorAllocation);
			$data['sectorAllocation'] = $sectorAllocation;
			$data['totalPositions'] = count($portfolioData);
		}

		if ($includesWatchlist) {
			$data['watchlist'] = $watchlistData;
		}

		if ($data !== []) {
			$parts[] = Json::encode($data, pretty: true);
		}

		return implode("\n\n", $parts);
	}

	public function generateSystemInstruction(AppAdmin|null $appAdmin = null): string
	{
		$now = $this->datetimeFactory->createNow();
		$instruction = sprintf($this->loadPrompt('common/system'), $now->format('d. m. Y'));
		$investorContext = StockAiAnalysisInvestorPrompt::generate(
			$this->settingsFacade->getInvestorInstructions($appAdmin),
			$this->settingsFacade->getInvestorProfile($appAdmin),
		);
		if ($investorContext !== '') {
			$instruction .= "\n\n" . $investorContext;
		}

		return $instruction;
	}

	/**
	 * @return array<mixed>
	 */
	public function getAutomaticPortfolioData(AppAdmin|null $appAdmin = null): array
	{
		return $this->getPortfolioData($appAdmin)['portfolio'];
	}

	/** @return array<string, mixed> */
	public function getAutomaticStockData(StockAsset $stockAsset): array
	{
		return $this->companyDataProvider->getData($stockAsset);
	}

	public function generateManualOpenPositionsPrompt(): string
	{
		$positions = [];
		foreach ($this->getAutomaticPortfolioData() as $portfolioItem) {
			assert(is_array($portfolioItem));

			$positionItem = [
				'stockAssetName' => $portfolioItem['stockAssetName'],
				'stockAssetTicker' => $portfolioItem['stockAssetTicker'],
				'currency' => $portfolioItem['currency'],
				'portfolioPercentage' => $portfolioItem['portfolioPercentage'],
				'profitLossPercent' => $portfolioItem['profitLossPercent'],
				'lastPurchaseDate' => $portfolioItem['lastPurchaseDate'],
				'averagePurchasePrice' => $portfolioItem['averagePurchasePrice'],
			];

			if (is_array($portfolioItem['brokers'] ?? null) && $portfolioItem['brokers'] !== []) {
				$positionItem['brokers'] = $portfolioItem['brokers'];
			}

			$positions[] = $positionItem;
		}

		$parts = [
			'Seznam aktuálně otevřených akciových pozic v mém portfoliu:',
		];
		$investorPrompt = StockAiAnalysisInvestorPrompt::generate(
			$this->settingsFacade->getInvestorInstructions(),
			$this->settingsFacade->getInvestorProfile(),
		);
		if ($investorPrompt !== '') {
			$parts[] = $investorPrompt;
		}

		$parts[] = Json::encode(['openPositions' => $positions], pretty: true);

		return implode("\n\n", $parts);
	}

	/**
	 * @return array<mixed>
	 */
	public function getAutomaticWatchlistData(): array
	{
		return $this->getWatchlistData();
	}

	/**
	 * @return array<string, mixed>
	 */
	private function buildJsonSchema(
		bool $includesPortfolio,
		bool $includesWatchlist,
		bool $includesMarketOverview,
		StockAiAnalysisPortfolioPromptTypeEnum|null $portfolioPromptType,
		bool $includesStockAnalysis,
	): array
	{
		$schema = [];

		if ($includesMarketOverview) {
			$schema['marketOverview'] = $this->buildMarketOverviewJsonSchema();
		}

		if ($includesPortfolio && $portfolioPromptType === StockAiAnalysisPortfolioPromptTypeEnum::DAILY_BRIEF) {
			$schema['dailyBrief'] = $this->buildDailyBriefJsonSchema();
		}

		if ($includesPortfolio && $portfolioPromptType !== StockAiAnalysisPortfolioPromptTypeEnum::DAILY_BRIEF) {
			$schema['portfolioEvaluation'] = $this->buildPortfolioEvaluationJsonSchema();
		}

		if ($includesStockAnalysis) {
			$schema['stockAnalysis'] = $this->buildStockAnalysisJsonSchema();
		}

		if ($includesPortfolio) {
			$schema['portfolioAnalysis'] = $this->buildPortfolioAnalysisJsonSchema($portfolioPromptType);
		}

		if ($includesWatchlist) {
			$schema['watchlistAnalysis'] = $this->buildWatchlistAnalysisJsonSchema($portfolioPromptType);
		}

		return $schema;
	}

	/**
	 * @return array<string, string>
	 */
	private function buildMarketOverviewJsonSchema(): array
	{
		return [
			'summary' => 'string',
			'sentiment' => 'bullish | bearish | neutral',
			'geopoliticalContext' => 'string',
		];
	}

	/**
	 * @return array<string, string>
	 */
	private function buildDailyBriefJsonSchema(): array
	{
		return [
			'summary' => 'string',
			'marketPulse' => 'string',
			'portfolioImpactSummary' => 'string',
			'watchlistSummary' => 'string',
			'importantAlerts' => 'string',
			'nextDaysChecklist' => 'string',
			'actionNeeded' => 'none | monitor | review_positions | review_watchlist',
		];
	}

	/**
	 * @return array<string, string>
	 */
	private function buildPortfolioEvaluationJsonSchema(): array
	{
		return [
			'summary' => 'string',
			'performance7DaysSummary' => 'string',
		];
	}

	/**
	 * @return array<string, string>
	 */
	private function buildStockAnalysisJsonSchema(): array
	{
		return [
			'businessSummary' => 'string',
			'moatAnalysis' => 'string',
			'financialHealth' => 'string',
			'earningsCommentary' => 'string',
			'growthCatalysts' => 'string',
			'risks' => 'string',
			'dividendAnalysis' => 'string',
			'valuationAssessment' => 'string',
			'conclusion' => 'string',
			'recommendation' => 'consider_buying | hold | consider_selling',
			'confidenceLevel' => 'low | medium | high',
			'fairPrice' => 'float',
			'fairPriceCurrency' => 'USD | EUR | CZK | ...',
		];
	}

	/**
	 * @return array<int, array<string, string>>
	 */
	private function buildPortfolioAnalysisJsonSchema(
		StockAiAnalysisPortfolioPromptTypeEnum|null $portfolioPromptType,
	): array
	{
		$performanceCommentField = $portfolioPromptType === StockAiAnalysisPortfolioPromptTypeEnum::DAILY_BRIEF
			? 'performance1DayComment'
			: 'performance7DaysComment';

		return [
			[
				'stockAssetId' => 'uuid',
				'stockAssetName' => 'string',
				'stockAssetTicker' => 'string',
				'positiveNews' => 'string',
				'negativeNews' => 'string',
				'interestingNews' => 'string',
				'aiOpinion' => 'string',
				'earningsCommentary' => 'string',
				'dividendAnalysis' => 'string',
				$performanceCommentField => 'string',
				'actionSuggestion' => 'hold | consider_selling | add_more | watch_closely',
				'confidenceLevel' => 'low | medium | high',
				'fairPrice' => 'float',
				'fairPriceCurrency' => 'USD | EUR | CZK | ...',
			],
		];
	}

	/**
	 * @return array<int, array<string, string>>
	 */
	private function buildWatchlistAnalysisJsonSchema(
		StockAiAnalysisPortfolioPromptTypeEnum|null $portfolioPromptType,
	): array
	{
		$performanceCommentField = $portfolioPromptType === StockAiAnalysisPortfolioPromptTypeEnum::DAILY_BRIEF
			? 'performance1DayComment'
			: 'performance7DaysComment';

		return [
			[
				'stockAssetId' => 'uuid',
				'stockAssetName' => 'string',
				'stockAssetTicker' => 'string',
				'news' => 'string',
				'earningsCommentary' => 'string',
				'dividendAnalysis' => 'string',
				$performanceCommentField => 'string',
				'buyRecommendation' => 'consider_buying | wait | not_interesting',
				'reasoning' => 'string',
				'confidenceLevel' => 'low | medium | high',
				'fairPrice' => 'float',
				'fairPriceCurrency' => 'USD | EUR | CZK | ...',
			],
		];
	}

	private function loadPrompt(string $name): string
	{
		$path = self::PROMPT_DIR . '/' . $name . '.txt';
		$content = file_get_contents($path);

		if ($content === false) {
			throw new RuntimeException(sprintf('Prompt file not found: %s', $path));
		}

		return trim($content);
	}

	/**
	 * @return array{portfolio: list<array<string, mixed>>, brokerAllocation: array<string, float>}
	 */
	public function getPortfolioData(AppAdmin|null $appAdmin = null): array
	{
		$appAdmin ??= $this->currentAppAdminGetter->getAppAdmin();
		$assets = $this->stockAssetRepository->findWithPositionsForAppAdmin($appAdmin, true);

		$data = [];
		$brokerAllocation = new StockBrokerAllocation();
		$currentPricesInCzk = [];
		$totalPortfolioValue = 0.0;
		foreach ($assets as $asset) {
			$dto = $this->stockPositionFacade->getStockAssetDetailDTO(
				$asset->getId(),
				StockAssetListDetailControlEnum::OPEN_POSITIONS,
				$appAdmin,
			);
			$currentPriceInCzk = $dto->getCurrentPriceInCzk()->getPrice();
			$currentPricesInCzk[] = $currentPriceInCzk;
			$totalPortfolioValue += $currentPriceInCzk;

			$firstPurchaseDate = null;
			$lastPurchaseDate = null;
			foreach ($dto->getPositions() as $positionDto) {
				$position = $positionDto->getStockPosition();
				if ($firstPurchaseDate === null || $position->getOrderDate() < $firstPurchaseDate) {
					$firstPurchaseDate = $position->getOrderDate();
				}

				if ($lastPurchaseDate === null || $position->getOrderDate() > $lastPurchaseDate) {
					$lastPurchaseDate = $position->getOrderDate();
				}
			}

			$data[] = array_merge($this->getAutomaticStockData($asset), [
				'averagePurchasePrice' => $dto->getPiecesCount() > 0
					? $dto->getTotalInvestedAmount()->getPrice() / $dto->getPiecesCount()
					: 0,
				'portfolioPercentage' => 0.0,
				'profitLossPercent' => round($dto->getCurrentPriceDiff()->getPercentageDifference(), 2),
				'firstPurchaseDate' => $firstPurchaseDate?->format('Y-m-d'),
				'lastPurchaseDate' => $lastPurchaseDate?->format('Y-m-d'),
				'brokers' => $brokerAllocation->addStockDetail($dto),
			]);
		}

		foreach ($data as $index => $portfolioItem) {
			$portfolioPercentage = $totalPortfolioValue > 0
				? $currentPricesInCzk[$index] / $totalPortfolioValue * 100
				: 0;

			$data[$index]['portfolioPercentage'] = round($portfolioPercentage, 2);
		}

		return [
			'portfolio' => $data,
			'brokerAllocation' => $brokerAllocation->getPercentages($totalPortfolioValue),
		];
	}

	/**
	 * @return array<mixed>
	 */
	private function getWatchlistData(): array
	{
		$assets = $this->stockAssetRepository->findAll();
		$data = [];
		foreach ($assets as $asset) {
			if (!$asset->isWatchlist()) {
				continue;
			}

			$data[] = $this->getAutomaticStockData($asset);
		}

		return $data;
	}

}
