<?php

declare(strict_types = 1);

namespace App\Mcp\Tool;

use App\Doctrine\NoEntityFoundException;
use App\Goal\Api\PortfolioGoalSerializer;
use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalOverview;
use App\Goal\PortfolioGoalRepository;
use App\Mcp\Support\McpInvalidInputException;
use App\Mcp\Support\ReportInput;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Ramsey\Uuid\Uuid;
use const DATE_ATOM;

class PortfolioGoalsTool
{

	public function __construct(
		private readonly PortfolioGoalRepository $goals,
		private readonly PortfolioGoalSerializer $serializer,
		private readonly DatetimeFactory $clock,
	)
	{
	}

	/** @return array<string, mixed> */
	public function execute(
		int|null $year = null,
		string|null $status = null,
		string|null $goalId = null,
		int $offset = 0,
	): array
	{
		$now = $this->clock->createNow();
		if ($goalId !== null) {
			if ($year !== null || $status !== null || !Uuid::isValid($goalId)) {
				throw new McpInvalidInputException('Provide a goal UUID without year or status for history.');
			}

			try {
				$goal = $this->goals->getById(Uuid::fromString($goalId));
			} catch (NoEntityFoundException) {
				throw new McpInvalidInputException('Goal not found.');
			}

			return [
				'generatedAt' => $now->format(DATE_ATOM),
				...$this->item($goal, $now),
				'history' => ReportInput::page($this->serializer->history($goal), $offset),
			];
		}

		if ($status !== null && !in_array($status, ['active', 'planned', 'closed'], true)) {
			throw new McpInvalidInputException('status must be active, planned or closed.');
		}

		$overview = new PortfolioGoalOverview($this->goals->findAll(), $now->getYear(), $year);
		if ($year !== null && $overview->year !== $year) {
			throw new McpInvalidInputException('Unavailable goal year.');
		}

		$items = [];
		$atRisk = 0;
		foreach ($overview->goals as $goal) {
			$item = $this->item($goal, $now);
			if ($item['atRisk']) {
				$atRisk++;
			}

			if ($status === null || $item['status'] === $status) {
				$items[] = $item;
			}
		}

		return [
			'generatedAt' => $now->format(DATE_ATOM),
			'year' => $overview->year,
			'years' => $overview->years,
			'status' => $status,
			'results' => $this->serializer->results($overview->results),
			'annualResults' => $this->serializer->results($overview->annualResults),
			'atRiskCount' => $atRisk,
			...ReportInput::page($items, $offset),
		];
	}

	/** @return array{goal: array<string, mixed>, status: string, finalValue: float|null, title: string, atRisk: bool} */
	private function item(PortfolioGoal $goal, ImmutableDateTime $now): array
	{
		return $this->serializer->item($goal, $now) + [
			'title' => $goal->getTitle(),
			'atRisk' => $goal->isActive() && $goal->getPace($now)->isAtRisk($goal),
		];
	}

}
