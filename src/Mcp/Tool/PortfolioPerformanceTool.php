<?php

declare(strict_types = 1);

namespace App\Mcp\Tool;

use App\Admin\CurrentAppAdminGetter;
use App\Mcp\Support\McpInvalidInputException;
use App\Mcp\Support\ReportInput;
use App\Statistic\Api\PortfolioStatisticsSerializer;
use App\Statistic\Performance\PortfolioPerformanceUnableToCalculateException;
use App\Statistic\Total\PortfolioTotalStatisticControlFacade;
use Doctrine\ORM\NoResultException;
use Mistrfilda\Datetime\DatetimeFactory;
use const DATE_ATOM;

class PortfolioPerformanceTool
{

	public function __construct(
		private readonly CurrentAppAdminGetter $currentUser,
		private readonly PortfolioTotalStatisticControlFacade $statistics,
		private readonly PortfolioStatisticsSerializer $serializer,
		private readonly DatetimeFactory $clock,
	)
	{
	}

	/** @return array<string, mixed> */
	public function execute(int|null $year = null, int|null $month = null): array
	{
		ReportInput::period($year, $month);
		try {
			$groups = $this->statistics->getData($this->currentUser->getAppAdmin(), onlyYears: $year === null);
		} catch (PortfolioPerformanceUnableToCalculateException | NoResultException) {
			throw new McpInvalidInputException('Portfolio history or required exchange rate data is unavailable.');
		}

		$years = [];
		$items = [];
		foreach (array_reverse($groups) as $group) {
			$years[] = $group->getYear();
			if ($year !== null && $group->getYear() !== $year) {
				continue;
			}

			if ($month === null) {
				$items[] = $this->serializer->period($group->getYear(), $group->getYearValue());
			}

			if ($year !== null) {
				foreach ($group->getValues() as $value) {
					if ($month === null || $value->getMonth() === $month) {
						$items[] = $this->serializer->period($year, $value);
					}
				}
			}
		}

		return [
			'generatedAt' => $this->clock->createNow()->format(DATE_ATOM),
			'currency' => 'CZK',
			'year' => $year,
			'month' => $month,
			'years' => $years,
			'items' => $items,
		];
	}

}
