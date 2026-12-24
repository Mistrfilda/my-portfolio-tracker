<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\AiAnalysis;

use App\Admin\AppAdmin;
use App\Admin\CurrentAppAdminGetter;
use App\Asset\Price\AssetPrice;
use App\Asset\Price\PriceDiff;
use App\Asset\Price\SummaryPrice;
use App\Currency\CurrencyEnum;
use App\Stock\AiAnalysis\StockAiAnalysisCompanyDataProvider;
use App\Stock\AiAnalysis\StockAiAnalysisPortfolioPromptTypeEnum;
use App\Stock\AiAnalysis\StockAiAnalysisPromptGenerator;
use App\Stock\AiAnalysis\StockAiAnalysisSettingsFacade;
use App\Stock\Asset\StockAsset;
use App\Stock\Asset\StockAssetDetailDTO;
use App\Stock\Asset\StockAssetRepository;
use App\Stock\Position\StockAssetPositionDetailDTO;
use App\Stock\Position\StockPosition;
use App\Stock\Position\StockPositionFacade;
use App\Test\UpdatedTestCase;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

class StockAiAnalysisPromptGeneratorTest extends TestCase
{

	public function testGenerateDailyBriefPrompt(): void
	{
		$generator = $this->createGenerator(
			$stockAssetRepository,
			stockPositionFacade: $stockPositionFacade,
			datetimeFactory: $datetimeFactory,
		);

		$now = new ImmutableDateTime('2026-03-09 09:58:00');

		$stockAssetRepository->shouldReceive('findWithPositionsForAppAdmin')->once()->andReturn([]);
		$stockAssetRepository->shouldReceive('findAll')->once()->andReturn([]);

		$prompt = $generator->generate(
			true,
			true,
			true,
			StockAiAnalysisPortfolioPromptTypeEnum::DAILY_BRIEF,
		);

		self::assertStringContainsString('Připrav denní briefing za posledních 24 hodin.', $prompt);
		self::assertStringContainsString('performance1DayComment', $prompt);
		self::assertStringContainsString('"dailyBrief"', $prompt);
		self::assertStringContainsString('"portfolio": []', $prompt);
		self::assertStringContainsString('"watchlist": []', $prompt);
		self::assertStringNotContainsString('Jsi zkušený finanční analytik', $prompt);

		$datetimeFactory->shouldReceive('createNow')
			->once()
			->andReturn($now);

		$systemInstruction = $generator->generateSystemInstruction();

		self::assertStringContainsString('09. 03. 2026', $systemInstruction);
		self::assertStringContainsString('Nebuď defaultně optimistický', $systemInstruction);
		self::assertStringContainsString('preferuj konzervativnější doporučení', $systemInstruction);
	}

	public function testGenerateStockAnalysisWithMarketOverview(): void
	{
		$generator = $this->createGenerator();

		$prompt = $generator->generate(
			false,
			false,
			true,
			null,
			'AAPL',
			'Apple Inc.',
		);

		self::assertStringContainsString('Analyzuj aktuální situaci na trhu', $prompt);
		self::assertStringContainsString('Analyzuj detailně společnost Apple Inc. (AAPL).', $prompt);
		self::assertStringContainsString('Recommendation framework', $prompt);
		self::assertStringContainsString('"marketOverview"', $prompt);
		self::assertStringContainsString('"stockAnalysis"', $prompt);
		self::assertStringContainsString('"fairPriceCurrency"', $prompt);
		self::assertStringNotContainsString('"portfolioAnalysis"', $prompt);
		self::assertStringNotContainsString('"watchlistAnalysis"', $prompt);
		self::assertStringNotContainsString('Data k analýze:\n{', $prompt);
	}

	public function testGeneratePortfolioAndWatchlistPromptUsesWeeklyPerformanceSchema(): void
	{
		$generator = $this->createGenerator($stockAssetRepository);

		$stockAssetRepository->shouldReceive('findWithPositionsForAppAdmin')->once()->andReturn([]);
		$stockAssetRepository->shouldReceive('findAll')->once()->andReturn([]);

		$prompt = $generator->generate(true, true, false);

		self::assertStringContainsString('performance7DaysComment', $prompt);
		self::assertStringContainsString('nevol add_more', $prompt);
		self::assertStringContainsString('preferuj wait', $prompt);
		self::assertStringContainsString('"portfolioEvaluation"', $prompt);
		self::assertStringContainsString('"portfolioAnalysis"', $prompt);
		self::assertStringContainsString('"watchlistAnalysis"', $prompt);
		self::assertStringContainsString('"sectorAllocation": []', $prompt);
		self::assertStringContainsString('"totalPositions": 0', $prompt);
		self::assertStringNotContainsString('performance1DayComment', $prompt);
		self::assertStringNotContainsString('"dailyBrief"', $prompt);
	}

