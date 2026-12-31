<?php

declare(strict_types = 1);

namespace App\Cash\Expense\UI\Control;

use App\Cash\Expense\Category\ExpenseCategory;
use App\Cash\Expense\Category\ExpenseCategoryEnum;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Json;

final readonly class ExpenseOverviewTrend
{

	public string $chart;

	/** @var array<string, mixed> */
	public array $series;

	public bool $hasData;

	public int $categoryCount;

	/** @var list<ExpenseCategoryComparison> */
	public array $categories;

	public float $difference;

	public float $largestAmount;

	public float $largestChange;

	/**
	 * @param list<array{year: int, month: int, category: int, amount: float}> $totals
	 * @param array<ExpenseCategory> $categories
	 */
	public function __construct(
		public int $year,
		public int|null $month,
		array $totals,
		array $categories,
		ImmutableDateTime $now,
	)
	{
		$byId = [];
		foreach ($categories as $category) {
			$byId[$category->getId()] = $category;
		}

		$empty = array_fill(0, 12, 0.0);
		$spending = $investments = [$year => $empty, $year - 1 => $empty];
		$amounts = [];
		$months = $year === $now->getYear() ? $now->getMonth() : 12;
		$selected = [];
		$hasData = false;
		foreach ($totals as $row) {
			$id = $row['category'];
			$period = $row['year'];
			$index = $row['month'] - 1;
			// Outgoing payments are negative in the ledger. Refunds reduce spending.
			$cost = -$row['amount'];
			if ($period === $year) {
				$hasData = true;
				$months = max($months, $row['month']);
				if ($month === null || $row['month'] === $month) {
					$selected[$id] = true;
				}
			}

			if (($byId[$id] ?? null)?->getEnumName() === ExpenseCategoryEnum::INVESTMENT) {
				$investments[$period][$index] += $cost;
			} else {
				$spending[$period][$index] += $cost;
			}
		}

		foreach ($totals as $row) {
			if ($month !== null ? $row['month'] !== $month : $row['month'] > $months) {
				continue;
			}

			$id = $row['category'];
			$amounts[$id] ??= [$year => 0.0, $year - 1 => 0.0];
			$amounts[$id][$row['year']] -= $row['amount'];
		}

		$this->hasData = $hasData;
		$this->categoryCount = count($selected);
		$this->series = [
			'year' => $year,
			'month' => $month,
			'months' => $months,
			'current' => $spending[$year],
			'previous' => $spending[$year - 1],
			'investments' => $investments[$year],
			'previousInvestments' => $investments[$year - 1],
		];
		$this->chart = Json::encode($this->series);

		$current = array_sum(array_column($amounts, $year));
		$rows = [];
		$largestAmount = $largestChange = $difference = 0.0;
		foreach ($amounts as $id => $pair) {
			$row = new ExpenseCategoryComparison(
				$byId[$id] ?? null,
				$pair[$year],
				$pair[$year - 1],
				$current,
				isset($selected[$id]),
			);
			$rows[] = $row;
			$largestAmount = max($largestAmount, abs($row->amount));
			$largestChange = max($largestChange, abs($row->change));
			$difference += $row->change;
		}

		usort($rows, static fn (ExpenseCategoryComparison $a, ExpenseCategoryComparison $b): int =>
			$b->amount <=> $a->amount);
		$this->categories = $rows;
		$this->difference = $difference;
		$this->largestAmount = $largestAmount;
		$this->largestChange = $largestChange;
	}

}
