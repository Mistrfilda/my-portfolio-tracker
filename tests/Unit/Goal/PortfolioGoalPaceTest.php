<?php

declare(strict_types = 1);

namespace App\Test\Unit\Goal;

use App\Admin\AppAdmin;
use App\Goal\Api\PortfolioGoalSerializer;
use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalOverview;
use App\Goal\PortfolioGoalRepeatableEnum;
use App\Goal\PortfolioGoalTypeEnum;
use App\Goal\UI\PortfolioGoalChartDataProvider;
use App\UI\Filter\GoalValueFilter;
use App\Utils\TypeValidator;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PortfolioGoalPaceTest extends TestCase
{

	public function testContributionsFollowCalendarDaysAndRemainingMonths(): void
	{
		$goal = $this->annualGoal(PortfolioGoalTypeEnum::OWN_CONTRIBUTIONS);
		$day = new ImmutableDateTime('2026-07-01');
		$goal->start(0, 480, $day);
		$pace = $goal->getPace($day);
		self::assertEqualsWithDelta(182 / 365 * 100, $pace->elapsedPercent, 0.0001);
		self::assertEqualsWithDelta(1200 * 182 / 365, $pace->plannedValue, 0.0001);
		self::assertSame(120.0, $pace->requiredMonthly);
		self::assertFalse($pace->isAtRisk($goal));
		self::assertTrue($goal->getPace($day->modify('+1 month'))->isAtRisk($goal));
		self::assertSame(0.0, $goal->getPace(new ImmutableDateTime('2025-12-31'))->plannedValue);
		self::assertSame(1200.0, $goal->getPace(new ImmutableDateTime('2027-01-01'))->plannedValue);
		$goal->updateCurrentValue(1200, $day);
		self::assertNull($goal->getPace($day)->requiredMonthly);
	}

	public function testDividendPlanUsesMonthlyWeightsAndForecastForWarnings(): void
	{
		$goal = $this->annualGoal(PortfolioGoalTypeEnum::TOTAL_DIVIDEND_AMOUNT);
		$day = new ImmutableDateTime('2026-09-30');
		$goal->start(0, 200, $day);
		$months = [0.0, 0.0, 100.0, 0.0, 0.0, 0.0, 0.0, 0.0, 150.0, 0.0, 0.0, 750.0];
		$goal->setDividendPlan(['months' => $months, 'remaining' => 1050.0]);
		$pace = $goal->getPace($day);
		self::assertSame(300.0, $pace->plannedValue);
		self::assertSame(1250.0, $pace->projectedValue);
		self::assertFalse($pace->isAtRisk($goal));
		$goal->setDividendPlan(['months' => $months, 'remaining' => 900.0]);
		self::assertTrue($goal->getPace($day)->isAtRisk($goal));
		$goal->setDividendPlan(null);
		self::assertNull($goal->getPace($day)->projectedValue);
	}

	public function testIdenticallyNamedMonthlyGoalsOfDifferentTypesHaveSeparateSeries(): void
	{
		$start = new ImmutableDateTime('2026-01-01');
		$goals = [];
		foreach ([PortfolioGoalTypeEnum::PORTFOLIO_VALUE, PortfolioGoalTypeEnum::OWN_CONTRIBUTIONS] as $type) {
			$goals[] = new PortfolioGoal(
				self::createStub(AppAdmin::class),
				$start,
				new ImmutableDateTime('2026-01-31'),
				$type,
				100,
				PortfolioGoalRepeatableEnum::MONTHLY,
				$start,
				'2026',
			);
		}

		$overview = new PortfolioGoalOverview($goals, 2026, null);
		self::assertCount(2, $overview->monthly);
		foreach (array_keys($overview->monthly) as $name) {
			self::assertStringStartsWith('2026 · ', $name);
		}
	}

	public function testPerformanceUsesPercentagePointsAndPreservesLosses(): void
	{
		$goal = $this->annualGoal(PortfolioGoalTypeEnum::ANNUAL_PERFORMANCE);
		$goal->setGoal(8);
		$goal->start(0, -2, $goal->getStartDate());
		$data = new PortfolioGoalSerializer()->serialize($goal);
		self::assertSame('percent', $data['unit']);
		self::assertSame(-25.0, $data['completionPercent']);
		self::assertSame(10.0, $data['remainingAmount']);
		self::assertSame('10,00 p. b.', GoalValueFilter::format($goal->getRemainingAmount(), $goal, true));
		$chart = (new PortfolioGoalChartDataProvider($goal))->getChartData()->jsonSerialize();
		self::assertSame(' %', $chart['tooltipSuffix']);
		$sets = TypeValidator::validateArray($chart['datasets']);
		self::assertSame([8 / 365], TypeValidator::validateArray($sets[2])['data']);
	}

	#[TestWith([PortfolioGoalRepeatableEnum::YEARLY, '2028-02-29', '2028-01-01', '2028-12-31'])]
	#[TestWith([PortfolioGoalRepeatableEnum::QUARTERLY, '2028-02-29', '2028-01-01', '2028-03-31'])]
	#[TestWith([PortfolioGoalRepeatableEnum::QUARTERLY, '2027-12-31', '2027-10-01', '2027-12-31'])]
	#[TestWith([PortfolioGoalRepeatableEnum::WEEKLY, '2027-01-01', '2026-12-28', '2027-01-03'])]
	#[TestWith([PortfolioGoalRepeatableEnum::MONTHLY, '2028-02-01', '2028-02-01', '2028-02-29'])]
	public function testCalendarPeriods(
		PortfolioGoalRepeatableEnum $repeat,
		string $day,
		string $first,
		string $last,
	): void
	{
		[$start, $end] = $repeat->periodContaining(new ImmutableDateTime($day));
		self::assertSame($first, $start->format('Y-m-d'));
		self::assertSame($last, $end->format('Y-m-d'));
	}

	private function annualGoal(PortfolioGoalTypeEnum $type): PortfolioGoal
	{
		$start = new ImmutableDateTime('2026-01-01');
		return new PortfolioGoal(
			self::createStub(AppAdmin::class),
			$start,
			new ImmutableDateTime('2026-12-31'),
			$type,
			1200,
			null,
			$start,
		);
	}

}
