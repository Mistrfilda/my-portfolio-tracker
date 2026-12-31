<?php

declare(strict_types = 1);

namespace App\Cash\Expense\Api;

use App\Admin\CurrentAppAdminGetter;
use App\Asset\Price\SummaryPrice;
use App\Cash\Bank\Account\BankAccountRepository;
use App\Cash\Bank\Account\BankAccountTypeEnum;
use App\Cash\Expense\Bank\BankExpenseRepository;
use App\Cash\Expense\Category\ExpenseCategoryEnum;
use App\Cash\Expense\Category\ExpenseCategoryRepository;
use App\Cash\Expense\UI\Control\ExpenseCategoryComparison;
use App\Cash\Expense\UI\Control\ExpenseOverviewDataSet;
use App\Cash\Expense\UI\Control\ExpenseOverviewTrend;
use App\Cash\Income\Bank\BankIncomeRepository;
use App\Cash\Income\WorkMonthlyIncome\WorkMonthlyIncomeRepository;
use App\Currency\CurrencyConversionFacade;
use App\Currency\CurrencyEnum;
use App\Stock\Dividend\Record\StockAssetDividendRecordRepository;
use Doctrine\ORM\NoResultException;
use Mistrfilda\Datetime\DatetimeFactory;

final readonly class ExpenseOverviewProvider
{

	public function __construct(
		private CurrentAppAdminGetter $currentUser,
		private ExpenseCategoryRepository $categories,
		private DatetimeFactory $clock,
		private BankExpenseRepository $expenses,
		private BankAccountRepository $accounts,
		private BankIncomeRepository $income,
		private WorkMonthlyIncomeRepository $workIncome,
		private StockAssetDividendRecordRepository $dividends,
		private CurrencyConversionFacade $conversion,
	)
	{
	}

	/** @return array<string, mixed> */
	public function get(int $year, int|null $month): array
	{
		$expenses = $this->getExpenses($year, $month);
		$personal = new SummaryPrice(CurrencyEnum::CZK);
		$work = new SummaryPrice(CurrencyEnum::CZK);
		$incomes = $this->income->findByYearAndMonthAndBankAccountType($year, $month, BankAccountTypeEnum::PERSONAL);
		foreach ($incomes as $income) {
			$personal->addBankIncome($income);
		}

		foreach ($this->workIncome->findByYearAndMonth($year, $month) as $income) {
			$work->addWorkMonthlyIncome($income);
		}

		$trend = new ExpenseOverviewTrend(
			$year,
			$month,
			$this->expenses->findOverviewTotals($year),
			$this->categories->findAll(),
			$this->clock->createNow(),
		);
		$series = $trend->series;
		unset($series['year'], $series['month']);
		$series['categories'] = array_map(static fn (ExpenseCategoryComparison $row): array => [
			'name' => $row->category?->getEnumName()->format() ?? 'Bez hlavního tagu',
			'amount' => $row->amount,
			'change' => $row->change,
			'relativeChange' => $row->relativeChange,
		], $trend->categories);

		return [
			...$expenses,
			'trend' => $series,
			'personalIncome' => $personal->getPrice(),
			'workIncome' => $work->getPrice(),
			'dividendIncome' => $this->dividendIncome($year, $month),
		];
	}

	/**
	 * @return array{
	 *     year: int, month: int|null, currency: string, total: float, investments: float, excludingInvestments: float,
	 *     accounts: list<array{name: string, amount: float}>,
	 *     tags: list<array{id: int, name: string, amount: float, count: int}>,
	 *     categories: list<array{name: string, amount: float, items: list<array{
	 *         settled: string|null, transaction: string|null, account: string, type: string,
	 *         mainTag: string|null, tagIds: list<int>, amount: float
	 *     }>}>
	 * }
	 */
	public function getExpenses(int $year, int|null $month): array
	{
		$owner = $this->currentUser->getAppAdmin();
		$data = new ExpenseOverviewDataSet($this->expenses->findForOverview($year, $month));
		$accounts = [];
		foreach ($this->accounts->findAll() as $account) {
			$accounts[$account->getId()->toString()] = ['name' => $account->getFormattedName(), 'amount' => 0.0];
		}

		$tags = [];
		foreach ($data->otherTags as $summary) {
			if (!$summary->tag->getAppAdmin()->getId()->equals($owner->getId())) {
				continue;
			}

			$id = $summary->tag->getId();
			$tags[$id] = [
				'id' => $id,
				'name' => $summary->tag->getName(),
				'amount' => $summary->summaryPrice->getPrice(),
				'count' => $summary->summaryPrice->getCounter(),
			];
		}

		$categories = [];
		$investments = 0.0;
		foreach ($data->groups as $group) {
			$items = [];
			foreach ($group->getExpenses() as $expense) {
				$account = $expense->getBankAccount();
				$accountId = $account->getId()->toString();
				$accounts[$accountId] ??= ['name' => $account->getFormattedName(), 'amount' => 0.0];
				$accounts[$accountId]['amount'] += $expense->getAmount();
				$ids = [];
				foreach ($expense->getOtherTags() as $tag) {
					if (isset($tags[$tag->getId()])) {
						$ids[] = $tag->getId();
					}
				}

				$main = $expense->getMainTag();
				$items[] = [
					'settled' => $expense->getSettlementDate()?->format('Y-m-d'),
					'transaction' => $expense->getTransactionDate()?->format('Y-m-d'),
					'account' => $account->getFormattedName(),
					'type' => $expense->getBankTransactionType()->format(),
					'mainTag' => $main !== null && $main->getAppAdmin()->getId()->equals($owner->getId())
						? $main->getName()
						: null,
					'tagIds' => $ids,
					'amount' => $expense->getAmount(),
				];
			}

			$amount = $group->getSummaryPrice()->getPrice();
			if ($group->getExpenseCategory()?->getEnumName() === ExpenseCategoryEnum::INVESTMENT) {
				$investments += $amount;
			}

			$categories[] = ['name' => $group->getCategoryName(), 'amount' => $amount, 'items' => $items];
		}

		$total = $data->selectedSummaryPrice->getPrice();
		return [
			'year' => $year,
			'month' => $month,
			'currency' => 'CZK',
			'total' => $total,
			'investments' => $investments,
			'excludingInvestments' => $total - $investments,
			'accounts' => array_values($accounts),
			'tags' => array_values($tags),
			'categories' => $categories,
		];
	}

	private function dividendIncome(int $year, int|null $month): float|null
	{
		$total = 0.0;
		foreach ($this->dividends->findByYearAndMonth($year, $month) as $dividend) {
			try {
				$total += $this->conversion->getConvertedSummaryPrice(
					$dividend->getSummaryPrice(),
					CurrencyEnum::CZK,
					$dividend->getStockAssetDividend()->getExDate(),
				)->getPrice();
			} catch (NoResultException) {
				return null;
			}
		}

		return $total;
	}

}
