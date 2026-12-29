<?php

declare(strict_types = 1);

namespace App\Goal;

final readonly class PortfolioGoalOverview
{

	/** @var list<int> */
	public array $years;

	/** @var array<string, PortfolioGoal> */
	public array $goals;

	/** @var list<PortfolioGoal> */
	public array $highlights;

	/** @var array<string, array{results: PortfolioGoalResults, months: array<int, list<PortfolioGoal>>, longestStreak: int}> */
	public array $monthly;

	public PortfolioGoalResults $results;

	public PortfolioGoalResults $annualResults;

	public int $year;

	/** @param array<PortfolioGoal> $goals */
	public function __construct(array $goals, int $currentYear, int|null $selectedYear)
	{
		$years = [$currentYear => $currentYear];
		$byYear = [];
		foreach ($goals as $goal) {
			$year = (int) $goal->getEndDate()->format('Y');
			$years[$year] = $year;
			$byYear[$year][$goal->getId()->toString()] = $goal;
		}

		sort($years);
		$this->years = $years;
		$this->year = $selectedYear !== null && in_array($selectedYear, $years, true) ? $selectedYear : $currentYear;
		$selected = $byYear[$this->year] ?? [];
		uasort($selected, static function (PortfolioGoal $a, PortfolioGoal $b): int {
			$byEnd = $b->getEndDate() <=> $a->getEndDate();
			if ($byEnd !== 0) {
				return $byEnd;
			}

			return [$a->getStartDate(), $a->getType()->value] <=> [$b->getStartDate(), $b->getType()->value];
		});
		$this->goals = $selected;
		$this->results = new PortfolioGoalResults($selected);

		$monthly = $annual = $active = [];
		foreach ($selected as $goal) {
			if ($goal->isActive()) {
				$active[] = $goal;
			}

			if ($goal->getRepeatable() === PortfolioGoalRepeatableEnum::MONTHLY) {
				$series = $goal->getName() !== null
					? $goal->getName() . ' · ' . $goal->getType()->format()
					: $goal->getType()->format();
				$monthly[$series][$goal->getEndDate()->getMonth()][] = $goal;
			} elseif ($goal->isCalendarYear()) {
				$annual[] = $goal;
			}
		}

		$groups = [];
		foreach ($monthly as $type => $months) {
			$groups[$type] = [
				'results' => new PortfolioGoalResults(array_merge(...$months)),
				'months' => $months,
				'longestStreak' => self::longestStreak($months),
			];
		}

		$this->monthly = $groups;
		$this->annualResults = new PortfolioGoalResults($annual);
		$this->highlights = $active !== []
			? $active
			: array_values(
				array_filter($annual, PortfolioGoalResults::isClosed(...)),
			);
	}

	public function getChartGoal(string|null $goalId): PortfolioGoal|null
	{
		if ($goalId !== null) {
			return $this->goals[$goalId] ?? null;
		}

		if ($this->results->active > 0) {
			return $this->highlights[0];
		}

		foreach ($this->goals as $goal) {
			if ($goal->getStatistics() !== []) {
				return $goal;
			}
		}

		return array_first($this->goals);
	}

	/** @param array<int, list<PortfolioGoal>> $months */
	private static function longestStreak(array $months): int
	{
		$longest = $current = 0;
		for ($month = 1; $month <= 12; $month++) {
			$completed = isset($months[$month]) && array_all(
				$months[$month],
				static fn (PortfolioGoal $goal): bool => PortfolioGoalResults::isClosed($goal)
					&& $goal->getValueAtEnd() >= $goal->getGoal(),
			);
			$current = $completed ? $current + 1 : 0;
			$longest = max($longest, $current);
		}

		return $longest;
	}

}
