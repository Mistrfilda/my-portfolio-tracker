<?php

declare(strict_types = 1);

namespace App\Test\Unit\Mcp\Tool;

use App\Admin\AppAdmin;
use App\Goal\Api\PortfolioGoalSerializer;
use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalRepository;
use App\Goal\PortfolioGoalTypeEnum;
use App\Mcp\Tool\PortfolioGoalsTool;
use App\Utils\TypeValidator;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\TestCase;

class PortfolioGoalsToolTest extends TestCase
{

	public function testFilteringPreservesYearlyResultsAndHistoryIsPagedSeparately(): void
	{
		$now = new ImmutableDateTime('2026-09-01');
		$clock = self::createStub(DatetimeFactory::class);
		$clock->method('createNow')->willReturn($now);
		$owner = self::createStub(AppAdmin::class);
		$start = new ImmutableDateTime('2026-01-01');
		$end = new ImmutableDateTime('2026-12-31');
		$active = new PortfolioGoal($owner, $start, $end, PortfolioGoalTypeEnum::ANNUAL_PERFORMANCE, 8, null, $start);
		$active->start(0, 0, $start);
		for ($i = 1; $i <= 20; $i++) {
			$active->updateCurrentValue(-2, $start->addDaysToDatetime($i));
		}

		$planned = new PortfolioGoal($owner, $end, $end, PortfolioGoalTypeEnum::TOTAL_INCOME, 100, null, $now);
		$closed = new PortfolioGoal($owner, $start, $now, PortfolioGoalTypeEnum::TOTAL_INCOME, 100, null, $start);
		$closed->end(110, $now);
		$repository = self::createStub(PortfolioGoalRepository::class);
		$repository->method('findAll')->willReturn([$active, $planned, $closed]);
		$repository->method('getById')->willReturn($active);
		$tool = new PortfolioGoalsTool($repository, new PortfolioGoalSerializer(), $clock);

		$summary = $tool->execute(status: 'active');
		self::assertSame(1, $summary['totalCount']);
		self::assertSame(1, $summary['atRiskCount']);
		self::assertSame(100.0, TypeValidator::validateArray($summary['results'])['successRate']);
		$id = $active->getId()->toString();
		$detail = $tool->execute(goalId: $id);
		self::assertTrue($detail['atRisk']);
		$goal = TypeValidator::validateArray($detail['goal']);
		self::assertSame('percent', $goal['unit']);
		self::assertSame(-25.0, $goal['completionPercent']);
		$history = TypeValidator::validateArray($detail['history']);
		self::assertSame(20, $history['nextOffset']);
		$last = TypeValidator::validateArray($tool->execute(goalId: $id, offset: 20)['history']);
		self::assertNull($last['nextOffset']);
		self::assertSame(['2026-01-21'], array_column(TypeValidator::validateArray($last['items']), 'date'));
	}

}
