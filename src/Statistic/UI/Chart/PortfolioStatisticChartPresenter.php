<?php

declare(strict_types = 1);

namespace App\Statistic\UI\Chart;

use App\Statistic\PortolioStatisticType;
use App\UI\Base\BaseAdminPresenter;
use App\UI\Control\Chart\ChartControl;
use App\UI\Control\Chart\ChartControlFactory;
use App\UI\Control\Chart\ChartType;

/**
 * @property-read PortfolioStatisticChartTemplate $template
 */
class PortfolioStatisticChartPresenter extends BaseAdminPresenter
{

	public function __construct(
		private StockDividendByMonthChartDataProvider $stockDividendByMonthChartDataProvider,
		private StockDividendByYearChartDataProvider $stockDividendByYearChartDataProvider,
		private PortfolioTotalValueChartProvider $portfolioTotalValueChartProvider,
		private PortfolioTotalValueLastMonthChartProvider $portfolioTotalValueLastMonthChartProvider,
		private ChartControlFactory $chartControlFactory,
		private StockDividendByCompanyAndMonthChartDataProvider $stockDividendByCompanyAndMonthChartDataProvider,
		private StockDividendByCompanyChartDataProvider $stockDividendByCompanyChartDataProvider,
		private TotalInvestedAmountPieChartDataProvider $totalInvestedAmountPieChartDataProvider,
	)
	{
		parent::__construct();
	}

	public function renderDefault(): void
	{
		$this->template->heading = 'Grafy';
		$this->template->charts = [
			new PortfolioStatisticChart(
				'Posledních 100 dní',
				'Hodnota portfolia a investovaná částka v CZK',
				'portfolioTotalValueLastMonthChart',
			),
			new PortfolioStatisticChart(
				'Celková hodnota portfolia',
				'Hodnota v CZK',
				'portfolioTotalValueChart',
			),
			new PortfolioStatisticChart(
				'Celkově zainvestováno',
				'Hodnota v CZK',
				'portfolioTotalInvestedChart',
			),
			new PortfolioStatisticChart(
				'Rozdělení investované částky',
				'Hodnota v CZK',
				'totalInvestedAmountPieChart',
			),
			new PortfolioStatisticChart(
				'Celkový zisk v Kč',
				'Hodnota v CZK',
				'portfolioTotalProfitChart',
			),
			new PortfolioStatisticChart(
				'Celkový zisk v %',
				'Hodnota v procentech',
				'portfolioTotalProfitPercentageChart',
			),
			new PortfolioStatisticChart(
				'Dividendy po měsících',
				'Dividendy podle měsíců v CZK',
				'stockDividendsByMonthChart',
			),
			new PortfolioStatisticChart(
				'Firmy po měsících',
				'Dividendy podle společností a měsíců v CZK',
				'stockDividendsByCompanyAndMonthChart',
			),
			new PortfolioStatisticChart(
				'Dividendy podle firem',
				'Dividendy podle společností v CZK',
				'stockDividendsByCompanyChart',
			),
			new PortfolioStatisticChart(
				'Čisté dividendy po letech',
				'Dividendy podle roků v CZK',
				'stockDividendsByYearChart',
			),
			new PortfolioStatisticChart(
				'Hrubé dividendy po letech',
				'Dividendy podle roků bez stržené daně v CZK',
				'stockDividendsByYearWithTaxChart',
			),
		];
	}

	protected function createComponentStockDividendsByMonthChart(): ChartControl
	{
		return $this->chartControlFactory->create(
			ChartType::BAR,
			$this->stockDividendByMonthChartDataProvider,
		);
	}

	protected function createComponentStockDividendsByYearChart(): ChartControl
	{
		return $this->chartControlFactory->create(
			ChartType::BAR,
			$this->stockDividendByYearChartDataProvider,
		);
	}

	protected function createComponentStockDividendsByYearWithTaxChart(): ChartControl
	{
		$provider = clone $this->stockDividendByYearChartDataProvider;
		$provider->notDeductTax();

		return $this->chartControlFactory->create(ChartType::BAR, $provider);
	}

	protected function createComponentPortfolioTotalValueChart(): ChartControl
	{
		$provider = clone $this->portfolioTotalValueChartProvider;
		$provider->addType(PortolioStatisticType::TOTAL_VALUE_IN_CZK);
		$provider->addType(PortolioStatisticType::TOTAL_INVESTED_IN_CZK);

		return $this->chartControlFactory->create(ChartType::LINE, $provider);
	}

	protected function createComponentPortfolioTotalInvestedChart(): ChartControl
	{
		$provider = clone $this->portfolioTotalValueChartProvider;
		$provider->addType(PortolioStatisticType::TOTAL_INVESTED_IN_CZK);

		return $this->chartControlFactory->create(ChartType::LINE, $provider);
	}

	protected function createComponentPortfolioTotalProfitChart(): ChartControl
	{
		$provider = clone $this->portfolioTotalValueChartProvider;
		$provider->addType(PortolioStatisticType::TOTAL_PROFIT);

		return $this->chartControlFactory->create(ChartType::LINE, $provider);
	}

	protected function createComponentPortfolioTotalProfitPercentageChart(): ChartControl
	{
		$provider = clone $this->portfolioTotalValueChartProvider;
		$provider->addType(PortolioStatisticType::TOTAL_PROFIT_PERCENTAGE);

		return $this->chartControlFactory->create(ChartType::LINE, $provider);
	}

	protected function createComponentPortfolioTotalValueLastMonthChart(): ChartControl
	{
		$provider = clone $this->portfolioTotalValueLastMonthChartProvider;
		$provider->addType(PortolioStatisticType::TOTAL_VALUE_IN_CZK);
		$provider->addType(PortolioStatisticType::TOTAL_INVESTED_IN_CZK);

		return $this->chartControlFactory->create(
			ChartType::LINE,
			$provider,
			changeFromStartEnabled: true,
		);
	}

	protected function createComponentStockDividendsByCompanyAndMonthChart(): ChartControl
	{
		return $this->chartControlFactory->create(
			ChartType::BAR,
			$this->stockDividendByCompanyAndMonthChartDataProvider,
		);
	}

	protected function createComponentStockDividendsByCompanyChart(): ChartControl
	{
		return $this->chartControlFactory->create(
			ChartType::BAR,
			$this->stockDividendByCompanyChartDataProvider,
		);
	}

	protected function createComponentTotalInvestedAmountPieChart(): ChartControl
	{
		return $this->chartControlFactory->create(
			ChartType::DOUGHNUT,
			$this->totalInvestedAmountPieChartDataProvider,
		);
	}

}
