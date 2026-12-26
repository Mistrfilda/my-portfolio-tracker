<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis\InvestmentPlan\Api;

use App\Admin\CurrentAppAdminGetter;
use App\Doctrine\NoEntityFoundException;
use App\OAuth2\Http\OAuthResponses;
use App\Stock\AiAnalysis\InvestmentPlan\StockAiInvestmentPlanRepository;
use App\Utils\TypeValidator;
use InvalidArgumentException;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Ramsey\Uuid\Uuid;
use const DATE_ATOM;

final readonly class InvestmentPlanController
{

	private const int PAGE_SIZE = 10;

	public function __construct(
		private CurrentAppAdminGetter $currentUser,
		private StockAiInvestmentPlanRepository $plans,
		private InvestmentPlanSerializer $serializer,
		private DatetimeFactory $clock,
		private OAuthResponses $responses,
	)
	{
	}

	public function list(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$page = TypeValidator::validateInt($request->getQueryParams()['page'] ?? 1);
		$plans = $this->plans->findLatestForAppAdmin(
			$this->currentUser->getAppAdmin(),
			self::PAGE_SIZE + 1,
			($page - 1) * self::PAGE_SIZE,
		);

		try {
			$items = array_map($this->serializer->header(...), array_slice($plans, 0, self::PAGE_SIZE));
		} catch (InvalidArgumentException) {
			return $this->responses->error($response, 'data_unavailable', 'Investment plans are unavailable.', 503);
		}

		return $this->json($response, [
			'page' => $page,
			'hasMore' => count($plans) > self::PAGE_SIZE,
			'items' => $items,
		]);
	}

	public function detail(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$id = TypeValidator::validateString($request->getAttribute('id'));
		if (!Uuid::isValid($id)) {
			return $this->responses->error($response, 'invalid_request', 'Invalid investment plan identifier.', 400);
		}

		try {
			$plan = $this->plans->getByIdForAppAdmin(Uuid::fromString($id), $this->currentUser->getAppAdmin());
		} catch (NoEntityFoundException) {
			$plan = null;
		}

		if ($plan?->getProcessedAt() === null) {
			return $this->responses->error($response, 'not_found', 'Completed investment plan not found.', 404);
		}

		try {
			$data = $this->serializer->detail($plan);
		} catch (InvalidArgumentException) {
			return $this->responses->error($response, 'data_unavailable', 'Investment plan is unavailable.', 503);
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
