<?php

declare(strict_types = 1);

namespace App\Cash\Income\WorkMonthlyIncome\UI;

use App\Cash\Income\WorkMonthlyIncome\WorkMonthlyIncome;
use Nette\Utils\Json;

final readonly class WorkIncomeHistory
{

	public string $chart;

	public float $hours;

	public float $amount;

	/**
	 * @param array<WorkMonthlyIncome> $current
	 * @param array<WorkMonthlyIncome> $previous
	 */
	public function __construct(int $year, array $current, array $previous)
	{
		$amounts = $hours = [$year => array_fill(0, 12, null), $year - 1 => array_fill(0, 12, null)];
		$last = 0;
		foreach (array_merge($current, $previous) as $row) {
			$amounts[$row->getYear()][$row->getMonth() - 1] = $row->getSummaryPrice()->getPrice();
			$hours[$row->getYear()][$row->getMonth() - 1] = $row->getHours();
			if ($row->getYear() === $year) {
				$last = max($last, $row->getMonth());
			}
		}

		$this->hours = array_sum($hours[$year]);
		$this->amount = array_sum($amounts[$year]);
		$this->chart = Json::encode([
			'year' => $year,
			'month' => $last,
			'months' => $last,
			'current' => $amounts[$year],
			'previous' => $amounts[$year - 1],
			'hours' => $hours[$year],
			'previousHours' => $hours[$year - 1],
		]);
	}

}
