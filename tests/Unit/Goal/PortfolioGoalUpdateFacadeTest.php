<?php

declare(strict_types = 1);

namespace App\Test\Unit\Goal;

use App\Admin\AppAdmin;
use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalFacade;
use App\Goal\PortfolioGoalRepeatableEnum;
use App\Goal\PortfolioGoalRepository;
use App\Goal\PortfolioGoalTypeEnum;
use App\Goal\PortfolioGoalUpdateFacade;
use App\Goal\Resolver\PortfolioGoalResolver;
use App\Notification\Notification;
use App\Notification\NotificationChannelEnum;
use App\Notification\NotificationFacade;
use App\Notification\NotificationTypeEnum;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use RuntimeException;

#[AllowMockObjectsWithoutExpectations]
class PortfolioGoalUpdateFacadeTest extends TestCase
{

	private PortfolioGoalUpdateFacade $portfolioGoalUpdateFacade;

	private PortfolioGoalRepository&MockObject $portfolioGoalRepository;

	private EntityManagerInterface&MockObject $entityManager;

	private DatetimeFactory&MockObject $datetimeFactory;

	private PortfolioGoalFacade&MockObject $portfolioGoalFacade;

	private NotificationFacade&MockObject $notificationFacade;

	private AppAdmin $legacyOwner;

	protected function setUp(): void
	{
		$this->portfolioGoalRepository = $this->createMock(PortfolioGoalRepository::class);
		$this->entityManager = $this->createMock(EntityManagerInterface::class);
		$this->datetimeFactory = $this->createMock(DatetimeFactory::class);
		$this->portfolioGoalFacade = $this->createMock(PortfolioGoalFacade::class);
		$this->notificationFacade = $this->createMock(NotificationFacade::class);
		$this->legacyOwner = self::createStub(AppAdmin::class);

		$resolver = $this->createMock(PortfolioGoalResolver::class);
		$resolver->method('canResolveType')->willReturn(true);
		$resolver->method('resolve')->willReturn(100.0);

		$this->portfolioGoalUpdateFacade = new PortfolioGoalUpdateFacade(
			[$resolver],
			$this->portfolioGoalRepository,
			$this->entityManager,
			$this->datetimeFactory,
			$this->portfolioGoalFacade,
			$this->notificationFacade,
		);
	}

	public function testConcurrentStartDoesNotOverwriteTheFirstStartingValue(): void
	{
		$now = new ImmutableDateTime('2027-01-01');
		$goal = new PortfolioGoal(
			$this->legacyOwner,
			$now,
			new ImmutableDateTime('2027-12-31'),
			PortfolioGoalTypeEnum::TOTAL_INVESTED_AMOUNT,
			1000,
			null,
			$now,
		);
		$this->datetimeFactory->method('createNow')->willReturn($now);
		$this->portfolioGoalRepository->method('findForProcessing')->willReturn([$goal]);
		$this->entityManager->method('wrapInTransaction')->willReturnCallback(
			static fn (callable $run): mixed => $run(),
		);
		$this->entityManager->expects(self::once())->method('refresh')
			->with($goal, LockMode::PESSIMISTIC_WRITE)
			->willReturnCallback(static function () use ($goal, $now): void {
				$goal->start(50, 50, $now);
			});

		$this->portfolioGoalUpdateFacade->updateAllActive();

		self::assertSame(50.0, $goal->getValueAtStart());
		self::assertSame(['2027-01-01' => 50.0], $goal->getStatistics());
	}

	public function testUpdateGoalSuccessfullyUpdatesGoal(): void
	{
		$portfolioGoalId = Uuid::uuid4();
		$portfolioGoal = $this->createMock(PortfolioGoal::class);
		$portfolioGoal->method('isActive')->willReturn(true);
		$now = new ImmutableDateTime();

		$this->portfolioGoalRepository
			->expects($this->once())
			->method('getById')
			->with($portfolioGoalId)
			->willReturn($portfolioGoal);

		$this->datetimeFactory
			->expects($this->atLeastOnce())
			->method('createNow')
			->willReturn($now);

		$portfolioGoal
			->expects($this->once())
			->method('updateCurrentValue')
			->with(100.0, $now);

		$portfolioGoal
			->expects($this->once())
			->method('getEndDate')
			->willReturn(new ImmutableDateTime('+1 day'));

		$this->entityManager
			->expects($this->once())
			->method('flush');

		$this->portfolioGoalUpdateFacade->updateGoal($portfolioGoalId);
	}

