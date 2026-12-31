<?php

declare(strict_types = 1);

namespace App\Test\Integration\Api;

use App\Admin\AppAdmin;
use App\Admin\CurrentAppAdminGetter;
use App\Asset\Price\AssetPriceEmbeddable;
use App\Crypto\Asset\CryptoAsset;
use App\Crypto\Position\Closed\CryptoClosedPosition;
use App\Crypto\Position\CryptoPosition;
use App\Crypto\Price\CryptoAssetPriceRecord;
use App\Currency\CurrencyConversion;
use App\Currency\CurrencyConversionRepository;
use App\Currency\CurrencyEnum;
use App\Currency\CurrencySourceEnum;
use App\Dashboard\DashboardValueGroupEnum;
use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalRepeatableEnum;
use App\Goal\PortfolioGoalTypeEnum;
use App\Home\Device\HomeDevice;
use App\Home\Device\HomeDeviceType;
use App\Home\Device\Record\HomeDeviceRecord;
use App\Home\Device\Record\HomeDeviceRecordRepository;
use App\Home\Device\Record\HomeDeviceRecordUnit;
use App\Home\Home;
use App\JobRequest\JobRequestFacade;
use App\JobRequest\JobRequestTypeEnum;
use App\Portu\Asset\PortuAsset;
use App\Portu\Position\PortuPosition;
use App\Portu\Price\PortuAssetPriceRecord;
use App\Statistic\Performance\PortfolioPerformanceCalculator;
use App\Statistic\PeriodStatistic\DTO\PortfolioPeriodStatisticAssetDTO;
use App\Statistic\PeriodStatistic\DTO\PortfolioPeriodStatisticAssetSectionDTO;
use App\Statistic\PeriodStatistic\DTO\PortfolioPeriodStatisticChartPointDTO;
use App\Statistic\PeriodStatistic\DTO\PortfolioPeriodStatisticChartSectionDTO;
use App\Statistic\PeriodStatistic\DTO\PortfolioPeriodStatisticDividendDTO;
use App\Statistic\PeriodStatistic\DTO\PortfolioPeriodStatisticDividendSectionDTO;
use App\Statistic\PeriodStatistic\DTO\PortfolioPeriodStatisticSummaryDTO;
use App\Statistic\PeriodStatistic\PortfolioPeriodStatistic;
use App\Statistic\PortfolioStatistic;
use App\Statistic\PortfolioStatisticControlTypeEnum;
use App\Statistic\PortfolioStatisticRecord;
use App\Statistic\PortolioStatisticType;
use App\Stock\AiAnalysis\InvestmentPlan\StockAiInvestmentPlan;
use App\Stock\AiAnalysis\InvestmentPlan\StockAiInvestmentPlanCalculator;
use App\Stock\AiAnalysis\StockAiAnalysisProcessingSourceEnum;
use App\Stock\AiAnalysis\StockAiAnalysisResultTypeEnum;
use App\Stock\AiAnalysis\StockAiAnalysisRun;
use App\Stock\AiAnalysis\StockAiAnalysisStockResult;
use App\Stock\Asset\StockAsset;
use App\Stock\Asset\StockAssetExchange;
use App\Stock\Asset\StockAssetRepository;
use App\Stock\Asset\Watchlist\StockAssetWatchlist;
use App\Stock\Broker\StockBrokerAccount;
use App\Stock\Broker\StockBrokerAccountTypeEnum;
use App\Stock\Broker\StockBrokerProviderEnum;
use App\Stock\Dividend\Forecast\StockAssetDividendForecast;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastRecord;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastRecordFacade;
use App\Stock\Dividend\Forecast\StockAssetDividendTrendEnum;
use App\Stock\Dividend\Record\StockAssetDividendRecord;
use App\Stock\Dividend\StockAssetDividend;
use App\Stock\Dividend\StockAssetDividendTypeEnum;
use App\Stock\Position\Closed\StockClosedPosition;
use App\Stock\Position\StockPosition;
use App\Stock\Price\StockAssetPriceDownloaderEnum;
use App\Stock\Price\StockAssetPriceRecord;
use App\Stock\Valuation\Data\StockValuationData;
use App\Stock\Valuation\StockValuationTypeEnum;
use App\UI\Filter\CurrencyFilter;
use App\UI\Icon\SvgIcon;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

class ApiDataIsolationTest extends ApiTestCase
{

	private EntityManagerInterface $em;

	/** @var list<AppAdmin> */
	private array $owners = [];

	/** @var list<string> */
	private array $tokens = [];

	/** @var list<StockPosition> */
	private array $positions = [];

	/** @var list<StockAssetDividendRecord> */
	private array $dividendRecords = [];

	/** @var list<HomeDevice> */
	private array $devices = [];

	private StockAsset $stock;

	private StockAssetDividend $dividend;

	protected function setUp(): void
	{
		parent::setUp();
		$this->replaceQueue(self::createStub(JobRequestFacade::class));

		$this->em = $this->getService(EntityManagerInterface::class);
		$now = $this->createDatetime();
		$suffix = bin2hex(random_bytes(5));
		$this->owners[] = $this->legacyApiAdmin;
		foreach (['other', 'empty'] as $name) {
			$username = 'api-isolation-' . $name . '-' . $suffix;
			$owner = new AppAdmin($username, $username, $username . '@example.test', 'unused', $now, false, false);
			$this->em->persist($owner);
			$this->owners[] = $owner;
		}

		$this->stock = new StockAsset(
			'API isolation ' . $suffix,
			StockAssetPriceDownloaderEnum::TWELVE_DATA,
			'API-' . $suffix,
			StockAssetExchange::NYSE,
			CurrencyEnum::CZK,
			$now,
			null,
			null,
			15.0,
			null,
			true,
			true,
			true,
			null,
		);
		$this->em->persist($this->stock);
		$price = new StockAssetPriceRecord(
			$now,
			CurrencyEnum::CZK,
			150,
			$this->stock,
			StockAssetPriceDownloaderEnum::TWELVE_DATA,
			$now,
		);
		$this->stock->setCurrentPrice($price, $now);
		$this->em->persist($price);
		$this->dividend = new StockAssetDividend(
			$this->stock,
			$now->deductDaysFromDatetime(2),
			$now,
			null,
			CurrencyEnum::CZK,
			2.0,
			$now,
		);
		$this->em->persist($this->dividend);
		foreach ([10, 20] as $index => $pieces) {
			$owner = $this->owners[$index];
			$position = new StockPosition(
				$owner,
				$this->stock,
				$pieces,
				100,
				$now->deductDaysFromDatetime(10),
				new AssetPriceEmbeddable($pieces * 100, CurrencyEnum::CZK),
				false,
				$now,
			);
			$this->positions[] = $position;
			$this->em->persist($position);
			$record = new StockAssetDividendRecord(
				$this->dividend,
				$pieces,
				$pieces * 2,
				CurrencyEnum::CZK,
				null,
				null,
				$now,
				$owner,
			);
			$this->dividendRecords[] = $record;
			$this->em->persist($record);
			$this->createAiResult($owner, ($index + 1) * 111, $now);

			$home = new Home($owner, 'API home ' . $index, $now);
			$device = new HomeDevice(
				$home,
				'api-device-' . $suffix . '-' . $index,
				'Sensor',
				HomeDeviceType::TEMPERATURE,
				$now,
			);
			$this->em->persist($home);
			$this->em->persist($device);
			$this->em->persist(
				new HomeDeviceRecord($device, $owner, null, 10.5 + $index, null, HomeDeviceRecordUnit::CELSIUS, $now),
			);
			$this->devices[] = $device;
		}

		$this->em->flush();
		foreach ($this->owners as $owner) {
			$this->tokens[] = $this->getUserOAuthAccessToken($owner, ['api:read', 'home:read', 'home:write']);
		}

		$this->em->clear();
		$rates = $this->createStub(CurrencyConversionRepository::class);
		$rates->method('getCurrentCurrencyPairConversion')->willReturnCallback(
			static fn (CurrencyEnum $from, CurrencyEnum $to): CurrencyConversion => new CurrencyConversion(
				$from,
				$to,
				1,
				CurrencySourceEnum::CNB,
				$now,
				$now,
			),
		);
		$rates->method('findCurrencyPairConversionForClosestDate')->willReturnCallback(
			static fn (CurrencyEnum $from, CurrencyEnum $to, ImmutableDateTime $date): CurrencyConversion => new CurrencyConversion(
				$from,
				$to,
				$date->format('Y-m-d') === '2023-01-03' ? 20 : 24,
				CurrencySourceEnum::CNB,
				$date,
				$now,
			),
		);
		foreach ($this->container->findByType(CurrencyConversionRepository::class) as $service) {
			$this->container->removeService($service);
			$this->container->addService($service, $rates);
		}
	}

	public function testStockDetailUsesOnlyTokenOwnersPositionsDividendsAndAi(): void
	{
		foreach ([0, 1, 2, 1, 0] as $index) {
			$data = $this->data($this->api('GET', '/stocks/' . $this->stock->getId(), $this->tokens[$index]));
			self::assertCount($index === 2 ? 0 : 1, $data['openPositions']);
			self::assertCount(1, $data['dividends']);
			$dividend = $data['dividends'][0];
			self::assertSame($this->dividend->getId()->toString(), $dividend['id']);
			if ($index === 2) {
				self::assertSame([], $dividend['records']);
				self::assertNull($dividend['paidAmount']);
				self::assertNull($data['aiAnalysisPrice']);
			} else {
				self::assertSame($this->positions[$index]->getId()->toString(), $data['openPositions'][0]['id']);
				self::assertSame(($index + 1) * 10, $data['openPositions'][0]['orderPiecesCount']);
				self::assertSame(
					[$this->dividendRecords[$index]->getId()->toString()],
					array_column($dividend['records'], 'id'),
				);
				self::assertEquals(['amount' => ($index + 1) * 20, 'currency' => 'CZK'], $dividend['paidAmount']);
				self::assertEquals(['price' => ($index + 1) * 111, 'currency' => 'CZK'], $data['aiAnalysisPrice']);
			}

			self::assertNull($this->getService(CurrentAppAdminGetter::class)->getAppAdminOrNull());
		}
	}

	public function testStockCatalogKeepsMarketDataSharedAndAiPricesPersonal(): void
	{
		$clientToken = $this->getOAuthAccessToken();
		foreach ([$this->tokens[0], $clientToken, $this->tokens[1], $this->tokens[2], $clientToken] as $index => $token) {
			$data = $this->data($this->api('GET', '/stocks', $token));
			$stocks = array_column($data, null, 'id');
			$stock = $stocks[$this->stock->getId()->toString()];
			self::assertSame(150.0, $stock['price']);
			self::assertArrayNotHasKey('openPositions', $stock);
			$expectedPrice = match ($index) {
				0 => ['price' => 111.0, 'currency' => 'CZK'],
				2 => ['price' => 222.0, 'currency' => 'CZK'],
				default => null,
			};
			self::assertSame($expectedPrice, $stock['aiAnalysisPrice']);
		}
	}

