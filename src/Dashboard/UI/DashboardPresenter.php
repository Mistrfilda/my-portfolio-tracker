<?php

declare(strict_types = 1);

namespace App\Dashboard\UI;

use App\Crypto\Asset\CryptoAssetRepository;
use App\Dashboard\DashboardDailyHistoryProvider;
use App\Dashboard\DashboardHistory;
use App\Dashboard\DashboardStockPerformanceProvider;
use App\Dashboard\DashboardValueBuilderFacade;
use App\Goal\UI\Control\PortfolioGoalControl;
use App\Goal\UI\Control\PortfolioGoalControlFactory;
use App\Portu\Price\PortuAssetPriceRecordRepository;
use App\Statistic\Performance\PortfolioPerformanceMonthRepository;
use App\Statistic\Total\UI\Control\PortfolioStatisticTotalControl;
use App\Statistic\Total\UI\Control\PortfolioStatisticTotalControlFactory;
use App\Stock\Asset\StockAssetRepository;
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
		private readonly StockAssetRepository $stocks,
		private readonly CryptoAssetRepository $crypto,
		private readonly PortuAssetPriceRecordRepository $portuPrices,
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
		$appAdmin = $this->currentAppAdminGetter->getAppAdmin();
		$this->template->priceDownloads = [
			'Akcie' => new DashboardPriceDownloads($this->stocks->findWithPositionsForAppAdmin($appAdmin, true)),
			'Krypto' => new DashboardPriceDownloads($this->crypto->findWithPositionsForAppAdmin($appAdmin, true)),
		];
		$this->template->lastPortuDate = $this->portuPrices->findLastForAppAdmin($appAdmin)?->getDate();
		$this->template->history = new DashboardHistory(
			$this->performanceMonths->findAllOrdered($appAdmin),
			$this->datetimeFactory->createNow(),
			$this->dailyHistory->getRanges($appAdmin),
		);
		foreach ($this->dashboardValueBuilder->buildValues(appAdmin: $appAdmin) as $group) {
			$this->template->dashboardValueGroups[$group->getName()->value] = $group;
		}

		$stocks = $this->template->dashboardValueGroups['stocks'];
		$this->template->stockAllocation = new DashboardStockAllocation(
			$this->template->dashboardValueGroups['total_values'],
			$stocks,
		);
		if ($stocks->getTables() !== []) {
			foreach (DashboardStockPerformanceProvider::PERIODS as $days) {
				$this->template->stockPerformanceTables[$days] = $days === 1
					? $stocks->getTables()
					: $this->dashboardValueBuilder->buildStockPerformanceTables($appAdmin, $days);
			}
		}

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
