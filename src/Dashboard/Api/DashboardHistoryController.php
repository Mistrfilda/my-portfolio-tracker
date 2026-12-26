<?php

declare(strict_types = 1);

namespace App\Dashboard\Api;

use App\Admin\CurrentAppAdminGetter;
use App\Dashboard\DashboardDailyHistoryProvider;
use App\Dashboard\DashboardHistory;
use App\OAuth2\Http\OAuthResponses;
use App\Statistic\Performance\PortfolioPerformanceMonthRepository;
use App\Statistic\Performance\PortfolioPerformanceUnableToCalculateException;
use App\Statistic\Total\PortfolioTotalStatisticControlFacade;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class DashboardHistoryController
{

	public function __construct(
		private CurrentAppAdminGetter $currentUser,
		private PortfolioPerformanceMonthRepository $months,
		private DashboardDailyHistoryProvider $dailyHistory,
		private PortfolioTotalStatisticControlFacade $statistics,
		private DatetimeFactory $clock,
		private OAuthResponses $responses,
	)
	{
	}

	public function history(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$owner = $this->currentUser->getAppAdmin();
		$history = new DashboardHistory(
			$this->months->findAllOrdered($owner),
			$this->clock->createNow(),
			$this->dailyHistory->getRanges($owner),
		);
		try {
			$groups = $this->statistics->getData($owner);
		} catch (PortfolioPerformanceUnableToCalculateException) {
			return $this->responses->error($response, 'data_unavailable', 'Portfolio history is unavailable.', 503);
		}

		$ranges = [];
		foreach ($history->ranges as $range) {
			$points = $range['days'] ?? array_slice($history->points, $range['start']);
			$ranges[] = [
				'label' => $range['label'],
				'timeWeightedReturnPercent' => $range['twr'],
				'points' => array_map(static fn (array $point): array => [
					'date' => $point[0],
					'currentValue' => $point[1],
					'investedAmount' => $point[2],
				], $points),
			];
		}

		$periods = [];
		foreach (array_reverse($groups) as $group) {
			foreach ([$group->getYearValue(), ...$group->getValues()] as $value) {
				$periods[] = [
					'year' => $group->getYear(),
					'month' => $value->getMonth(),
					'currentValue' => $value->getValueAtEnd(),
					'investedAmount' => $value->getInvestedAtEnd(),
					'profitIncludingIncome' => $value->getPeriodProfitWithClosedPositionsAndDividends(),
					'realizedProfit' => $value->getClosedPositionsProfitInPeriod(),
					'netDividends' => $value->getDividendsInPeriod(),
					'timeWeightedReturnPercent' => $value->getTimeWeightedReturn(),
				];
			}
		}

		$response->getBody()->write(Json::encode([
			'yearReturnPercent' => $history->yearReturn,
			'monthReturnPercent' => $history->monthReturn,
			'ranges' => $ranges,
			'periods' => $periods,
		]));
		return $response->withHeader('Content-Type', 'application/json')->withHeader('Cache-Control', 'no-store');
	}

}
