<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis\Api;

use App\Admin\CurrentAppAdminGetter;
use App\Doctrine\NoEntityFoundException;
use App\OAuth2\Http\OAuthResponses;
use App\Stock\AiAnalysis\StockAiAnalysisRunRepository;
use App\Utils\TypeValidator;
use InvalidArgumentException;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Ramsey\Uuid\Uuid;
use const DATE_ATOM;

final readonly class AiAnalysisController
{

	private const int PAGE_SIZE = 10;

	public function __construct(
		private CurrentAppAdminGetter $currentUser,
		private StockAiAnalysisRunRepository $runs,
		private AiAnalysisSerializer $serializer,
		private DatetimeFactory $clock,
		private OAuthResponses $responses,
	)
	{
	}

	public function list(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$page = TypeValidator::validateInt($request->getQueryParams()['page'] ?? 1);
		$runs = $this->runs->findLatestForAppAdmin(
			$this->currentUser->getAppAdmin(),
			TypeValidator::validateNullableString($request->getQueryParams()['type'] ?? null),
			self::PAGE_SIZE + 1,
			($page - 1) * self::PAGE_SIZE,
			TypeValidator::validateNullableString($request->getQueryParams()['search'] ?? null),
		);

		return $this->json($response, [
			'page' => $page,
			'hasMore' => count($runs) > self::PAGE_SIZE,
			'items' => array_map($this->serializer->header(...), array_slice($runs, 0, self::PAGE_SIZE)),
		]);
	}

	public function detail(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$id = TypeValidator::validateString($request->getAttribute('id'));
		if (!Uuid::isValid($id)) {
			return $this->responses->error($response, 'invalid_request', 'Invalid AI analysis identifier.', 400);
		}

		try {
			$run = $this->runs->getByIdForAppAdmin(Uuid::fromString($id), $this->currentUser->getAppAdmin());
		} catch (NoEntityFoundException) {
			$run = null;
		}

		if ($run?->getProcessedAt() === null) {
			return $this->responses->error($response, 'not_found', 'Completed AI analysis not found.', 404);
		}

		try {
			$data = $this->serializer->detail($run);
		} catch (InvalidArgumentException) {
			return $this->responses->error($response, 'data_unavailable', 'AI analysis is unavailable.', 503);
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
