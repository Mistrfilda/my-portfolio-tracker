<?php

declare(strict_types = 1);

namespace App\Api\Controller;

use App\Api\IndependenceScenario;
use App\Currency\MissingCurrencyPairException;
use App\Doctrine\NoEntityFoundException;
use App\FinancialIndependence\FinancialIndependenceCalculator;
use App\FinancialIndependence\FinancialIndependenceDefaultsProvider;
use App\Goal\PortfolioGoalRepository;
use App\OAuth2\Http\OAuthResponses;
use App\Utils\TypeValidator;
use Doctrine\ORM\NoResultException;
use InvalidArgumentException;
use Mistrfilda\Datetime\DatetimeFactory;
use Nette\Utils\Json;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Ramsey\Uuid\Uuid;
use const DATE_ATOM;

final readonly class FinancialIndependenceController
{

	public function __construct(
		private FinancialIndependenceDefaultsProvider $defaults,
		private FinancialIndependenceCalculator $calculator,
		private PortfolioGoalRepository $goals,
		private DatetimeFactory $clock,
		private OAuthResponses $responses,
	)
	{
	}

	public function handle(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		try {
			$data = $request->getMethod() === 'GET'
				? $this->defaults(TypeValidator::validateNullableString($request->getQueryParams()['goalId'] ?? null))
				: $this->project(TypeValidator::validateArray($request->getParsedBody()));
		} catch (InvalidArgumentException) {
			return $this->responses->error($response, 'invalid_request', 'Invalid projection parameters.', 400);
		} catch (NoEntityFoundException) {
			return $this->responses->error($response, 'not_found', 'Goal scenario not found.', 404);
		} catch (MissingCurrencyPairException | NoResultException) {
			return $this->responses->error($response, 'temporarily_unavailable', 'Portfolio data unavailable.', 503);
		}

		$response->getBody()->write(
			Json::encode(['generatedAt' => $this->clock->createNow()->format(DATE_ATOM)] + $data),
		);
		return $this->responses->noStore($response->withHeader('Content-Type', 'application/json'));
	}

	/** @return array<string, mixed> */
	private function defaults(string|null $goalId): array
	{
		$data = [];
		if ($goalId !== null) {
			if (!Uuid::isValid($goalId)) {
				throw new InvalidArgumentException('Invalid goal ID.');
			}

			$data['saved'] = $this->goals->getById(Uuid::fromString($goalId))->getScenario()
				?? throw new NoEntityFoundException();
		}

		$defaults = $this->defaults->provide();
		return $data + [
			'defaults' => (array) $defaults->calculationInput,
			'periodStart' => $defaults->periodStart->format('Y-m-d'),
			'periodEnd' => $defaults->periodEndExclusive->deductDaysFromDatetime(1)->format('Y-m-d'),
			'expenseTransactionCount' => $defaults->expenseTransactionCount,
			'contributionRecordCount' => $defaults->contributionRecordCount,
			'averageMonthlyInvoicedIncomeCzk' => $defaults->averageMonthlyInvoicedIncomeCzk,
			'invoicedIncomeRecordCount' => $defaults->invoicedIncomeRecordCount,
			'missingCurrencyConversionCount' => $defaults->missingCurrencyConversionCount,
			'historicalAnnualizedTotalReturnPercentage' => $defaults->historicalAnnualizedTotalReturnPercentage,
			'historicalReturnPeriodStart' => $defaults->historicalReturnPeriodStart?->format('Y-m-d'),
			'historicalReturnPeriodEnd' => $defaults->historicalReturnPeriodEnd?->format('Y-m-d'),
		];
	}

	/**
	 * @param array<mixed> $values
	 * @return array<string, mixed>
	 */
	private function project(array $values): array
	{
		$today = $this->clock->createToday();
		$scenario = new IndependenceScenario($values, $today, $this->calculator);
		$comparison = [];
		foreach ([3.0, 3.5, 4.0] as $rate) {
			$alternative = new IndependenceScenario(
				['withdrawalRatePercentage' => $rate] + $values,
				$today,
				$this->calculator,
			);
			$comparison[] = $alternative->summary();
		}

		$points = [];
		foreach ($scenario->result->projectionPoints as $point) {
			$points[] = [
				'date' => $today->addMonthsToDatetime($point->month)->format('Y-m-d'),
				'portfolioValueCzk' => $point->portfolioValueCzk,
			];
		}

		return [
			'summary' => $scenario->summary(),
			'comparison' => $comparison,
			'netRealAnnualReturnPercentage' => $scenario->result->netRealAnnualReturnPercentage,
			'effectiveMonthlyReturnPercentage' => $scenario->result->effectiveMonthlyReturnPercentage,
			'points' => $points,
		];
	}

}
