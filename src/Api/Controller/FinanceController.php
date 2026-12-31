<?php

declare(strict_types = 1);

namespace App\Api\Controller;

use App\Asset\Price\Exception\SummaryPriceException;
use App\Cash\Expense\Api\ExpenseOverviewProvider;
use App\Cash\Income\WorkMonthlyIncome\Api\WorkIncomeProvider;
use App\OAuth2\Http\OAuthResponses;
use App\Tax\Api\TaxOverviewProvider;
use App\Utils\TypeValidator;
use App\Work\Report\Api\WorkReportSerializer;
use App\Work\Report\WorkReportRepository;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Ramsey\Uuid\Uuid;
use const DATE_ATOM;

final readonly class FinanceController
{

	private const int PAGE_SIZE = 10;

	public function __construct(
		private ExpenseOverviewProvider $expenses,
		private WorkIncomeProvider $income,
		private WorkReportRepository $reports,
		private WorkReportSerializer $serializer,
		private TaxOverviewProvider $taxes,
		private DatetimeFactory $clock,
		private OAuthResponses $responses,
	)
	{
	}

	public function expenses(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$parameters = $request->getQueryParams();
		$year = TypeValidator::validateInt($parameters['year']);
		$month = TypeValidator::validateNullableInt($parameters['month'] ?? null);
		try {
			$data = $this->expenses->get($year, $month);
		} catch (SummaryPriceException) {
			return $this->responses->error($response, 'data_unavailable', 'Unable to sum amounts in CZK.', 503);
		}

		return $this->json($response, $data);
	}

	public function income(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$year = TypeValidator::validateInt($request->getQueryParams()['year']);
		return $this->json($response, $this->income->get($year, includePlan: true));
	}

	public function reports(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$page = TypeValidator::validateInt($request->getQueryParams()['page'] ?? 1);
		$reports = $this->reports->findRecentForCurrentAppAdmin(($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE + 1);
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
			return $this->responses->error($response, 'invalid_request', 'Invalid work report identifier.', 400);
		}

		$report = $this->reports->findForCurrentAppAdmin(Uuid::fromString($id));
		if ($report === null) {
			return $this->responses->error($response, 'not_found', 'Work report not found.', 404);
		}

		return $this->json($response, $this->serializer->detail($report));
	}

	public function taxes(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$year = TypeValidator::validateInt($request->getQueryParams()['year']);
		return $this->json($response, $this->taxes->get($year));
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
