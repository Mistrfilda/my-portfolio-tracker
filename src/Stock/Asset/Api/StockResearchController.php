<?php

declare(strict_types = 1);

namespace App\Stock\Asset\Api;

use App\Admin\CurrentAppAdminGetter;
use App\Doctrine\NoEntityFoundException;
use App\OAuth2\Http\OAuthResponses;
use App\Stock\Asset\StockAssetRepository;
use App\Utils\TypeValidator;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Ramsey\Uuid\Uuid;

final readonly class StockResearchController
{

	public function __construct(
		private StockResearchProvider $research,
		private StockAssetRepository $assets,
		private CurrentAppAdminGetter $currentUser,
		private OAuthResponses $responses,
	)
	{
	}

	public function watchlist(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		return $this->json($response, $this->research->watchlist($this->currentUser->getAppAdmin()));
	}

	public function valuations(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		return $this->json($response, $this->research->valuations($this->currentUser->getAppAdmin()));
	}

	public function detail(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$id = TypeValidator::validateString($request->getAttribute('id'));
		if (!Uuid::isValid($id)) {
			return $this->responses->error($response, 'invalid_request', 'Invalid stock identifier.', 400);
		}

		try {
			$stock = $this->assets->getById(Uuid::fromString($id));
		} catch (NoEntityFoundException) {
			return $this->responses->error($response, 'not_found', 'Stock asset not found.', 404);
		}

		return $this->json($response, $this->research->detail($stock, $this->currentUser->getAppAdmin()));
	}

	/** @param array<string, mixed> $data */
	private function json(ResponseInterface $response, array $data): ResponseInterface
	{
		$response->getBody()->write(Json::encode($data));
		return $this->responses->noStore($response->withHeader('Content-Type', 'application/json'));
	}

}
