<?php

declare(strict_types = 1);

namespace App\Goal\UI;

use App\Goal\PortfolioGoal;
use App\UI\Control\Chart\ChartData;
use App\UI\Control\Chart\ChartDataProvider;
use App\UI\Control\Chart\ChartDataSet;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

final readonly class PortfolioGoalChartDataProvider implements ChartDataProvider
{

	public function __construct(private PortfolioGoal $goal)
	{
	}

	public function getChartData(): ChartDataSet
	{
		$values = new ChartData('Dosažená hodnota', false);
		$target = new ChartData('Cíl', false);
		$plan = new ChartData('Plán', false);
		$statistics = $this->goal->getStatistics();
		ksort($statistics);
		foreach ($statistics as $date => $value) {
			$day = new ImmutableDateTime($date);
			$label = $day->format('j. n. Y');
			$values->add($label, $value);
			$target->add($label, $this->goal->getGoal());
			$plan->add($label, $this->goal->getPace($day)->plannedValue);
		}

		$unit = $this->goal->getType()->isPercentage() ? '%' : $this->goal->getCurrency()->value;
		return new ChartDataSet([$values, $target, $plan], ' ' . $unit);
	}

	/** @param array<string, string> $parameters */
	public function processParametersFromRequest(array $parameters): void
	{
		// The selected goal belongs to the current user's annual overview.
	}

	public function getIdForChart(): string
	{
		return 'portfolio-goal-history';
	}

}
