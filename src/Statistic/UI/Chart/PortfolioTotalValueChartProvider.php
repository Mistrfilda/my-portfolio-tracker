<?php

declare(strict_types = 1);

namespace App\Statistic\UI\Chart;

use App\Statistic\PortfolioStatisticRepository;
use App\Statistic\PortolioStatisticType;
use App\UI\Control\Chart\ChartData;
use App\UI\Control\Chart\ChartDataProvider;
use App\UI\Control\Chart\ChartDataSet;
use InvalidArgumentException;
use Mistrfilda\Datetime\DatetimeFactory;

class PortfolioTotalValueChartProvider implements ChartDataProvider
{

	/** @var array<PortolioStatisticType>|null */
	private array|null $types = null;

	public function __construct(
		private PortfolioStatisticRepository $portfolioStatisticRepository,
		private DatetimeFactory $datetimeFactory,
	)
	{
	}

	/**
	 * @param array<mixed> $parameters
	 */
	public function processParametersFromRequest(array $parameters): void
	{
		//do nothing
	}

	public function addType(PortolioStatisticType $type): void
	{
		$this->types[] = $type;
	}

	public function getChartData(): ChartDataSet
	{
		if ($this->types === null) {
			throw new InvalidArgumentException();
		}

		$allChartData = [];
		foreach ($this->types as $type) {
			$chartData = new ChartData(
				$type->format(),
				stepped: $type === PortolioStatisticType::TOTAL_INVESTED_IN_CZK,
				tension: 0.0,
			);

			/** @var array<string, int> $values */
			$values = [];
			foreach ($this->portfolioStatisticRepository->getPortfolioTotalValueForType(
				$type,
				$this->datetimeFactory->createNow()->getDay(),
			) as $portfolioStatistic) {
				$date = $portfolioStatistic->getCreatedAt()->format('Y-m-d');

				if ($type === PortolioStatisticType::TOTAL_PROFIT_PERCENTAGE) {
					$value = str_replace('%', '', $portfolioStatistic->getValue());
					$value = str_replace(' ', '', $value);
				} else {
					$value = str_replace('CZK', '', $portfolioStatistic->getValue());
					$value = str_replace(' ', '', $value);
				}

				$values[$date] = (int) $value;
			}

			foreach ($values as $key => $value) {
				$chartData->add($key, $value);
			}

			$allChartData[] = $chartData;
		}

		$suffix = $this->types === [PortolioStatisticType::TOTAL_PROFIT_PERCENTAGE] ? '%' : 'Kč';
		return new ChartDataSet($allChartData, tooltipSuffix: $suffix);
	}

	public function getIdForChart(): string
	{
		$id = md5(self::class);
		foreach ($this->types ?? [] as $type) {
			$id .= md5($type->format());
		}

		return $id;
	}

}