	public function testDashboardAndMeFollowTokenOwnerIncludingEmptyAccount(): void
	{
		foreach ([0, 1, 2, 1, 0] as $index) {
			$me = $this->data($this->api('GET', '/me', $this->tokens[$index]));
			self::assertSame($this->owners[$index]->getId()->toString(), $me['id']);
			$data = $this->data($this->api(
				'GET',
				'/dashboard/values?userId=' . $this->owners[1]->getId(),
				$this->tokens[$index],
			));
			$groups = array_column($data, null, 'name');
			$factor = $index === 2 ? 0 : $index + 1;
			self::assertSame(
				CurrencyFilter::format($factor * 1000, CurrencyEnum::CZK),
				$groups['total_values']['positions'][0]['value'],
			);
			self::assertSame(
				CurrencyFilter::format($factor * 1500, CurrencyEnum::CZK),
				$groups['total_values']['positions'][1]['value'],
			);
			self::assertCount($index === 2 ? 0 : 1, $groups['dividends']['tables'][0]['data']);
			if ($index !== 2) {
				self::assertSame(
					CurrencyFilter::format($factor * 17, CurrencyEnum::CZK, 0),
					$groups['dividends']['positions'][0]['value'],
				);
			}
		}
	}

	public function testClientOnlyTokenCannotAccessPersonalEndpointsEvenWithAllScopes(): void
	{
		$token = $this->getOAuthAccessToken(['api:read', 'home:read', 'home:write']);
		foreach (['/me', '/dashboard/values', '/stocks/' . $this->stock->getId(), '/home/device/records'] as $path) {
			$response = $this->api('GET', $path, $token);
			self::assertSame('access_denied', $this->data($response, 403)['error']);
		}

		$response = $this->api(
			'POST',
			'/home/device/record',
			$token,
			['internalId' => $this->devices[0]->getInternalId(), 'value' => 999],
		);
		self::assertSame('access_denied', $this->data($response, 403)['error']);
		self::assertSame(200, $this->api('GET', '/ping', $token)->getStatusCode());
	}

	public function testNumericDashboardAndDividendsFollowOwnerIncludingEmptyAccount(): void
	{
		$tokens = array_map(
			fn (AppAdmin $owner): string => $this->getUserOAuthAccessToken($owner, ['portfolio:read']),
			$this->owners,
		);
		foreach ([0, 1, 2, 1, 0] as $index) {
			$factor = $index === 2 ? 0 : $index + 1;
			$data = $this->data($this->api(
				'GET',
				'/dashboard/summary?userId=' . $this->owners[1]->getId(),
				$tokens[$index],
			));
			self::assertSame('CZK', $data['currency']);
			self::assertSame([
				'investedAmount' => $factor * 1000.0,
				'currentValue' => $factor * 1500.0,
				'profit' => $factor * 500.0,
				'profitPercent' => $factor === 0 ? 0.0 : 50.0,
			], $data['total']);
			self::assertSame($data['total'], $data['stocks']['amounts']);
			self::assertSame(0.0, $data['stocks']['closedPositionsProfitIncludingDividends']);
			self::assertSame(0.0, $data['crypto']['currentValue']);
			self::assertSame(0.0, $data['portu']['currentValue']);
			self::assertNull($data['performance']);
			self::assertNull($data['dividends']['remainingForecast']);
			self::assertCount($factor === 0 ? 0 : 1, $data['dividends']['byYear']);
			self::assertCount($factor === 0 ? 0 : 1, $data['stockMovers']['best']);
			self::assertCount($factor === 0 ? 0 : 1, $data['weeklyMovers']['best']);
			self::assertCount($factor === 0 ? 0 : 1, $data['monthlyMovers']['worst']);
			self::assertArrayHasKey('stocks', $data['priceDownloads']);
			if ($factor > 0) {
				self::assertSame($factor * 20.0, $data['dividends']['byYear'][0]['grossAmount']);
				self::assertSame($factor * 17.0, $data['dividends']['byYear'][0]['netAmount']);
				self::assertSame($this->stock->getId()->toString(), $data['stockMovers']['best'][0]['stock']['id']);
			}

			$dividends = $this->data($this->api('GET', '/portfolio/dividends', $tokens[$index]))['items'];
			self::assertCount($factor === 0 ? 0 : 1, $dividends);
			if ($factor > 0) {
				self::assertSame($this->dividendRecords[$index]->getId()->toString(), $dividends[0]['id']);
				self::assertSame($factor * 10, $dividends[0]['piecesHeldAtExDate']);
				self::assertSame($factor * 20.0, $dividends[0]['grossAmount']);
				self::assertSame($factor * 17.0, $dividends[0]['netAmount']);
				self::assertSame(2.0, $dividends[0]['dividend']['grossAmountPerShare']);
				self::assertArrayNotHasKey('records', $dividends[0]['dividend']);
			}

			$me = $this->data($this->api('GET', '/me', $tokens[$index]));
			self::assertSame($this->owners[$index]->getId()->toString(), $me['id']);
		}
	}

	public function testDashboardHistoryIncludesOnlyTheAuthenticatedOwnersBalances(): void
	{
		$now = $this->createDatetime();
		$owner = $this->em->find(AppAdmin::class, $this->owners[0]->getId());
		self::assertNotNull($owner);
		foreach (['2026-01-24' => 100, '2026-01-31' => 125] as $day => $value) {
			$date = new ImmutableDateTime($day);
			$record = new PortfolioStatisticRecord($owner, $date);
			$this->em->persist($record);
			foreach ([
				PortolioStatisticType::TOTAL_INVESTED_IN_CZK->value => 100,
				PortolioStatisticType::TOTAL_VALUE_IN_CZK->value => $value,
			] as $type => $balance) {
				$this->em->persist(new PortfolioStatistic(
					$record,
					$date,
					DashboardValueGroupEnum::TOTAL_VALUES,
					$type,
					(string) $balance,
					'blue',
					null,
					null,
					PortolioStatisticType::from($type),
					PortfolioStatisticControlTypeEnum::SIMPLE_VALUE,
					null,
				));
			}
		}

		$this->em->persist(new PortfolioPerformanceCalculator()->calculateMonth(
			$owner,
			new ImmutableDateTime('2025-12-31'),
			new ImmutableDateTime('2026-01-31'),
			100,
			100,
			100,
			125,
			0,
			0,
			0,
			$now,
		));
		$this->em->flush();

		$path = '/dashboard/history?userId=' . $owner->getId();
		$token = $this->getUserOAuthAccessToken($owner, ['portfolio:read']);
		$data = $this->data($this->api('GET', $path, $token));
		self::assertSame(['1T', 'Vše'], array_column($data['ranges'], 'label'));
		self::assertSame('2026-01-24', $data['ranges'][0]['points'][0]['date']);
		self::assertSame(25.0, $data['ranges'][0]['timeWeightedReturnPercent']);
		self::assertSame([
			'label' => 'Vše',
			'timeWeightedReturnPercent' => 25.0,
			'points' => [
				['date' => '2025-12-31', 'currentValue' => 100.0, 'investedAmount' => 100.0],
				['date' => '2026-01-31', 'currentValue' => 125.0, 'investedAmount' => 100.0],
			],
		], $data['ranges'][1]);
		self::assertSame([null, 1], array_column($data['periods'], 'month'));
		foreach ($data['periods'] as $period) {
			self::assertSame(2026, $period['year']);
			self::assertSame(125.0, $period['currentValue']);
			self::assertSame(100.0, $period['investedAmount']);
			self::assertSame(25.0, $period['profitIncludingIncome']);
			self::assertSame(25.0, $period['timeWeightedReturnPercent']);
		}

		$statistics = '/portfolio/statistics?userId=' . $owner->getId();
		$items = $this->data($this->api('GET', $statistics, $token))['items'];
		self::assertSame([null, 1], array_column($items, 'month'));
		foreach ($items as $item) {
			self::assertSame('2026-01-24', $item['from']);
			self::assertSame('2026-01-31', $item['to']);
			self::assertSame(100.0, $item['summary']['valueAtStart']);
			self::assertSame(125.0, $item['summary']['valueAtEnd']);
			self::assertSame(25.0, $item['summary']['totalProfit']);
			self::assertSame(25.0, $item['summary']['timeWeightedReturnPercent']);
			self::assertNull($item['summary']['annualizedTimeWeightedReturnPercent']);
		}

		$empty = $this->getUserOAuthAccessToken($this->owners[2], ['portfolio:read']);
		self::assertSame([], $this->data($this->api('GET', $statistics, $empty))['items']);
		self::assertSame([
			'yearReturnPercent' => null,
			'monthReturnPercent' => null,
			'ranges' => [],
			'periods' => [],
		], $this->data($this->api('GET', $path, $empty)));
	}

	public function testPeriodReportsAreReadOnlyPaginatedAndLimitedToTheTokenOwner(): void
	{
		$now = $this->createDatetime();
		$from = new ImmutableDateTime('2026-01-01');
		$to = new ImmutableDateTime('2026-01-31');
		$owner = $this->em->find(AppAdmin::class, $this->owners[0]->getId());
		self::assertNotNull($owner);
		$report = new PortfolioPeriodStatistic($owner, $from, $to, $now);
		$report->complete(
			new ImmutableDateTime('2026-01-03'),
			$to,
			new PortfolioPeriodStatisticSummaryDTO(
				100,
				110,
				10,
				120,
				133,
				13,
				10.83,
				3,
				5,
				0,
				8,
				2.5,
				null,
				null,
				null,
				['Partial report.'],
				true,
			),
			new PortfolioPeriodStatisticAssetSectionDTO([
				new PortfolioPeriodStatisticAssetDTO(
					'stock-id',
					'stock',
					'Test',
					'TST',
					'USD',
					null,
					null,
					null,
					null,
					null,
					null,
					133,
					10,
					0,
					null,
					0,
					null,
					['No price.'],
				),
			]),
			new PortfolioPeriodStatisticDividendSectionDTO(1, 0, 0, 0, [
				new PortfolioPeriodStatisticDividendDTO(
					'record-id',
					'stock-id',
					'Test',
					'TST',
					'2026-01-10',
					null,
					'regular',
					3,
					'USD',
					5,
					4,
					null,
					null,
				),
			], ['Partial report.'], true),
			new PortfolioPeriodStatisticChartSectionDTO(
				[
					new PortfolioPeriodStatisticChartPointDTO('2026-01-31', 133),
					new PortfolioPeriodStatisticChartPointDTO('2026-01-03', 120),
				],
				[
					new PortfolioPeriodStatisticChartPointDTO('2026-01-03', 100),
					new PortfolioPeriodStatisticChartPointDTO('2026-01-31', 110),
				],
				[],
			),
			$now,
		);
		$this->em->persist($report);
		$failed = new PortfolioPeriodStatistic($owner, $from, $to, $now->deductDaysFromDatetime(1));
		$failed->markFailed('Internal error detail', $now);
		$this->em->persist($failed);
		for ($i = 2; $i <= 10; $i++) {
			$this->em->persist(new PortfolioPeriodStatistic($owner, $from, $to, $now->deductDaysFromDatetime($i)));
		}

		$this->em->flush();
		$this->em->clear();
		$token = $this->getUserOAuthAccessToken($this->owners[0], ['portfolio:read']);
		$other = $this->getUserOAuthAccessToken($this->owners[1], ['portfolio:read']);
		$path = '/portfolio/period-reports';
		$detail = $path . '/' . $report->getId();
		$first = $this->data($this->api('GET', $path, $token));
		self::assertCount(10, $first['items']);
		self::assertTrue($first['hasMore']);
		self::assertSame('completed', $first['items'][0]['status']);
		self::assertSame('failed', $first['items'][1]['status']);
		self::assertStringNotContainsString('Internal error detail', Json::encode($first));
		$next = $this->data($this->api('GET', $path . '?page=2', $token));
		self::assertFalse($next['hasMore']);
		self::assertSame(['queued'], array_column($next['items'], 'status'));
		self::assertSame([], $this->data($this->api('GET', $path . '?userId=' . $owner->getId(), $other))['items']);
		self::assertSame('not_found', $this->data($this->api('GET', $detail, $other), 404)['error']);
		self::assertSame(
			'not_found',
			$this->data($this->api('GET', $path . '/' . $failed->getId(), $token), 404)['error'],
		);
		$result = $this->data($this->api('GET', $detail, $token));
		self::assertSame($first['items'][0], $result['report']);
		self::assertSame('2026-01-03', $result['from']);
		self::assertTrue($result['partial']);
		self::assertSame(['Partial report.'], $result['warnings']);
		self::assertSame(8.0, $result['summary']['totalProfit']);
		self::assertSame([100.0, 110.0], array_column($result['history'], 'investedAmount'));
		self::assertSame([120.0, 133.0], array_column($result['history'], 'currentValue'));
		self::assertNull($result['assets'][0]['contribution']);
		self::assertSame(['No price.'], $result['assets'][0]['warnings']);
		self::assertNull($result['dividends']['items'][0]['netAmountCzk']);
		self::assertSame(4.0, $result['dividends']['items'][0]['netAmount']);
	}

