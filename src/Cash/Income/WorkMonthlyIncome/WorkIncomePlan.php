<?php

declare(strict_types = 1);

namespace App\Cash\Income\WorkMonthlyIncome;

use Mistrfilda\Datetime\Holiday\CzechHolidayService;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

final readonly class WorkIncomePlan
{

	public const MONEY_GOALS = [
		90000,
		95000,
		100000,
		105000,
		110000,
		115000,
		120000,
		125000,
		130000,
		135000,
		140000,
		145000,
	];

	public const HOURS = [
		80,
		90,
		100,
		105,
		110,
		115,
		120,
		125,
		130,
		135,
		140,
		145,
		150,
		155,
		160,
		165,
		170,
		175,
	];

	public int $calendarDays;

	/** @var list<ImmutableDateTime> */
	public array $workingDays;

	/** @var non-empty-list<float> */
	public array $milestones;

	public function __construct(ImmutableDateTime $now, CzechHolidayService $holidays, float|null $goal)
	{
		$this->calendarDays = $now->modify('last day of this month')->getDay() - $now->getDay() + 1;
		$days = [];
		for ($i = 0; $i < $this->calendarDays; $i++) {
			$date = $now->addDaysToDatetime($i);
			if ((int) $date->format('N') <= 5 && !$holidays->isDateTimeHoliday($date)) {
				$days[] = $date;
			}
		}

		$this->workingDays = $days;
		$goals = array_map('floatval', self::MONEY_GOALS);
		if ($goal !== null && $goal > 0 && !in_array($goal, $goals, true)) {
			$goals[] = $goal;
			sort($goals);
		}

		$this->milestones = $goals;
	}

}
