<?php

declare(strict_types = 1);

namespace App\Api\Controller;

use App\Currency\MissingCurrencyPairException;
use App\Doctrine\NoEntityFoundException;
use App\OAuth2\Http\OAuthResponses;
use App\Stock\Asset\StockAssetRepository;
use App\Stock\Dividend\Api\DividendForecastSerializer;
use App\Stock\Dividend\Api\StockDividendSerializer;
use App\Stock\Dividend\Forecast\StockAssetDividendForecastRepository;
use App\Stock\Dividend\StockAssetDividendRepository;
use App\Stock\Valuation\Api\StockFundamentalsProvider;
use App\Utils\TypeValidator;
use Doctrine\ORM\NoResultException;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Ramsey\Uuid\Uuid;
use const DATE_ATOM;

final readonly class PortfolioInsightsController
{

	private const int PAGE_SIZE = 30;

	public function __construct(
		private StockAssetRepository $assets,
		private StockAssetDividendRepository $dividends,
		private StockDividendSerializer $dividendSerializer,
		private StockAssetDividendForecastRepository $forecasts,
		private DividendForecastSerializer $forecastSerializer,
		private StockFundamentalsProvider $fundamentals,
		private DatetimeFactory $clock,
		private OAuthResponses $responses,
	)
	{
	}

	public function announcements(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$query = $request->getQueryParams();
		$page = TypeValidator::validateInt($query['page'] ?? 1);
		$held = ($query['filter'] ?? 'all') === 'held' ? $this->assets->findWithPositionsForCurrentAppAdmin(
			true,
		) : null;
		$items = $this->dividends->findAnnouncements(
			($page - 1) * self::PAGE_SIZE,
			self::PAGE_SIZE + 1,
			trim(TypeValidator::validateString($query['search'] ?? '')),
			$held,
			TypeValidator::validateString($query['sort'] ?? 'exDate'),
		);

		return $this->json($response, [
			'page' => $page,
			'hasMore' => count($items) > self::PAGE_SIZE,
			'items' => array_map($this->dividendSerializer->serialize(...), array_slice($items, 0, self::PAGE_SIZE)),
		]);
	}

	public function forecasts(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		return $this->json($response, [
			'items' => array_map($this->forecastSerializer->scenario(...), $this->forecasts->findAll()),
		]);
	}

	public function forecast(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$id = TypeValidator::validateString($request->getAttribute('id'));
		if (!Uuid::isValid($id)) {
			return $this->responses->error($response, 'invalid_request', 'Invalid forecast identifier.', 400);
		}

		try {
			$forecast = $this->forecasts->getById(Uuid::fromString($id));
			$data = $this->forecastSerializer->detail($forecast);
		} catch (NoEntityFoundException) {
			return $this->responses->error($response, 'not_found', 'Forecast not found.', 404);
		} catch (MissingCurrencyPairException | NoResultException) {
			return $this->responses->error($response, 'data_unavailable', 'Missing conversion rate.', 503);
		}

		return $this->json($response, $data);
	}

	public function fundamentals(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		return $this->json($response, $this->fundamentals->get());
	}

	/** @param array<string, mixed> $data */
	private function json(ResponseInterface $response, array $data): ResponseInterface
	{
		$response->getBody()->write(Json::encode([
			'generatedAt' => $this->clock->createNow()->format(DATE_ATOM),
			...$data,
		]));
		return $this->responses->noStore($response->withHeader('Content-Type', 'application/json'));
	}

}
