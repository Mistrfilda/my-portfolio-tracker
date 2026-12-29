<?php

declare(strict_types = 1);

namespace App\Goal\Api;

use App\Admin\CurrentAppAdminGetter;
use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalOverview;
use App\Goal\PortfolioGoalRepository;
use App\OAuth2\Http\OAuthResponses;
use App\Utils\TypeValidator;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class PortfolioGoalController
{

	public function __construct(
		private PortfolioGoalRepository $goals,
		private PortfolioGoalSerializer $serializer,
		private CurrentAppAdminGetter $currentUser,
		private DatetimeFactory $datetimeFactory,
		private OAuthResponses $responses,
	)
	{
	}

	public function list(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$now = $this->datetimeFactory->createNow();
		$items = $this->goals->findActive($now, $this->currentUser->getAppAdmin());
		$response->getBody()->write(Json::encode([
			'items' => array_map(fn (PortfolioGoal $goal): array => $this->serializer->serialize($goal, $now), $items),
		]));
		return $response->withHeader('Content-Type', 'application/json')->withHeader('Cache-Control', 'no-store');
	}

	public function overview(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$year = TypeValidator::validateNullableInt($request->getQueryParams()['year'] ?? null);
		$now = $this->datetimeFactory->createNow();
		// PortfolioGoalRepository scopes findAll() to the current token owner, including inactive goals.
		$overview = new PortfolioGoalOverview($this->goals->findAll(), $now->getYear(), $year);
		if ($year !== null && $overview->year !== $year) {
			return $this->responses->error($response, 'invalid_request', 'Unavailable goal year.', 400);
		}

		$response->getBody()->write(Json::encode($this->serializer->overview($overview, $now)));
		return $this->responses->noStore($response->withHeader('Content-Type', 'application/json'));
	}

}
