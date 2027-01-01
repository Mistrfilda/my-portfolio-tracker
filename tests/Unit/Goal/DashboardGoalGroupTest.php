<?php

declare(strict_types = 1);

namespace App\Test\Unit\Goal;

use App\Admin\AppAdmin;
use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalRepeatableEnum;
use App\Goal\PortfolioGoalTypeEnum;
use App\Goal\UI\Control\DashboardGoalGroup;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\TestCase;

final class DashboardGoalGroupTest extends TestCase
{

	public function testCalendarPeriodsAreOrderedAndOnlyMatchingDatesShareTime(): void
	{
		$now = new ImmutableDateTime('2024-02-15 13:00');
		$owner = self::createStub(AppAdmin::class);
		$goals = [];
		foreach ([
			['2024-01-01', '2024-12-31', null],
			['2024-02-05', '2024-02-11', PortfolioGoalRepeatableEnum::WEEKLY],
			['2024-02-01', '2024-02-29', PortfolioGoalRepeatableEnum::MONTHLY],
			['2024-02-01', '2024-02-29', null],
			['2024-01-01', '2024-03-31', PortfolioGoalRepeatableEnum::QUARTERLY],
		] as [$start, $end, $repeat]) {
			$goal = new PortfolioGoal(
				$owner,
				new ImmutableDateTime($start),
				new ImmutableDateTime($end),
				PortfolioGoalTypeEnum::TOTAL_INCOME,
				100,
				$repeat,
				$now,
			);
			$goal->start(0, $repeat === null ? 110 : 20, $now);
			$goals[] = $goal;
		}

		$groups = DashboardGoalGroup::fromGoals($goals, $now);
		self::assertCount(4, $groups);
		self::assertSame('Únor 2024', $groups[0]->period);
		self::assertCount(2, $groups[0]->cards);
		self::assertSame(1, $groups[0]->completed);
		self::assertSame(100.0, $groups[0]->cards[1]->progress);
		self::assertSame(15, $groups[0]->elapsedDays);
		self::assertSame(29, $groups[0]->days);
		self::assertSame('14 dní', $groups[0]->remainingTime());
		self::assertSame('Roční cíle', $groups[1]->title);
		self::assertSame(366, $groups[1]->days);
		self::assertSame(12, $groups[1]->ticks);
		self::assertSame('Další cíle portfolia', $groups[2]->title);
		self::assertSame('0 dní', $groups[2]->remainingTime());
		self::assertSame(91, $groups[3]->days);
	}

	public function testTwrKeepsItsValueAndCustomNameWhenTheBarIsEmpty(): void
	{
		$now = new ImmutableDateTime('2027-01-01');
		$owner = self::createStub(AppAdmin::class);
		$end = new ImmutableDateTime('2027-12-31');
		$twr = new PortfolioGoal(
			$owner,
			$now,
			$end,
			PortfolioGoalTypeEnum::ANNUAL_PERFORMANCE,
			5,
			null,
			$now,
			'Můj výnos',
		);
		$twr->start(0, -0.021, $now);
		$portfolio = new PortfolioGoal($owner, $now, $end, PortfolioGoalTypeEnum::PORTFOLIO_VALUE, 1300, null, $now);
		$portfolio->start(1000, 1150, $now);

		[$year] = DashboardGoalGroup::fromGoals([$portfolio, $twr], $now);
		self::assertSame(1, $year->elapsedDays);
		self::assertSame('364 dní', $year->remainingTime());
		[$first, $second] = $year->cards;
		self::assertSame('Můj výnos', $first->title);
		self::assertSame(0.0, $first->progress);
		self::assertSame('-0,02 %', $first->format($twr->getCurrentValue()));
		self::assertSame('5,02 p. b.', $first->format($twr->getRemainingAmount(), true));
		self::assertSame(50.0, $second->progress);
		self::assertSame('1 150 Kč', $second->format($portfolio->getCurrentValue()));
	}

}
