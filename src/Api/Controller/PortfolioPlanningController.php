<?php

declare(strict_types = 1);

namespace App\Api\Controller;

use App\Admin\CurrentAppAdminGetter;
use App\Currency\CurrencyEnum;
use App\Doctrine\NoEntityFoundException;
use App\JobRequest\JobRequestFacade;
use App\JobRequest\JobRequestTypeEnum;
use App\OAuth2\Http\OAuthResponses;
use App\Stock\Asset\Watchlist\Exception\StockAssetWatchlistTickerAlreadyExistsException;
use App\Stock\Asset\Watchlist\StockAssetWatchlistFacade;
use App\Stock\Dividend\Forecast\StockAssetDividendForecast;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastFacade;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastRecordFacade;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastRecordRepository;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastRepository;
use App\Stock\Dividend\Forecast\StockAssetDividendTrendEnum;
use App\Utils\TypeValidator;
use InvalidArgumentException;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Throwable;

final readonly class PortfolioPlanningController
{

	public function __construct(
		private StockAssetWatchlistFacade $watchlist,
		private StockAssetDividendForecastRepository $forecasts,
		private StockAssetDividendForecastFacade $scenarios,
		private StockAssetDividendForecastRecordRepository $records,
		private StockAssetDividendForecastRecordFacade $estimates,
		private CurrentAppAdminGetter $currentUser,
		private JobRequestFacade $jobs,
		private DatetimeFactory $clock,
		private OAuthResponses $responses,
		private LoggerInterface $logger,
	)
	{
	}

	public function watchlist(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		return $this->write($response, function () use ($request): UuidInterface {
			$body = TypeValidator::validateArray($request->getParsedBody());
			$name = trim(TypeValidator::validateString($body['name']));
			$ticker = trim(TypeValidator::validateString($body['ticker']));
			$target = TypeValidator::validateNullableFloat($body['target']);
			$currency = $body['currency'] === null
				? null
				: CurrencyEnum::from(
					TypeValidator::validateString($body['currency']),
				);
			if ($name === '' || $ticker === '' || ($target !== null && ($target < 0.01 || $currency === null))) {
				throw new InvalidArgumentException('Invalid watchlist entry.');
			}

			$entry = $request->getMethod() === 'POST'
				? $this->watchlist->create($name, $ticker, $target, $currency)
				: $this->watchlist->update($this->id($request), $name, $ticker, $target, $currency);
			return $entry->getId();
		});
	}

	public function remove(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		return $this->write($response, function () use ($request): UuidInterface {
			$id = $this->id($request);
			$this->watchlist->delete($id);
			return $id;
		});
	}

	public function scenario(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		return $this->write($response, function () use ($request): UuidInterface {
			$body = TypeValidator::validateArray($request->getParsedBody());
			$year = TypeValidator::validateInt($body['year']);
			$trend = StockAssetDividendTrendEnum::from(TypeValidator::validateString($body['trendCode']));
			if ($year < StockAssetDividendForecast::START_YEAR || $year > $this->clock->createNow()->getYear() + 1) {
				throw new InvalidArgumentException('Invalid forecast year.');
			}

			if ($request->getMethod() === 'POST') {
				return $this->scenarios->create($year, $trend)->getId();
			}

			$forecast = $this->forecasts->getById($this->id($request));
			if ($forecast->getForYear() !== $year) {
				throw new InvalidArgumentException('The forecast year cannot change.');
			}

			$forecast->recalculatingPending();
			$this->scenarios->update($forecast->getId(), $trend);
			return $forecast->getId();
		}, recalculate: true);
	}

	public function estimate(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		return $this->write($response, function () use ($request): UuidInterface {
			$record = $this->records->getById($this->id($request, 'recordId'));
			$id = $this->id($request);
			if (!$record->getStockAssetDividendForecast()->getId()->equals($id)) {
				throw new NoEntityFoundException();
			}

			$body = TypeValidator::validateArray($request->getParsedBody());
			$this->estimates->updateCustomValuesForRecord(
				$record->getId(),
				TypeValidator::validateNullableFloat($body['customNet']),
				TypeValidator::validateNullableFloat($body['customGross']),
				TypeValidator::validateNullableFloat($body['special']),
				TypeValidator::validateNullableFloat($body['specialGross']),
			);
			return $id;
		}, recalculate: true);
	}

	public function setDefault(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		return $this->write($response, function () use ($request): UuidInterface {
			$id = $this->id($request);
			$this->scenarios->setDefaultForYear($id);
			return $id;
		});
	}

	public function recalculate(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		return $this->write(
			$response,
			fn (): UuidInterface => $this->forecasts->getById($this->id($request))->getId(),
			recalculate: true,
		);
	}

	public function recalculateAll(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$owner = $this->currentUser->getAppAdmin();
		$queued = $this->queue(
			JobRequestTypeEnum::STOCK_ASSET_DIVIDEND_FORECAST_RECALCULATE_ALL,
			['appAdminId' => $owner->getId()->toString()],
		);
		return $this->result($response, null, $queued);
	}

	private function id(ServerRequestInterface $request, string $key = 'id'): UuidInterface
	{
		$value = TypeValidator::validateString($request->getAttribute($key));
		if (!Uuid::isValid($value)) {
			throw new InvalidArgumentException('Invalid identifier.');
		}

		return Uuid::fromString($value);
	}

	/** @param callable(): UuidInterface $action */
	private function write(ResponseInterface $response, callable $action, bool $recalculate = false): ResponseInterface
	{
		try {
			$id = $action()->toString();
		} catch (NoEntityFoundException) {
			return $this->responses->error($response, 'not_found', 'Portfolio item not found.', 404);
		} catch (StockAssetWatchlistTickerAlreadyExistsException) {
			return $this->responses->error($response, 'conflict', 'Ticker is already on the watchlist.', 409);
		} catch (InvalidArgumentException) {
			return $this->responses->error($response, 'invalid_request', 'Invalid portfolio entry.', 400);
		}

		$queued = $recalculate
			? $this->queue(JobRequestTypeEnum::STOCK_ASSET_DIVIDEND_FORECAST_RECALCULATE, ['id' => $id])
			: null;
		return $this->result($response, $id, $queued);
	}

	/** @param array<string, string> $data */
	private function queue(JobRequestTypeEnum $type, array $data): bool
	{
		try {
			$this->jobs->addToQueue($type, $data);
			return true;
		} catch (Throwable $exception) {
			// A persisted change must not be submitted a second time if dispatch fails.
			$this->logger->error('Could not enqueue dividend recalculation.', ['exception' => $exception]);
			return false;
		}
	}

	private function result(ResponseInterface $response, string|null $id, bool|null $queued): ResponseInterface
	{
		$response->getBody()->write(Json::encode(['id' => $id, 'queued' => $queued]));
		return $this->responses->noStore($response->withHeader('Content-Type', 'application/json'));
	}

}
