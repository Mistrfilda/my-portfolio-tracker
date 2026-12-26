<?php

declare(strict_types = 1);

namespace App\Statistic\Api;

use App\Admin\CurrentAppAdminGetter;
use App\Doctrine\NoEntityFoundException;
use App\OAuth2\Http\OAuthResponses;
use App\Statistic\Performance\PortfolioPerformanceUnableToCalculateException;
use App\Statistic\PeriodStatistic\PortfolioPeriodStatisticRepository;
use App\Statistic\Total\PortfolioTotalStatisticControlFacade;
use App\Utils\TypeValidator;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Ramsey\Uuid\Uuid;
use const DATE_ATOM;

final readonly class PortfolioStatisticsController
{

	private const int PAGE_SIZE = 10;

	public function __construct(
		private CurrentAppAdminGetter $currentUser,
		private PortfolioTotalStatisticControlFacade $statistics,
		private PortfolioPeriodStatisticRepository $reports,
		private PortfolioStatisticsSerializer $serializer,
		private DatetimeFactory $clock,
		private OAuthResponses $responses,
	)
	{
	}

	public function statistics(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		try {
			$groups = $this->statistics->getData($this->currentUser->getAppAdmin());
		} catch (PortfolioPerformanceUnableToCalculateException) {
			return $this->responses->error($response, 'data_unavailable', 'Portfolio history is unavailable.', 503);
		}

		$items = [];
		foreach (array_reverse($groups) as $group) {
			foreach ([$group->getYearValue(), ...$group->getValues()] as $value) {
				$items[] = $this->serializer->period($group->getYear(), $value);
			}
		}

		return $this->json($response, ['currency' => 'CZK', 'items' => $items]);
	}

	public function reports(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$page = TypeValidator::validateInt($request->getQueryParams()['page'] ?? 1);
		$reports = $this->reports->findRecentForAppAdmin(
			$this->currentUser->getAppAdmin(),
			($page - 1) * self::PAGE_SIZE,
			self::PAGE_SIZE + 1,
		);

		return $this->json($response, [
			'page' => $page,
			'hasMore' => count($reports) > self::PAGE_SIZE,
			'items' => array_map($this->serializer->header(...), array_slice($reports, 0, self::PAGE_SIZE)),
		]);
	}

	public function detail(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$id = TypeValidator::validateString($request->getAttribute('id'));
		if (!Uuid::isValid($id)) {
			return $this->responses->error($response, 'invalid_request', 'Invalid report identifier.', 400);
		}

		try {
			// getById scopes the lookup to the token owner, unlike the job processor's lookup.
			$report = $this->reports->getById(Uuid::fromString($id));
		} catch (NoEntityFoundException) {
			$report = null;
		}

		if ($report === null || !$report->isCompleted()) {
			return $this->responses->error($response, 'not_found', 'Completed report not found.', 404);
		}

		$data = $this->serializer->detail($report);
		if ($data === null) {
			return $this->responses->error($response, 'data_unavailable', 'Report data is unavailable.', 503);
		}

		return $this->json($response, $data);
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
