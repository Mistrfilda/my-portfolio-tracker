<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\Position;

use App\Admin\AppAdmin;
use App\Admin\CurrentAppAdminGetter;
use App\Asset\Price\AssetPriceEmbeddable;
use App\Asset\Price\AssetPriceService;
use App\Asset\Price\SummaryPrice;
use App\Asset\Price\SummaryPriceService;
use App\Currency\CurrencyConversionFacade;
use App\Currency\CurrencyEnum;
use App\JobRequest\JobRequestFacade;
use App\JobRequest\JobRequestTypeEnum;
use App\Statistic\PortfolioStatisticCache;
use App\Stock\Asset\StockAsset;
use App\Stock\Asset\StockAssetDetailDTO;
use App\Stock\Asset\StockAssetRepository;
use App\Stock\Broker\StockBrokerAccount;
use App\Stock\Broker\StockBrokerAccountRepository;
use App\Stock\Broker\StockBrokerAccountTypeEnum;
use App\Stock\Broker\StockBrokerProviderEnum;
use App\Stock\Position\StockPosition;
use App\Stock\Position\StockPositionFacade;
use App\Stock\Position\StockPositionRepository;
use App\Test\UpdatedTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;

class StockPositionFacadeTest extends TestCase
{

	private StockPositionFacade $facade;

	private AppAdmin $owner;

	private StockPositionRepository $stockPositionRepository;

	private StockAssetRepository $stockAssetRepository;

	private SummaryPriceService $summaryPriceService;

	private CurrencyConversionFacade $currencyConversionFacade;

	private EntityManagerInterface $entityManager;

	private DatetimeFactory $datetimeFactory;

	private CurrentAppAdminGetter $currentAppAdminGetter;

	private JobRequestFacade $jobRequestFacade;

	private StockBrokerAccountRepository $stockBrokerAccountRepository;

	public function setUp(): void
	{
		$this->owner = $this->createStub(AppAdmin::class);
		$this->stockPositionRepository = UpdatedTestCase::createMockWithIgnoreMethods(
			StockPositionRepository::class,
		);
		$this->stockAssetRepository = UpdatedTestCase::createMockWithIgnoreMethods(StockAssetRepository::class);
		$this->summaryPriceService = UpdatedTestCase::createMockWithIgnoreMethods(SummaryPriceService::class);
		$this->currencyConversionFacade = UpdatedTestCase::createMockWithIgnoreMethods(
			CurrencyConversionFacade::class,
		);
		$this->entityManager = UpdatedTestCase::createMockWithIgnoreMethods(EntityManagerInterface::class);
		$this->datetimeFactory = UpdatedTestCase::createMockWithIgnoreMethods(DatetimeFactory::class);
		$this->currentAppAdminGetter = UpdatedTestCase::createMockWithIgnoreMethods(CurrentAppAdminGetter::class);
		$this->jobRequestFacade = UpdatedTestCase::createMockWithIgnoreMethods(JobRequestFacade::class);
		$this->stockBrokerAccountRepository = UpdatedTestCase::createMockWithIgnoreMethods(
			StockBrokerAccountRepository::class,
		);

		$this->facade = new StockPositionFacade(
			$this->stockPositionRepository,
			$this->stockAssetRepository,
			UpdatedTestCase::createMockWithIgnoreMethods(AssetPriceService::class),
			$this->summaryPriceService,
			$this->currencyConversionFacade,
			$this->entityManager,
			$this->datetimeFactory,
			UpdatedTestCase::createMockWithIgnoreMethods(LoggerInterface::class),
			$this->currentAppAdminGetter,
			$this->jobRequestFacade,
			statisticCache: $this->createStub(PortfolioStatisticCache::class),
			stockBrokerAccountRepository: $this->stockBrokerAccountRepository,
		);
	}

	public function testCreatePosition(): void
	{
		$stockAssetId = Uuid::uuid4();
		$orderPiecesCount = 10;
		$pricePerPiece = 150.0;
		$orderDate = new ImmutableDateTime();
		$totalInvestedAmount = new AssetPriceEmbeddable(1500.0, CurrencyEnum::USD);
		$differentBrokerAmount = false;
		$now = new ImmutableDateTime();

		$stockAsset = UpdatedTestCase::createMockWithIgnoreMethods(StockAsset::class);
		$appAdmin = UpdatedTestCase::createMockWithIgnoreMethods(AppAdmin::class);
		$adminUuid = Uuid::uuid4();

		$this->stockAssetRepository->shouldReceive('getById')
			->with($stockAssetId)
			->once()
			->andReturn($stockAsset);

		$appAdmin->shouldReceive('getId')
			->andReturn($adminUuid);

		$this->currentAppAdminGetter->shouldReceive('getAppAdmin')
			->andReturn($appAdmin);

		$this->datetimeFactory->shouldReceive('createNow')
			->once()
			->andReturn($now);

		$this->entityManager->shouldReceive('persist')
			->once();

		$this->entityManager->shouldReceive('flush')
			->once();

		$this->entityManager->shouldReceive('refresh')
			->once();

		$this->jobRequestFacade->shouldReceive('addToQueue')
			->with(JobRequestTypeEnum::PORTFOLIO_GOAL_UPDATE, ['appAdminId' => $adminUuid->toString()])
			->once();

		$result = $this->facade->create(
			$stockAssetId,
			$orderPiecesCount,
			$pricePerPiece,
			$orderDate,
			$totalInvestedAmount,
			$differentBrokerAmount,
		);

		$this->assertInstanceOf(StockPosition::class, $result);
		$this->assertNull($result->getBrokerAccount());
	}

