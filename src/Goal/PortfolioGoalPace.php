<?php

declare(strict_types = 1);

namespace App\Goal;

use Mistrfilda\Datetime\Types\ImmutableDateTime;

final readonly class PortfolioGoalPace
{

	public float $elapsedPercent;

	public float $plannedValue;

	public float|null $requiredMonthly;

	public float|null $projectedValue;

	/** @param array{months: list<float>, remaining: float}|null $dividendPlan */
	public function __construct(PortfolioGoal $goal, ImmutableDateTime $date, array|null $dividendPlan)
	{
		$start = $goal->getStartDate();
		$end = $goal->getEndDate()->setTime(0, 0);
		// Compare calendar days even when the API timestamp carries a different UTC offset.
		$day = new ImmutableDateTime($date->format('Y-m-d'), $start->getTimezone());
		$days = (int) $start->diff($end)->days + 1;
		$elapsed = $day < $start ? 0 : min($days, (int) $start->diff($day)->days + 1);
		$fraction = $elapsed / $days;
		$this->elapsedPercent = $fraction * 100;
		// Apportion the annual target by the default forecast's net cash flow each month.
		if ($dividendPlan !== null && $day >= $start && $day < $end) {
			$months = $dividendPlan['months'];
			$total = array_sum($months);
			if ($total > 0) {
				$index = $day->getMonth() - 1;
				$fraction = (array_sum(array_slice($months, 0, $index))
					+ $months[$index] * $day->getDay() / (int) $day->format('t')) / $total;
			}
		}

		$base = $goal->getValueAtStart();
		$this->plannedValue = $base + ($goal->getGoal() - $base) * $fraction;
		$this->projectedValue = $dividendPlan !== null ? $goal->getCurrentValue() + $dividendPlan['remaining'] : null;
		$monthsLeft = ($end->getYear() - $day->getYear()) * 12 + $end->getMonth() - $day->getMonth() + 1;
		$this->requiredMonthly = $day <= $end && $goal->getRemainingAmount() > 0 && in_array($goal->getType(), [
			PortfolioGoalTypeEnum::OWN_CONTRIBUTIONS,
			PortfolioGoalTypeEnum::TOTAL_INVESTED_AMOUNT,
			PortfolioGoalTypeEnum::TOTAL_INCOME,
		], true) ? $goal->getRemainingAmount() / $monthsLeft : null;
	}

	public function isAtRisk(PortfolioGoal $goal): bool
	{
		if ($this->elapsedPercent < 50 || $this->elapsedPercent >= 100 || $goal->getRemainingAmount() <= 0) {
			return false;
		}

		return $this->projectedValue !== null
			? $this->projectedValue < $goal->getGoal()
			: $this->plannedValue - $goal->getCurrentValue() >= 0.1 * abs($goal->getGoal() - $goal->getValueAtStart());
	}

}
