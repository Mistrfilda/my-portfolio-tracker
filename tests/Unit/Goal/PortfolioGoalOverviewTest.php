<?php

declare(strict_types = 1);

namespace App\Test\Unit\Goal;

use App\Admin\AppAdmin;
use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalOverview;
use App\Goal\PortfolioGoalRepeatableEnum;
use App\Goal\PortfolioGoalTypeEnum;
use App\Goal\UI\PortfolioGoalChartDataProvider;
use App\Utils\TypeValidator;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\TestCase;

class PortfolioGoalOverviewTest extends TestCase
{

	public function testYearOfDeadlineAndFinalValueDetermineTheResult(): void
	{
		$now = new ImmutableDateTime('2026-01-01');
		$annual = $this->goal('2025-01-01', '2025-12-31');
		$annual->start(30, 30, $now);
		$annual->updateCurrentValue(100, $now);
		$annual->endWithCurrentValue($now);
		$failed = $this->goal('2025-12-01', '2025-12-31', PortfolioGoalRepeatableEnum::MONTHLY);
		$failed->start(0, 110, $now);
		$failed->end(0, $now);
		$next = $this->goal('2025-12-29', '2026-01-04', PortfolioGoalRepeatableEnum::WEEKLY);
		$next->end(130, $now);

		$overview = new PortfolioGoalOverview([$annual, $failed, $next], 2026, 2025);

		self::assertSame([2025, 2026], $overview->years);
		self::assertSame(2, $overview->results->closed);
		self::assertSame(1, $overview->results->successful);
		self::assertSame(50.0, $overview->results->successRate);
		self::assertSame(100.0, $overview->annualResults->successRate);
		self::assertSame([$annual], $overview->highlights);
		self::assertSame([$failed], $overview->monthly[$failed->getType()->format()]['months'][12]);
		self::assertNull($overview->getChartGoal($next->getId()->toString()));
		self::assertSame($failed, $overview->getChartGoal($failed->getId()->toString()));
	}

	public function testActiveAndUnstartedGoalsDoNotCountAsCompletedOrFailed(): void
	{
		$now = new ImmutableDateTime('2026-11-15');
		$active = $this->goal('2026-01-01', '2026-12-31');
		$active->start(80, 110, $now);
		$waiting = $this->goal('2026-12-01', '2026-12-31', PortfolioGoalRepeatableEnum::MONTHLY);
		$overview = new PortfolioGoalOverview([$active, $waiting], 2026, null);

		self::assertSame(2026, $overview->year);
		self::assertCount(2, $overview->goals);
		self::assertSame(1, $overview->results->active);
		self::assertSame(1, $overview->results->activeAboveTarget);
		self::assertSame(0, $overview->results->closed);
		self::assertNull($overview->results->successRate);
		self::assertSame([$active], $overview->highlights);
		self::assertSame($active, $overview->getChartGoal(null));
	}

	public function testChartPrefersAnActiveGoalButRespectsAnExplicitSelection(): void
	{
		$active = $this->goal('2026-03-01', '2026-03-31', PortfolioGoalRepeatableEnum::MONTHLY);
		$active->start(0, 20, $active->getStartDate());
		$closed = $this->goal('2026-01-01', '2026-12-31');
		$closed->end(110, $active->getStartDate());
		$overview = new PortfolioGoalOverview([$closed, $active], 2026, null);

		self::assertSame($active, $overview->getChartGoal(null));
		self::assertSame($closed, $overview->getChartGoal($closed->getId()->toString()));
	}

	public function testPlannedGoalCanBeSelectedBeforeDailyValuesExist(): void
	{
		$planned = $this->goal('2027-01-01', '2027-12-31');
		$overview = new PortfolioGoalOverview([$planned], 2026, 2027);

		self::assertSame($planned, $overview->getChartGoal(null));
		self::assertSame($planned, $overview->getChartGoal($planned->getId()->toString()));
	}

	public function testEmptyYearHasNoSuccessRateOrChart(): void
	{
		$overview = new PortfolioGoalOverview([], 2026, null);
		self::assertSame([2026], $overview->years);
		self::assertNull($overview->results->successRate);
		self::assertNull($overview->getChartGoal(null));
	}

	public function testMonthlyStreakStopsOnAMissingFailedOrStillActiveMonth(): void
	{
		$goals = [];
		foreach ([1, 2, 4, 5, 6, 7, 8] as $month) {
			$goal = $this->goal(
				'2026-0' . $month . '-01',
				'2026-0' . $month . '-28',
				PortfolioGoalRepeatableEnum::MONTHLY,
			);
			$goal->start(0, 100, $goal->getStartDate());
			if ($month !== 7) {
				$goal->end($month === 5 ? 90 : 100, $goal->getEndDate());
			}

			$goals[] = $goal;
		}

		$overview = new PortfolioGoalOverview($goals, 2026, null);
		$group = $overview->monthly[PortfolioGoalTypeEnum::TOTAL_INVESTED_AMOUNT->format()];
		self::assertSame(2, $group['longestStreak']);
		self::assertSame(5, $group['results']->successful);
		self::assertSame(6, $group['results']->closed);
	}

	public function testChartOrdersDailyValuesAndUsesTheGoalAsReference(): void
	{
		$goal = $this->goal('2026-01-01', '2026-12-31');
		$goal->start(20, 40, new ImmutableDateTime('2026-01-02'));
		$goal->updateCurrentValue(25, new ImmutableDateTime('2026-01-01'));
		$chart = (new PortfolioGoalChartDataProvider($goal))->getChartData()->jsonSerialize();
		$datasets = TypeValidator::validateArray($chart['datasets']);

		self::assertSame(['1. 1. 2026', '2. 1. 2026'], $chart['labels']);
		self::assertSame([25.0, 40.0], TypeValidator::validateArray($datasets[0])['data']);
		self::assertSame([100.0, 100.0], TypeValidator::validateArray($datasets[1])['data']);
	}

	private function goal(
		string $start,
		string $end,
		PortfolioGoalRepeatableEnum|null $repeat = null,
	): PortfolioGoal
	{
		return new PortfolioGoal(
			self::createStub(AppAdmin::class),
			new ImmutableDateTime($start),
			new ImmutableDateTime($end),
			PortfolioGoalTypeEnum::TOTAL_INVESTED_AMOUNT,
			100,
			$repeat,
			new ImmutableDateTime($start),
		);
	}

}
