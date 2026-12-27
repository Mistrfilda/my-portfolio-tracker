<?php

declare(strict_types = 1);

namespace App\Cash\Income\WorkMonthlyIncome\UI;

use App\Cash\Income\WorkMonthlyIncome\WorkMonthlyIncome;
use App\UI\Base\BaseAdminPresenterTemplate;

class WorkMonthlyIncomeTemplate extends BaseAdminPresenterTemplate
{

	public WorkMonthlyIncome $currentMonthWorkIncome;

	/** @var array<WorkMonthlyIncome> */
	public array $workMonthlyIncomes;

	/** @var list<int> */
	public array $yearOptions;

	public int $selectedYear;

	public WorkIncomeHistory $history;

	public string $plan;

	/** @var list<string> */
	public array $workingDays;

	/** @var list<float|int> */
	public array $goals;

	/** @var list<float|int> */
	public array $visibleGoals;

	/** @var list<int> */
	public array $hours;

	public float|null $activeGoal;

	public float|null $activeGoalProgressPercentage;

}