	public function testAnalysisHistoryFiltersBeforePagingAndKeepsResultsPrivate(): void
	{
		$now = $this->createDatetime();
		$owner = $this->em->find(AppAdmin::class, $this->owners[1]->getId());
		self::assertNotNull($owner);
		$run = $this->em->getRepository(StockAiAnalysisRun::class)->findOneBy(['appAdmin' => $owner]);
		self::assertNotNull($run);
		$run->setV2Response('Private response', [
			'portfolioEvaluation' => ['summary' => 'Portfolio overview', 'notes' => 'Private notes'],
			'marketOverview' => ['keyDrivers' => [['title' => 'Rates', 'impact' => 'Higher costs']]],
		], StockAiAnalysisProcessingSourceEnum::CODEX, $now);
		for ($i = 1; $i <= 10; $i++) {
			$this->em->persist(new StockAiAnalysisRun(
				$owner,
				'Private prompt',
				false,
				$i === 10,
				true,
				null,
				$now->deductDaysFromDatetime($i),
				inputSnapshot: ['data' => 'Private snapshot'],
			));
		}

		$this->em->flush();
		$this->em->clear();
		$token = $this->getUserOAuthAccessToken($this->owners[1], ['portfolio:read']);
		$other = $this->getUserOAuthAccessToken($this->owners[2], ['portfolio:read']);
		$path = '/portfolio/ai-analyses';
		$detail = $path . '/' . $run->getId();
		$page = $this->data($this->api('GET', $path, $token));
		self::assertCount(10, $page['items']);
		self::assertTrue($page['hasMore']);
		self::assertNull($page['items'][1]['processedAt']);
		$search = $path . '?search=' . rawurlencode($this->stock->getTicker());
		self::assertCount(1, $this->data($this->api('GET', $search, $token))['items']);
		self::assertSame([], $this->data($this->api('GET', $search, $other))['items']);
		self::assertSame('Portfolio overview', $page['items'][0]['summary']);
		$next = $this->data($this->api('GET', $path . '?page=2', $token));
		self::assertFalse($next['hasMore']);
		self::assertCount(1, $next['items']);
		self::assertNotContains($next['items'][0]['id'], array_column($page['items'], 'id'));
		self::assertSame($next['items'], $this->data($this->api('GET', $path . '?type=watchlist', $token))['items']);
		self::assertSame([], $this->data($this->api('GET', $path . '?userId=' . $owner->getId(), $other))['items']);
		self::assertSame('not_found', $this->data($this->api('GET', $detail, $other), 404)['error']);
		$this->data($this->api('GET', $path . '/' . $page['items'][1]['id'], $token), 404);
		$data = $this->data($this->api('GET', $detail, $token));
		self::assertSame($page['items'][0], $data['run']);
		self::assertSame('Codex', $data['run']['source']);
		self::assertSame(['Portfolio overview', 'Rates – Higher costs'], array_column($data['sections'], 'text'));
		self::assertCount(1, $data['companies']);
		self::assertSame($this->stock->getTicker(), $data['companies'][0]['ticker']);
		self::assertSame(222.0, $data['companies'][0]['analysis']['fairPrice']);
		self::assertSame(200.0, $data['companies'][0]['analysis']['low']);
		self::assertStringNotContainsString('Private', Json::encode([$page, $data]));
		self::assertStringNotContainsString('Unrequested field', Json::encode($data));
	}

	public function testInvestmentPlansExposeOnlyTheOwnersSavedResults(): void
	{
		$now = $this->createDatetime();
		$owner = $this->em->find(AppAdmin::class, $this->owners[0]->getId());
		self::assertNotNull($owner);
		$run = new StockAiAnalysisRun($owner, 'Private analysis', false, false, false, null, $now);
		$run->setV2Response('Private source', ['notes' => 'Private'], StockAiAnalysisProcessingSourceEnum::CODEX, $now);
		$this->em->persist($run);
		$snapshot = [
			'capital' => ['requestedAmountCzk' => 2500, 'currentPortfolioValueCzk' => 10000],
			'context' => 'Private instructions',
		];
		$create = static fn (int $days): StockAiInvestmentPlan => new StockAiInvestmentPlan(
			$run,
			new AssetPriceEmbeddable(100, CurrencyEnum::EUR),
			new AssetPriceEmbeddable(2500, CurrencyEnum::CZK),
			new AssetPriceEmbeddable(10000, CurrencyEnum::CZK),
			25,
			20,
			'Private prompt',
			$snapshot,
			$now->deductDaysFromDatetime($days),
		);
		$plan = $create(0);
		$result = [
			'analysisAsOf' => '2026-01-03T08:30:00+01:00',
			'decision' => [
				'deployment' => 'invest_part',
				'confidence' => 'medium',
				'summary' => 'Keep a reserve.',
				'deployAmountCzk' => 2000,
				'cashReserveCzk' => 500,
				'notes' => 'Private notes',
			],
			'allocations' => [[
				'source' => 'new',
				'stockAssetId' => null,
				'stockAssetName' => 'New company',
				'stockAssetTicker' => 'NEW',
				'currency' => 'EUR',
				'allocationAmountCzk' => 2000,
				'priceUsed' => 80,
				'estimatedWholeShares' => 1,
				'dataQuality' => ['status' => 'limited', 'issues' => ['Short history.']],
				'investmentThesis' => 'Stable margins.',
				'whyNow' => 'Lower price.',
				'dividendSafety' => [
					'status' => 'strong',
					'summary' => 'Stable dividends.',
					'dividendHistory' => 'Five years.',
					'debtAssessment' => 'Low leverage.',
					'sectorAppropriateCoverage' => 'Covered by cash flow.',
					'notes' => 'Private assessment',
				],
				'valuation' => ['assessment' => 'uncertain', 'summary' => 'No reliable range.'],
				'keyRisks' => ['Competition.'],
			]],
			'portfolioImpact' => [
				'summary' => 'New sector.',
				'diversificationAssessment' => 'improves',
				'concentrationRisksAfter' => [],
			],
			'keyRisks' => ['Currency risk.'],
			'alternatives' => [[
				'stockAssetName' => 'Other company',
				'stockAssetTicker' => 'ALT',
				'source' => 'watchlist',
				'reasonRejected' => 'Expensive.',
				'watchCondition' => 'Lower valuation.',
			]],
		];
		$plan->complete(
			'Private response',
			new StockAiInvestmentPlanCalculator()->enrichResponse($result, $snapshot),
			StockAiAnalysisProcessingSourceEnum::CODEX,
			$now,
		);
		$this->em->persist($plan);
		for ($i = 1; $i <= 10; $i++) {
			$this->em->persist($create($i));
		}

		$this->em->flush();
		$this->em->clear();
		$token = $this->getUserOAuthAccessToken($this->owners[0], ['portfolio:read']);
		$other = $this->getUserOAuthAccessToken($this->owners[1], ['portfolio:read']);
		$path = '/portfolio/investment-plans';
		$detail = $path . '/' . $plan->getId();
		$page = $this->data($this->api('GET', $path, $token));
		self::assertCount(10, $page['items']);
		self::assertTrue($page['hasMore']);
		self::assertSame(['NEW'], $page['items'][0]['tickers']);
		self::assertSame('invest_part', $page['items'][0]['deployment']);
		self::assertNull($page['items'][1]['deployment']);
		self::assertNull($page['items'][1]['processedAt']);
		$next = $this->data($this->api('GET', $path . '?page=2', $token));
		self::assertFalse($next['hasMore']);
		self::assertCount(1, $next['items']);
		self::assertNotContains($next['items'][0]['id'], array_column($page['items'], 'id'));
		self::assertSame([], $this->data($this->api('GET', $path . '?userId=' . $owner->getId(), $other))['items']);
		self::assertSame('not_found', $this->data($this->api('GET', $detail, $other), 404)['error']);
		$this->data($this->api('GET', $path . '/' . $page['items'][1]['id'], $token), 404);
		$data = $this->data($this->api('GET', $detail, $token));
		self::assertSame($page['items'][0], $data['plan']);
		self::assertSame(['amount' => 100.0, 'currency' => 'EUR'], $data['plan']['requestedAmount']);
		self::assertSame(2500.0, $data['plan']['budgetCzk']);
		self::assertSame($data['plan']['processedAt'], $data['referenceAnalysisProcessedAt']);
		self::assertSame(20.0, $data['requestedAmountToProjectedPortfolioPercent']);
		self::assertSame(12000.0, $data['projectedStockPortfolioValueCzk']);
		self::assertSame(80.0, $data['decision']['deployedPercentOfBudget']);
		self::assertSame(16.67, $data['allocations'][0]['projectedPortfolioPercent']);
		self::assertNull($data['allocations'][0]['stockAssetId']);
		self::assertNull($data['allocations'][0]['valuation']['fairValueBase']);
		self::assertSame($result['alternatives'], $data['alternatives']);
		self::assertStringNotContainsString('Private', Json::encode([$page, $data]));
	}

	public function testWatchlistMatchesOnlyActiveQuotesInTheTargetCurrencyAndFollowsOwner(): void
	{
		$now = $this->createDatetime();
		$ticker = $this->stock->getTicker();
		foreach ([CurrencyEnum::CZK, CurrencyEnum::EUR] as $index => $currency) {
			$owner = $this->em->find(AppAdmin::class, $this->owners[$index]->getId());
			self::assertNotNull($owner);
			$this->em->persist(new StockAssetWatchlist(
				$owner,
				'Personal ' . $index,
				'NYSE:' . $ticker,
				100 + $index,
				$currency,
				$now,
			));
		}

		$this->em->flush();
		foreach ($this->owners as $index => $owner) {
			$token = $this->getUserOAuthAccessToken($owner, ['portfolio:read']);
			$data = $this->data($this->api('GET', '/portfolio/watchlist?userId=' . $this->owners[0]->getId(), $token));
			self::assertContains($ticker, array_column(array_column($data['catalog'], 'stock'), 'ticker'));
			if ($index === 2) {
				self::assertSame([], $data['items']);
				continue;
			}

			self::assertCount(1, $data['items']);
			$item = $data['items'][0];
			self::assertSame('Personal ' . $index, $item['name']);
			self::assertEquals(100 + $index, $item['target']);
			self::assertEquals($index === 0 ? [150] : [], array_column($item['quotes'], 'price'));
		}
	}

