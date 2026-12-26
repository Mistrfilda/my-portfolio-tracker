<?php

declare(strict_types = 1);

namespace App\Stock\Position\Api;

use App\Admin\CurrentAppAdminGetter;
use App\Asset\Price\SummaryPriceService;
use App\Currency\CurrencyConversionFacade;
use App\OAuth2\Http\OAuthResponses;
use App\Stock\Dividend\Record\StockAssetDividendRecordRepository;
use App\Stock\Position\Closed\StockClosedPositionFacade;
use App\Stock\Position\Closed\StockClosedPositionOverview;
use App\Utils\TypeValidator;
use Doctrine\ORM\NoResultException;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class ClosedPortfolioController
{

	public function __construct(
		private CurrentAppAdminGetter $currentUser,
		private StockClosedPositionFacade $positions,
		private StockAssetDividendRecordRepository $dividends,
		private CurrencyConversionFacade $conversions,
		private SummaryPriceService $prices,
		private ClosedPortfolioSerializer $serializer,
		private DatetimeFactory $clock,
		private OAuthResponses $responses,
	)
	{
	}

	public function list(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$owner = $this->currentUser->getAppAdmin();
		$query = $request->getQueryParams();
		$year = TypeValidator::validateNullableInt($query['year'] ?? null);
		$rates = TypeValidator::validateString($query['rates'] ?? 'closing');
		$payments = $year === null ? [] : $this->dividends->findCashReceivedBetweenDates(
			new ImmutableDateTime($year . '-01-01'),
			new ImmutableDateTime($year . '-12-31 23:59:59'),
			$owner,
		);

		try {
			$overview = new StockClosedPositionOverview(
				$this->positions->getAllStockClosedPositions($owner),
				$year,
				$rates === 'historical',
				$payments,
				$this->conversions,
				$this->prices,
			);
		} catch (NoResultException) {
			return $this->responses->error(
				$response,
				'data_unavailable',
				'Required exchange rate data is unavailable.',
				503,
			);
		}

		$response->getBody()->write(Json::encode($this->serializer->serialize($overview, $this->clock->createNow())));
		return $response->withHeader('Content-Type', 'application/json')->withHeader('Cache-Control', 'no-store');
	}

}
