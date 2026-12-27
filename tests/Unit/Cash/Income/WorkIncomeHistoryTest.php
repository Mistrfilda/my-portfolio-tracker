<?php

declare(strict_types = 1);

namespace App\Test\Unit\Cash\Income;

use App\Admin\AppAdmin;
use App\Cash\Income\WorkMonthlyIncome\UI\WorkIncomeHistory;
use App\Cash\Income\WorkMonthlyIncome\WorkMonthlyIncome;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Json;
use PHPUnit\Framework\TestCase;

class WorkIncomeHistoryTest extends TestCase
{

	public function testUsesHistoricalRatesAndFractionalHoursWithoutFillingMissingMonths(): void
	{
		$admin = $this->createStub(AppAdmin::class);
		$now = new ImmutableDateTime('2026-03-26');
		$history = new WorkIncomeHistory(2026, [
			new WorkMonthlyIncome($admin, 2026, 3, 10.25, 800, $now),
			new WorkMonthlyIncome($admin, 2026, 1, 2.5, 600, $now),
		], [
			new WorkMonthlyIncome($admin, 2025, 1, 10.5, 500, $now),
			new WorkMonthlyIncome($admin, 2025, 12, 0.0, 700, $now),
		]);

		self::assertSame(12.75, $history->hours);
		self::assertSame(9700.0, $history->amount);
		$chart = Json::decode($history->chart, forceArrays: true);
		self::assertSame(3, $chart['month']);
		self::assertSame(3, $chart['months']);
		self::assertCount(12, $chart['current']);
		self::assertSame(1500.0, $chart['current'][0]);
		self::assertNull($chart['current'][1]);
		self::assertSame(10.25, $chart['hours'][2]);
		self::assertSame(5250.0, $chart['previous'][0]);
		self::assertSame(0.0, $chart['previous'][11]);
	}

}
