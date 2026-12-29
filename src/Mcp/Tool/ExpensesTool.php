<?php

declare(strict_types = 1);

namespace App\Mcp\Tool;

use App\Asset\Price\Exception\SummaryPriceException;
use App\Cash\Expense\Api\ExpenseOverviewProvider;
use App\Cash\Expense\Bank\BankExpenseRepository;
use App\Cash\Expense\Category\ExpenseCategoryEnum;
use App\Cash\Expense\Category\ExpenseCategoryRepository;
use App\Mcp\Support\McpInvalidInputException;
use App\Mcp\Support\ReportInput;
use Mistrfilda\Datetime\DatetimeFactory;
use const DATE_ATOM;

class ExpensesTool
{

	public function __construct(
		private readonly ExpenseOverviewProvider $overview,
		private readonly BankExpenseRepository $expenses,
		private readonly ExpenseCategoryRepository $categories,
		private readonly DatetimeFactory $clock,
	)
	{
	}

	/** @return array<string, mixed> */
	public function execute(
		int|null $year = null,
		int|null $month = null,
		string $section = 'summary',
		int $offset = 0,
		string|null $category = null,
		int|null $tagId = null,
	): array
	{
		$now = $this->clock->createNow();
		$year ??= $now->getYear();
		ReportInput::period($year, $month);
		ReportInput::bankSection($section, $offset);
		if ($section !== 'transactions' && ($category !== null || $tagId !== null)) {
			throw new McpInvalidInputException('Use category and tagId only with transactions.');
		}

		if (($category !== null && trim($category) === '') || ($tagId !== null && $tagId < 1)) {
			throw new McpInvalidInputException('Use a non-empty category name and a positive tagId.');
		}

		try {
			$data = $this->overview->getExpenses($year, $month);
		} catch (SummaryPriceException) {
			throw new McpInvalidInputException('Unable to sum non-CZK expenses.');
		}

		$context = [
			'generatedAt' => $now->format(DATE_ATOM),
			'section' => $section,
			'year' => $year,
			'month' => $month,
			'currency' => $data['currency'],
		];
		if ($section === 'transactions') {
			$items = [];
			foreach ($data['categories'] as $group) {
				if ($category !== null && $category !== $group['name']) {
					continue;
				}

				foreach ($group['items'] as $item) {
					if ($tagId === null || in_array($tagId, $item['tagIds'], true)) {
						$items[] = ['category' => $group['name'], ...$item];
					}
				}
			}

			usort($items, static fn (array $a, array $b): int => $b['settled'] <=> $a['settled']);
			return [
				...$context,
				'category' => $category,
				'tagId' => $tagId,
				...ReportInput::page($items, $offset),
			];
		}

		$categories = [];
		$lastSettlement = null;
		foreach ($data['categories'] as $group) {
			$categories[] = ['name' => $group['name'], 'amount' => $group['amount'], 'count' => count($group['items'])];
			foreach ($group['items'] as $item) {
				$lastSettlement = max($lastSettlement, $item['settled']);
			}
		}

		return [
			...$context,
			'total' => $data['total'],
			'investments' => $data['investments'],
			'excludingInvestments' => $data['excludingInvestments'],
			'accounts' => $data['accounts'],
			'tags' => $data['tags'],
			'lastSettlementDate' => $lastSettlement,
			'categories' => $categories,
			'totalCount' => array_sum(array_column($categories, 'count')),
			'monthlyComparison' => $this->monthlyComparison($year, $month),
		];
	}

	/** @return list<array<string, int|float|null>> */
	private function monthlyComparison(int $year, int|null $month): array
	{
		$investments = [];
		foreach ($this->categories->findAll() as $category) {
			if ($category->getEnumName() === ExpenseCategoryEnum::INVESTMENT) {
				$investments[$category->getId()] = true;
			}
		}

		$months = [];
		foreach ($this->expenses->findOverviewTotals($year) as $row) {
			$number = $row['month'];
			if ($month !== null && $month !== $number) {
				continue;
			}

			$months[$number] ??= [
				'month' => $number,
				'total' => null,
				'excludingInvestments' => null,
				'previousYearTotal' => null,
				'previousYearExcludingInvestments' => null,
			];
			$current = $row['year'] === $year;
			$total = $current ? 'total' : 'previousYearTotal';
			$excluding = $current ? 'excludingInvestments' : 'previousYearExcludingInvestments';
			$months[$number][$total] = ($months[$number][$total] ?? 0.0) + $row['amount'];
			$cost = isset($investments[$row['category']]) ? 0.0 : $row['amount'];
			$months[$number][$excluding] = ($months[$number][$excluding] ?? 0.0) + $cost;
		}

		ksort($months);
		return array_values($months);
	}

}
