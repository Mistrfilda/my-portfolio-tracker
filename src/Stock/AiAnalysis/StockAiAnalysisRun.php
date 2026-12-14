<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis;

use App\Admin\AppAdmin;
use App\Doctrine\CreatedAt;
use App\Doctrine\Entity;
use App\Doctrine\SimpleUuid;
use App\Doctrine\UpdatedAt;
use App\Stock\Asset\StockAsset;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

#[ORM\Entity]
#[ORM\Table(name: 'stock_ai_analysis_run')]
class StockAiAnalysisRun implements Entity
{

	use SimpleUuid;
	use CreatedAt;
	use UpdatedAt;

	#[ORM\ManyToOne(targetEntity: AppAdmin::class)]
	#[ORM\JoinColumn(nullable: false)]
	private AppAdmin $appAdmin;

	#[ORM\Column(type: Types::TEXT)]
	private string $generatedPrompt;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private string|null $rawResponse = null;

	#[ORM\Column(type: Types::INTEGER, options: ['default' => 1])]
	private int $analysisSchemaVersion = 1;

	/** @var array<string, mixed>|null */
	#[ORM\Column(type: Types::JSON, nullable: true)]
	private array|null $inputSnapshot = null;

	/** @var array<string, mixed>|null */
	#[ORM\Column(type: Types::JSON, nullable: true)]
	private array|null $structuredData = null;

	#[ORM\Column(type: Types::STRING, nullable: true, enumType: StockAiAnalysisProcessingSourceEnum::class)]
	private StockAiAnalysisProcessingSourceEnum|null $processingSource = null;

	#[ORM\Column(type: Types::BOOLEAN)]
	private bool $includesPortfolio;

	#[ORM\Column(type: Types::BOOLEAN)]
	private bool $includesWatchlist;

	#[ORM\Column(type: Types::BOOLEAN)]
	private bool $includesMarketOverview;

	#[ORM\Column(type: Types::STRING, nullable: true, enumType: StockAiAnalysisPortfolioPromptTypeEnum::class)]
	private StockAiAnalysisPortfolioPromptTypeEnum|null $portfolioPromptType = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private string|null $marketOverviewSummary = null;

	#[ORM\Column(type: Types::STRING, nullable: true, enumType: StockAiAnalysisMarketSentimentEnum::class)]
	private StockAiAnalysisMarketSentimentEnum|null $marketOverviewSentiment = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private string|null $marketOverviewGeopoliticalContext = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private string|null $portfolioEvaluationSummary = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private string|null $portfolioPerformance7DaysSummary = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private string|null $dailyBriefSummary = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private string|null $dailyBriefMarketPulse = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private string|null $dailyBriefPortfolioImpactSummary = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private string|null $dailyBriefWatchlistSummary = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private string|null $dailyBriefImportantAlerts = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private string|null $dailyBriefNextDaysChecklist = null;

	#[ORM\Column(type: Types::STRING, nullable: true, enumType: StockAiAnalysisDailyBriefActionNeededEnum::class)]
	private StockAiAnalysisDailyBriefActionNeededEnum|null $dailyBriefActionNeeded = null;

	#[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
	private ImmutableDateTime|null $processedAt = null;

	#[ORM\Column(type: Types::STRING, nullable: true, enumType: StockAiAnalysisGeminiProcessingStatusEnum::class)]
	private StockAiAnalysisGeminiProcessingStatusEnum|null $geminiProcessingStatus = null;

	#[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
	private ImmutableDateTime|null $geminiProcessingQueuedAt = null;

	#[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
	private ImmutableDateTime|null $geminiProcessingStartedAt = null;

	#[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
	private ImmutableDateTime|null $geminiProcessingFinishedAt = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private string|null $geminiProcessingError = null;

	#[ORM\Column(type: Types::STRING, nullable: true)]
	private string|null $stockTicker = null;

	#[ORM\Column(type: Types::STRING, nullable: true)]
	private string|null $stockName = null;

	#[ORM\ManyToOne(targetEntity: StockAsset::class)]
	private StockAsset|null $stockAsset;

