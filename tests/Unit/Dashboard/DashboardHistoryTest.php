<?php

declare(strict_types = 1);

namespace App\Test\Unit\Dashboard;

use App\Dashboard\UI\DashboardHistory;
use App\Statistic\Performance\PortfolioPerformanceMonth;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Json;
use PHPUnit\Framework\TestCase;

class DashboardHistoryTest extends TestCase
{

	public function testRangesIncludeOpeningBalanceButExcludeItsReturn(): void
	{
		$months = [];
		$start = new ImmutableDateTime('2025-11-30');
		for ($i = 1; $i <= 13; $i++) {
			$end = $start->modify('last day of next month');
			$month = $this->createStub(PortfolioPerformanceMonth::class);
			$month->method('getPeriodStartAt')->willReturn($start);
			$month->method('getPeriodEndAt')->willReturn($end);
			$month->method('getValueAtStart')->willReturn(100.0 + $i - 1);
			$month->method('getInvestedAtStart')->willReturn(90.0);
			$month->method('getValueAtEnd')->willReturn(100.0 + $i);
			$month->method('getInvestedAtEnd')->willReturn(90.0);
			$month->method('getReturnFactor')->willReturn(match ($i) {
				1 => 1.50,
				2 => 1.20,
				13 => 0.90,
				default => 1.0,
			});
			$months[] = $month;
			$start = $end;
		}

		$history = new DashboardHistory($months, new ImmutableDateTime('2026-12-31'));
		self::assertEqualsWithDelta(8, $history->yearReturn, 0.0001);
		self::assertEqualsWithDelta(-10, $history->monthReturn, 0.0001);
		self::assertNotNull($history->chart);
		/** @var array{points: list<array<mixed>>, ranges: list<array{label: string, start: int, twr: float}>} $data */
		$data = Json::decode($history->chart, forceArrays: true);
		self::assertCount(14, $data['points']);
		self::assertEquals(['2025-11-30', 100, 90], $data['points'][0]);
		self::assertEquals(['2026-12-31', 113, 90], $data['points'][13]);
		self::assertSame(['6M', '1R', 'Vše'], array_column($data['ranges'], 'label'));
		self::assertSame([7, 1, 0], array_column($data['ranges'], 'start'));
		self::assertEqualsWithDelta(-10, $data['ranges'][0]['twr'], 0.0001);
		self::assertEqualsWithDelta(8, $data['ranges'][1]['twr'], 0.0001);
		self::assertEqualsWithDelta(62, $data['ranges'][2]['twr'], 0.0001);

		$nextYear = new DashboardHistory($months, new ImmutableDateTime('2027-01-01'));
		self::assertNull($nextYear->yearReturn);
		self::assertNull($nextYear->monthReturn);
	}

	public function testEmptyHistoryDoesNotInventValues(): void
	{
		$history = new DashboardHistory([], new ImmutableDateTime('2026-12-31'));
		self::assertNull($history->yearReturn);
		self::assertNull($history->monthReturn);
		self::assertNull($history->chart);
	}

}