	public function testGenerateManualOpenPositionsPromptContainsOnlyOpenPositionsSummary(): void
	{
		$generator = $this->createGenerator(
			$stockAssetRepository,
			stockPositionFacade: $stockPositionFacade,
			companyDataProvider: $companyDataProvider,
		);

		$stockAsset = UpdatedTestCase::createMockWithIgnoreMethods(StockAsset::class);
		$stockAsset->shouldReceive('getId')
			->andReturn(Uuid::fromString('4f5874f6-782b-4d92-a8fe-efc3b1b0c8ef'));
		$stockAsset->shouldReceive('getName')
			->andReturn('Apple Inc.');
		$stockAsset->shouldReceive('getTicker')
			->andReturn('AAPL');
		$stockAsset->shouldReceive('getCurrency')
			->andReturn(CurrencyEnum::USD);
		$stockAsset->shouldReceive('getAssetCurrentPrice')
			->andReturn(new AssetPrice($stockAsset, 120, CurrencyEnum::USD));

		$olderPosition = UpdatedTestCase::createMockWithIgnoreMethods(StockPosition::class);
		$olderPosition->shouldReceive('getOrderDate')
			->andReturn(new ImmutableDateTime('2025-01-10'));
		$newerPosition = UpdatedTestCase::createMockWithIgnoreMethods(StockPosition::class);
		$newerPosition->shouldReceive('getOrderDate')
			->andReturn(new ImmutableDateTime('2025-03-15'));

		$positionDtos = [
			new StockAssetPositionDetailDTO($olderPosition, new PriceDiff(0, 100, CurrencyEnum::USD)),
			new StockAssetPositionDetailDTO($newerPosition, new PriceDiff(0, 100, CurrencyEnum::USD)),
		];
		$stockAssetDetail = new StockAssetDetailDTO(
			$stockAsset,
			$positionDtos,
			new SummaryPrice(CurrencyEnum::CZK, 10_000),
			new SummaryPrice(CurrencyEnum::CZK, 12_000),
			new SummaryPrice(CurrencyEnum::USD, 500),
			new SummaryPrice(CurrencyEnum::USD, 450),
			new PriceDiff(2_000, 120, CurrencyEnum::CZK),
			new PriceDiff(50, 111.11, CurrencyEnum::USD),
			new SummaryPrice(CurrencyEnum::CZK, 1_200),
			new PriceDiff(0, 100, CurrencyEnum::CZK),
			10,
		);

		$stockAssetRepository->shouldReceive('findWithPositionsForAppAdmin')
			->once()
			->andReturn([$stockAsset]);
		$stockPositionFacade->shouldReceive('getStockAssetDetailDTO')
			->once()
			->andReturn($stockAssetDetail);
		$companyDataProvider->shouldReceive('getData')->once()->with($stockAsset)->andReturn([
			'stockAssetName' => 'Apple Inc.',
			'stockAssetTicker' => 'AAPL',
			'currency' => 'USD',
		]);

		$prompt = $generator->generateManualOpenPositionsPrompt();

		self::assertStringContainsString('"openPositions": [', $prompt);
		self::assertStringContainsString('"stockAssetTicker": "AAPL"', $prompt);
		self::assertStringContainsString('"portfolioPercentage": 100', $prompt);
		self::assertStringContainsString('"profitLossPercent": 20', $prompt);
		self::assertStringContainsString('"lastPurchaseDate": "2025-03-15"', $prompt);
		self::assertStringContainsString('"averagePurchasePrice": 1000', $prompt);
		self::assertStringNotContainsString('"watchlist"', $prompt);
		self::assertStringNotContainsString('"marketOverview"', $prompt);
	}

	private function currentAppAdminGetter(): CurrentAppAdminGetter
	{
		$provider = $this->createStub(CurrentAppAdminGetter::class);
		$provider->method('getAppAdmin')->willReturn($this->createStub(AppAdmin::class));

		return $provider;
	}

	private function createGenerator(
		mixed &$stockAssetRepository = null,
		mixed &$stockPositionFacade = null,
		mixed &$datetimeFactory = null,
		mixed &$companyDataProvider = null,
	): StockAiAnalysisPromptGenerator
	{
		$stockAssetRepository ??= UpdatedTestCase::createMockWithIgnoreMethods(StockAssetRepository::class);
		$stockPositionFacade ??= UpdatedTestCase::createMockWithIgnoreMethods(StockPositionFacade::class);
		$companyDataProvider ??= UpdatedTestCase::createMockWithIgnoreMethods(
			StockAiAnalysisCompanyDataProvider::class,
		);
		$datetimeFactory ??= UpdatedTestCase::createMockWithIgnoreMethods(DatetimeFactory::class);

		return new StockAiAnalysisPromptGenerator(
			$stockAssetRepository,
			$companyDataProvider,
			$stockPositionFacade,
			$datetimeFactory,
			$this->createStub(StockAiAnalysisSettingsFacade::class),
			$this->currentAppAdminGetter(),
		);
	}

}