	public function testCreatePositionWithBrokerAccount(): void
	{
		$stockAssetId = Uuid::uuid4();
		$now = new ImmutableDateTime();
		$stockAsset = UpdatedTestCase::createMockWithIgnoreMethods(StockAsset::class);
		$appAdmin = UpdatedTestCase::createMockWithIgnoreMethods(AppAdmin::class);
		$adminUuid = Uuid::uuid4();
		$brokerAccount = new StockBrokerAccount(
			$appAdmin,
			StockBrokerProviderEnum::OTHER,
			'Broker A',
			StockBrokerAccountTypeEnum::STANDARD,
			CurrencyEnum::CZK,
			null,
			true,
			true,
			$now,
		);

		$this->stockAssetRepository->shouldReceive('getById')
			->with($stockAssetId)
			->once()
			->andReturn($stockAsset);
		$this->stockBrokerAccountRepository->shouldReceive('getByIdForAppAdmin')
			->with($brokerAccount->getId(), $appAdmin)
			->once()
			->andReturn($brokerAccount);
		$appAdmin->shouldReceive('getId')->andReturn($adminUuid);
		$this->currentAppAdminGetter->shouldReceive('getAppAdmin')->andReturn($appAdmin);
		$this->datetimeFactory->shouldReceive('createNow')->once()->andReturn($now);
		$this->entityManager->shouldReceive('persist')->once();
		$this->entityManager->shouldReceive('flush')->once();
		$this->entityManager->shouldReceive('refresh')->once();
		$this->jobRequestFacade->shouldReceive('addToQueue')->once();

		$result = $this->facade->create(
			$stockAssetId,
			5,
			100.0,
			$now,
			new AssetPriceEmbeddable(500.0, CurrencyEnum::CZK),
			false,
			$brokerAccount->getId(),
		);

		$this->assertSame($brokerAccount, $result->getBrokerAccount());
	}

	public function testUpdatePosition(): void
	{
		$stockPositionId = Uuid::uuid4();
		$stockAssetId = Uuid::uuid4();
		$orderPiecesCount = 20;
		$pricePerPiece = 160.0;
		$orderDate = new ImmutableDateTime();
		$totalInvestedAmount = new AssetPriceEmbeddable(3200.0, CurrencyEnum::USD);
		$differentBrokerAmount = true;
		$now = new ImmutableDateTime();

		$stockAsset = UpdatedTestCase::createMockWithIgnoreMethods(StockAsset::class);
		$stockPosition = UpdatedTestCase::createMockWithIgnoreMethods(StockPosition::class);
		$appAdmin = UpdatedTestCase::createMockWithIgnoreMethods(AppAdmin::class);
		$adminUuid = Uuid::uuid4();
		$positionUuid = Uuid::uuid4();

		$this->stockAssetRepository->shouldReceive('getById')
			->with($stockAssetId)
			->once()
			->andReturn($stockAsset);

		$this->stockPositionRepository->shouldReceive('getById')
			->with($stockPositionId)
			->once()
			->andReturn($stockPosition);

		$appAdmin->shouldReceive('getId')
			->andReturn($adminUuid);

		$this->currentAppAdminGetter->shouldReceive('getAppAdmin')
			->andReturn($appAdmin);

		$this->datetimeFactory->shouldReceive('createNow')
			->once()
			->andReturn($now);

		$stockPosition->shouldReceive('update')
			->once();

		$stockPosition->shouldReceive('getId')
			->andReturn($positionUuid);

		$this->entityManager->shouldReceive('flush')
			->once();

		$this->entityManager->shouldReceive('refresh')
			->once();

		$result = $this->facade->update(
			$stockPositionId,
			$stockAssetId,
			$orderPiecesCount,
			$pricePerPiece,
			$orderDate,
			$totalInvestedAmount,
			$differentBrokerAmount,
		);

		$this->assertInstanceOf(StockPosition::class, $result);
	}

	public function testGetCurrentPortfolioValueSummaryPrice(): void
	{
		$positions = [];
		$summaryPrice = new SummaryPrice(CurrencyEnum::CZK);

		$this->stockPositionRepository->shouldReceive('findAllOpenedForAppAdmin')
			->with($this->owner)
			->once()
			->andReturn($positions);

		$this->summaryPriceService->shouldReceive('getSummaryPriceForPositions')
			->with(CurrencyEnum::CZK, $positions)
			->once()
			->andReturn($summaryPrice);

		$result = $this->facade->getCurrentPortfolioValueSummaryPrice(CurrencyEnum::CZK, $this->owner);

		$this->assertSame($summaryPrice, $result);
	}

