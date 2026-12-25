<?php

declare(strict_types = 1);

namespace App\Stock\Dividend\Record\UI;

use App\Currency\CurrencyConversionFacade;
use App\Dashboard\DashboardDividendvalueBuilderFacade;
use App\Dashboard\UI\DashboardValueControl\DashboardValueControl;
use App\Dashboard\UI\DashboardValueControl\DashboardValueControlFactory;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastCashflowProvider;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastRepository;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastStateEnum;
use App\Stock\Dividend\Record\StockAssetDividendCalendar;
use App\Stock\Dividend\Record\StockAssetDividendRecordRepository;
use App\UI\Base\BaseAdminPresenter;
use App\UI\Control\Datagrid\Datagrid;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Application\Attributes\Persistent;

/**
 * @property-read StockAssetDividendRecordTemplate $template
 */
class StockAssetDividendRecordPresenter extends BaseAdminPresenter
{

	#[Persistent]
	public bool $byExDate = true;

	public function __construct(
		private StockAssetDividendRecordGridFactory $stockAssetDividendRecordGridFactory,
		private DashboardValueControlFactory $dashboardValueControlFactory,
		private DashboardDividendvalueBuilderFacade $dashboardDividendvalueBuilderFacade,
		private DatetimeFactory $datetimeFactory,
		private StockAssetDividendRecordRepository $records,
		private StockAssetDividendForecastRepository $forecasts,
		private StockAssetDividendForecastCashflowProvider $cashflow,
		private CurrencyConversionFacade $conversions,
	)
	{
		parent::__construct();
	}

	public function renderDefault(int|null $year = null): void
	{
		$now = $this->datetimeFactory->createNow();
		$year = $year !== null && $year >= 1900 && $year <= $now->getYear() + 1 ? $year : $now->getYear();
		$admin = $this->currentAppAdminGetter->getAppAdmin();
		$start = new ImmutableDateTime(sprintf('%d-01-01', $year - 1));
		$end = new ImmutableDateTime(sprintf('%d-12-31 23:59:59', $year));
		$records = $this->byExDate
			? $this->records->findBetweenDates($start, $end, $admin)
			: $this->records->findCashReceivedBetweenDates($start, $end, $admin);
		$forecast = $year >= $now->getYear() ? $this->forecasts->findByDefaultForYear($year, $admin) : null;
		$this->template->now = $now;
		$this->template->hasForecast = $forecast?->getState() === StockAssetDividendForecastStateEnum::FINISHED;
		$this->template->calendar = new StockAssetDividendCalendar(
			$year,
			$now,
			$records,
			$forecast !== null && $this->template->hasForecast ? $this->cashflow->getMonths($forecast) : [],
			$this->conversions,
			$this->byExDate,
		);
		$this->template->heading = 'Vyplacené dividendy';
	}

	protected function createComponentStockAssetDividendRecordGrid(): Datagrid
	{
		return $this->stockAssetDividendRecordGridFactory->create(byExDate: $this->byExDate);
	}

	protected function createComponentDashboardValueControl(): DashboardValueControl
	{
		return $this->dashboardValueControlFactory->create(
			$this->dashboardDividendvalueBuilderFacade,
		);
	}

}