	public function testUpdateGoalDoesNotUpdateWhenResolverCannotResolve(): void
	{
		$portfolioGoalId = Uuid::uuid4();
		$portfolioGoal = $this->createMock(PortfolioGoal::class);
		$portfolioGoal->method('isActive')->willReturn(true);
		$now = new ImmutableDateTime();

		$resolver = $this->createMock(PortfolioGoalResolver::class);
		$resolver->method('canResolveType')->willReturn(false);

		$portfolioGoalUpdateFacade = new PortfolioGoalUpdateFacade(
			[$resolver],
			$this->portfolioGoalRepository,
			$this->entityManager,
			$this->datetimeFactory,
			$this->portfolioGoalFacade,
			$this->notificationFacade,
		);

		$this->portfolioGoalRepository
			->expects($this->once())
			->method('getById')
			->with($portfolioGoalId)
			->willReturn($portfolioGoal);

		$this->datetimeFactory
			->expects($this->atLeastOnce())
			->method('createNow')
			->willReturn($now);

		$portfolioGoal
			->expects($this->never())
			->method('updateCurrentValue');

		$portfolioGoal
			->expects($this->once())
			->method('getEndDate')
			->willReturn(new ImmutableDateTime('+1 day'));

		$this->entityManager
			->expects($this->never())
			->method('flush');

		$portfolioGoalUpdateFacade->updateGoal($portfolioGoalId);
	}

	public function testMissingMeasurementKeepsLastValueAndDoesNotTriggerWarnings(): void
	{
		$now = new ImmutableDateTime('2027-10-01');
		$goal = new PortfolioGoal(
			$this->legacyOwner,
			new ImmutableDateTime('2027-01-01'),
			new ImmutableDateTime('2027-12-31'),
			PortfolioGoalTypeEnum::ANNUAL_PERFORMANCE,
			8,
			null,
			$now,
		);
		$goal->start(0, -2, $now->modify('-1 day'));
		$this->datetimeFactory->method('createNow')->willReturn($now);
		$this->portfolioGoalRepository->method('getById')->willReturn($goal);
		$this->notificationFacade->expects(self::never())->method('createPendingForRecipient');
		$this->notificationFacade->expects(self::never())->method('publish');
		$resolver = self::createStub(PortfolioGoalResolver::class);
		$resolver->method('canResolveType')->willReturn(true);
		$resolver->method('resolve')->willReturn(null);
		$updates = new PortfolioGoalUpdateFacade(
			[$resolver],
			$this->portfolioGoalRepository,
			$this->entityManager,
			$this->datetimeFactory,
			$this->portfolioGoalFacade,
			$this->notificationFacade,
		);
		$updates->updateGoal($goal->getId());
		self::assertTrue($goal->isActive());
		self::assertSame(-2.0, $goal->getCurrentValue());
		self::assertSame(['2027-09-30' => -2.0], $goal->getStatistics());
	}

