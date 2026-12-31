<?php

declare(strict_types = 1);

namespace App\Api;

use App\FinancialIndependence\FinancialIndependenceCalculationInput;
use App\FinancialIndependence\FinancialIndependenceCalculationResult;
use App\FinancialIndependence\FinancialIndependenceCalculator;
use App\Utils\TypeValidator;
use InvalidArgumentException;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

final readonly class IndependenceScenario
{

	public FinancialIndependenceCalculationInput $input;

	public FinancialIndependenceCalculationResult $result;

	/** @param array<mixed> $values */
	public function __construct(
		array $values,
		private ImmutableDateTime $today,
		FinancialIndependenceCalculator $calculator,
	)
	{
		$input = new FinancialIndependenceCalculationInput(
			TypeValidator::validateFloat($values['currentPortfolioValueCzk']),
			TypeValidator::validateFloat($values['targetMonthlyExpensesCzk']),
			TypeValidator::validateFloat($values['monthlyContributionCzk']),
			TypeValidator::validateFloat($values['annualNominalReturnPercentage']),
			TypeValidator::validateFloat($values['annualInflationPercentage']),
			TypeValidator::validateFloat($values['annualCostPercentage']),
			TypeValidator::validateFloat($values['withdrawalRatePercentage']),
			TypeValidator::validateInt($values['birthYear']),
			TypeValidator::validateInt($values['plannedLifespanAge']),
		);
		$year = $today->getYear();
		if (
			$input->birthYear < 1900 || $input->birthYear > $year
			|| $input->plannedLifespanAge < 1 || $input->plannedLifespanAge > 100
			|| $input->withdrawalRatePercentage / 100 <= 0
		) {
			throw new InvalidArgumentException('Invalid projection parameters.');
		}

		$this->input = $input;
		$this->result = $calculator->calculate($input, ($input->birthYear + $input->plannedLifespanAge - $year) * 12);
		if (!is_finite($this->result->netRealAnnualReturnPercentage)) {
			throw new InvalidArgumentException('Invalid growth rate.');
		}

		foreach ($this->result->projectionPoints as $point) {
			if (!is_finite($point->portfolioValueCzk)) {
				throw new InvalidArgumentException('Invalid projection value.');
			}
		}
	}

	/** @return array<string, mixed> */
	public function summary(): array
	{
		$months = $this->result->monthsToTarget;
		$date = $months === null ? null : $this->today->addMonthsToDatetime($months);
		return [
			'withdrawalRatePercentage' => $this->input->withdrawalRatePercentage,
			'targetPortfolioValueCzk' => $this->result->targetPortfolioValueCzk,
			'currentMonthlyWithdrawalCzk' => $this->result->currentMonthlyWithdrawalCzk,
			'portfolioGapCzk' => $this->result->portfolioGapCzk,
			'fundedPercentage' => $this->result->fundedPercentage,
			'monthsToTarget' => $months,
			'targetDate' => $date?->format('Y-m-d'),
			'targetAge' => $date === null ? null : $date->getYear() - $this->input->birthYear,
		];
	}

}
