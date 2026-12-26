<?php

declare(strict_types = 1);

namespace App\Dashboard\UI;

use App\Dashboard\DashboardDailyHistoryProvider;
use App\Dashboard\DashboardHistory;
use App\Dashboard\DashboardValueBuilderFacade;
use App\Goal\UI\Control\PortfolioGoalControl;
use App\Goal\UI\Control\PortfolioGoalControlFactory;
use App\Statistic\Performance\PortfolioPerformanceMonthRepository;
use App\Statistic\Total\UI\Control\PortfolioStatisticTotalControl;
use App\Statistic\Total\UI\Control\PortfolioStatisticTotalControlFactory;
use App\UI\Base\BaseAdminPresenter;
use Mistrfilda\Datetime\DatetimeFactory;

/**
 * @property-read DashboardTemplate $template
 */
class DashboardPresenter extends BaseAdminPresenter
{

	public function __construct(
		private readonly DashboardValueBuilderFacade $dashboardValueBuilder,
		private readonly PortfolioPerformanceMonthRepository $performanceMonths,
		private readonly DashboardDailyHistoryProvider $dailyHistory,
		private readonly DatetimeFactory $datetimeFactory,
		private readonly PortfolioGoalControlFactory $portfolioGoalControlFactory,
		private readonly PortfolioStatisticTotalControlFactory $portfolioStatisticTotalControl,
	)
	{
		parent::__construct();
	}

	public function renderDefault(): void
	{
		$this->template->heading = 'Dashboard';
	}

	public function renderContent(): void
	{
		// Release the session lock before calculating data so navigation can continue in parallel.
		$this->getSession()->close();
		$this->getHttpResponse()->setHeader('Cache-Control', 'no-store');
		$this->template->history = new DashboardHistory(
			$this->performanceMonths->findAllOrdered(),
			$this->datetimeFactory->createNow(),
			$this->dailyHistory->getRanges($this->currentAppAdminGetter->getAppAdmin()),
		);
		foreach ($this->dashboardValueBuilder->buildValues() as $group) {
			$this->template->dashboardValueGroups[$group->getName()->value] = $group;
		}

		$this->template->stockAllocation = new DashboardStockAllocation(
			$this->template->dashboardValueGroups['total_values'],
			$this->template->dashboardValueGroups['stocks'],
		);
		$this->sendJson([
			'html' => $this->template->renderToString(__DIR__ . '/templates/Dashboard.content.latte'),
		]);
	}

	protected function createComponentPortfolioGoalControl(): PortfolioGoalControl
	{
		return $this->portfolioGoalControlFactory->create();
	}

	protected function createComponentPortfolioStatisticTotalControl(): PortfolioStatisticTotalControl
	{
		return $this->portfolioStatisticTotalControl->create();
	}

}