	public function testWatchlistWritesValidateTargetsAndKeepChangesPersonal(): void
	{
		$path = '/portfolio/watchlist';
		$owner = $this->getUserOAuthAccessToken($this->owners[0], ['portfolio:write', 'portfolio:read']);
		$other = $this->getUserOAuthAccessToken($this->owners[1], ['portfolio:write']);
		$read = $this->getUserOAuthAccessToken($this->owners[0], ['portfolio:read']);
		$body = ['name' => ' Example ', 'ticker' => ' abc ', 'target' => 12.34, 'currency' => 'USD'];
		$this->data($this->api('POST', $path, $read, $body), 403);
		$this->data($this->api('POST', $path, $this->getOAuthAccessToken(['portfolio:write']), $body), 403);
		foreach (['name' => ' ', 'ticker' => ' ', 'target' => 0, 'currency' => null, 'userId' => 'other'] as $key => $value) {
			$this->data($this->api('POST', $path, $owner, [$key => $value] + $body), 400);
		}

		$id = $this->data($this->api('POST', $path, $owner, $body))['id'];
		self::assertIsString($id);
		$this->data($this->api('POST', $path, $owner, ['ticker' => 'ABC'] + $body), 409);
		$this->data($this->api('POST', $path, $other, $body));
		$item = self::section($this->data($this->api('GET', $path, $owner)), 'items', 0);
		self::assertSame('Example', $item['name']);
		self::assertSame('ABC', $item['ticker']);
		self::assertSame(12.34, $item['target']);
		$entry = $path . '/' . $id;
		$update = ['name' => 'Updated', 'ticker' => 'XYZ', 'target' => null, 'currency' => null];
		$this->data($this->api('PUT', $entry, $other, $update), 404);
		$this->data($this->api('DELETE', $entry, $other), 404);
		$this->data($this->api('PUT', $entry, $owner, $update));
		$item = self::section($this->data($this->api('GET', $path, $owner)), 'items', 0);
		self::assertSame('XYZ', $item['ticker']);
		self::assertNull($item['target']);
		self::assertNull($item['currency']);
		$this->data($this->api('DELETE', $entry, $owner));
		self::assertSame([], $this->data($this->api('GET', $path, $owner))['items']);
		$this->data($this->api('DELETE', $entry, $owner), 404);
	}

	public function testResearchAndValuationsUseOnlyTheTokenOwnersPositionsAndAnalysis(): void
	{
		$id = $this->stock->getId()->toString();
		$stock = $this->em->find(StockAsset::class, $id);
		self::assertNotNull($stock);
		$now = $this->createDatetime();
		foreach ([
			[StockValuationTypeEnum::ANALYST_PRICE_TARGET_AVERAGE, 8.0, CurrencyEnum::EUR],
			[StockValuationTypeEnum::RETURN_ON_EQUITY, 12.5, CurrencyEnum::CZK],
		] as [$type, $value, $currency]) {
			$this->em->persist(new StockValuationData(
				$stock,
				$type,
				$type->getTypeGroup(),
				$type->getTypeValueType(),
				$now,
				(string) $value,
				$value,
				$currency,
				$now,
			));
		}

		$this->em->persist(new StockAssetPriceRecord(
			$now->deductDaysFromDatetime(7),
			CurrencyEnum::EUR,
			6.5,
			$stock,
			StockAssetPriceDownloaderEnum::TWELVE_DATA,
			$now,
		));
		$this->em->flush();
		$path = '/portfolio/stocks/' . $id . '/research?userId=' . $this->owners[0]->getId();
		$token = $this->getUserOAuthAccessToken($this->owners[0], ['portfolio:read']);
		$matrix = $this->data($this->api('GET', '/portfolio/valuations/fundamentals', $token));
		self::assertCount(7, array_column(self::section($matrix, 'columns'), null, 'group'));
		$company = array_find(
			self::section($matrix, 'companies'),
			static fn (mixed $row): bool => self::section($row, 'stock')['id'] === $id,
		);
		self::assertNotNull($company);
		$values = array_column(self::section($company, 'values'), null, 'key');
		self::assertSame(12.5, self::section($values, StockValuationTypeEnum::RETURN_ON_EQUITY->value)['number']);
		self::assertEquals(
			8,
			self::section($values, StockValuationTypeEnum::ANALYST_PRICE_TARGET_AVERAGE->value)['amountCzk'],
		);
		foreach ([111, 222, null] as $index => $price) {
			$token = $this->getUserOAuthAccessToken($this->owners[$index], ['portfolio:read']);
			$data = $this->data($this->api('GET', $path, $token));
			self::assertSame([10, 20, 0][$index], $data['pieces']);
			self::assertSame($data['pieces'], array_sum(array_column($data['purchases'], 'pieces')));
			if ($index === 2) {
				self::assertEquals(0, $data['netDividends']);
			}

			self::assertEquals([150], array_column($data['history'], 'price'));
			self::assertEquals([2], array_column($data['dividends'], 'grossAmountPerShare'));
			$roe = array_find($data['models'], static fn (array $model): bool => $model['value'] === 12.5);
			self::assertNotNull($roe);
			self::assertSame('diagnostic', $roe['purpose']);
			self::assertSame('%', $roe['unit']);
			self::assertNull($roe['price']);
			self::assertSame('EUR', $data['valuation']['analysts']['currency']);
			self::assertStringContainsString('EUR', implode(' ', $data['valuationNotes']));
			self::assertCount($price === null ? 0 : 1, $data['analyses']);
			if ($price !== null) {
				self::assertEquals($price, $data['analyses'][0]['fairPrice']);
				self::assertSame('Analysis ' . $price, $data['analyses'][0]['sections'][0]['text']);
				self::assertStringNotContainsString('Synthetic API isolation analysis', Json::encode($data));
				if ($index === 1) {
					self::assertEquals(200, $data['analyses'][0]['low']);
					self::assertSame('Rizika', $data['analyses'][0]['sections'][1]['label']);
					self::assertSame('Risk – Rationale', $data['analyses'][0]['sections'][1]['text']);
					self::assertStringNotContainsString('Unrequested field', Json::encode($data));
				}
			}

			self::assertEquals($price, $data['valuation']['ai']['price'] ?? null);
			self::assertEquals($price, $data['valuation']['fairPrice']);
			$list = $this->data($this->api('GET', '/portfolio/valuations', $token));
			self::assertContains($data['valuation'], $list['items']);
		}

		$token = $this->getUserOAuthAccessToken($this->owners[0], ['portfolio:read']);
		$this->data($this->api('GET', '/portfolio/stocks/not-an-id/research', $token), 400);
		$this->data($this->api('GET', '/portfolio/stocks/' . $this->owners[0]->getId() . '/research', $token), 404);
	}

	public function testDashboardScopesDoNotImplyEachOtherOrLegacyApiRead(): void
	{
		$market = $this->getOAuthAccessToken(['market:read']);
		$portfolio = $this->getUserOAuthAccessToken($this->owners[0], ['portfolio:read']);
		$clientOnly = $this->getOAuthAccessToken(['portfolio:read', 'market:read']);
		$personal = [
			'/dashboard/summary',
			'/dashboard/history',
			'/portfolio/statistics',
			'/portfolio/period-reports',
			'/portfolio/period-reports/' . $this->stock->getId(),
			'/portfolio/ai-analyses',
			'/portfolio/ai-analyses/' . $this->stock->getId(),
			'/portfolio/investment-plans',
			'/portfolio/investment-plans/' . $this->stock->getId(),
			'/portfolio/dividends',
			'/portfolio/dividends/calendar',
			'/portfolio/goals',
			'/portfolio/goals/overview',
			'/portfolio/crypto',
			'/portfolio/crypto/closed',
			'/portfolio/portu',
			'/portfolio/stocks',
			'/portfolio/stocks/closed',
			'/portfolio/valuations',
			'/portfolio/watchlist',
			'/portfolio/stocks/' . $this->stock->getId() . '/research',
		];
		foreach ($personal as $path) {
			self::assertSame('insufficient_scope', $this->data($this->api('GET', $path, $market), 403)['error']);
			self::assertSame(
				'insufficient_scope',
				$this->data($this->api('GET', $path, $this->tokens[0]), 403)['error'],
			);
			self::assertSame('access_denied', $this->data($this->api('GET', $path, $clientOnly), 403)['error']);
		}

		self::assertSame('access_denied', $this->data($this->api('GET', '/me', $clientOnly), 403)['error']);
		foreach (['/exchange-rates', '/stock-dividends'] as $path) {
			self::assertSame('insufficient_scope', $this->data($this->api('GET', $path, $portfolio), 403)['error']);
			self::assertSame(
				'insufficient_scope',
				$this->data($this->api('GET', $path, $this->tokens[0]), 403)['error'],
			);
			$user = $this->getUserOAuthAccessToken($this->owners[2], ['market:read']);
			self::assertSame(
				$this->data($this->api('GET', $path, $market)),
				$this->data($this->api('GET', $path, $user)),
			);
		}

		self::assertSame('insufficient_scope', $this->data($this->api('GET', '/stocks', $portfolio), 403)['error']);
		$paths = [...$personal, '/exchange-rates', '/stock-dividends'];
		foreach ($paths as $path) {
			$request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1' . $path);
			self::assertSame(401, $this->app->handle($request)->getStatusCode());
			self::assertSame(
				401,
				$this->app->handle($request->withHeader('X-Api-Key', 'test-api-key'))->getStatusCode(),
			);
		}
	}

