<?php

declare(strict_types = 1);

namespace App\Cash\Income\WorkMonthlyIncome\Api;

use App\Cash\Income\WorkMonthlyIncome\WorkIncomePlan;
use App\Cash\Income\WorkMonthlyIncome\WorkMonthlyIncomeRepository;
use App\Goal\PortfolioGoalRepository;
use App\Goal\PortfolioGoalTypeEnum;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Holiday\CzechHolidayService;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use const DATE_ATOM;

final readonly class WorkIncomeProvider
{

	public function __construct(
		private WorkMonthlyIncomeRepository $incomes,
		private PortfolioGoalRepository $goals,
		private DatetimeFactory $clock,
		private CzechHolidayService $holidays,
	)
	{
	}

	/** @return array<string, mixed> */
	public function get(int $year, bool $includePlan = false): array
	{
		$now = $this->clock->createNow();
		$current = $now->getYear() === $year;
		$items = $this->items($year);
		$goal = $current || $includePlan ? $this->goals->findFirstActiveByType(
			PortfolioGoalTypeEnum::MONTHLY_INCOME,
		)?->getGoal() : null;
		$plan = new WorkIncomePlan($now, $this->holidays, $goal);

		$data = [
			'year' => $year,
			'currency' => 'CZK',
			'total' => array_sum(array_column($items, 'amount')),
			'hours' => array_sum(array_column($items, 'hours')),
			'currentMonth' => $current ? $now->getMonth() : null,
			'workingDaysLeft' => $current ? count($plan->workingDays) : null,
			'goal' => $current ? $goal : null,
			'items' => $items,
		];

		if ($includePlan) {
			$live = $this->incomes->getByYearAndMonth($now->getYear(), $now->getMonth());
			$data['previous'] = $this->items($year - 1);
			$data['plan'] = [
				'today' => $now->format('Y-m-d'),
				'calendarDays' => $plan->calendarDays,
				'workingDays' => array_map(
					static fn (ImmutableDateTime $date): string => $date->format('Y-m-d'),
					$plan->workingDays,
				),
				'goal' => $goal,
				'milestones' => $plan->milestones,
				'hourOptions' => WorkIncomePlan::HOURS,
				'hours' => $live?->getHours() ?? 0,
				'hourlyRate' => $live?->getHourlyRate(),
				'amount' => $live?->getSummaryPrice()->getPrice() ?? 0,
				'updatedAt' => $live?->getUpdatedAt()->format(DATE_ATOM),
			];
		}

		return $data;
	}

	/** @return list<array<string, mixed>> */
	private function items(int $year): array
	{
		$items = [];
		foreach ($this->incomes->findAll($year) as $income) {
			$items[] = [
				'month' => $income->getMonth(),
				'hours' => $income->getHours(),
				'hourlyRate' => $income->getHourlyRate(),
				'amount' => $income->getSummaryPrice()->getPrice(),
				'updatedAt' => $income->getUpdatedAt()->format(DATE_ATOM),
			];
		}

		return $items;
	}

}