	public function testGetCurrentPortfolioValueInCzechStocks(): void
	{
		$positions = [];
		$summaryPrice = new SummaryPrice(CurrencyEnum::CZK);

		$this->stockPositionRepository->shouldReceive('findAllOpenedInCurrencyForAppAdmin')
			->with(CurrencyEnum::CZK, $this->owner)
			->once()
			->andReturn($positions);

		$this->summaryPriceService->shouldReceive('getSummaryPriceForPositions')
			->with(CurrencyEnum::CZK, $positions)
			->once()
			->andReturn($summaryPrice);

		$result = $this->facade->getCurrentPortfolioValueInCzechStocks(CurrencyEnum::CZK, $this->owner);

		$this->assertSame($summaryPrice, $result);
	}

	public function testGetCurrentPortfolioValueInUsdStocks(): void
	{
		$positions = [];
		$summaryPrice = new SummaryPrice(CurrencyEnum::USD);

		$this->stockPositionRepository->shouldReceive('findAllOpenedInCurrencyForAppAdmin')
			->with(CurrencyEnum::USD, $this->owner)
			->once()
			->andReturn($positions);

		$this->summaryPriceService->shouldReceive('getSummaryPriceForPositions')
			->with(CurrencyEnum::CZK, $positions)
			->once()
			->andReturn($summaryPrice);

		$result = $this->facade->getCurrentPortfolioValueInUsdStocks(CurrencyEnum::CZK, $this->owner);

		$this->assertSame($summaryPrice, $result);
	}

	public function testGetCurrentPortfolioValueInGbpStocks(): void
	{
		$positions = [];
		$summaryPrice = new SummaryPrice(CurrencyEnum::GBP);

		$this->stockPositionRepository->shouldReceive('findAllOpenedInCurrencyForAppAdmin')
			->with(CurrencyEnum::GBP, $this->owner)
			->once()
			->andReturn($positions);

		$this->summaryPriceService->shouldReceive('getSummaryPriceForPositions')
			->with(CurrencyEnum::CZK, $positions)
			->once()
			->andReturn($summaryPrice);

		$result = $this->facade->getCurrentPortfolioValueInGbpStocks(CurrencyEnum::CZK, $this->owner);

		$this->assertSame($summaryPrice, $result);
	}

	public function testGetCurrentPortfolioValueInEurStocks(): void
	{
		$positions = [];
		$summaryPrice = new SummaryPrice(CurrencyEnum::EUR);

		$this->stockPositionRepository->shouldReceive('findAllOpenedInCurrencyForAppAdmin')
			->with(CurrencyEnum::EUR, $this->owner)
			->once()
			->andReturn($positions);

		$this->summaryPriceService->shouldReceive('getSummaryPriceForPositions')
			->with(CurrencyEnum::CZK, $positions)
			->once()
			->andReturn($summaryPrice);

		$result = $this->facade->getCurrentPortfolioValueInEurStocks(CurrencyEnum::CZK, $this->owner);

		$this->assertSame($summaryPrice, $result);
	}

	public function testGetTotalInvestedAmountSummaryPrice(): void
	{
		$positions = [];
		$summaryPrice = new SummaryPrice(CurrencyEnum::CZK);

		$this->stockPositionRepository->shouldReceive('findAllOpenedForAppAdmin')
			->with($this->owner)
			->once()
			->andReturn($positions);

		$this->summaryPriceService->shouldReceive('getSummaryPriceForTotalInvestedAmountInBrokerCurrency')
			->with(CurrencyEnum::CZK, $positions)
			->once()
			->andReturn($summaryPrice);

		$result = $this->facade->getTotalInvestedAmountSummaryPrice(CurrencyEnum::CZK, $this->owner);

		$this->assertSame($summaryPrice, $result);
	}

	public function testGetStockAssetDetailDTONoPositions(): void
	{
		$stockAssetId = Uuid::uuid4();
		$stockAsset = UpdatedTestCase::createMockWithIgnoreMethods(StockAsset::class);

		$this->stockAssetRepository->shouldReceive('getById')
			->with($stockAssetId)
			->once()
			->andReturn($stockAsset);

		$this->stockPositionRepository->shouldReceive('findByAssetForAppAdmin')
			->with($stockAssetId, $this->owner, true)->once()->andReturn([]);

		$stockAsset->shouldReceive('getCurrency')
			->andReturn(CurrencyEnum::USD);

		$result = $this->facade->getStockAssetDetailDTO($stockAssetId, appAdmin: $this->owner);

		$this->assertInstanceOf(StockAssetDetailDTO::class, $result);
		$this->assertSame($stockAsset, $result->getStockAsset());
		$this->assertSame([], $result->getPositions());
		$this->assertSame(0, $result->getPiecesCount());
	}

	public function testIncludeToTotalValues(): void
	{
		$result = $this->facade->includeToTotalValues();

		$this->assertTrue($result);
	}

}