	public function testUpdateGoalThrowsExceptionIfPortfolioGoalNotFound(): void
	{
		$portfolioGoalId = Uuid::uuid4();

		$this->portfolioGoalRepository
			->expects($this->once())
			->method('getById')
			->with($portfolioGoalId)
			->willThrowException(new RuntimeException('Portfolio goal not found'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageIs('Portfolio goal not found');

		$this->portfolioGoalUpdateFacade->updateGoal($portfolioGoalId);
	}

	#[TestWith([PortfolioGoalRepeatableEnum::WEEKLY])]
	#[TestWith([PortfolioGoalRepeatableEnum::MONTHLY])]
	#[TestWith([PortfolioGoalRepeatableEnum::QUARTERLY])]
	#[TestWith([PortfolioGoalRepeatableEnum::YEARLY])]
	public function testUpdateGoalRollsOverAndStartsTheSuccessor(PortfolioGoalRepeatableEnum $repeat): void
	{
		$now = new ImmutableDateTime('2027-01-01');
		$this->datetimeFactory->method('createNow')->willReturn($now);
		$goal = new PortfolioGoal(
			$this->legacyOwner,
			new ImmutableDateTime('2026-01-01'),
			new ImmutableDateTime('2026-12-31'),
			PortfolioGoalTypeEnum::OWN_CONTRIBUTIONS,
			1000,
			$repeat,
			$now,
		);
		$goal->start(0, 0, $goal->getStartDate());
		$next = new PortfolioGoal(
			$this->legacyOwner,
			$now,
			$now->modify('+1 day'),
			$goal->getType(),
			$goal->getGoal(),
			$repeat,
			$now,
		);
		$this->portfolioGoalRepository->method('getById')->willReturn($goal);
		$this->portfolioGoalFacade->expects(self::once())->method('createRecurringGoal')
			->with($goal, $repeat)->willReturn($next);
		$this->entityManager->method('wrapInTransaction')->willReturnCallback(
			static fn (callable $run): mixed => $run(),
		);

		$this->portfolioGoalUpdateFacade->updateGoal($goal->getId());

		self::assertFalse($goal->isActive());
		self::assertSame(100.0, $goal->getValueAtEnd());
		self::assertSame('2026-12-31', array_key_last($goal->getStatistics()));
		self::assertTrue($next->isActive());
		self::assertSame(0.0, $next->getValueAtStart());
		self::assertSame(100.0, $next->getCurrentValue());
	}

	public function testFailedGoalCommitDoesNotPublishTheFinalMilestone(): void
	{
		$now = new ImmutableDateTime('2027-01-01');
		$goal = new PortfolioGoal(
			$this->legacyOwner,
			new ImmutableDateTime('2026-01-01'),
			new ImmutableDateTime('2026-12-31'),
			PortfolioGoalTypeEnum::OWN_CONTRIBUTIONS,
			200,
			null,
			$now,
		);
		$goal->start(0, 0, $goal->getStartDate());
		$this->datetimeFactory->method('createNow')->willReturn($now);
		$this->portfolioGoalRepository->method('getById')->willReturn($goal);
		$this->entityManager->method('wrapInTransaction')->willReturnCallback(static function (callable $run): never {
			$run();

			throw new RuntimeException('Commit failed');
		});
		$this->notificationFacade->expects(self::once())->method('createPendingForRecipient')->with(
			$this->legacyOwner,
			NotificationTypeEnum::GOALS_UPDATES,
			[NotificationChannelEnum::DISCORD, NotificationChannelEnum::DESKTOP],
			self::stringContains('50 %'),
		);
		$this->notificationFacade->expects(self::never())->method('publish');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageIs('Commit failed');
		$this->portfolioGoalUpdateFacade->updateGoal($goal->getId());
	}

	public function testAnotherJobAlreadyClosedTheRecurringGoal(): void
	{
		$now = new ImmutableDateTime('2027-01-01');
		$goal = new PortfolioGoal(
			$this->legacyOwner,
			new ImmutableDateTime('2026-01-01'),
			new ImmutableDateTime('2026-12-31'),
			PortfolioGoalTypeEnum::OWN_CONTRIBUTIONS,
			1000,
			PortfolioGoalRepeatableEnum::YEARLY,
			$now,
		);
		$goal->start(0, 0, $goal->getStartDate());
		$this->datetimeFactory->method('createNow')->willReturn($now);
		$this->portfolioGoalRepository->method('getById')->willReturn($goal);
		$this->entityManager->method('wrapInTransaction')->willReturnCallback(
			static fn (callable $run): mixed => $run(),
		);
		$this->entityManager->expects(self::once())->method('refresh')
			->with($goal, LockMode::PESSIMISTIC_WRITE)
			->willReturnCallback(static function () use ($goal, $now): void {
				$goal->endWithCurrentValue($now);
			});
		$this->portfolioGoalFacade->expects(self::never())->method('createRecurringGoal');
		$this->notificationFacade->expects(self::never())->method('publish');
		$this->portfolioGoalUpdateFacade->updateGoal($goal->getId());
	}

	public function testSendsOnlyOneWarningWhenBehindPlanAfterHalfTime(): void
	{
		$now = new ImmutableDateTime('2026-08-01');
		$this->datetimeFactory->method('createNow')->willReturn($now);
		$goal = new PortfolioGoal(
			$this->legacyOwner,
			new ImmutableDateTime('2026-01-01'),
			new ImmutableDateTime('2026-12-31'),
			PortfolioGoalTypeEnum::OWN_CONTRIBUTIONS,
			1000,
			null,
			$now,
			'My goal',
		);
		$goal->start(0, 0, $goal->getStartDate());
		$this->portfolioGoalRepository->method('getById')->willReturn($goal);
		$notification = self::createStub(Notification::class);
		$this->notificationFacade->expects(self::once())->method('createPendingForRecipient')->with(
			$this->legacyOwner,
			NotificationTypeEnum::GOALS_UPDATES,
			[NotificationChannelEnum::DISCORD, NotificationChannelEnum::DESKTOP],
			self::stringContains('My goal'),
		)->willReturn($notification);
		$this->notificationFacade->expects(self::once())->method('publish')->with(self::identicalTo($notification));
		$this->portfolioGoalUpdateFacade->updateGoal($goal->getId());
		$this->portfolioGoalUpdateFacade->updateGoal($goal->getId());
		self::assertTrue($goal->hasSentPaceWarning());
	}

	public function testUpdateGoalSendsNotificationWhenThresholdCrossed(): void
	{
		$portfolioGoalId = Uuid::uuid4();
		$now = new ImmutableDateTime();

		$portfolioGoal = new PortfolioGoal(
			$this->legacyOwner,
			$now->modify('-1 day'),
			$now->modify('+1 month'),
			PortfolioGoalTypeEnum::TOTAL_INVESTED_AMOUNT,
			200.0,
			null,
			$now,
		);
		$portfolioGoal->start(100.0, 100.0, $now); // percentage 0%

		$this->portfolioGoalRepository
			->expects($this->exactly(2))
			->method('getById')
			->with($portfolioGoalId)
			->willReturn($portfolioGoal);

		$this->datetimeFactory
			->method('createNow')
			->willReturn($now);

		// Below the first milestone.
		$resolver = $this->createMock(PortfolioGoalResolver::class);
		$resolver->method('canResolveType')->willReturn(true);

		$value = 124.5;
		$resolver->method('resolve')->willReturnCallback(static function () use (&$value) {
			return $value;
		});

		$this->portfolioGoalUpdateFacade = new PortfolioGoalUpdateFacade(
			[$resolver],
			$this->portfolioGoalRepository,
			$this->entityManager,
			$this->datetimeFactory,
			$this->portfolioGoalFacade,
			$this->notificationFacade,
		);

		$this->notificationFacade->expects($this->never())->method('createPending');
		$notification = self::createStub(Notification::class);
		$this->notificationFacade->expects($this->once())->method('createPendingForRecipient')->with(
			$this->legacyOwner,
			NotificationTypeEnum::GOALS_UPDATES,
			[NotificationChannelEnum::DISCORD, NotificationChannelEnum::DESKTOP],
			self::stringContains('Milník cíle portfolia'),
		)->willReturn($notification);
		$this->notificationFacade->expects(self::once())->method('publish')->with(self::identicalTo($notification));
		$this->portfolioGoalUpdateFacade->updateGoal($portfolioGoalId);

		self::assertEquals(0.0, $portfolioGoal->getLastNotifiedPercentage());

		// Hitting the first milestone sends exactly one notification.
		$value = 125.0;
		$this->portfolioGoalUpdateFacade->updateGoal($portfolioGoalId);
		self::assertSame(25.0, $portfolioGoal->getLastNotifiedPercentage());
	}

}
