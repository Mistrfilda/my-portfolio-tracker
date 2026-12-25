<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\Position\Closed;

use App\Admin\AppAdmin;
use App\Asset\Price\AssetPriceEmbeddable;
use App\Asset\Price\SummaryPrice;
use App\Asset\Price\SummaryPriceService;
use App\Currency\CurrencyConversion;
use App\Currency\CurrencyConversionFacade;
use App\Currency\CurrencyConversionRepository;
use App\Currency\CurrencyEnum;
use App\Currency\CurrencySourceEnum;
use App\Stock\Asset\StockAsset;
use App\Stock\Dividend\Record\StockAssetDividendRecord;
use App\Stock\Dividend\StockAssetDividend;
use App\Stock\Position\Closed\StockAssetClossedPositionDTO;
use App\Stock\Position\Closed\StockClosedPosition;
use App\Stock\Position\Closed\StockClosedPositionOverview;
use App\Stock\Position\StockPosition;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

class StockClosedPositionOverviewTest extends TestCase
{

	public function testAllTimeCountsEachCompanyOnceAndWeightsReturnsByCost(): void
	{
		$first = $this->holding([[2025, 200, 205], [2024, 100, 90]], 200);
		$second = $this->holding([[2024, 100, 99]]);
		$overview = $this->overview([$second, $first]);

		self::assertCount(2, $overview->rows);
		self::assertSame($first, $overview->rows[0]->holding);
		self::assertSame(3, $overview->cost->getCounter());
		self::assertSame(4, $overview->rows[0]->pieces);
		self::assertSame('2025', $overview->rows[0]->lastSale->format('Y'));
		self::assertSame([2025 => 125.0, 2024 => -275.0], $overview->yearlyGains);
		self::assertSame(0, $overview->profitableWithoutDividends);
		self::assertSame(1, $overview->profitable);
		self::assertSame(-150.0, $overview->salesGain->getPriceDifference());
		self::assertSame(50.0, $overview->result->getPriceDifference());
		self::assertSame(0.5, $overview->result->getPercentageDifference());
	}

	public function testSelectedYearUsesSaleDateAndShowsOnlyRelevantPaymentsSeparately(): void
	{
		$holding = $this->holding([[2024, 100, 90], [2025, 200, 205]], 800);
		$other = $this->holding([[2025, 100, 99]]);
		$overview = $this->overview(
			[$holding, $other],
			2024,
			false,
			[$this->payment($holding), $this->payment($other)],
		);

		self::assertCount(1, $overview->rows);
		self::assertCount(1, $overview->rows[0]->sales);
		self::assertSame(250.0, $overview->dividends->getPrice());
		self::assertSame(-250.0, $overview->result->getPriceDifference());
		self::assertSame(-10.0, $overview->rows[0]->getReturnPercentage());
		self::assertSame(0, $overview->profitable);
		self::assertSame([2025 => 100.0, 2024 => -250.0], $overview->yearlyGains);
	}

	public function testHistoricalPurchaseRateAffectsOnlyTheBrokerConversionToCzk(): void
	{
		$holding = $this->holding([[2024, 100, 90]]);
		$row = $this->overview([$holding], null, true)->rows[0];

		self::assertSame(2_000.0, $row->costInCzk->getPrice());
		self::assertSame(2_250.0, $row->proceedsInCzk->getPrice());
		self::assertSame(250.0, $row->result->getPriceDifference());
		self::assertSame(-10.0, $row->brokerGain->getPriceDifference());
		self::assertSame(20.0, $row->gain->getPriceDifference());
		self::assertSame(50.0, $row->getAveragePurchasePrice());
		self::assertSame(486, $row->sales[0]->getHoldingDays());
		self::assertSame(20.0, $row->sales[0]->getGain());
	}

	public function testZeroCostAndEmptyPeriods(): void
	{
		$holding = $this->holding([[2024, 0, 40]]);
		$row = $this->overview([$holding])->rows[0];
		self::assertNull($row->getReturnPercentage());
		self::assertSame(1_000.0, $row->result->getPriceDifference());

		$empty = $this->overview([]);
		self::assertSame([], $empty->rows);
		self::assertSame(0.0, $empty->result->getPriceDifference());
		self::assertSame([], $this->overview([$holding], 2025)->rows);
	}

	/**
	 * @param list<StockAssetClossedPositionDTO> $holdings
	 * @param list<StockAssetDividendRecord> $payments
	 */
	private function overview(
		array $holdings,
		int|null $year = null,
		bool $historical = false,
		array $payments = [],
	): StockClosedPositionOverview
	{
		$repository = $this->createStub(CurrencyConversionRepository::class);
		$repository->method('findCurrencyPairConversionForClosestDate')->willReturnCallback(
			static function (CurrencyEnum $from, CurrencyEnum $to, ImmutableDateTime $date): CurrencyConversion {
				$rate = $date->format('Y') === '2023' ? 20 : 25;
				return new CurrencyConversion($from, $to, $rate, CurrencySourceEnum::CNB, $date, $date);
			},
		);
		$conversion = new CurrencyConversionFacade($repository);

		return new StockClosedPositionOverview(
			$holdings,
			$year,
			$historical,
			$payments,
			$conversion,
			new SummaryPriceService($conversion),
		);
	}

	/**
	 * @param list<array{int, float, float}> $trades
	 */
	private function holding(array $trades, float $dividends = 0): StockAssetClossedPositionDTO
	{
		$asset = $this->createStub(StockAsset::class);
		$asset->method('getId')->willReturn(Uuid::uuid4());
		$asset->method('getCurrency')->willReturn(CurrencyEnum::USD);
		$positions = [];
		$purchase = new ImmutableDateTime('2023-02-01');
		foreach ($trades as [$year, $cost, $proceeds]) {
			$position = new StockPosition(
				$this->createStub(AppAdmin::class),
				$asset,
				2,
				50,
				$purchase,
				new AssetPriceEmbeddable($cost, CurrencyEnum::EUR),
				true,
				$purchase,
			);
			$close = new ImmutableDateTime($year . '-06-01');
			$position->closePosition(new StockClosedPosition(
				$position,
				60,
				$close,
				true,
				new AssetPriceEmbeddable($proceeds, CurrencyEnum::EUR),
				$close,
			));
			$positions[] = $position;
		}

		$holding = $this->createStub(StockAssetClossedPositionDTO::class);
		$holding->method('getStockAsset')->willReturn($asset);
		$holding->method('getPositions')->willReturn($positions);
		$holding->method('getTotalInvestedAmountInBrokerCurrency')->willReturn(new SummaryPrice(CurrencyEnum::EUR));
		$holding->method('getDividendsSummary')->willReturn(
			$dividends > 0 ? new SummaryPrice(CurrencyEnum::CZK, $dividends) : null,
		);

		return $holding;
	}

	private function payment(StockAssetClossedPositionDTO $holding): StockAssetDividendRecord
	{
		$dividend = $this->createStub(StockAssetDividend::class);
		$dividend->method('getStockAssetId')->willReturn($holding->getStockAsset()->getId());
		$dividend->method('getExDate')->willReturn(new ImmutableDateTime('2023-12-15'));
		$dividend->method('getPaymentDate')->willReturn(new ImmutableDateTime('2024-01-05'));
		$record = $this->createStub(StockAssetDividendRecord::class);
		$record->method('getStockAssetDividend')->willReturn($dividend);
		$record->method('getSummaryPriceInBrokerCurrency')->willReturn(new SummaryPrice(CurrencyEnum::EUR, 10));

		return $record;
	}

}