	public function testStockHoldingsSeparateTheOwnersOpenAndClosedPositions(): void
	{
		$stock = $this->getService(StockAssetRepository::class)->getById($this->stock->getId());
		$now = $this->createDatetime();
		$sales = [];
		foreach ([0, 2] as $index) {
			$owner = $this->em->find(AppAdmin::class, $this->owners[$index]->getId());
			self::assertNotNull($owner);
			$position = new StockPosition(
				$owner,
				$stock,
				1000,
				1,
				$now,
				new AssetPriceEmbeddable(1000, CurrencyEnum::CZK),
				false,
				$now,
			);
			$closed = new StockClosedPosition(
				$position,
				2,
				$now,
				false,
				new AssetPriceEmbeddable(2000, CurrencyEnum::CZK),
				$now,
			);
			$position->closePosition($closed);
			$sales[$index] = $closed->getId()->toString();
			$this->em->persist($position);
			$this->em->persist($closed);
		}

		$this->em->flush();
		$tokens = array_map(
			fn (AppAdmin $owner): string => $this->getUserOAuthAccessToken($owner, ['portfolio:read']),
			$this->owners,
		);
		foreach ([0, 1, 2, 1, 0] as $index) {
			$response = $this->api('GET', '/portfolio/stocks?userId=' . $this->owners[1]->getId(), $tokens[$index]);
			self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
			$data = $this->data($response);
			$factor = $index === 2 ? 0 : $index + 1;
			self::assertSame('CZK', $data['currency']);
			self::assertSame($factor * 1000.0, $data['total']['investedAmount']);
			self::assertSame($factor * 1500.0, $data['total']['currentValue']);
			self::assertSame($factor * 500.0, $data['total']['profit']);
			self::assertCount($factor === 0 ? 0 : 1, $data['items']);
			if ($factor > 0) {
				$item = $data['items'][0];
				self::assertSame($stock->getId()->toString(), $item['stock']['id']);
				self::assertSame($factor * 10, $item['pieces']);
				self::assertSame(100.0, $item['portfolioSharePercent']);
				self::assertSame(150.0, $item['stock']['currentPrice']);
				self::assertSame(2.0, $item['dividends']['grossPerShare']);
				self::assertSame(2.0, $item['dividends']['yieldOnCostPercent']);
				self::assertEqualsWithDelta(2 / 150 * 100, $item['dividends']['yieldOnPricePercent'], 0.000001);
				self::assertSame(
					[$this->positions[$index]->getId()->toString()],
					array_column($item['positions'], 'id'),
				);
				self::assertSame($item['amounts'], $item['positions'][0]['amounts']);
				self::assertSame($data['total'], $item['brokerAmounts']);
			}

			$path = '/portfolio/stocks/closed?userId=' . $this->owners[0]->getId();
			$response = $this->api('GET', $path, $tokens[$index]);
			self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
			$all = $this->data($response);
			self::assertNull($all['year']);
			self::assertSame('closing', $all['rates']);
			if ($index === 1) {
				self::assertSame([], $all['items']);
				self::assertSame([], $all['yearlyGains']);
				self::assertNull($all['totals']['returnPercent']);
			} else {
				self::assertCount(1, $all['items']);
				self::assertSame([$sales[$index]], array_column($all['items'][0]['sales'], 'id'));
				self::assertSame(1000.0, $all['totals']['gain']);
				self::assertSame($index === 0 ? 1017.0 : 1000.0, $all['totals']['result']);
				self::assertSame($all['totals'], $all['items'][0]['totals']);
				self::assertSame([['year' => $now->getYear(), 'gain' => 1000.0]], $all['yearlyGains']);
				$year = $this->data($this->api(
					'GET',
					$path . '&year=' . $now->getYear() . '&rates=historical',
					$tokens[$index],
				));
				self::assertSame('historical', $year['rates']);
				self::assertSame($index === 0 ? 17.0 : 0.0, $year['totals']['dividends']);
				self::assertSame(1000.0, $year['totals']['result']);
				self::assertSame(100.0, $year['totals']['returnPercent']);
				$other = $this->data($this->api('GET', $path . '&year=1990', $tokens[$index]));
				self::assertSame([], $other['items']);
				self::assertSame($all['yearlyGains'], $other['yearlyGains']);
			}

			self::assertNull($this->getService(CurrentAppAdminGetter::class)->getAppAdminOrNull());
		}
	}

	public function testDividendCalendarUsesTheOwnersRecordsAndSelectedDate(): void
	{
		$stock = $this->getService(StockAssetRepository::class)->getById($this->stock->getId());
		$owner = $this->em->find(AppAdmin::class, $this->owners[0]->getId());
		self::assertNotNull($owner);
		$now = $this->createDatetime();
		foreach (['2020-12-20' => '2021-01-05', '2021-02-01' => null] as $ex => $payment) {
			$event = new StockAssetDividend(
				$stock,
				$this->createDatetime($ex),
				$payment !== null ? $this->createDatetime($payment) : null,
				null,
				CurrencyEnum::CZK,
				10.0,
				$now,
				StockAssetDividendTypeEnum::SPECIAL,
			);
			$this->em->persist($event);
			$this->em->persist(
				new StockAssetDividendRecord($event, 10, 100, CurrencyEnum::CZK, null, null, $now, $owner),
			);
		}

		$this->em->flush();
		$path = '/portfolio/dividends/calendar?userId=' . $owner->getId();
		foreach ($this->owners as $index => $user) {
			$token = $this->getUserOAuthAccessToken($user, ['portfolio:read']);
			$response = $this->api('GET', $path . '&basis=paymentDate', $token);
			self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
			$data = $this->data($response);
			self::assertCount(12, $data['months']);
			self::assertSame($now->getYear(), $data['year']);
			self::assertSame([17.0, 34.0, 0.0][$index], $data['paid']);
			self::assertFalse($data['hasForecast']);
			self::assertSame(
				$index === 2 ? [] : [$this->dividendRecords[$index]->getId()->toString()],
				array_column($data['records'], 'id'),
			);
			$payments = $this->data($this->api('GET', $path . '&year=2021&basis=paymentDate', $token));
			if ($index !== 0) {
				self::assertSame([], $payments['records']);
				self::assertSame(0.0, $payments['paid']);
				continue;
			}

			self::assertSame(1, $payments['unknownDate']);
			self::assertCount(2, $payments['records']);
			self::assertSame(85.0, $payments['months'][0]['paid']);
			self::assertSame('2021-01-05', $payments['months'][0]['items'][0]['date']);
			self::assertSame([], $payments['months'][1]['items']);
			self::assertSame(85.0, $payments['paid']);
			$exDates = $this->data($this->api('GET', $path . '&year=2021', $token));
			self::assertSame('exDate', $exDates['basis']);
			self::assertSame(0, $exDates['unknownDate']);
			self::assertSame(85.0, $exDates['previous']);
			self::assertSame(0.0, $exDates['growthPercent']);
			self::assertSame('2021-02-01', $exDates['months'][1]['items'][0]['date']);
			self::assertCount(1, $exDates['records']);
		}
	}

	public function testCalendarIncludesOnlyTheOwnersFinishedDefaultForecast(): void
	{
		$ids = [];
		$now = $this->createDatetime();
		$year = $now->getYear() + 1;
		$stock = $this->getService(StockAssetRepository::class)->getById($this->stock->getId());
		foreach ($this->owners as $index => $user) {
			$owner = $this->em->find(AppAdmin::class, $user->getId());
			self::assertNotNull($owner);
			$forecast = new StockAssetDividendForecast($year, StockAssetDividendTrendEnum::NEUTRAL, $now, $owner);
			$ids[] = $forecast->getId()->toString();
			if ($index !== 1) {
				$forecast->recalculated($now);
			}

			if ($index !== 2) {
				$forecast->defaultForYear();
			}

			$this->em->persist($forecast);
			$this->em->persist(new StockAssetDividendForecastRecord(
				$forecast,
				$stock,
				CurrencyEnum::CZK,
				[3, 9],
				[],
				0,
				0,
				10,
				17,
				20,
				17,
				20,
				17,
				20,
				null,
				null,
				null,
				null,
				$now,
			));
		}

		$this->em->flush();
		$this->em->clear();
		foreach ($this->owners as $index => $user) {
			$token = $this->getUserOAuthAccessToken($user, ['portfolio:read']);
			$data = $this->data($this->api('GET', '/portfolio/dividends/calendar?year=' . $year, $token));
			$path = '/portfolio/dividends/forecasts';
			$scenarios = $this->data($this->api('GET', $path, $token));
			self::assertSame([$ids[$index]], array_column(self::section($scenarios, 'items'), 'id'));
			$detail = $this->data($this->api('GET', $path . '/' . $ids[$index], $token));
			self::assertSame($index !== 2, self::section($detail, 'scenario')['isDefault']);
			self::assertEquals(170, self::section($detail, 'totalCzk', 'annual')['net']);
			self::assertEquals(200, self::section($detail, 'records', 0, 'totals', 'annual')['gross']);
			self::assertCount(12, self::section($detail, 'months'));
			self::assertEquals(85, self::section($detail, 'months', 2, 'items', 0, 'amount')['net']);
			$this->data($this->api('GET', $path . '/' . $ids[($index + 1) % 3], $token), 404);
			self::assertSame($index === 0, $data['hasForecast']);
			self::assertSame([], $data['records']);
			self::assertSame(0.0, $data['paid']);
			self::assertSame($index === 0 ? 170.0 : 0.0, $data['expected']);
			if ($index === 0) {
				foreach ([2, 8] as $month) {
					self::assertSame([[
						'name' => $stock->getName(),
						'date' => null,
						'amount' => 85.0,
						'expected' => true,
					]], $data['months'][$month]['items']);
				}
			}
		}
	}

	public function testForecastWritesQueueOnlyOwnedScenariosAndMatchRecordsToTheirScenario(): void
	{
		$jobs = [];
		$queue = $this->createStub(JobRequestFacade::class);
		$queue->method('addToQueue')->willReturnCallback(
			static function (JobRequestTypeEnum $type, array $data) use (&$jobs): void {
				$jobs[] = [$type, $data];
			},
		);
		$this->replaceQueue($queue);

		$owner = $this->getUserOAuthAccessToken($this->owners[0], ['portfolio:write', 'portfolio:read']);
		$other = $this->getUserOAuthAccessToken($this->owners[1], ['portfolio:write']);
		$read = $this->getUserOAuthAccessToken($this->owners[0], ['portfolio:read']);
		$path = '/portfolio/dividends/forecasts';
		$year = $this->dividend->getExDate()->getYear();
		$body = ['year' => $year, 'trendCode' => 'neutral'];
		$this->data($this->api('POST', $path, $read, $body), 403);
		$this->data($this->api('POST', $path, $owner, ['year' => $year + 3] + $body), 400);
		$this->data($this->api('POST', $path, $owner, ['trendCode' => 'other'] + $body), 400);
		$created = $this->data($this->api('POST', $path, $owner, $body));
		self::assertTrue($created['queued']);
		$id = $created['id'];
		self::assertIsString($id);
		$scenario = $path . '/' . $id;
		$second = $this->data($this->api('POST', $path, $owner, ['trendCode' => 'pessimistic_30'] + $body))['id'];
		self::assertIsString($second);
		$this->data($this->api('POST', $scenario . '/recalculate', $other), 404);
		$this->data($this->api('POST', $scenario . '/default', $other), 404);
		$this->data($this->api('PUT', $scenario, $other, $body), 404);
		$this->data($this->api('PUT', $scenario, $owner, ['year' => $year + 1] + $body), 400);
		$this->data($this->api('PUT', $scenario, $owner, ['trendCode' => 'optimistic_15'] + $body));
		$this->data($this->api('POST', $scenario . '/default', $owner));
		$this->data($this->api('POST', $scenario . '/recalculate', $owner));
		$this->getService(StockAssetDividendForecastRecordFacade::class)->recalculate(Uuid::fromString($id));
		$this->em->clear();
		$detail = $this->data($this->api('GET', $scenario, $owner));
		self::assertTrue(self::section($detail, 'scenario')['isDefault']);
		self::assertSame('optimistic_15', self::section($detail, 'scenario')['trendCode']);
		$recordId = self::section($detail, 'records', 0)['recordId'];
		self::assertIsString($recordId);
		$suffix = '/estimates/' . $recordId;
		$estimate = ['customNet' => null, 'customGross' => 10, 'special' => 0, 'specialGross' => 0];
		$this->data($this->api('PUT', $scenario . $suffix, $other, $estimate), 404);
		$this->data($this->api('PUT', $path . '/' . $second . $suffix, $owner, $estimate), 404);
		$this->data($this->api('PUT', $scenario . $suffix, $owner, ['special' => -1] + $estimate), 400);
		$this->data($this->api('PUT', $scenario . $suffix, $owner, $estimate));
		$detail = $this->data($this->api('GET', $scenario, $owner));
		self::assertSame('pending', self::section($detail, 'scenario')['state']);
		self::assertSame(8.5, self::section($detail, 'records', 0)['customNet']);
		self::assertEquals(0, self::section($detail, 'records', 0)['specialGross']);
		$this->data($this->api('PUT', $scenario . $suffix, $owner, array_fill_keys(array_keys($estimate), null)));
		$detail = $this->data($this->api('GET', $scenario, $owner));
		self::assertNull(self::section($detail, 'records', 0)['customGross']);
		$this->data($this->api('POST', '/portfolio/dividends/recalculate', $owner));
		$single = JobRequestTypeEnum::STOCK_ASSET_DIVIDEND_FORECAST_RECALCULATE;
		self::assertSame([
			[$single, ['id' => $id]],
			[$single, ['id' => $second]],
			[$single, ['id' => $id]],
			[$single, ['id' => $id]],
			[$single, ['id' => $id]],
			[$single, ['id' => $id]],
			[JobRequestTypeEnum::STOCK_ASSET_DIVIDEND_FORECAST_RECALCULATE_ALL, [
				'appAdminId' => $this->owners[0]->getId()->toString(),
			]],
		], $jobs);
	}

