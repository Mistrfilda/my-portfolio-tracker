<?php

declare(strict_types = 1);

namespace App\System\Api;

use App\OAuth2\Http\OAuthResponses;
use App\System\SystemValueResolveFacade;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use function get_object_vars;
use const DATE_ATOM;

readonly class SystemOverviewController
{

	public function __construct(
		private SystemValueResolveFacade $values,
		private DatetimeFactory $datetimeFactory,
		private OAuthResponses $responses,
	)
	{
	}

	public function overview(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$overview = $this->values->getOverview();
		$data = ['generatedAt' => $this->datetimeFactory->createNow()->format(DATE_ATOM)];
		foreach (get_object_vars($overview) as $key => $value) {
			$data[$key] = $value instanceof ImmutableDateTime ? $value->format(DATE_ATOM) : $value;
		}

		$response->getBody()->write(Json::encode($data));
		return $this->responses->noStore($response->withHeader('Content-Type', 'application/json'));
	}

}
