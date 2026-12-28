<?php

declare(strict_types = 1);

namespace App\Test\Integration\System;

use App\System\SystemValueEnum;
use App\System\SystemValueFacade;
use App\Test\Integration\Api\ApiTestCase;
use App\Utils\TypeValidator;
use Doctrine\ORM\EntityManagerInterface;
use Nette\Utils\Json;
use Slim\Psr7\Factory\ServerRequestFactory;
use const DATE_ATOM;

class SystemOverviewApiTest extends ApiTestCase
{

	public function testRequiresPortfolioUser(): void
	{
		$request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/system/overview');
		self::assertSame(401, $this->app->handle($request)->getStatusCode());
		foreach ([
			$this->getOAuthAccessToken(['portfolio:read']),
			$this->getUserOAuthAccessToken($this->legacyApiAdmin),
		] as $token) {
			$response = $this->app->handle($request->withHeader('Authorization', 'Bearer ' . $token));
			self::assertSame(403, $response->getStatusCode());
		}
	}

	public function testReturnsCountsVersionsAndTimestampsWithoutCaching(): void
	{
		$token = $this->getUserOAuthAccessToken($this->legacyApiAdmin, ['portfolio:read']);
		$request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/system/overview');
		$connection = $this->getService(EntityManagerInterface::class)->getConnection();
		$connection->beginTransaction();
		try {
			$values = $this->getService(SystemValueFacade::class);
			$updatedAt = $this->createDatetime('2026-07-14 08:15:32');
			$values->updateValue(SystemValueEnum::PSE_DATA_UPDATED_AT, $updatedAt);
			$values->updateValue(SystemValueEnum::CNB_CURRENCY_DOWNLOADED_COUNT, intValue: 3);
			$values->updateValue(SystemValueEnum::ECB_CURRENCY_DOWNLOADED_COUNT, intValue: 0);

			$response = $this->app->handle($request->withHeader('Authorization', 'Bearer ' . $token));
			self::assertSame(200, $response->getStatusCode());
			self::assertStringContainsString('no-store', $response->getHeaderLine('Cache-Control'));
			$data = TypeValidator::validateArray(Json::decode((string) $response->getBody(), true));
			self::assertCount(21, $data);
			self::assertIsString($data['generatedAt']);
			self::assertSame($updatedAt->format(DATE_ATOM), $data['pseUpdatedAt']);
			self::assertSame(3, $data['cnbCurrencyCount']);
			self::assertSame(0, $data['ecbCurrencyCount']);
			self::assertIsInt($data['priceCount']);
			self::assertIsInt($data['priceTotal']);
			self::assertIsString($data['phpDeployVersion']);
			self::assertIsString($data['nginxDeployVersion']);
		} finally {
			$connection->rollBack();
		}
	}

}
