<?php

declare(strict_types = 1);

namespace App\Cash\Expense\Api;

use App\Admin\CurrentAppAdminGetter;
use App\Asset\Price\SummaryPrice;
use App\Cash\Bank\Account\BankAccountRepository;
use App\Cash\Bank\Account\BankAccountTypeEnum;
use App\Cash\Expense\Bank\BankExpenseRepository;
use App\Cash\Expense\Category\ExpenseCategoryEnum;
use App\Cash\Expense\UI\Control\ExpenseOverviewDataSet;
use App\Cash\Income\Bank\BankIncomeRepository;
use App\Cash\Income\WorkMonthlyIncome\WorkMonthlyIncomeRepository;
use App\Currency\CurrencyConversionFacade;
use App\Currency\CurrencyEnum;
use App\Stock\Dividend\Record\StockAssetDividendRecordRepository;
use Doctrine\ORM\NoResultException;

final readonly class ExpenseOverviewProvider
{

	public function __construct(
		private CurrentAppAdminGetter $currentUser,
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
				$accounts[$account->getId()->toString()]['amount'] += $expense->getAmount();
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

		$personal = new SummaryPrice(CurrencyEnum::CZK);
		$work = new SummaryPrice(CurrencyEnum::CZK);
		$incomes = $this->income->findByYearAndMonthAndBankAccountType($year, $month, BankAccountTypeEnum::PERSONAL);
		foreach ($incomes as $income) {
			$personal->addBankIncome($income);
		}

		foreach ($this->workIncome->findByYearAndMonth($year, $month) as $income) {
			$work->addWorkMonthlyIncome($income);
		}

		$total = $data->selectedSummaryPrice->getPrice();
		return [
			'year' => $year,
			'month' => $month,
			'currency' => 'CZK',
			'total' => $total,
			'investments' => $investments,
			'excludingInvestments' => $total - $investments,
			'personalIncome' => $personal->getPrice(),
			'workIncome' => $work->getPrice(),
			'dividendIncome' => $this->dividendIncome($year, $month),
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
