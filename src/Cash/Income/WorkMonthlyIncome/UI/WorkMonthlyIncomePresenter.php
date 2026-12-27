<?php

declare(strict_types = 1);

namespace App\Cash\Income\WorkMonthlyIncome\UI;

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

		$daysLeft = $now->modify('last day of this month')->getDay() - $now->getDay() + 1;
		$weekdays = ['Mon' => 'Po', 'Tue' => 'Út', 'Wed' => 'St', 'Thu' => 'Čt', 'Fri' => 'Pá'];
		$days = [];
		for ($i = 0; $i < $daysLeft; $i++) {
			$date = $now->addDaysToDatetime($i);
			$weekday = $weekdays[$date->format('D')] ?? null;
			if ($weekday !== null && !$this->czechHolidayService->isDateTimeHoliday($date)) {
				$days[] = $weekday . ' ' . $date->format('j.');
			}
		}

		$earned = $current->getSummaryPrice()->getPrice();
		$goal = $this->portfolioGoalRepository->findFirstActiveByType(
			PortfolioGoalTypeEnum::MONTHLY_INCOME,
		)?->getGoal();
		$goal = $goal !== null && $goal > 0 ? $goal : null;
		$goals = array_map('floatval', self::MONEY_GOALS);
		if ($goal !== null && !in_array($goal, $goals, true)) {
			$goals[] = $goal;
			sort($goals);
		}

		$reached = array_filter($goals, static fn (float $value): bool => $value <= $earned);
		$next = $goals[count($reached)] ?? null;
		$this->template->workingDays = $days;
		$this->template->goals = $goals;
		$this->template->visibleGoals = array_slice($goals, max(0, min(count($goals) - 5, count($reached) - 1)), 5);
		$this->template->hours = self::HOURS;
		$this->template->activeGoal = $goal;
		$this->template->activeGoalProgressPercentage = $goal === null ? null : round($earned / $goal * 100, 1);
		$this->template->plan = Json::encode([
			'hours' => $current->getHours(),
			'rate' => $current->getHourlyRate(),
			'goal' => $goal,
			'next' => $next,
			'maxGoal' => max($goals),
			'days' => count($days),
			'calendarDays' => $daysLeft,
		]);
	}

	public function handleSetYear(int $selectedYear = self::DEFAULT_YEAR): void
	{
		$this->selectedYear = $selectedYear;
		$this->invalidatePage();
	}

}