	/** @var Collection<int, StockAiAnalysisStockResult> */
	#[ORM\OneToMany(
		targetEntity: StockAiAnalysisStockResult::class,
		mappedBy: 'stockAiAnalysisRun',
		cascade: ['persist', 'remove'],
	)]
	private Collection $results;

	/**
	 * @param array<string, mixed>|null $inputSnapshot
	 */
	public function __construct(
		AppAdmin $appAdmin,
		string $generatedPrompt,
		bool $includesPortfolio,
		bool $includesWatchlist,
		bool $includesMarketOverview,
		StockAiAnalysisPortfolioPromptTypeEnum|null $portfolioPromptType,
		ImmutableDateTime $now,
		string|null $stockTicker = null,
		string|null $stockName = null,
		StockAsset|null $stockAsset = null,
		int $analysisSchemaVersion = 1,
		array|null $inputSnapshot = null,
		UuidInterface|null $id = null,
	)
	{
		$this->id = $id ?? Uuid::uuid4();
		$this->appAdmin = $appAdmin;
		$this->generatedPrompt = $generatedPrompt;
		$this->includesPortfolio = $includesPortfolio;
		$this->includesWatchlist = $includesWatchlist;
		$this->includesMarketOverview = $includesMarketOverview;
		$this->portfolioPromptType = $portfolioPromptType;
		$this->stockTicker = $stockTicker;
		$this->stockName = $stockName;
		$this->stockAsset = $stockAsset;
		$this->analysisSchemaVersion = $analysisSchemaVersion;
		$this->inputSnapshot = $inputSnapshot;
		$this->createdAt = $now;
		$this->updatedAt = $now;
		$this->results = new ArrayCollection();
	}

	public function getAppAdmin(): AppAdmin
	{
		return $this->appAdmin;
	}

	/**
	 * @param array<string, mixed> $structuredData
	 */
	public function setV2Response(
		string $rawResponse,
		array $structuredData,
		StockAiAnalysisProcessingSourceEnum $processingSource,
		ImmutableDateTime $now,
	): void
	{
		$this->rawResponse = $rawResponse;
		$this->structuredData = $structuredData;
		$this->processingSource = $processingSource;
		$this->processedAt = $now;
		$this->updatedAt = $now;
	}

	public function setResponse(
		string $rawResponse,
		string|null $marketOverviewSummary,
		StockAiAnalysisMarketSentimentEnum|null $marketOverviewSentiment,
		string|null $marketOverviewGeopoliticalContext,
		string|null $portfolioEvaluationSummary,
		string|null $portfolioPerformance7DaysSummary,
		string|null $dailyBriefSummary,
		string|null $dailyBriefMarketPulse,
		string|null $dailyBriefPortfolioImpactSummary,
		string|null $dailyBriefWatchlistSummary,
		string|null $dailyBriefImportantAlerts,
		string|null $dailyBriefNextDaysChecklist,
		StockAiAnalysisDailyBriefActionNeededEnum|null $dailyBriefActionNeeded,
		ImmutableDateTime $now,
	): void
	{
		$this->rawResponse = $rawResponse;
		$this->marketOverviewSummary = $marketOverviewSummary;
		$this->marketOverviewSentiment = $marketOverviewSentiment;
		$this->marketOverviewGeopoliticalContext = $marketOverviewGeopoliticalContext;
		$this->portfolioEvaluationSummary = $portfolioEvaluationSummary;
		$this->portfolioPerformance7DaysSummary = $portfolioPerformance7DaysSummary;
		$this->dailyBriefSummary = $dailyBriefSummary;
		$this->dailyBriefMarketPulse = $dailyBriefMarketPulse;
		$this->dailyBriefPortfolioImpactSummary = $dailyBriefPortfolioImpactSummary;
		$this->dailyBriefWatchlistSummary = $dailyBriefWatchlistSummary;
		$this->dailyBriefImportantAlerts = $dailyBriefImportantAlerts;
		$this->dailyBriefNextDaysChecklist = $dailyBriefNextDaysChecklist;
		$this->dailyBriefActionNeeded = $dailyBriefActionNeeded;
		$this->processedAt = $now;
		$this->updatedAt = $now;
	}

	public function markGeminiQueued(ImmutableDateTime $now): void
	{
		$this->geminiProcessingStatus = StockAiAnalysisGeminiProcessingStatusEnum::QUEUED;
		$this->geminiProcessingQueuedAt = $now;
		$this->geminiProcessingError = null;
		$this->updatedAt = $now;
	}

	public function markGeminiProcessing(ImmutableDateTime $now): void
	{
		$this->geminiProcessingStatus = StockAiAnalysisGeminiProcessingStatusEnum::PROCESSING;
		$this->geminiProcessingStartedAt = $now;
		$this->geminiProcessingError = null;
		$this->updatedAt = $now;
	}

	public function markGeminiCompleted(ImmutableDateTime $now): void
	{
		$this->geminiProcessingStatus = StockAiAnalysisGeminiProcessingStatusEnum::COMPLETED;
		$this->geminiProcessingFinishedAt = $now;
		$this->geminiProcessingError = null;
		$this->updatedAt = $now;
	}

	public function markGeminiFailed(ImmutableDateTime $now, string $error): void
	{
		$this->geminiProcessingStatus = StockAiAnalysisGeminiProcessingStatusEnum::FAILED;
		$this->geminiProcessingFinishedAt = $now;
		$this->geminiProcessingError = $error;
		$this->updatedAt = $now;
	}

	public function getGeneratedPrompt(): string
	{
		return $this->generatedPrompt;
	}

	public function getRawResponse(): string|null
	{
		return $this->rawResponse;
	}

	public function getAnalysisSchemaVersion(): int
	{
		return $this->analysisSchemaVersion;
	}

	public function isV2(): bool
	{
		return $this->analysisSchemaVersion === 2;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getInputSnapshot(): array|null
	{
		return $this->inputSnapshot;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getStructuredData(): array|null
	{
		return $this->structuredData;
	}

	public function getProcessingSource(): StockAiAnalysisProcessingSourceEnum|null
	{
		return $this->processingSource;
	}

	public function includesPortfolio(): bool
	{
		return $this->includesPortfolio;
	}

	public function includesWatchlist(): bool
	{
		return $this->includesWatchlist;
	}

	public function includesMarketOverview(): bool
	{
		return $this->includesMarketOverview;
	}

	public function getScopeLabel(): string
	{
		if ($this->stockTicker !== null) {
			return sprintf('Akcie: %s (%s)', $this->stockTicker, $this->stockName);
		}

		$parts = array_filter([
			$this->includesPortfolio ? 'Portfolio' : null,
			$this->includesWatchlist ? 'Watchlist' : null,
			$this->includesMarketOverview ? 'Trhy' : null,
		], static fn (string|null $part): bool => $part !== null);

		return $parts === [] ? '---' : implode(', ', $parts);
	}

	public function getPortfolioPromptType(): StockAiAnalysisPortfolioPromptTypeEnum|null
	{
		return $this->portfolioPromptType;
	}

	public function isDailyBrief(): bool
	{
		return $this->portfolioPromptType === StockAiAnalysisPortfolioPromptTypeEnum::DAILY_BRIEF;
	}

	public function getMarketOverviewSummary(): string|null
	{
		return $this->marketOverviewSummary;
	}

	public function getMarketOverviewSentiment(): StockAiAnalysisMarketSentimentEnum|null
	{
		return $this->marketOverviewSentiment;
	}

	public function getMarketOverviewGeopoliticalContext(): string|null
	{
		return $this->marketOverviewGeopoliticalContext;
	}

	public function getPortfolioEvaluationSummary(): string|null
	{
		return $this->portfolioEvaluationSummary;
	}

	public function getPortfolioPerformance7DaysSummary(): string|null
	{
		return $this->portfolioPerformance7DaysSummary;
	}

	public function getDailyBriefSummary(): string|null
	{
		return $this->dailyBriefSummary;
	}

	public function getDailyBriefMarketPulse(): string|null
	{
		return $this->dailyBriefMarketPulse;
	}

	public function getDailyBriefPortfolioImpactSummary(): string|null
	{
		return $this->dailyBriefPortfolioImpactSummary;
	}

	public function getDailyBriefWatchlistSummary(): string|null
	{
		return $this->dailyBriefWatchlistSummary;
	}

	public function getDailyBriefImportantAlerts(): string|null
	{
		return $this->dailyBriefImportantAlerts;
	}

	public function getDailyBriefNextDaysChecklist(): string|null
	{
		return $this->dailyBriefNextDaysChecklist;
	}

	public function getDailyBriefActionNeeded(): StockAiAnalysisDailyBriefActionNeededEnum|null
	{
		return $this->dailyBriefActionNeeded;
	}

	public function getProcessedAt(): ImmutableDateTime|null
	{
		return $this->processedAt;
	}

	public function getGeminiProcessingStatus(): StockAiAnalysisGeminiProcessingStatusEnum|null
	{
		return $this->geminiProcessingStatus;
	}

	public function getGeminiProcessingQueuedAt(): ImmutableDateTime|null
	{
		return $this->geminiProcessingQueuedAt;
	}

	public function getGeminiProcessingStartedAt(): ImmutableDateTime|null
	{
		return $this->geminiProcessingStartedAt;
	}

	public function getGeminiProcessingFinishedAt(): ImmutableDateTime|null
	{
		return $this->geminiProcessingFinishedAt;
	}

	public function getGeminiProcessingError(): string|null
	{
		return $this->geminiProcessingError;
	}

	public function canBeDeleted(): bool
	{
		return $this->rawResponse === null
			&& $this->processedAt === null
			&& ($this->geminiProcessingStatus === null
				|| $this->geminiProcessingStatus === StockAiAnalysisGeminiProcessingStatusEnum::FAILED);
	}

	public function canBeQueuedForGeminiProcessing(): bool
	{
		return $this->processedAt === null
			&& !in_array($this->geminiProcessingStatus, [
				StockAiAnalysisGeminiProcessingStatusEnum::QUEUED,
				StockAiAnalysisGeminiProcessingStatusEnum::PROCESSING,
				StockAiAnalysisGeminiProcessingStatusEnum::COMPLETED,
			], true);
	}

	public function canImportCodexResponse(): bool
	{
		return $this->isV2()
			&& $this->processedAt === null
			&& !in_array($this->geminiProcessingStatus, [
				StockAiAnalysisGeminiProcessingStatusEnum::QUEUED,
				StockAiAnalysisGeminiProcessingStatusEnum::PROCESSING,
			], true);
	}

	public function getCodexCompanyTaskCount(): int
	{
		if (!$this->isV2() || $this->inputSnapshot === null) {
			return 0;
		}

		$portfolio = is_array($this->inputSnapshot['portfolio'] ?? null)
			? $this->inputSnapshot['portfolio']
			: [];
		$watchlist = is_array($this->inputSnapshot['watchlist'] ?? null)
			? $this->inputSnapshot['watchlist']
			: [];
		$simpleWatchlist = is_array($this->inputSnapshot['simpleWatchlist'] ?? null)
			? $this->inputSnapshot['simpleWatchlist']
			: [];

		return count($portfolio) + count($watchlist) + count($simpleWatchlist)
			+ ($this->stockTicker !== null ? 1 : 0);
	}

	/**
	 * @return Collection<int, StockAiAnalysisStockResult>
	 */
	public function getResults(): Collection
	{
		return $this->results;
	}

	public function getStockTicker(): string|null
	{
		return $this->stockTicker;
	}

	public function getStockName(): string|null
	{
		return $this->stockName;
	}

	public function getStockAsset(): StockAsset|null
	{
		return $this->stockAsset;
	}

	public function addResult(StockAiAnalysisStockResult $result): void
	{
		$this->results->add($result);
	}

}
