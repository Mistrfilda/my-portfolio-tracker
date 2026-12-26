<?php

declare(strict_types = 1);

namespace App\Asset\Api;

use App\Admin\AppAdmin;
use App\Admin\CurrentAppAdminGetter;
use App\Crypto\Position\Api\CryptoPortfolioProvider;
use App\Currency\MissingCurrencyPairException;
use App\OAuth2\Http\OAuthResponses;
use App\Portu\Position\Api\PortuPortfolioProvider;
use App\Utils\TypeValidator;
use Doctrine\ORM\NoResultException;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use const DATE_ATOM;

final readonly class AssetPortfolioController
{

	public function __construct(
		private CurrentAppAdminGetter $currentUser,
		private CryptoPortfolioProvider $crypto,
		private PortuPortfolioProvider $portu,
		private DatetimeFactory $clock,
		private OAuthResponses $responses,
	)
	{
	}

	public function crypto(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		return $this->report($response, $this->crypto->open(...));
	}

	public function closedCrypto(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$rates = TypeValidator::validateString($request->getQueryParams()['rates'] ?? 'closing');
		return $this->report($response, fn (AppAdmin $owner): array => $this->crypto->closed($owner, $rates));
	}

	public function portu(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		return $this->report($response, $this->portu->portfolio(...));
	}

	/** @param callable(AppAdmin): array<string, mixed> $load */
	private function report(ResponseInterface $response, callable $load): ResponseInterface
	{
		try {
			$data = $load($this->currentUser->getAppAdmin());
		} catch (NoResultException | MissingCurrencyPairException) {
			return $this->responses->error(
				$response,
				'data_unavailable',
				'Required exchange rate data is unavailable.',
				503,
			);
		}

		$response->getBody()->write(Json::encode([
			'generatedAt' => $this->clock->createNow()->format(DATE_ATOM),
			'currency' => 'CZK',
			...$data,
		]));
		return $this->responses->noStore($response->withHeader('Content-Type', 'application/json'));
	}

}