	public function testForecastCreationKeepsTheSavedIdWhenDispatchFails(): void
	{
		$queue = $this->createStub(JobRequestFacade::class);
		$queue->method('addToQueue')->willThrowException(new RuntimeException('Queue unavailable.'));
		$this->replaceQueue($queue);

		$owner = $this->getUserOAuthAccessToken($this->owners[0], ['portfolio:write', 'portfolio:read']);
		$path = '/portfolio/dividends/forecasts';
		$result = $this->data($this->api('POST', $path, $owner, ['year' => 2025, 'trendCode' => 'neutral']));
		self::assertFalse($result['queued']);
		$scenario = self::section($this->data($this->api('GET', $path, $owner)), 'items', 0);
		self::assertSame($result['id'], $scenario['id']);
		self::assertNull($scenario['calculatedAt']);
	}

	public function testPortfolioReportQueryValidation(): void
	{
		$token = $this->getUserOAuthAccessToken($this->owners[0], ['portfolio:read']);
		foreach ([
			'/portfolio/dividends/calendar?year=9999',
			'/portfolio/dividends/calendar?basis=other',
			'/portfolio/dividends/calendar?year=2023.5',
			'/portfolio/stocks/closed?year=1899',
			'/portfolio/stocks/closed?year[]=2024',
			'/portfolio/stocks/closed?rates=other',
			'/portfolio/crypto/closed?rates=unknown',
			'/portfolio/goals/overview?year=1899',
			'/portfolio/goals/overview?year=2199',
			'/portfolio/period-reports?page=0',
			'/portfolio/period-reports?page=1.5',
			'/portfolio/period-reports/invalid',
			'/portfolio/ai-analyses?page=0',
			'/portfolio/ai-analyses?type=other',
			'/portfolio/ai-analyses/invalid',
			'/portfolio/investment-plans?page=0',
			'/portfolio/investment-plans?page=1.5',
			'/portfolio/investment-plans/invalid',
		] as $path) {
			self::assertSame('invalid_request', $this->data($this->api('GET', $path, $token), 400)['error']);
		}
	}

	public function testCryptoUsesFractionalUnitsAndSeparatesPurchasesAndSalesByOwner(): void
	{
		$now = $this->createDatetime();
		$asset = new CryptoAsset('Synthetic coin', 'TST', SvgIcon::CRYPTO_BITCOIN, $now);
		$this->em->persist($asset);
		$price = new CryptoAssetPriceRecord($now, CurrencyEnum::USD, 200, $asset, $now);
		$this->em->persist($price);
		$asset->setCurrentPrice($price, $now);
		foreach ([0, 1] as $index) {
			$owner = $this->em->find(AppAdmin::class, $this->owners[$index]->getId());
			self::assertNotNull($owner);
			$this->em->persist(new CryptoPosition(
				$owner,
				$asset,
				0.125 * ($index + 1),
				100,
				$now,
				new AssetPriceEmbeddable(17 + $index, CurrencyEnum::CZK),
				true,
				$now,
			));
			$position = new CryptoPosition(
				$owner,
				$asset,
				0.1,
				100,
				$this->createDatetime('2023-01-03'),
				new AssetPriceEmbeddable(10, CurrencyEnum::USD),
				false,
				$now,
			);
			$closed = new CryptoClosedPosition(
				$position,
				120,
				$this->createDatetime('2023-02-03'),
				true,
				new AssetPriceEmbeddable(12 + $index, CurrencyEnum::USD),
				$now,
			);
			$position->closePosition($closed);
			$this->em->persist($position);
			$this->em->persist($closed);
		}

		$this->em->flush();
		$this->em->clear();
		foreach ($this->owners as $index => $user) {
			$token = $this->getUserOAuthAccessToken($user, ['portfolio:read']);
			$open = $this->data($this->api('GET', '/portfolio/crypto?userId=' . $this->owners[0]->getId(), $token));
			$closed = $this->data($this->api('GET', '/portfolio/crypto/closed', $token));
			if ($index === 2) {
				self::assertSame([], $open['items']);
				self::assertSame([], $closed['items']);
				self::assertEquals(0, $open['total']['currentValue']);
				continue;
			}

			self::assertCount(1, $open['items']);
			$item = $open['items'][0];
			self::assertSame(0.125 * ($index + 1), $item['pieces']);
			self::assertCount(1, $item['positions']);
			self::assertEquals([200], array_column($item['history'], 'price'));
			self::assertEquals(25 * ($index + 1), $open['total']['currentValue']);
			self::assertEquals(17 + $index, $open['total']['investedAmount']);
			self::assertEquals(12.5 * ($index + 1), $item['amounts']['investedAmount']);
			self::assertCount(1, $closed['items']);
			self::assertEquals(48 + 24 * $index, $closed['total']['profit']);
			$history = $this->data($this->api('GET', '/portfolio/crypto/closed?rates=historical', $token));
			self::assertEquals(88 + 24 * $index, $history['items'][0]['amountsCzk']['profit']);
		}
	}

	public function testAnnouncementsFilterAllDatesBeforePagingAndKeepHoldingsPrivate(): void
	{
		$stock = $this->getService(StockAssetRepository::class)->getById($this->stock->getId());
		$now = $this->createDatetime();
		for ($i = 3; $i <= 33; $i++) {
			$this->em->persist(new StockAssetDividend(
				$stock,
				$now->deductDaysFromDatetime($i),
				null,
				null,
				CurrencyEnum::CZK,
				1.25,
				$now,
			));
		}

		$this->em->flush();
		$path = '/portfolio/dividends/announcements?search=' . strtolower($stock->getTicker());
		$token = $this->getUserOAuthAccessToken($this->owners[0], ['portfolio:read']);
		$page = $this->data($this->api('GET', $path . '&filter=held', $token));
		$firstItems = self::section($page, 'items');
		self::assertCount(30, $firstItems);
		self::assertTrue($page['hasMore']);
		$last = $this->data($this->api('GET', $path . '&filter=held&page=2', $token));
		$lastItems = self::section($last, 'items');
		self::assertCount(2, $lastItems);
		self::assertFalse($last['hasMore']);
		self::assertCount(32, array_column([...$firstItems, ...$lastItems], null, 'id'));
		$empty = $this->getUserOAuthAccessToken($this->owners[2], ['portfolio:read']);
		self::assertSame([], $this->data($this->api('GET', $path . '&filter=held', $empty))['items']);
		self::assertCount(30, self::section($this->data($this->api('GET', $path, $empty)), 'items'));
	}

	public function testPurchasesAndSalesRequireUserWriteAccessAndAnUnchangedOpenLot(): void
	{
		$now = $this->createDatetime();
		$ids = [];
		foreach ([0, 1, 0] as $i => $ownerIndex) {
			$owner = $this->em->find(AppAdmin::class, $this->owners[$ownerIndex]->getId());
			self::assertNotNull($owner);
			$account = new StockBrokerAccount(
				$owner,
				StockBrokerProviderEnum::FIO,
				'Account ' . $i,
				StockBrokerAccountTypeEnum::STANDARD,
				CurrencyEnum::EUR,
				null,
				true,
				$i !== 2,
				$now,
			);
			$this->em->persist($account);
			$ids[] = $account->getId()->toString();
		}

		$this->em->flush();
		$read = $this->getUserOAuthAccessToken($this->owners[0], ['portfolio:read']);
		$write = $this->getUserOAuthAccessToken($this->owners[0], ['portfolio:write']);
		$options = $this->data($this->api('GET', '/portfolio/stocks/order-options', $read));
		self::assertSame([$ids[0]], array_column(self::section($options, 'accounts'), 'id'));
		$path = '/portfolio/stocks/purchases';
		$body = [
			'stockId' => $this->stock->getId()->toString(),
			'pieces' => 3,
			'currency' => 'CZK',
			'pricePerPiece' => 10.25,
			'date' => $now->format('Y-m-d'),
			'accountId' => $ids[0],
			'brokerTotal' => ['currency' => 'EUR', 'amount' => 1.3],
		];
		$this->data($this->api('POST', $path, $read, $body), 403);
		$this->data($this->api('POST', $path, $this->getOAuthAccessToken(['portfolio:write']), $body), 403);
		foreach (['pieces' => 0, 'pricePerPiece' => -1, 'date' => '2025-02-29', 'userId' => $ids[1]] as $key => $value) {
			$this->data($this->api('POST', $path, $write, [$key => $value] + $body), 400);
		}

		foreach ([$ids[1], $ids[2]] as $invalidAccount) {
			$this->data($this->api('POST', $path, $write, ['accountId' => $invalidAccount] + $body), 404);
		}

		$this->data($this->api('POST', $path, $write, ['pieces' => 1.5] + $body), 400);
		$this->data($this->api('POST', $path, $write, ['brokerTotal' => ['amount' => 20]] + $body), 400);
		$this->data($this->api('POST', $path, $write, ['currency' => 'EUR'] + $body), 409);
		$basic = $body;
		unset($basic['accountId'], $basic['brokerTotal']);
		$basicId = $this->data($this->api('POST', $path, $write, $basic))['positionId'];
		$basicLot = $this->em->find(StockPosition::class, $basicId);
		self::assertNotNull($basicLot);
		self::assertNull($basicLot->getBrokerAccount());
		self::assertFalse($basicLot->isDifferentBrokerAmount());
		self::assertSame(CurrencyEnum::CZK, $basicLot->getTotalInvestedAmountInBrokerCurrency()->getCurrency());
		self::assertSame(30.75, $basicLot->getTotalInvestedAmountInBrokerCurrency()->getPrice());

		$id = $this->data($this->api('POST', $path, $write, $body))['positionId'];
		$this->em->clear();
		$position = $this->em->find(StockPosition::class, $id);
		self::assertNotNull($position);
		self::assertTrue($this->owners[0]->getId()->equals($position->getAppAdmin()->getId()));
		self::assertSame(1.3, $position->getTotalInvestedAmountInBrokerCurrency()->getPrice());
		self::assertSame(30.75, $position->getTotalInvestedAmount()->getPrice());
		unset($body['accountId']);
		$body['positionId'] = $id;
		$body['pricePerPiece'] = 15;
		$path = '/portfolio/stocks/sales';
		$this->data(
			$this->api('POST', $path, $write, ['positionId' => $this->positions[1]->getId()->toString()] + $body),
			404,
		);
		$this->data($this->api('POST', $path, $write, ['pieces' => 1] + $body), 409);
		$this->data($this->api('POST', $path, $write, ['date' => '2000-01-01'] + $body), 400);
		$this->data(
			$this->api('POST', $path, $write, ['brokerTotal' => ['amount' => 45, 'currency' => 'CZK']] + $body),
			400,
		);
		self::assertSame($id, $this->data($this->api('POST', $path, $write, $body))['positionId']);
		$this->em->clear();
		$this->data($this->api('POST', $path, $write, $body), 409);
		self::assertTrue($this->em->find(StockPosition::class, $id)?->isPositionClosed());
	}

