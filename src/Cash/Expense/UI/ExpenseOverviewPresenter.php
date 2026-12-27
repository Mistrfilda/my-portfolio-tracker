<?php

declare(strict_types = 1);

namespace App\Cash\Expense\UI;

use App\Cash\Expense\Bank\BankExpenseRepository;
use App\Cash\Expense\Tag\ExpenseTagFacade;
use App\Cash\Expense\Tag\ExpenseTagRepository;
use App\Cash\Expense\UI\Control\ExpanseOverviewCategoryControlFactory;
use App\Cash\Expense\UI\Control\ExpenseOverviewCategoryChartDataProvider;
use App\Cash\Expense\UI\Control\ExpenseOverviewCategoryControl;
use App\JobRequest\JobRequestFacade;
use App\System\SystemValueResolveFacade;
use App\UI\Control\Chart\ChartControl;
use App\UI\Control\Chart\ChartControlFactory;
use App\UI\Control\Chart\ChartType;
use App\UI\Control\Modal\FrontModalControlFactory;
use App\Utils\Datetime\DatetimeConst;
use Nette\Application\Attributes\Persistent;
use Nette\Application\BadRequestException;

/**
 * @property-read ExpenseOverviewTemplate $template
 */
class ExpenseOverviewPresenter extends ExpensePresenter
{

	public const DEFAULT_YEAR = 2026;

	#[Persistent]
	public int $selectedYear = self::DEFAULT_YEAR;

	#[Persistent]
	public int|null $selectedMonth = null;

	#[Persistent]
	public int|null $selectedOtherTagId = null;

	public function __construct(
		private ExpanseOverviewCategoryControlFactory $expanseOverviewCategoryControlFactory,
		private ChartControlFactory $chartControlFactory,
		private ExpenseOverviewCategoryChartDataProvider $expenseOverviewCategoryChartDataProvider,
		BankExpenseUploadFormFactory $expenseFormFactory,
		BankExpenseGridFactory $bankExpenseGridFactory,
		FrontModalControlFactory $frontModalControlFactory,
		BankExpenseRepository $bankExpenseRepository,
		ExpenseTagRepository $expenseTagRepository,
		ExpenseTagFacade $expenseTagFacade,
		BankExpenseFormFactory $bankExpenseFormFactory,
		SystemValueResolveFacade $systemValueResolveFacade,
		JobRequestFacade $jobRequestFacade,
	)
	{
		parent::__construct(
			$expenseFormFactory,
			$bankExpenseGridFactory,
			$frontModalControlFactory,
			$bankExpenseRepository,
			$expenseTagRepository,
			$expenseTagFacade,
			$bankExpenseFormFactory,
			$systemValueResolveFacade,
			$jobRequestFacade,
		);
	}

	public function renderDefault(int $selectedYear = self::DEFAULT_YEAR, int|null $selectedMonth = null): void
	{
		if ($this->selectedMonth !== null && !isset(DatetimeConst::CZECH_MONTHS[$this->selectedMonth])) {
			throw new BadRequestException('Invalid expense month');
		}

		$this->template->heading = 'Přehled výdajů';
		$this->template->yearOptions = [2024, 2025, 2026, 2027];
		$this->template->monthOptions = DatetimeConst::CZECH_MONTHS;

		$this->template->selectedYear = $this->selectedYear;
		$this->template->selectedMonth = $this->selectedMonth;
		$this->template->showModal = $this->showModal;
	}

	public function handleSetYear(int $selectedYear = self::DEFAULT_YEAR): void
	{
		$this->selectedYear = $selectedYear;
		$this->invalidatePage();
	}

	public function handleSetMonth(int|null $selectedMonth = null): void
	{
		$this->selectedMonth = $selectedMonth;
		$this->invalidatePage();
	}

	public function handleSetOtherTag(int|null $selectedOtherTagId = null): void
	{
		$this->selectedOtherTagId = $selectedOtherTagId;
		$this->invalidatePage();
	}

	public function handleChangeMainTag(string $expenseId, string $tagId): void
	{
		parent::handleChangeMainTag($expenseId, $tagId);
		$this->invalidatePage();
	}

	public function handleAddOtherTag(string $expenseId, string $tagId): void
	{
		parent::handleAddOtherTag($expenseId, $tagId);
		$this->invalidatePage();
	}

	public function handleRemoveOtherTag(string $expenseId, string $tagId): void
	{
		parent::handleRemoveOtherTag($expenseId, $tagId);
		$this->invalidatePage();
	}

	protected function createComponentExpanseOverviewCategoryControl(): ExpenseOverviewCategoryControl
	{
		return $this->expanseOverviewCategoryControlFactory->create(
			$this->selectedYear,
			$this->selectedMonth,
			$this->selectedOtherTagId,
		);
	}

	protected function createComponentChartOverview(): ChartControl
	{
		$dataProvider = clone $this->expenseOverviewCategoryChartDataProvider;
		$dataProvider->setYear($this->selectedYear);
		$dataProvider->setMonth($this->selectedMonth);
		return $this->chartControlFactory->create(ChartType::DOUGHNUT, $dataProvider, true);
	}

}
