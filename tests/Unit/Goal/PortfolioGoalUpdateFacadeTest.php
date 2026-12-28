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
use App\Notification\NotificationChannelEnum;
use App\Notification\NotificationFacade;
use App\Notification\NotificationTypeEnum;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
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

	private PortfolioGoalFacade $portfolioGoalFacade;

	private NotificationFacade $notificationFacade;

	private AppAdmin $legacyOwner;

	protected function setUp(): void
	{
		$this->portfolioGoalRepository = $this->createMock(PortfolioGoalRepository::class);
		$this->entityManager = $this->createMock(EntityManagerInterface::class);
		$this->datetimeFactory = $this->createMock(DatetimeFactory::class);
		$this->portfolioGoalFacade = $this->createMock(PortfolioGoalFacade::class);
		$this->notificationFacade = $this->createMock(NotificationFacade::class);
		$this->legacyOwner = $this->createStub(AppAdmin::class);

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

	public function testUpdateGoalThrowsExceptionIfPortfolioGoalNotFound(): void
	{
		$portfolioGoalId = Uuid::uuid4();

		$this->portfolioGoalRepository
			->expects($this->once())
			->method('getById')
			->with($portfolioGoalId)
			->willThrowException(new RuntimeException('Portfolio goal not found'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Portfolio goal not found');

		$this->portfolioGoalUpdateFacade->updateGoal($portfolioGoalId);
	}

	public function testUpdateGoalCreatesNewMonthlyGoalWhenCurrentGoalEnds(): void
	{
		$portfolioGoalId = Uuid::uuid4();
		$portfolioGoal = $this->createMock(PortfolioGoal::class);
		$now = new ImmutableDateTime();

		$this->datetimeFactory
			->method('createNow')
			->willReturn($now);

		$portfolioGoal
			->method('getEndDate')
			->willReturn(new ImmutableDateTime('-1 day'));
		$portfolioGoal->method('isActive')->willReturn(true);

		$portfolioGoal
			->method('getRepeatable')
			->willReturn(PortfolioGoalRepeatableEnum::MONTHLY);

		$portfolioGoal
			->expects($this->once())
			->method('updateCurrentValue')
			->with(100.0, $now);

		$portfolioGoal
			->expects($this->once())
			->method('endWithCurrentValue')
			->with($now);

		$newPortfolioGoalId = Uuid::uuid4();
		$newPortfolioGoal = $this->createMock(PortfolioGoal::class);
		$newPortfolioGoal->method('isActive')->willReturn(true);
		$newPortfolioGoal->method('getId')->willReturn($newPortfolioGoalId);
		$newPortfolioGoal->method('getEndDate')->willReturn(new ImmutableDateTime('+1 month'));

		$this->portfolioGoalFacade
			->expects($this->once())
			->method('createNewMonthGoal')
			->with($portfolioGoal)
			->willReturn($newPortfolioGoal);

		$this->portfolioGoalRepository
			->method('getById')
			->willReturnMap([
				[$portfolioGoalId, $portfolioGoal],
				[$newPortfolioGoalId, $newPortfolioGoal],
			]);

		$this->entityManager
			->expects($this->exactly(3))
			->method('flush');

		$this->portfolioGoalUpdateFacade->updateGoal($portfolioGoalId);
	}

	public function testUpdateGoalCreatesNewWeeklyGoalWhenCurrentGoalEnds(): void
	{
		$portfolioGoalId = Uuid::uuid4();
		$portfolioGoal = $this->createMock(PortfolioGoal::class);
		$now = new ImmutableDateTime();

		$this->datetimeFactory
			->method('createNow')
			->willReturn($now);

		$portfolioGoal
			->method('getEndDate')
			->willReturn(new ImmutableDateTime('-1 day'));
		$portfolioGoal->method('isActive')->willReturn(true);

		$portfolioGoal
			->method('getRepeatable')
			->willReturn(PortfolioGoalRepeatableEnum::WEEKLY);

		$portfolioGoal
			->expects($this->once())
			->method('updateCurrentValue')
			->with(100.0, $now);

		$portfolioGoal
			->expects($this->once())
			->method('endWithCurrentValue')
			->with($now);

		$newPortfolioGoalId = Uuid::uuid4();
		$newPortfolioGoal = $this->createMock(PortfolioGoal::class);
		$newPortfolioGoal->method('isActive')->willReturn(true);
		$newPortfolioGoal->method('getId')->willReturn($newPortfolioGoalId);
		$newPortfolioGoal->method('getEndDate')->willReturn(new ImmutableDateTime('+1 week'));

		$this->portfolioGoalFacade
			->expects($this->once())
			->method('createNewWeeklyGoal')
			->with($portfolioGoal)
			->willReturn($newPortfolioGoal);

		$this->portfolioGoalRepository
			->method('getById')
			->willReturnMap([
				[$portfolioGoalId, $portfolioGoal],
				[$newPortfolioGoalId, $newPortfolioGoal],
			]);

		$this->entityManager
			->expects($this->exactly(3))
			->method('flush');

		$this->portfolioGoalUpdateFacade->updateGoal($portfolioGoalId);
	}

	public function testUpdateGoalSendsNotificationWhenThresholdCrossed(): void
	{
		$portfolioGoalId = Uuid::uuid4();
		$now = new ImmutableDateTime();

		$portfolioGoal = new PortfolioGoal(
			$this->legacyOwner,
			$now->modify('-1 month'),
			$now->modify('+1 month'),
			PortfolioGoalTypeEnum::TOTAL_INVESTED_AMOUNT,
			200.0,
			null, // yearly (1% threshold)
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

		// First update: to 100.5 (0.5% - no notification for 1% threshold)
		$resolver = $this->createMock(PortfolioGoalResolver::class);
		$resolver->method('canResolveType')->willReturn(true);

		$value = 100.5;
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

		$this->notificationFacade->expects($this->never())->method('create');
		$this->notificationFacade->expects($this->once())->method('createForRecipient')->with(
			$this->legacyOwner,
			NotificationTypeEnum::GOALS_UPDATES,
			[NotificationChannelEnum::DISCORD, NotificationChannelEnum::DESKTOP],
			$this->stringContains('Milník cíle portfolia'),
		);
		$this->portfolioGoalUpdateFacade->updateGoal($portfolioGoalId);

		$this->assertEquals(0.0, $portfolioGoal->getLastNotifiedPercentage());

		// Second update: to 101.0 (1% -> notify!)
		$value = 101.0;
		$this->portfolioGoalUpdateFacade->updateGoal($portfolioGoalId);
		$this->assertEquals(1.0, (float) $value - 100);
		$this->assertEquals(1.0, $portfolioGoal->getLastNotifiedPercentage());
	}

}
