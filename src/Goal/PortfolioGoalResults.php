<?php

declare(strict_types = 1);

namespace App\Goal;

final readonly class PortfolioGoalResults
{

	public int $closed;

	public int $successful;

	public int $active;

	public int $activeAboveTarget;

	public float|null $successRate;

	/** @param array<PortfolioGoal> $goals */
	public function __construct(array $goals)
	{
		$closed = $successful = $active = $activeAboveTarget = 0;
		foreach ($goals as $goal) {
			if ($goal->isActive()) {
				$active++;
				if ($goal->getCurrentValue() >= $goal->getGoal()) {
					$activeAboveTarget++;
				}
			} elseif (self::isClosed($goal)) {
				$closed++;
				if ($goal->getValueAtEnd() >= $goal->getGoal()) {
					$successful++;
				}
			}
		}

		$this->closed = $closed;
		$this->successful = $successful;
		$this->active = $active;
		$this->activeAboveTarget = $activeAboveTarget;
		$this->successRate = $closed === 0 ? null : $successful / $closed * 100;
	}

	public static function isClosed(PortfolioGoal $goal): bool
	{
		// New goals are inactive too. Older completed goals may predate daily statistics.
		return !$goal->isActive() && (
			$goal->getStatistics() !== [] || $goal->getValueAtStart() !== 0.0 || $goal->getValueAtEnd() !== 0.0
		);
	}

}
