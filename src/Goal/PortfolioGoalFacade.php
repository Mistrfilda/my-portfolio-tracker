<?php

declare(strict_types = 1);

namespace App\Goal;

use App\Admin\CurrentAppAdminGetter;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Ramsey\Uuid\UuidInterface;

class PortfolioGoalFacade
{

	public function __construct(
		private PortfolioGoalRepository $portfolioGoalRepository,
		private EntityManagerInterface $entityManager,
		private DatetimeFactory $datetimefactory,
		private CurrentAppAdminGetter $currentAppAdminGetter,
	)
	{
	}

	/** @param array<string, int|float>|null $scenario */
	public function create(
		ImmutableDateTime $startDate,
		ImmutableDateTime $endDate,
		PortfolioGoalTypeEnum $type,
		float $goal,
		PortfolioGoalRepeatableEnum|null $repeatable,
		string|null $name = null,
		array|null $scenario = null,
	): PortfolioGoal
	{
		$portfolioGoal = new PortfolioGoal(
			$this->currentAppAdminGetter->getAppAdmin(),
			$startDate,
			$endDate,
			$type,
			$goal,
			$repeatable,
			$this->datetimefactory->createNow(),
			$name,
			$scenario,
		);

		$this->entityManager->persist($portfolioGoal);
		$this->entityManager->flush();
		return $portfolioGoal;
	}

	public function update(
		UuidInterface $id,
		ImmutableDateTime $startDate,
		ImmutableDateTime $endDate,
		float $goal,
		PortfolioGoalRepeatableEnum|null $repeatable,
		string|null $name = null,
	): void
	{
		$portfolioGoal = $this->portfolioGoalRepository->getById($id);
		$portfolioGoal->update(
			$startDate,
			$endDate,
			$goal,
			$repeatable,
			$this->datetimefactory->createNow(),
			$name,
		);
		$this->entityManager->flush();
	}

	public function createRecurringGoal(PortfolioGoal $previous, PortfolioGoalRepeatableEnum $repeat): PortfolioGoal
	{
		$now = $this->datetimefactory->createNow();
		[$start, $end] = $repeat->periodContaining($now);
		// A custom first period may end in the middle of a calendar period.
		$start = max($start, $previous->getEndDate()->modify('+1 second'));
		$next = new PortfolioGoal(
			$previous->getAppAdmin(),
			$start,
			$end,
			$previous->getType(),
			$previous->getGoal(),
			$repeat,
			$now,
			$previous->getName(),
			$previous->getScenario(),
		);

		$this->entityManager->persist($next);
		$this->entityManager->flush();
		return $next;
	}

}
