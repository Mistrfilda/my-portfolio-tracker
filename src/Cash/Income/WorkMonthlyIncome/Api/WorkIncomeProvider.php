<?php

declare(strict_types = 1);

namespace App\Cash\Income\WorkMonthlyIncome\Api;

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
	public function get(int $year): array
	{
		$now = $this->clock->createNow();
		$current = $now->getYear() === $year;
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

		return [
			'year' => $year,
			'currency' => 'CZK',
			'total' => array_sum(array_column($items, 'amount')),
			'hours' => array_sum(array_column($items, 'hours')),
			'currentMonth' => $current ? $now->getMonth() : null,
			'workingDaysLeft' => $current ? $this->workingDaysLeft($now) : null,
			'goal' => $current ? $this->goals->findFirstActiveByType(
				PortfolioGoalTypeEnum::MONTHLY_INCOME,
			)?->getGoal() : null,
			'items' => $items,
		];
	}

	private function workingDaysLeft(ImmutableDateTime $now): int
	{
		$count = 0;
		for ($day = $now; $day->getMonth() === $now->getMonth(); $day = $day->addDaysToDatetime(1)) {
			if ((int) $day->format('N') <= 5 && !$this->holidays->isDateTimeHoliday($day)) {
				$count++;
			}
		}

		return $count;
	}

}
