<?php

declare(strict_types = 1);

namespace App\Goal;

use App\Goal\Resolver\PortfolioGoalResolver;
use App\Notification\Notification;
use App\Notification\NotificationChannelEnum;
use App\Notification\NotificationFacade;
use App\Notification\NotificationTypeEnum;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;
use Ramsey\Uuid\UuidInterface;

class PortfolioGoalUpdateFacade
{

	/**
	 * @param array<PortfolioGoalResolver> $resolvers
	 */
	public function __construct(
		private array $resolvers,
		private PortfolioGoalRepository $portfolioGoalRepository,
		private EntityManagerInterface $entityManager,
		private DatetimeFactory $datetimeFactory,
		private PortfolioGoalFacade $portfolioGoalFacade,
		private NotificationFacade $notificationFacade,
	)
	{
	}

	public function updateAllActive(UuidInterface|null $appAdminId = null): void
	{
		$now = $this->datetimeFactory->createNow();
		foreach ($this->portfolioGoalRepository->findForProcessing($now, $appAdminId) as $portfolioGoal) {
			$this->updateLoadedGoal($portfolioGoal);
		}
	}

	public function updateGoal(UuidInterface $id): void
	{
		$this->updateLoadedGoal($this->portfolioGoalRepository->getById($id));
	}

	private function updateLoadedGoal(PortfolioGoal $portfolioGoal): void
	{
		if (!$portfolioGoal->isActive()) {
			if ($portfolioGoal->isPlanned()) {
				$this->startLoadedGoal($portfolioGoal, automatic: true);
			}

			return;
		}

		$now = $this->datetimeFactory->createNow();
		$next = null;
		if ($portfolioGoal->getEndDate() >= $now->setTime(0, 0)) {
			$notification = $this->measureGoal($portfolioGoal);
		} else {
			// Only the job that closes this goal may create its successor.
			[$notification, $next] = $this->entityManager->wrapInTransaction(
				function () use ($portfolioGoal, $now): array {
					$this->entityManager->refresh($portfolioGoal, LockMode::PESSIMISTIC_WRITE);
					if (!$portfolioGoal->isActive() || $portfolioGoal->getEndDate() >= $now->setTime(0, 0)) {
						return [null, null];
					}

					$notification = $this->measureGoal($portfolioGoal);
					$portfolioGoal->endWithCurrentValue($now);
					$repeat = $portfolioGoal->getRepeatable();
					$next = $repeat !== null
						? $this->portfolioGoalFacade->createRecurringGoal($portfolioGoal, $repeat)
						: null;
					return [$notification, $next];
				},
			);
		}

		if ($notification !== null) {
			$this->notificationFacade->publish($notification);
		}

		if ($next !== null) {
			$this->startLoadedGoal($next, automatic: true, recurring: true);
		}
	}

	private function measureGoal(PortfolioGoal $portfolioGoal): Notification|null
	{
		foreach ($this->resolvers as $resolver) {
			if ($resolver->canResolveType($portfolioGoal)) {
				$value = $resolver->resolve($portfolioGoal);
				if ($value === null) {
					break;
				}

				$portfolioGoal->updateCurrentValue(
					$value,
					$this->datetimeFactory->createNow(),
				);

				$notification = $this->checkGoalNotification($portfolioGoal);
				$this->entityManager->flush();
				return $notification;
			}
		}

		return null;
	}

	public function startGoal(UuidInterface $id): bool
	{
		$goal = $this->portfolioGoalRepository->getById($id);
		$this->startLoadedGoal($goal, automatic: false);
		return $goal->isActive();
	}

	private function startLoadedGoal(PortfolioGoal $portfolioGoal, bool $automatic, bool $recurring = false): void
	{
		$this->entityManager->wrapInTransaction(function () use ($portfolioGoal, $automatic, $recurring): void {
			// A scheduled update and an owner-specific job can both pick up the same goal.
			$this->entityManager->refresh($portfolioGoal, LockMode::PESSIMISTIC_WRITE);
			$now = $this->datetimeFactory->createNow();
			if ($portfolioGoal->isActive() || ($automatic && !$portfolioGoal->canStartAutomatically($now))) {
				return;
			}

			foreach ($this->resolvers as $resolver) {
				if ($resolver->canResolveType($portfolioGoal)) {
					$value = $resolver->resolve($portfolioGoal);
					if ($value === null) {
						return;
					}

					$baseline = match ($portfolioGoal->getType()) {
						PortfolioGoalTypeEnum::ANNUAL_PERFORMANCE, PortfolioGoalTypeEnum::OWN_CONTRIBUTIONS => 0.0,
						PortfolioGoalTypeEnum::PORTFOLIO_VALUE, PortfolioGoalTypeEnum::AVERAGE_MONTHLY_DIVIDEND => $value,
						default => $recurring ? 0.0 : $value,
					};
					$portfolioGoal->start($baseline, $value, $now);
					return;
				}
			}
		});
	}

	public function endGoal(UuidInterface $id): void
	{
		$portfolioGoal = $this->portfolioGoalRepository->getById($id);
		foreach ($this->resolvers as $resolver) {
			if ($resolver->canResolveType($portfolioGoal)) {
				$value = $resolver->resolve($portfolioGoal);
				if ($value === null) {
					$portfolioGoal->endWithCurrentValue($this->datetimeFactory->createNow());
					break;
				}

				$portfolioGoal->end(
					$value,
					$this->datetimeFactory->createNow(),
				);
			}
		}

		$this->entityManager->flush();
	}

	private function checkGoalNotification(PortfolioGoal $portfolioGoal): Notification|null
	{
		$currentPercentage = $portfolioGoal->getCompletionPercentage();
		$lastNotifiedPercentage = $portfolioGoal->getLastNotifiedPercentage();

		if ($lastNotifiedPercentage === null) {
			$portfolioGoal->setLastNotifiedPercentage($currentPercentage);
			return null;
		}

		$milestone = min(100, floor($currentPercentage / 25) * 25);
		$title = str_replace(['@', '*', "\r", "\n"], ['＠', '', ' ', ' '], $portfolioGoal->getTitle());
		if ($milestone > 0 && $milestone > $lastNotifiedPercentage) {
			$portfolioGoal->setLastNotifiedPercentage($currentPercentage);
			$message = sprintf(
				"**Milník cíle portfolia · %d %%**\n%s\nSplněno %.2f %%",
				$milestone,
				$title,
				$currentPercentage,
			);
		} else {
			if ($portfolioGoal->hasSentPaceWarning()) {
				return null;
			}

			$pace = $portfolioGoal->getPace($this->datetimeFactory->createNow());
			if (!$pace->isAtRisk($portfolioGoal)) {
				return null;
			}

			$portfolioGoal->markPaceWarningSent();
			$message = $pace->projectedValue !== null
				? sprintf(
					"**Predikce dividend je pod cílem**\n%s\nOdhad %.2f Kč z %.2f Kč",
					$title,
					$pace->projectedValue,
					$portfolioGoal->getGoal(),
				)
				: sprintf(
					"**Cíl portfolia zaostává za plánem**\n%s\nSplněno %.2f %% · uplynulo %.2f %% období",
					$title,
					$currentPercentage,
					$pace->elapsedPercent,
				);
		}

		return $this->notificationFacade->createPendingForRecipient(
			$portfolioGoal->getAppAdmin(),
			NotificationTypeEnum::GOALS_UPDATES,
			[NotificationChannelEnum::DISCORD, NotificationChannelEnum::DESKTOP],
			$message,
		);
	}

}
