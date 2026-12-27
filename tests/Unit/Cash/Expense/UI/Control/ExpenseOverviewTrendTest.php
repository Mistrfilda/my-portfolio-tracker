<?php

declare(strict_types = 1);

namespace App\Test\Unit\Cash\Expense\UI\Control;

use App\Cash\Expense\Category\ExpenseCategory;
use App\Cash\Expense\Category\ExpenseCategoryEnum;
use App\Cash\Expense\UI\Control\ExpenseOverviewTrend;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Json;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class ExpenseOverviewTrendTest extends TestCase
{

	public function testYearToDateExcludesLaterMonthsOfThePriorYearAndSubtractsRefunds(): void
	{
		$now = new ImmutableDateTime('2026-03-26');
		$investment = new ExpenseCategory('Investment', ExpenseCategoryEnum::INVESTMENT, $now);
		(new ReflectionProperty(ExpenseCategory::class, 'id'))->setValue($investment, 7);
		$trend = new ExpenseOverviewTrend(2026, null, [
			['year' => 2026, 'month' => 1, 'category' => 7, 'amount' => -120.0],
			['year' => 2026, 'month' => 1, 'category' => 0, 'amount' => -100.0],
			['year' => 2026, 'month' => 3, 'category' => 0, 'amount' => 20.0],
			['year' => 2025, 'month' => 3, 'category' => 7, 'amount' => -80.0],
			['year' => 2025, 'month' => 4, 'category' => 0, 'amount' => -500.0],
		], [$investment], $now);

		self::assertTrue($trend->hasData);
		self::assertSame(120.0, $trend->difference);
		self::assertSame(2, $trend->categoryCount);
		self::assertSame(60.0, $trend->categories[0]->share);
		self::assertSame(50.0, $trend->categories[0]->relativeChange);
		self::assertSame(80.0, $trend->categories[1]->amount);
		self::assertNull($trend->categories[1]->relativeChange);
		$chart = Json::decode($trend->chart, forceArrays: true);
		self::assertSame(3, $chart['months']);
		self::assertSame(120.0, $chart['investments'][0]);
		self::assertSame(100.0, $chart['current'][0]);
		self::assertSame(0.0, $chart['current'][1]);
		self::assertSame(-20.0, $chart['current'][2]);
		self::assertSame(80.0, $chart['previousInvestments'][2]);
	}

	public function testSelectingAMonthKeepsTheAnnualChartAndShowsDisappearedCategoriesOnlyInChanges(): void
	{
		$trend = new ExpenseOverviewTrend(2025, 2, [
			['year' => 2025, 'month' => 1, 'category' => 0, 'amount' => -90.0],
			['year' => 2024, 'month' => 2, 'category' => 0, 'amount' => -30.0],
		], [], new ImmutableDateTime('2026-03-26'));

		self::assertSame(0, $trend->categoryCount);
		self::assertSame(-30.0, $trend->difference);
		self::assertFalse($trend->categories[0]->hasPayments);
		self::assertNull($trend->categories[0]->share);
		self::assertSame(-100.0, $trend->categories[0]->relativeChange);
		$chart = Json::decode($trend->chart, forceArrays: true);
		self::assertSame(12, $chart['months']);
		self::assertSame(2, $chart['month']);
		self::assertSame(90.0, $chart['current'][0]);
	}

}
