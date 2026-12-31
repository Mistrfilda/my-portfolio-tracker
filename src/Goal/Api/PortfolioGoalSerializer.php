<?php

declare(strict_types = 1);

namespace App\Goal\Api;

use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalOverview;
use App\Goal\PortfolioGoalResults;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use const DATE_ATOM;

class PortfolioGoalSerializer
{

	/** @return array<string, mixed> */
	public function overview(PortfolioGoalOverview $overview, ImmutableDateTime $now): array
	{
		$monthly = [];
		foreach ($overview->monthly as $name => $group) {
			$months = [];
			for ($month = 1; $month <= 12; $month++) {
				$months[] = array_map(
					static fn (PortfolioGoal $goal): string => $goal->getId()->toString(),
					$group['months'][$month] ?? [],
				);
			}

			$monthly[] = [
				'name' => $name,
				'longestStreak' => $group['longestStreak'],
				'results' => $this->results($group['results']),
				'months' => $months,
			];
		}

		$items = [];
		foreach ($overview->goals as $goal) {
			$items[] = $this->item($goal, $now) + ['history' => $this->history($goal)];
		}

		return [
			'generatedAt' => $now->format(DATE_ATOM),
			'year' => $overview->year,
			'years' => $overview->years,
			'results' => $this->results($overview->results),
			'annualResults' => $this->results($overview->annualResults),
			'monthly' => $monthly,
			'items' => $items,
		];
	}

	/** @return array{goal: array<string, mixed>, status: string, finalValue: float|null} */
	public function item(PortfolioGoal $goal, ImmutableDateTime $now): array
	{
		$closed = PortfolioGoalResults::isClosed($goal);
		return [
			'goal' => $this->serialize($goal, $now),
			'status' => $goal->isActive() ? 'active' : ($closed ? 'closed' : 'planned'),
			'finalValue' => $closed ? $goal->getValueAtEnd() : null,
		];
	}

	/** @return list<array{date: string, value: int|float, plannedValue: float}> */
	public function history(PortfolioGoal $goal): array
	{
		$statistics = $goal->getStatistics();
		ksort($statistics);
		$history = [];
		foreach ($statistics as $date => $value) {
			$history[] = [
				'date' => $date,
				'value' => $value,
				'plannedValue' => $goal->getPace(new ImmutableDateTime($date))->plannedValue,
			];
		}

		return $history;
	}

	/** @return array<string, int|float|null> */
	public function results(PortfolioGoalResults $results): array
	{
		return [
			'closed' => $results->closed,
			'successful' => $results->successful,
			'active' => $results->active,
			'activeAboveTarget' => $results->activeAboveTarget,
			'successRate' => $results->successRate,
		];
	}

	/** @return array<string, mixed> */
	public function serialize(PortfolioGoal $goal, ImmutableDateTime|null $now = null): array
	{
		return [
			'id' => $goal->getId()->toString(),
			'type' => $goal->getType()->value,
			'name' => $goal->getName(),
			...($goal->getScenario() === null ? [] : ['hasScenario' => true]),
			'unit' => $goal->getType()->isPercentage() ? 'percent' : 'currency',
			'pace' => $goal->isActive() ? (array) $goal->getPace($now ?? $goal->getUpdatedAt()) : null,
			'currency' => $goal->getCurrency()->value,
			'startDate' => $goal->getStartDate()->format('Y-m-d'),
			'endDate' => $goal->getEndDate()->format('Y-m-d'),
			'repeatable' => $goal->getRepeatable()?->value,
			'valueAtStart' => $goal->getValueAtStart(),
			'currentValue' => $goal->getCurrentValue(),
			'targetValue' => $goal->getGoal(),
			'completionPercent' => $goal->getCompletionPercentage(),
			'remainingAmount' => $goal->getRemainingAmount(),
			'updatedAt' => $goal->getUpdatedAt()->format(DATE_ATOM),
		];
	}

}