	public function testPortuSeparatesCurrentBalancesFromPersonalHistoricalRecords(): void
	{
		$now = $this->createDatetime();
		$amount = static fn (float $price): AssetPriceEmbeddable => new AssetPriceEmbeddable($price, CurrencyEnum::CZK);
		foreach ([0, 1] as $index) {
			$owner = $this->em->find(AppAdmin::class, $this->owners[$index]->getId());
			self::assertNotNull($owner);
			$asset = new PortuAsset($owner, 'Portu ' . $index, CurrencyEnum::CZK, $now);
			$this->em->persist($asset);
			$position = new PortuPosition(
				$asset,
				$owner,
				$now->deductDaysFromDatetime(60),
				$amount(100),
				$amount(25),
				$amount(180 + $index),
				$amount(150),
				$now,
			);
			$this->em->persist($position);
			foreach ([1, 5] as $days) {
				$this->em->persist(new PortuAssetPriceRecord(
					$now->deductDaysFromDatetime($days),
					CurrencyEnum::CZK,
					$amount(170 + $index - $days),
					$amount(125),
					$position,
					$now,
				));
			}
		}

		$this->em->flush();
		$this->em->clear();
		foreach ($this->owners as $index => $user) {
			$token = $this->getUserOAuthAccessToken($user, ['portfolio:read']);
			$data = $this->data($this->api('GET', '/portfolio/portu?userId=' . $this->owners[0]->getId(), $token));
			if ($index === 2) {
				self::assertSame([], $data['items']);
				self::assertEquals(0, $data['total']['currentValue']);
				continue;
			}

			self::assertCount(1, $data['items']);
			self::assertSame('Portu ' . $index, $data['items'][0]['name']);
			self::assertEquals(30 + $index, $data['total']['profit']);
			self::assertEquals(
				[165 + $index, 169 + $index],
				array_column($data['items'][0]['history'], 'currentValue'),
			);
			if ($index === 0) {
				$path = '/portfolio/portu/values';
				$body = [
					'positionId' => self::section($data, 'items', 0)['id'],
					'currency' => 'CZK',
					'date' => $now->format('Y-m-d'),
					'currentValue' => 200.25,
					'investedAmount' => 170,
					'updatePosition' => true,
				];
				$other = $this->getUserOAuthAccessToken($this->owners[1], ['portfolio:write']);
				$this->data($this->api('POST', $path, $other, $body), 404);
				$write = $this->getUserOAuthAccessToken($user, ['portfolio:write']);
				$this->data($this->api('POST', $path, $write, ['date' => '2000-01-01'] + $body), 400);
				$this->data($this->api('POST', $path, $write, ['currentValue' => -2] + $body), 400);
				$this->data($this->api('POST', $path, $write, $body));
				$this->data($this->api('POST', $path, $write, $body), 409);
				$body['previous'] = ['currentValue' => 200.25, 'investedAmount' => 170];
				$body['currentValue'] = 201;
				$body['updatePosition'] = false;
				$this->data($this->api('POST', $path, $write, $body));
				$this->data($this->api('POST', $path, $write, $body), 409);
				$this->em->clear();
				$updated = self::section($this->data($this->api('GET', '/portfolio/portu', $token)), 'items', 0);
				self::assertSame(200.25, self::section($updated, 'amounts')['currentValue']);
				self::assertEquals(201, self::section($updated, 'history', 2)['currentValue']);
			}
		}
	}

	public function testGoalOverviewIncludesOnlyOwnerHistoryAndClosedSuccesses(): void
	{
		$now = $this->createDatetime();
		foreach ([0, 1] as $index) {
			$owner = $this->em->find(AppAdmin::class, $this->owners[$index]->getId());
			self::assertNotNull($owner);
			foreach ([1, 2, 3, 4] as $month) {
				$start = $this->createDatetime('2024-0' . $month . '-01');
				$end = $start->modify('last day of this month');
				$goal = new PortfolioGoal(
					$owner,
					$start,
					$end,
					PortfolioGoalTypeEnum::TOTAL_INVESTED_AMOUNT,
					1000,
					PortfolioGoalRepeatableEnum::MONTHLY,
					$now,
				);
				if ($month < 4) {
					$goal->start(200, 200 + $index, $start);
				}

				if ($month < 3) {
					$goal->end(1100 - $index * 200, $end);
				}

				$this->em->persist($goal);
			}
		}

		$this->em->flush();
		foreach ($this->owners as $index => $user) {
			$token = $this->getUserOAuthAccessToken($user, ['portfolio:read']);
			$path = '/portfolio/goals/overview?year=2024&userId=' . $this->owners[0]->getId();
			if ($index === 2) {
				$empty = $this->data($this->api('GET', '/portfolio/goals/overview', $token));
				self::assertSame([], $empty['items']);
				self::assertSame([$now->getYear()], $empty['years']);
				continue;
			}

			$data = $this->data($this->api('GET', $path, $token));
			self::assertSame(['planned', 'active', 'closed', 'closed'], array_column($data['items'], 'status'));
			self::assertSame(2, $data['results']['closed']);
			self::assertSame(1, $data['results']['active']);
			self::assertSame($index === 0 ? 2 : 0, $data['monthly'][0]['longestStreak']);
			self::assertSame([$data['items'][3]['goal']['id']], $data['monthly'][0]['months'][0]);
			self::assertEquals(
				[200 + $index, 1100 - $index * 200],
				array_column($data['items'][3]['history'], 'value'),
			);
		}
	}

	public function testAnnualTwrGoalIncludesThePlanAndNoPrivateScenarioInputs(): void
	{
		$now = $this->createDatetime();
		$owner = $this->em->find(AppAdmin::class, $this->owners[0]->getId());
		self::assertNotNull($owner);
		$goal = new PortfolioGoal(
			$owner,
			$now->modify('first day of January'),
			$now->modify('last day of December'),
			PortfolioGoalTypeEnum::ANNUAL_PERFORMANCE,
			8,
			PortfolioGoalRepeatableEnum::YEARLY,
			$now,
			'Annual return',
		);
		$goal->start(0, -2, $now);
		$this->em->persist($goal);
		$this->em->flush();
		$token = $this->getUserOAuthAccessToken($owner, ['portfolio:read']);
		$overview = $this->data($this->api('GET', '/portfolio/goals/overview', $token));
		$item = $overview['items'][0];
		self::assertSame('annual_performance', $item['goal']['type']);
		self::assertSame('Annual return', $item['goal']['name']);
		self::assertSame('percent', $item['goal']['unit']);
		self::assertSame('yearly', $item['goal']['repeatable']);
		self::assertSame(-25.0, $item['goal']['completionPercent']);
		self::assertSame($item['goal']['pace']['plannedValue'], $item['history'][0]['plannedValue']);
		self::assertArrayNotHasKey('scenario', $item['goal']);
	}

	public function testIndependenceAndGoalChangesRespectConsentAndOwnership(): void
	{
		$scopes = ['finance:read', 'portfolio:read', 'portfolio:write'];
		$owner = $this->getUserOAuthAccessToken($this->owners[0], $scopes);
		$other = $this->getUserOAuthAccessToken($this->owners[1], $scopes);
		$finance = '/finance/independence';
		$goals = '/portfolio/goals';
		foreach (['finance:read', 'portfolio:read'] as $scope) {
			$token = $this->getUserOAuthAccessToken($this->owners[0], [$scope]);
			$this->data($this->api('GET', $finance, $token), 403);
		}

		$this->data($this->api('GET', $finance, $this->getOAuthAccessToken($scopes)), 403);
		$defaults = $this->data($this->api('GET', $finance, $owner));
		self::assertArrayNotHasKey('saved', $defaults);
		self::assertArrayHasKey('currentPortfolioValueCzk', self::section($defaults, 'defaults'));
		$input = [
			'currentPortfolioValueCzk' => 100000,
			'targetMonthlyExpensesCzk' => 10000,
			'monthlyContributionCzk' => 50000,
			'annualNominalReturnPercentage' => 0,
			'annualInflationPercentage' => 0,
			'annualCostPercentage' => 0,
			'withdrawalRatePercentage' => 4,
			'birthYear' => 1996,
			'plannedLifespanAge' => 80,
		];
		$projection = $this->data($this->api('POST', $finance, $owner, $input));
		self::assertSame(58, self::section($projection, 'summary')['monthsToTarget']);
		self::assertCount(59, self::section($projection, 'points'));
		self::assertCount(3, self::section($projection, 'comparison'));
		$never = $this->data($this->api('POST', $finance, $owner, ['monthlyContributionCzk' => 0] + $input));
		self::assertNull(self::section($never, 'summary')['monthsToTarget']);
		foreach (['birthYear' => 3000, 'plannedLifespanAge' => 1, 'withdrawalRatePercentage' => 0] as $key => $value) {
			$this->data($this->api('POST', $finance, $owner, [$key => $value] + $input), 400);
		}

		$goal = [
			'name' => ' Future ',
			'type' => 'portfolio_value',
			'startDate' => '2026-02-01',
			'endDate' => '2040-12-31',
			'targetValue' => 3000000,
			'repeatable' => null,
		];
		$overview = $goals . '/overview?year=2040';
		$this->data($this->api('GET', $overview, $owner), 400);
		$this->data($this->api('POST', $goals, $token, $goal), 403);
		foreach ([
			['startDate' => '2026-02-31'],
			['endDate' => '2025-01-01'],
			['targetValue' => 0],
			['type' => 'annual_performance'],
			['type' => 'monthly_income', 'repeatable' => 'yearly'],
			['type' => 'total_income', 'scenario' => $input],
			['scenario' => ['annualInflationPercentage' => -100] + $input],
		] as $invalid) {
			$this->data($this->api('POST', $goals, $owner, $invalid + $goal), 400);
		}

		$id = $this->data($this->api('POST', $goals, $owner, ['scenario' => $input] + $goal))['id'];
		self::assertIsString($id);
		$item = self::section($this->data($this->api('GET', $overview, $owner)), 'items', 0, 'goal');
		self::assertTrue($item['hasScenario']);
		self::assertArrayNotHasKey('scenario', $item);
		self::assertSame('Future', $item['name']);
		$entry = $goals . '/' . $id;
		$this->data($this->api('PUT', $entry, $other, $goal), 404);
		$this->data($this->api('PUT', $entry, $owner, ['type' => 'total_income'] + $goal), 400);
		$this->data($this->api('PUT', $entry, $owner, ['scenario' => $input] + $goal), 400);
		$this->data($this->api('PUT', $entry, $owner, ['name' => 'Changed'] + $goal));
		$item = self::section($this->data($this->api('GET', $overview, $owner)), 'items', 0, 'goal');
		self::assertSame('Changed', $item['name']);
		$saved = $finance . '?goalId=' . $id;
		$this->data($this->api('GET', $saved, $other), 404);
		self::assertEquals($input, self::section($this->data($this->api('GET', $saved, $owner)), 'saved'));
	}

