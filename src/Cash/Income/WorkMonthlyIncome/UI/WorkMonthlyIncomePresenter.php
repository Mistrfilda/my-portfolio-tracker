<?php

declare(strict_types = 1);

namespace App\Cash\Income\WorkMonthlyIncome\UI;

use App\Cash\Income\WorkMonthlyIncome\WorkIncomePlan;
use App\Cash\Income\WorkMonthlyIncome\WorkMonthlyIncomeFacade;
use App\Cash\Income\WorkMonthlyIncome\WorkMonthlyIncomeRepository;
use App\Goal\PortfolioGoalRepository;
use App\Goal\PortfolioGoalTypeEnum;
use App\UI\Base\BaseAdminPresenter;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Holiday\CzechHolidayService;
use Nette\Application\Attributes\Persistent;
use Nette\Utils\Json;

/**
 * @property-read WorkMonthlyIncomeTemplate $template
 */
class WorkMonthlyIncomePresenter extends BaseAdminPresenter
{

	public const DEFAULT_YEAR = 2026;

	#[Persistent]
	public int $selectedYear = self::DEFAULT_YEAR;

	public function __construct(
		private WorkMonthlyIncomeRepository $workMonthlyIncomeRepository,
		private DatetimeFactory $datetimeFactory,
		private CzechHolidayService $czechHolidayService,
		private WorkMonthlyIncomeFacade $workMonthlyIncomeFacade,
		private PortfolioGoalRepository $portfolioGoalRepository,
	)
	{
		parent::__construct();
	}

	public function renderDefault(int $selectedYear = self::DEFAULT_YEAR): void
	{
		$now = $this->datetimeFactory->createNow();
		$this->template->heading = 'Přehled příjmů';
		$current = $this->workMonthlyIncomeRepository->getByYearAndMonth($now->getYear(), $now->getMonth())
			?? $this->workMonthlyIncomeFacade->createBlank($now->getYear(), $now->getMonth());

		$this->template->currentMonthWorkIncome = $current;
		$this->template->selectedYear = $selectedYear;
		$this->template->yearOptions = [2024, 2025, 2026, 2027];
		$rows = $this->workMonthlyIncomeRepository->findAll($selectedYear);
		$this->template->workMonthlyIncomes = $rows;
		$this->template->history = new WorkIncomeHistory(
			$selectedYear,
			$rows,
			$this->workMonthlyIncomeRepository->findAll($selectedYear - 1),
		);

		$earned = $current->getSummaryPrice()->getPrice();
		$goal = $this->portfolioGoalRepository->findFirstActiveByType(
			PortfolioGoalTypeEnum::MONTHLY_INCOME,
		)?->getGoal();
		$goal = $goal !== null && $goal > 0 ? $goal : null;
		$plan = new WorkIncomePlan($now, $this->czechHolidayService, $goal);
		$goals = $plan->milestones;
		$weekdays = [
			'Mon' => 'Po',
			'Tue' => 'Út',
			'Wed' => 'St',
			'Thu' => 'Čt',
			'Fri' => 'Pá',
			'Sat' => 'So',
			'Sun' => 'Ne',
		];
		$days = [];
		foreach ($plan->workingDays as $date) {
			$days[] = $weekdays[$date->format('D')] . ' ' . $date->format('j.');
		}

		$reached = array_filter($goals, static fn (float $value): bool => $value <= $earned);
		$next = $goals[count($reached)] ?? null;
		$this->template->workingDays = $days;
		$this->template->goals = $goals;
		$this->template->visibleGoals = array_slice($goals, max(0, min(count($goals) - 5, count($reached) - 1)), 5);
		$this->template->hours = WorkIncomePlan::HOURS;
		$this->template->activeGoal = $goal;
		$this->template->activeGoalProgressPercentage = $goal === null ? null : round($earned / $goal * 100, 1);
		$this->template->plan = Json::encode([
			'hours' => $current->getHours(),
			'rate' => $current->getHourlyRate(),
			'goal' => $goal,
			'next' => $next,
			'maxGoal' => max($goals),
			'days' => count($days),
			'calendarDays' => $plan->calendarDays,
		]);
	}

	public function handleSetYear(int $selectedYear = self::DEFAULT_YEAR): void
	{
		$this->selectedYear = $selectedYear;
		$this->invalidatePage();
	}

}
