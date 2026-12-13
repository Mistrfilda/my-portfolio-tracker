<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis\V2;

use App\Admin\AppAdmin;
use App\Stock\AiAnalysis\StockAiAnalysisPortfolioPromptTypeEnum;
use App\Stock\AiAnalysis\StockAiAnalysisPromptGenerator;
use App\Stock\AiAnalysis\StockAiAnalysisSettingsFacade;
use App\Stock\Asset\StockAsset;
use App\Stock\Asset\Watchlist\StockAssetWatchlistRepository;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Ramsey\Uuid\UuidInterface;
use const DATE_ATOM;

class StockAiAnalysisV2SnapshotFactory
{

	public function __construct(
		private readonly StockAiAnalysisPromptGenerator $legacyPromptGenerator,
		private readonly StockAssetWatchlistRepository $stockAssetWatchlistRepository,
		private readonly StockAiAnalysisSettingsFacade $settingsFacade,
	)
	{
	}

	/**
	 * @return array<string, mixed>
	 */
	public function create(
		UuidInterface $runId,
		ImmutableDateTime $analysisAsOf,
		bool $includesPortfolio,
		bool $includesWatchlist,
		bool $includesMarketOverview,
		StockAiAnalysisPortfolioPromptTypeEnum|null $portfolioPromptType,
		string|null $stockTicker,
		string|null $stockName,
		StockAsset|null $stockAsset,
		AppAdmin $appAdmin,
	): array
	{
		$portfolioSnapshot = $includesPortfolio || $includesWatchlist
			? $this->legacyPromptGenerator->getPortfolioData($appAdmin)
			: ['portfolio' => [], 'brokerAllocation' => []];
		$allPortfolioData = $portfolioSnapshot['portfolio'];
		$portfolioData = $includesPortfolio ? $allPortfolioData : [];
		$watchlistData = $includesWatchlist
			? $this->legacyPromptGenerator->getAutomaticWatchlistData()
			: [];
		$simpleWatchlistData = [];
		if ($includesWatchlist) {
			foreach ($this->stockAssetWatchlistRepository->findAllForAppAdmin($appAdmin) as $stockAssetWatchlist) {
				$simpleWatchlistData[] = [
					'stockAssetId' => $stockAssetWatchlist->getId()->toString(),
					'stockAssetTicker' => $stockAssetWatchlist->getTicker(),
					'stockAssetName' => $stockAssetWatchlist->getName(),
					'currency' => $stockAssetWatchlist->getCurrency()?->value,
					'currentPrice' => null,
					'recommendedEntryPrice' => $stockAssetWatchlist->getRecommendedEntryPrice(),
				];
			}
		}

		$sectorAllocation = [];
		$portfolioContextPositions = [];
		foreach ($allPortfolioData as $item) {
			$sector = is_string($item['sector'] ?? null) ? $item['sector'] : 'Unknown';
			$weight = is_float($item['portfolioPercentage'] ?? null)
				|| is_int($item['portfolioPercentage'] ?? null)
				? (float) $item['portfolioPercentage']
				: 0.0;
			$sectorAllocation[$sector] = round(($sectorAllocation[$sector] ?? 0.0) + $weight, 2);

			$portfolioContextPositions[] = [
				'stockAssetId' => $item['stockAssetId'] ?? null,
				'stockAssetTicker' => $item['stockAssetTicker'] ?? null,
				'sector' => $item['sector'] ?? null,
				'currency' => $item['currency'] ?? null,
				'brokers' => $item['brokers'] ?? [],
				'portfolioPercentage' => $weight,
				'performance1Day' => $item['performance1Day'] ?? null,
				'performance7Days' => $item['performance7Days'] ?? null,
				'profitLossPercent' => $item['profitLossPercent'] ?? null,
				'contextOnly' => !$includesPortfolio,
			];
		}

		arsort($sectorAllocation);

		$singleStockData = null;
		if ($stockTicker !== null && $stockName !== null) {
			$singleStockData = array_merge(
				$stockAsset !== null ? $this->legacyPromptGenerator->getAutomaticStockData($stockAsset) : [],
				[
					'stockAssetId' => $stockAsset?->getId()->toString(),
					'stockAssetTicker' => $stockTicker,
					'stockAssetName' => $stockName,
					'currency' => $stockAsset?->getCurrency()->value,
					'sector' => $stockAsset?->getIndustry()?->getName(),
				],
			);
			$singleStockData['currentPrice'] ??= null;
		}

		return [
			'schemaVersion' => 2,
			'runId' => $runId->toString(),
			'analysisAsOf' => $analysisAsOf->format(DATE_ATOM),
			'timezone' => 'Europe/Prague',
			'investorProfile' => $this->settingsFacade->getInvestorProfile($appAdmin),
			'investorInstructions' => $this->settingsFacade->getInvestorInstructions($appAdmin),
			'scope' => [
				'includesPortfolio' => $includesPortfolio,
				'includesWatchlist' => $includesWatchlist,
				'includesSimpleWatchlist' => $includesWatchlist,
				'includesMarketOverview' => $includesMarketOverview,
				'portfolioPromptType' => $portfolioPromptType?->value,
				'includesStockAnalysis' => $singleStockData !== null,
			],
			'conventions' => [
				'percentageUnit' => 'percentage_points',
				'priceUnit' => 'major_currency_unit',
				'currencyValues' => ['USD', 'EUR', 'CZK', 'GBP', 'PLN', 'NOK'],
				'narrativeLanguage' => 'cs',
				'jsonKeyLanguage' => 'en',
			],
			'portfolio' => array_values($portfolioData),
			'watchlist' => array_values($watchlistData),
			'simpleWatchlist' => $simpleWatchlistData,
			'portfolioContext' => [
				'totalPositions' => count($allPortfolioData),
				'sectorAllocation' => $sectorAllocation,
				'brokerAllocation' => $portfolioSnapshot['brokerAllocation'],
				'positions' => $portfolioContextPositions,
			],
			'singleStock' => $singleStockData,
		];
	}

}