	public function testActiveGoalsFollowTokenOwnerAndExcludeInactiveOrFutureGoals(): void
	{
		$now = $this->createDatetime();
		$ids = [];
		foreach ([0, 1] as $index) {
			$owner = $this->em->find(AppAdmin::class, $this->owners[$index]->getId());
			self::assertNotNull($owner);
			foreach (['active', 'inactive', 'future'] as $state) {
				$goal = new PortfolioGoal(
					$owner,
					$now->modify($state === 'future' ? '+2 days' : '-2 days'),
					$now->modify('+1 month'),
					PortfolioGoalTypeEnum::TOTAL_INVESTED_AMOUNT,
					1000,
					PortfolioGoalRepeatableEnum::MONTHLY,
					$now,
				);
				if ($state !== 'inactive') {
					$goal->start(200, 600 + $index * 500, $now);
				}

				if ($state === 'active') {
					$ids[$index] = $goal->getId()->toString();
				}

				$this->em->persist($goal);
			}
		}

		$this->em->flush();
		$tokens = array_map(
			fn (AppAdmin $owner): string => $this->getUserOAuthAccessToken($owner, ['portfolio:read']),
			$this->owners,
		);
		foreach ([0, 1, 2, 1, 0] as $index) {
			$response = $this->api('GET', '/portfolio/goals?userId=' . $this->owners[1]->getId(), $tokens[$index]);
			self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
			$items = $this->data($response)['items'];
			self::assertCount($index === 2 ? 0 : 1, $items);
			if ($index !== 2) {
				self::assertSame($ids[$index], $items[0]['id']);
				self::assertSame(600.0 + $index * 500, $items[0]['currentValue']);
				self::assertSame($index === 0 ? 50.0 : 112.5, $items[0]['completionPercent']);
				self::assertSame($index === 0 ? 400.0 : -100.0, $items[0]['remainingAmount']);
				self::assertSame('monthly', $items[0]['repeatable']);
				self::assertArrayNotHasKey('appAdmin', $items[0]);
			}

			self::assertNull($this->getService(CurrentAppAdminGetter::class)->getAppAdminOrNull());
		}
	}

	public function testCompanyDividendFiltersLimitsAndFuturePersonalRecords(): void
	{
		$stock = $this->getService(StockAssetRepository::class)->getById($this->stock->getId());
		$events = [];
		foreach (['2180-01-01', '2180-02-01', '2180-03-01'] as $date) {
			$event = new StockAssetDividend(
				$stock,
				$this->createDatetime($date),
				null,
				null,
				CurrencyEnum::USD,
				1.25,
				$this->createDatetime(),
				StockAssetDividendTypeEnum::SPECIAL,
			);
			$this->em->persist($event);
			$events[] = $event;
		}

		$owner = $this->em->find(AppAdmin::class, $this->owners[0]->getId());
		self::assertNotNull($owner);
		$record = new StockAssetDividendRecord(
			$events[2],
			10,
			12.5,
			CurrencyEnum::USD,
			null,
			null,
			$this->createDatetime(),
			$owner,
		);
		$this->em->persist($record);
		$this->em->flush();

		$market = $this->getOAuthAccessToken(['market:read']);
		$path = '/stock-dividends?exDateFrom=2180-01-01&exDateTo=2180-03-01';
		$ascending = $this->data($this->api('GET', $path . '&sort=exDateAsc&limit=2', $market))['items'];
		self::assertSame(['2180-01-01', '2180-02-01'], array_column($ascending, 'exDate'));
		$descending = $this->data($this->api('GET', $path, $market))['items'];
		self::assertSame(['2180-03-01', '2180-02-01', '2180-01-01'], array_column($descending, 'exDate'));
		self::assertSame('special', $descending[0]['type']);
		self::assertSame('USD', $descending[0]['currency']);
		self::assertSame(1.25, $descending[0]['grossAmountPerShare']);
		self::assertSame(1.0625, $descending[0]['netAmountPerShare']);
		self::assertNull($descending[0]['paymentDate']);
		self::assertNull($descending[0]['declarationDate']);

		$token = $this->getUserOAuthAccessToken($owner, ['portfolio:read']);
		$personal = $this->data($this->api('GET', '/portfolio/dividends?limit=1', $token))['items'];
		self::assertCount(1, $personal);
		self::assertSame($record->getId()->toString(), $personal[0]['id']);
		self::assertSame('2180-03-01', $personal[0]['dividend']['exDate']);
		self::assertSame(12.5, $personal[0]['grossAmount']);
	}

	public function testDividendQueryValidationReturnsJsonErrors(): void
	{
		$token = $this->getUserOAuthAccessToken($this->owners[0], ['portfolio:read', 'market:read']);
		foreach (['/portfolio/dividends', '/stock-dividends'] as $path) {
			foreach (['0', '-1', '51', '1.5', 'text'] as $limit) {
				$response = $this->api('GET', $path . '?limit=' . $limit, $token);
				self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
				self::assertSame('invalid_request', $this->data($response, 400)['error']);
			}

			self::assertSame(200, $this->api('GET', $path . '?limit=50', $token)->getStatusCode());
			self::assertSame(400, $this->api('GET', $path . '?limit[]=1', $token)->getStatusCode());
		}

		foreach ([
			'exDateFrom=2026-02-30',
			'exDateTo=not-a-date',
			'exDateFrom=2026-01-02&exDateTo=2026-01-01',
			'sort=wrong',
		] as $query) {
			self::assertSame(
				'invalid_request',
				$this->data($this->api('GET', '/stock-dividends?' . $query, $token), 400)['error'],
			);
		}
	}

	public function testHomeListsFollowUserAndLegacyKeyOwner(): void
	{
		foreach ([0, 1, 2, 0] as $index) {
			$data = $this->data($this->api('GET', '/home/device/records', $this->tokens[$index]));
			$expected = $index === 2 ? [] : [$this->devices[$index]->getId()->toString()];
			self::assertSame($expected, array_column($data, 'id'));
			if ($index !== 2) {
				self::assertSame(10.5 + $index, $data[0]['latestRecord']['value']);
			}
		}

		$request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/home/device/records')
			->withHeader('X-Api-Key', 'test-api-key');
		$data = $this->data($this->app->handle($request));
		self::assertSame([$this->devices[0]->getId()->toString()], array_column($data, 'id'));
	}

	public function testHomeWritesRejectForeignInternalIdForUserAndLegacyKey(): void
	{
		$body = ['internalId' => $this->devices[1]->getInternalId(), 'value' => 999];
		$foreign = $this->data($this->api('POST', '/home/device/record', $this->tokens[0], $body), 404);
		$missing = $this->data(
			$this->api('POST', '/home/device/record', $this->tokens[0], ['internalId' => 'missing', 'value' => 999]),
			404,
		);
		self::assertSame($missing, $foreign);
		$request = new ServerRequestFactory()->createServerRequest('POST', '/api/v1/home/device/record')
			->withHeader('X-Api-Key', 'test-api-key')
			->withHeader('Content-Type', 'application/json')
			->withBody(new StreamFactory()->createStream(Json::encode($body)));
		self::assertSame($foreign, $this->data($this->app->handle($request), 404));
		$records = $this->getService(HomeDeviceRecordRepository::class)->findAllForAppAdmin($this->owners[1]);
		self::assertCount(1, $records);
		self::assertSame(11.5, $records[0]->getFloatValue());
	}

	public function testUserCanWriteOwnDeviceAndCannotUseReadScopeForWriting(): void
	{
		$body = ['internalId' => $this->devices[1]->getInternalId(), 'value' => 23.5];
		$data = $this->data($this->api('POST', '/home/device/record', $this->tokens[1], $body));
		self::assertSame($this->devices[1]->getInternalId(), $data['deviceInternalId']);
		$records = $this->getService(HomeDeviceRecordRepository::class)->findAllForAppAdmin($this->owners[1]);
		self::assertCount(2, $records);
		foreach ($records as $record) {
			self::assertSame($this->owners[1]->getId()->toString(), $record->getCreatedBy()?->getId()->toString());
		}

		$readToken = $this->getUserOAuthAccessToken($this->owners[1], ['home:read']);
		self::assertSame(
			'insufficient_scope',
			$this->data($this->api('POST', '/home/device/record', $readToken, $body), 403)['error'],
		);
	}

	/** @return array<mixed> */
	private static function section(mixed $value, string|int ...$path): array
	{
		self::assertIsArray($value);
		foreach ($path as $key) {
			self::assertArrayHasKey($key, $value);
			$value = $value[$key];
			self::assertIsArray($value);
		}

		return $value;
	}

	private function replaceQueue(JobRequestFacade $queue): void
	{
		foreach ($this->container->findByType(JobRequestFacade::class) as $service) {
			$this->container->removeService($service);
			$this->container->addService($service, $queue);
		}
	}

	/** @param array<string, mixed>|null $body */
	private function api(string $method, string $path, string $token, array|null $body = null): ResponseInterface
	{
		$request = new ServerRequestFactory()->createServerRequest($method, '/api/v1' . $path)
			->withHeader('Authorization', 'Bearer ' . $token);
		if ($body !== null) {
			$request = $request->withHeader('Content-Type', 'application/json')
				->withBody(new StreamFactory()->createStream(Json::encode($body)));
		}

		return $this->app->handle($request);
	}

	/** @return array<mixed> */
	private function data(ResponseInterface $response, int $status = 200): array
	{
		self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
		self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
		$data = Json::decode((string) $response->getBody(), forceArrays: true);
		self::assertIsArray($data);
		return $data;
	}

	private function createAiResult(AppAdmin $owner, float $fairPrice, ImmutableDateTime $now): void
	{
		$run = new StockAiAnalysisRun($owner, 'Synthetic API isolation analysis', false, false, false, null, $now);
		$this->em->persist($run);
		$this->em->persist(new StockAiAnalysisStockResult(
			stockAiAnalysisRun: $run,
			stockAsset: $this->stock,
			type: StockAiAnalysisResultTypeEnum::SINGLE_STOCK,
			positiveNews: null,
			negativeNews: null,
			interestingNews: null,
			aiOpinion: null,
			actionSuggestion: null,
			reasoning: 'Analysis ' . $fairPrice,
			news: null,
			stockTicker: $this->stock->getTicker(),
			stockName: $this->stock->getName(),
			businessSummary: null,
			moatAnalysis: null,
			financialHealth: null,
			growthCatalysts: null,
			valuationAssessment: null,
			conclusion: null,
			risks: null,
			earningsCommentary: null,
			dividendAnalysis: null,
			performance7DaysComment: null,
			performance1DayComment: null,
			confidenceLevel: null,
			fairPrice: $fairPrice,
			fairPriceCurrency: CurrencyEnum::CZK,
			now: $now,
			structuredData: $fairPrice === 222.0 ? [
				'valuation' => ['fairValueLow' => 200.0, 'fairValueHigh' => 240.0],
				'risks' => [['title' => 'Risk', 'rationale' => 'Rationale']],
				'internal' => 'Unrequested field',
			] : null,
		));
	}

}
