<?php

declare(strict_types = 1);

namespace App\Test\Unit\Stock\Dividend\Record;

use App\Admin\AppAdmin;
use App\Asset\Price\SummaryPrice;
use App\Currency\CurrencyConversionFacade;
use App\Currency\CurrencyEnum;
use App\Stock\Asset\StockAsset;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastCashflowItem;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastCashflowMonth;
use App\Stock\Dividend\Record\StockAssetDividendCalendar;
use App\Stock\Dividend\Record\StockAssetDividendRecord;
use App\Stock\Dividend\StockAssetDividend;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

class StockAssetDividendCalendarTest extends TestCase
{

	private StockAsset $asset;

	private ImmutableDateTime $now;

	private CurrencyConversionFacade $conversions;

	protected function setUp(): void
	{
		$this->now = new ImmutableDateTime('2026-06-15');
		$this->asset = $this->createStub(StockAsset::class);
		$this->asset->method('getId')->willReturn(Uuid::uuid4());
		$this->asset->method('getName')->willReturn('Test');
		$this->asset->method('getDividendTax')->willReturn(20.0);
		$this->conversions = $this->createStub(CurrencyConversionFacade::class);
		$this->conversions->method('getConvertedSummaryPrice')->willReturnArgument(0);
	}

	public function testUsesPaymentMonthAndComparesOnlyElapsedPartOfPreviousYear(): void
	{
		$calendar = new StockAssetDividendCalendar(2026, $this->now, [
			$this->record('2025-01-03', '2025-01-12', 50.0),
			$this->record('2025-06-02', '2025-06-16'),
			$this->record('2025-12-23', '2026-01-03'),
			$this->record('2026-06-01', '2026-06-16'),
			$this->record('2026-05-01', null),
		], [], $this->conversions, byExDate: false);

		self::assertCount(12, $calendar->months);
		self::assertSame(80.0, $calendar->paid);
		self::assertSame(80.0, $calendar->months[1]['paid']);
		self::assertSame(80.0, $calendar->expected);
		self::assertSame(40.0, $calendar->previous);
		self::assertSame(100.0, $calendar->growth);
		self::assertSame(1, $calendar->unknownDate);
	}

	public function testExDateModeIncludesRecordsWithoutPaymentDates(): void
	{
		$calendar = new StockAssetDividendCalendar(2026, $this->now, [
			$this->record('2025-12-30', '2026-01-03'),
			$this->record('2026-02-01', null),
			$this->record('2026-05-01', '2026-06-20'),
		], [], $this->conversions);

		self::assertTrue($calendar->byExDate);
		self::assertSame(0, $calendar->unknownDate);
		self::assertSame(0.0, $calendar->months[1]['paid']);
		self::assertSame(160.0, $calendar->paid);
		self::assertSame(80.0, $calendar->months[2]['paid']);
		self::assertSame(80.0, $calendar->months[5]['paid']);
		self::assertNull($calendar->growth);
	}

	public function testCountsOnlyRemainingEstimatesWithoutMatchingDividends(): void
	{
		$forecast = [];
		foreach ([5, 6, 7, 9] as $month) {
			$period = new StockAssetDividendForecastCashflowMonth(2026, $month);
			foreach ([true, false] as $confirmed) {
				$period->addItem(new StockAssetDividendForecastCashflowItem(
					$this->asset,
					CurrencyEnum::CZK,
					40.0,
					50.0,
					40.0,
					50.0,
					$confirmed,
				));
			}

			$forecast[] = $period;
		}

		$calendar = new StockAssetDividendCalendar(2026, $this->now, [
			$this->record('2026-06-30', '2026-07-12'),
		], $forecast, $this->conversions, byExDate: false);

		self::assertSame(0.0, $calendar->paid);
		self::assertSame(120.0, $calendar->expected);
		self::assertSame(80.0, $calendar->maximum);
		self::assertSame(40.0, $calendar->months[9]['expected']);
	}

	public function testDefaultCalendarReplacesForecastWithRecordWithoutPaymentDate(): void
	{
		$forecast = new StockAssetDividendForecastCashflowMonth(2026, 6);
		$forecast->addItem(new StockAssetDividendForecastCashflowItem(
			$this->asset,
			CurrencyEnum::CZK,
			40.0,
			50.0,
			40.0,
			50.0,
			false,
		));

		$calendar = new StockAssetDividendCalendar(2026, $this->now, [
			$this->record('2025-06-10', null, 50.0),
			$this->record('2026-06-10', null),
		], [$forecast], $this->conversions);

		self::assertCount(1, $calendar->months[6]['items']);
		self::assertSame(80.0, $calendar->paid);
		self::assertSame(0.0, $calendar->expected);
		self::assertSame(100.0, $calendar->growth);
	}

	public function testUsesExDateForHistoricalCurrencyConversion(): void
	{
		$record = $this->record('2026-03-25', '2026-04-04', 25.0, CurrencyEnum::USD);
		$conversions = $this->createMock(CurrencyConversionFacade::class);
		$conversions->expects(self::once())->method('getConvertedSummaryPrice')
			->with($record->getSummaryPrice(), CurrencyEnum::CZK, $record->getStockAssetDividend()->getExDate())
			->willReturn(new SummaryPrice(CurrencyEnum::CZK, 420.0));

		$calendar = new StockAssetDividendCalendar(2026, $this->now, [$record], [], $conversions);
		self::assertSame(420.0, $calendar->months[3]['paid']);
	}

	private function record(
		string $ex,
		string|null $payment,
		float $amount = 100.0,
		CurrencyEnum $currency = CurrencyEnum::CZK,
	): StockAssetDividendRecord
	{
		$event = new StockAssetDividend(
			$this->asset,
			new ImmutableDateTime($ex),
			$payment !== null ? new ImmutableDateTime($payment) : null,
			null,
			$currency,
			$amount,
			$this->now,
		);

		return new StockAssetDividendRecord(
			$event,
			1,
			$amount,
			$currency,
			null,
			null,
			$this->now,
			$this->createStub(AppAdmin::class),
		);
	}

}
