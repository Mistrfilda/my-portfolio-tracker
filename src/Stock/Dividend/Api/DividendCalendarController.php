<?php

declare(strict_types = 1);

namespace App\Stock\Dividend\Api;

use App\Admin\CurrentAppAdminGetter;
use App\Currency\CurrencyConversionFacade;
use App\OAuth2\Http\OAuthResponses;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastCashflowProvider;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastRepository;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastStateEnum;
use App\Stock\Dividend\Record\StockAssetDividendCalendar;
use App\Stock\Dividend\Record\StockAssetDividendRecordRepository;
use App\Utils\TypeValidator;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use const DATE_ATOM;

final readonly class DividendCalendarController
{

	public function __construct(
		private CurrentAppAdminGetter $currentUser,
		private StockAssetDividendRecordRepository $records,
		private StockAssetDividendForecastRepository $forecasts,
		private StockAssetDividendForecastCashflowProvider $cashflow,
		private CurrencyConversionFacade $conversions,
		private StockDividendSerializer $serializer,
		private DatetimeFactory $clock,
		private OAuthResponses $responses,
	)
	{
	}

	public function calendar(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$now = $this->clock->createNow();
		$query = $request->getQueryParams();
		$year = TypeValidator::validateInt($query['year'] ?? $now->getYear());
		if ($year > $now->getYear() + 1) {
			return $this->responses->error($response, 'invalid_request', 'Year cannot exceed next year.', 400);
		}

		$basis = TypeValidator::validateString($query['basis'] ?? 'exDate');
		$byExDate = $basis === 'exDate';
		$owner = $this->currentUser->getAppAdmin();
		$start = new ImmutableDateTime(($year - 1) . '-01-01');
		$end = new ImmutableDateTime($year . '-12-31 23:59:59');
		$records = $byExDate
			? $this->records->findBetweenDates($start, $end, $owner)
			: $this->records->findCashReceivedBetweenDates($start, $end, $owner);
		$forecast = $year >= $now->getYear() ? $this->forecasts->findByDefaultForYear($year, $owner) : null;
		$hasForecast = $forecast?->getState() === StockAssetDividendForecastStateEnum::FINISHED;
		$calendar = new StockAssetDividendCalendar(
			$year,
			$now,
			$records,
			$forecast !== null && $hasForecast ? $this->cashflow->getMonths($forecast) : [],
			$this->conversions,
			$byExDate,
		);

		$history = [];
		foreach (array_reverse($records) as $record) {
			$event = $record->getStockAssetDividend();
			$date = $byExDate ? $event->getExDate() : ($event->getPaymentDate() ?? $event->getExDate());
			if ($date->getYear() === $year) {
				$history[] = $this->serializer->serializeRecord($record);
			}
		}

		$months = [];
		foreach ($calendar->months as $month) {
			$items = [];
			foreach ($month['items'] as $item) {
				$items[] = [
					'name' => $item['name'],
					'date' => $item['date']?->format('Y-m-d'),
					'amount' => $item['amount'],
					'expected' => $item['expected'],
				];
			}

			$months[] = ['paid' => $month['paid'], 'expected' => $month['expected'], 'items' => $items];
		}

		$response->getBody()->write(Json::encode([
			'generatedAt' => $now->format(DATE_ATOM),
			'year' => $year,
			'basis' => $basis,
			'hasForecast' => $hasForecast,
			'paid' => $calendar->paid,
			'expected' => $calendar->expected,
			'previous' => $calendar->previous,
			'growthPercent' => $calendar->growth,
			'missingRate' => $calendar->missingRate,
			'unknownDate' => $calendar->unknownDate,
			'months' => $months,
			'records' => $history,
		]));
		return $response->withHeader('Content-Type', 'application/json')->withHeader('Cache-Control', 'no-store');
	}

}
