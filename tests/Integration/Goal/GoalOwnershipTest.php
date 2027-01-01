<?php

declare(strict_types = 1);

namespace App\Test\Integration\Goal;

use App\Admin\AppAdmin;
use App\Admin\AppAdminNotLoggedInException;
use App\Admin\CurrentAppAdminGetter;
use App\Cash\Income\WorkMonthlyIncome\WorkMonthlyIncome;
use App\Currency\CurrencyConversion;
use App\Currency\CurrencyConversionRepository;
use App\Currency\CurrencyEnum;
use App\Currency\CurrencySourceEnum;
use App\Dashboard\DashboardValueGroupEnum;
use App\Doctrine\NoEntityFoundException;
use App\FinancialIndependence\FinancialIndependenceCalculationInput;
use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalFacade;
use App\Goal\PortfolioGoalRepeatableEnum;
use App\Goal\PortfolioGoalRepository;
use App\Goal\PortfolioGoalTypeEnum;
use App\Goal\PortfolioGoalUpdateFacade;
use App\Goal\Resolver\PortfolioGoalAverageDividendResolver;
use App\Goal\Resolver\PortfolioGoalMonthlyIncomeResolver;
use App\Goal\Resolver\PortfolioGoalTotalDividendAmountResolver;
use App\Goal\Resolver\PortfolioGoalTotalIncomeResolver;
use App\Goal\Resolver\PortfolioGoalTotalInvestedAmountResolver;
use App\Goal\UI\Control\PortfolioGoalControl;
use App\Notification\NotificationFacade;
use App\Notification\NotificationRepository;
use App\Notification\NotificationTypeEnum;
use App\Notification\RabbitMQ\NotificationProducer;
use App\Statistic\PortfolioStatistic;
use App\Statistic\PortfolioStatisticControlTypeEnum;
use App\Statistic\PortfolioStatisticRecord;
use App\Statistic\PortolioStatisticType;
use App\Stock\Dividend\Record\StockAssetDividendRecord;
use App\Stock\Dividend\StockAssetDividend;
use App\Test\Integration\Asset\PositionOwnershipFixture;
use App\Test\Integration\IntegrationTestCase;
use App\UI\Base\BaseAdminPresenter;
use App\UI\Extension\Vite\ViteAssetsFactory;
use App\Utils\TypeValidator;
use Doctrine\ORM\EntityManagerInterface;
use Dom\HTMLDocument;
use Mistrfilda\Amqp\RabbitMQPublisher;
use Mistrfilda\Datetime\DatetimeFactory;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Nette\Application\IPresenterFactory;
use Nette\Application\Request;
use Nette\Application\Responses\TextResponse;
use Nette\Bootstrap\Configurator;
use Nette\Bridges\ApplicationLatte\Template;
use Nette\Http\IRequest;
use Nette\Http\Request as HttpRequest;
use Nette\Http\Session;
use Nette\Http\SessionSection;
use Nette\Http\UrlScript;
use Nette\Utils\Helpers;
use Nette\Utils\Json;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Uuid\Uuid;
use const LIBXML_NOERROR;

class GoalOwnershipTest extends IntegrationTestCase
{

	private EntityManagerInterface $em;

	private CurrentAppAdminGetter $currentAdmin;

	private PositionOwnershipFixture $fixture;

	private ImmutableDateTime $now;

	/** @var array<PortfolioGoal> */
	private array $goals = [];

	/** @var array<AppAdmin> */
	private array $recipients = [];

	protected function configureContainer(Configurator $configurator): void
	{
		$configurator->addConfig(['session' => ['autoStart' => 'never']]);
	}

	protected function setUp(): void
	{
		parent::setUp();
		$this->em = $this->getService(EntityManagerInterface::class);
		$this->fixture = new PositionOwnershipFixture($this->em);
		$this->now = new ImmutableDateTime('2026-06-15');
		$clock = self::createStub(DatetimeFactory::class);
		$clock->method('createNow')->willReturnCallback(fn (): ImmutableDateTime => $this->now);
		$clock->method('createToday')->willReturnCallback(fn (): ImmutableDateTime => $this->now->setTime(0, 0));
		$this->replaceService(DatetimeFactory::class, $clock);
		$publisher = self::createStub(RabbitMQPublisher::class);
		$publisher->method('publish')->willReturnCallback(function (string $queue, string $payload): void {
			self::assertSame('test-notifications', $queue);
			self::assertFalse(
				$this->em->getConnection()->isTransactionActive(),
				'Goal changes must be committed before publishing.',
			);
			$id = Uuid::fromString(TypeValidator::validateString(Json::decode($payload)->notificationId));
			$notification = $this->getService(NotificationRepository::class)->getById($id);
			self::assertSame(NotificationTypeEnum::GOALS_UPDATES, $notification->getNotificationTypeEnum());
			$owner = $notification->getRecipient();
			self::assertNotNull($owner);
			$this->recipients[] = $owner;
		});
		$this->replaceService(NotificationFacade::class, new NotificationFacade(
			new NotificationProducer($publisher, 'test-notifications'),
			$this->em,
			$clock,
		));
		$this->currentAdmin = $this->getService(CurrentAppAdminGetter::class);
		$this->currentAdmin->beginApiRequest();
		$event = new StockAssetDividend(
			$this->fixture->stock,
			$this->now,
			$this->now,
			null,
			CurrencyEnum::CZK,
			10.0,
			$this->now,
		);
		$this->em->persist($event);
		foreach ($this->fixture->admins as $index => $owner) {
			$this->em->persist(new WorkMonthlyIncome($owner, 2026, 6, ($index + 1) * 10.0, 100, $this->now));
			$this->em->persist(new StockAssetDividendRecord(
				$event,
				10,
				($index + 1) * 100.0,
				CurrencyEnum::CZK,
				($index + 1) * 100.0,
				CurrencyEnum::CZK,
				$this->now,
				$owner,
			));
			$goal = $this->goal($owner);
			$goal->start(0, 0, $this->now);
			$this->goals[] = $goal;
		}

		$this->em->flush();
	}

	protected function tearDown(): void
	{
		$this->currentAdmin->endApiRequest();
		parent::tearDown();
	}

	public function testListsIdsAndMutationsAreScopedAndEditingKeepsOwner(): void
	{
		$repository = $this->getService(PortfolioGoalRepository::class);
		$facade = $this->getService(PortfolioGoalFacade::class);
		$updates = $this->getService(PortfolioGoalUpdateFacade::class);
		foreach ([0, 1, 0] as $index) {
			$owner = $this->fixture->admins[$index];
			$this->currentAdmin->setApiAppAdmin($owner);
			$goal = $this->goals[$index];
			self::assertSame([$goal], $repository->findAll());
			self::assertSame([$goal], $repository->findActive($this->now));
			self::assertSame($goal, $repository->findFirstActiveByType($goal->getType()));
			self::assertSame(
				[$goal],
				$repository->findByIds(array_map(static fn (PortfolioGoal $g) => $g->getId(), $this->goals)),
			);
			$foreign = $this->goals[1 - $index]->getId();
			foreach ([
				static fn () => $repository->getById($foreign),
				static fn () => $updates->startGoal($foreign),
				static fn () => $updates->endGoal($foreign),
				static fn () => $updates->updateGoal($foreign),
				static fn () => $facade->update($foreign, $goal->getStartDate(), $goal->getEndDate(), 1, null),
			] as $attempt) {
				$this->assertNotFound($attempt);
			}

			$facade->update($goal->getId(), $goal->getStartDate(), $goal->getEndDate(), 5000, null);
			self::assertSame($owner, $goal->getAppAdmin());
		}

		$facade->create($this->now, $this->now->modify('+1 month'), PortfolioGoalTypeEnum::TOTAL_INCOME, 1000, null);
		self::assertCount(2, $repository->findAll());
		foreach ($repository->findAll() as $goal) {
			self::assertSame($this->fixture->admins[0], $goal->getAppAdmin());
		}
	}

	public function testCalculationsAndNotificationsUsePersistedOwnerWithoutSession(): void
	{
		$updates = $this->getService(PortfolioGoalUpdateFacade::class);
		$updates->updateAllActive($this->fixture->admins[0]->getId());
		self::assertSame(100.0, $this->goals[0]->getCurrentValue());
		self::assertSame(0.0, $this->goals[1]->getCurrentValue());
		self::assertSame([$this->fixture->admins[0]], $this->recipients);
		$updates->updateAllActive($this->fixture->admins[1]->getId());
		self::assertSame(200.0, $this->goals[1]->getCurrentValue());
		self::assertSame($this->fixture->admins, $this->recipients);
		$updates->updateAllActive($this->fixture->admins[1]->getId());
		$updates->updateAllActive($this->fixture->admins[0]->getId());
		self::assertCount(2, $this->recipients);
		foreach ($this->fixture->admins as $index => $owner) {
			$goal = $this->goals[$index];
			self::assertSame(
				($index + 1) * 100.0,
				$this->getService(PortfolioGoalTotalDividendAmountResolver::class)->resolve($goal),
			);
			self::assertSame(
				($index + 1) * 1000.0,
				$this->getService(PortfolioGoalMonthlyIncomeResolver::class)->resolve($goal),
			);
			self::assertSame(
				($index + 1) * 1000.0,
				$this->getService(PortfolioGoalTotalIncomeResolver::class)->resolve($goal),
			);
			// Only the owner's open Portu investment remains in this fixture.
			self::assertSame(
				1100.0,
				$this->getService(PortfolioGoalTotalInvestedAmountResolver::class)->resolve($goal),
			);
		}
	}

	public function testFinalMilestoneIsPublishedOnceAfterClosingTheGoal(): void
	{
		$owner = $this->fixture->admins[1];
		$goal = new PortfolioGoal(
			$owner,
			new ImmutableDateTime('2026-06-01'),
			new ImmutableDateTime('2026-06-30'),
			PortfolioGoalTypeEnum::TOTAL_DIVIDEND_AMOUNT,
			400,
			PortfolioGoalRepeatableEnum::MONTHLY,
			$this->now,
		);
		$goal->start(0, 0, $this->now);
		$this->em->persist($goal);
		$this->em->flush();

		$this->now = new ImmutableDateTime('2026-07-01');
		$updates = $this->getService(PortfolioGoalUpdateFacade::class);
		$updates->updateAllActive($owner->getId());
		$updates->updateAllActive($owner->getId());

		$this->em->refresh($goal);
		self::assertFalse($goal->isActive());
		self::assertSame(50.0, $goal->getLastNotifiedPercentage());
		self::assertSame([$owner], $this->recipients);
	}

	public function testQuarterlyIncomeDoesNotIncludeTheRestOfTheYear(): void
	{
		$owner = $this->fixture->admins[0];
		$this->em->persist(new WorkMonthlyIncome($owner, 2026, 3, 10, 100, $this->now));
		$this->em->persist(new WorkMonthlyIncome($owner, 2026, 4, 5, 100, $this->now));
		$this->em->persist(new WorkMonthlyIncome($owner, 2026, 7, 10, 100, $this->now));
		$this->em->flush();
		$goal = new PortfolioGoal(
			$owner,
			new ImmutableDateTime('2026-04-01'),
			new ImmutableDateTime('2026-06-30'),
			PortfolioGoalTypeEnum::TOTAL_INCOME,
			2000,
			PortfolioGoalRepeatableEnum::QUARTERLY,
			$this->now,
		);
		self::assertSame(1500.0, $this->getService(PortfolioGoalTotalIncomeResolver::class)->resolve($goal));
	}

	public function testAnnualGoalStartsAtMidnightAndKeepsItsInitialValueOnLaterUpdates(): void
	{
		$owner = $this->fixture->admins[0];
		$this->goals[0]->end(0, $this->now);
		$this->now = new ImmutableDateTime('2026-12-31 23:59:59');
		$goal = new PortfolioGoal(
			$owner,
			new ImmutableDateTime('2027-01-01'),
			new ImmutableDateTime('2027-12-31'),
			PortfolioGoalTypeEnum::TOTAL_INCOME,
			1000,
			null,
			$this->now,
		);
		$income = new WorkMonthlyIncome($owner, 2027, 1, 2, 100, $this->now);
		$this->em->persist($goal);
		$this->em->persist($income);
		$this->em->flush();

		$updates = $this->getService(PortfolioGoalUpdateFacade::class);
		$updates->updateAllActive($owner->getId());
		self::assertFalse($goal->isActive());
		self::assertSame([], $goal->getStatistics());

		$this->now = new ImmutableDateTime('2027-01-01 00:00:00');
		$repository = $this->getService(PortfolioGoalRepository::class);
		self::assertSame([], $repository->findActive($this->now, $owner));
		$updates->updateAllActive($owner->getId());
		self::assertSame([$goal], $repository->findActive($this->now, $owner));
		self::assertSame(200.0, $goal->getValueAtStart());
		self::assertSame(200.0, $goal->getCurrentValue());
		self::assertSame(['2027-01-01' => 200.0], $goal->getStatistics());
		self::assertSame(0.0, $goal->getCompletionPercentage());
		self::assertSame([], $this->recipients);

		$this->now = new ImmutableDateTime('2027-01-02 00:30:00');
		$income->update(4, $this->now);
		$this->em->flush();
		$updates->updateAllActive($owner->getId());
		self::assertSame(200.0, $goal->getValueAtStart());
		self::assertSame(400.0, $goal->getCurrentValue());
		self::assertSame(25.0, $goal->getCompletionPercentage());
		self::assertSame([$owner], $this->recipients);

		$this->currentAdmin->setApiAppAdmin($owner);
		$updates->startGoal($goal->getId());
		self::assertSame(200.0, $goal->getValueAtStart());
	}

	public function testOnlyDuePlannedGoalsStartForTheRequestedOwners(): void
	{
		[$owner, $other] = $this->fixture->admins;
		$due = $this->goal($owner);
		$otherDue = $this->goal($other);
		$closed = $this->goal($owner);
		$closed->end(0, $this->now);
		$expired = $this->goal($owner, PortfolioGoalRepeatableEnum::WEEKLY);
		$this->em->flush();

		// Simulate a goal saved with the previous one-second offset.
		$this->em->getConnection()->update(
			'portfolio_goal',
			['start_date' => '2026-06-15 00:00:01'],
			['id' => $otherDue->getId()->toString()],
		);

		$updates = $this->getService(PortfolioGoalUpdateFacade::class);
		$updates->updateAllActive($owner->getId());
		self::assertTrue($due->isActive());
		self::assertSame(100.0, $due->getValueAtStart());
		self::assertTrue($otherDue->isPlanned());
		self::assertFalse($closed->isActive());
		self::assertSame(0.0, $closed->getValueAtEnd());
		self::assertFalse($expired->isActive());
		self::assertSame([], $expired->getStatistics());

		$updates->updateAllActive();
		$this->em->refresh($otherDue);
		self::assertTrue($otherDue->isActive());
		self::assertSame('2026-06-15 00:00:00', $otherDue->getStartDate()->format('Y-m-d H:i:s'));
		self::assertSame(200.0, $otherDue->getValueAtStart());
	}

	#[TestWith([PortfolioGoalRepeatableEnum::MONTHLY])]
	#[TestWith([PortfolioGoalRepeatableEnum::WEEKLY])]
	#[TestWith([PortfolioGoalRepeatableEnum::QUARTERLY])]
	#[TestWith([PortfolioGoalRepeatableEnum::YEARLY])]
	public function testRepeatingGoalPreservesOwnerAndRetryDoesNotCreateAnotherGoal(
		PortfolioGoalRepeatableEnum $repeat,
	): void
	{
		$owner = $this->fixture->admins[1];
		$goal = $this->goal($owner, $repeat);
		$goal->start(0, 0, $this->now);
		$this->em->flush();
		$updates = $this->getService(PortfolioGoalUpdateFacade::class);
		$updates->updateAllActive($owner->getId());
		self::assertFalse($goal->isActive());
		$active = $this->getService(PortfolioGoalRepository::class)->findActive($this->now->modify('+1 day'), $owner);
		self::assertCount(2, $active);
		foreach ($active as $newGoal) {
			self::assertSame($owner, $newGoal->getAppAdmin());
			if ($newGoal->getRepeatable() !== null) {
				self::assertGreaterThan($goal->getEndDate(), $newGoal->getStartDate());
			}
		}

		$updates->updateAllActive($owner->getId());
		self::assertCount(
			2,
			$this->getService(PortfolioGoalRepository::class)->findActive($this->now->modify('+1 day'), $owner),
		);
	}

	public function testPeriodMeasurementsUseTheOpeningSnapshotAndOwnerWithoutAnActiveSession(): void
	{
		$this->now = new ImmutableDateTime('2027-01-03');
		$currency = self::createStub(CurrencyConversionRepository::class);
		$currency->method('findCurrencyPairConversionForClosestDate')->willReturn(new CurrencyConversion(
			CurrencyEnum::USD,
			CurrencyEnum::CZK,
			22,
			CurrencySourceEnum::CNB,
			$this->now,
			$this->now,
		));
		$this->replaceService(CurrencyConversionRepository::class, $currency);
		$start = new ImmutableDateTime('2027-01-01');
		$end = new ImmutableDateTime('2027-12-31');
		$measurements = [];
		foreach ($this->fixture->admins as $i => $owner) {
			$this->snapshot($owner, '2026-12-31 22:00', 1000, 1000);
			$this->snapshot($owner, '2027-01-01 22:00', 1200 + 200 * $i, 1090 + 430 * $i);
			$this->snapshot($owner, '2027-01-04 22:00', 9999, 9999);
			foreach ([PortfolioGoalTypeEnum::ANNUAL_PERFORMANCE, PortfolioGoalTypeEnum::OWN_CONTRIBUTIONS] as $type) {
				$goal = new PortfolioGoal($owner, $start, $end, $type, 500, null, $this->now, 'Annual target');
				$this->em->persist($goal);
				$measurements[$i][] = $goal;
			}
		}

		$this->em->flush();
		$this->getService(PortfolioGoalUpdateFacade::class)->updateAllActive();
		foreach ($measurements as $i => [$performance, $contributions]) {
			self::assertTrue($performance->isActive());
			self::assertSame(0.0, $performance->getValueAtStart());
			self::assertEqualsWithDelta($i === 0 ? -10.0 : 10.0, $performance->getCurrentValue(), 0.00001);
			self::assertSame(0.0, $contributions->getValueAtStart());
			self::assertSame(200.0 + 200 * $i, $contributions->getCurrentValue());
			self::assertSame('Annual target', $contributions->getTitle());
		}
	}

	public function testValueGoalPersistsTheScenarioAndStopsAtTheLastValuationOfThePeriod(): void
	{
		$owner = $this->fixture->admins[0];
		$this->currentAdmin->setApiAppAdmin($owner);
		$scenario = ['targetMonthlyExpensesCzk' => 1000, 'withdrawalRatePercentage' => 3.5];
		$this->getService(PortfolioGoalFacade::class)->create(
			$this->now,
			new ImmutableDateTime('2026-06-30'),
			PortfolioGoalTypeEnum::PORTFOLIO_VALUE,
			2000,
			PortfolioGoalRepeatableEnum::QUARTERLY,
			'My first milestone',
			$scenario,
		);
		$updates = $this->getService(PortfolioGoalUpdateFacade::class);
		$updates->updateAllActive($owner->getId());
		$repository = $this->getService(PortfolioGoalRepository::class);
		$goal = $repository->findFirstActiveByType(PortfolioGoalTypeEnum::PORTFOLIO_VALUE);
		self::assertNotNull($goal);
		self::assertSame(1200.0, $goal->getValueAtStart());
		$this->snapshot($owner, '2026-06-30 20:00', 1100, 1300);
		$this->snapshot($owner, '2026-07-01 10:00', 1100, 1800);
		$this->em->flush();
		$this->now = new ImmutableDateTime('2026-07-01 11:00');
		$updates->updateAllActive($owner->getId());
		self::assertSame(1300.0, $goal->getValueAtEnd());
		$next = $repository->findFirstActiveByType(PortfolioGoalTypeEnum::PORTFOLIO_VALUE);
		self::assertNotNull($next);
		$this->em->refresh($next);
		self::assertSame('My first milestone', $next->getTitle());
		self::assertSame($scenario, $next->getScenario());
		self::assertSame('2026-09-30', $next->getEndDate()->format('Y-m-d'));
	}

	public function testMonthlyDividendAverageUsesPaymentDateAndTwelveCompletedMonths(): void
	{
		$owner = $this->fixture->admins[0];
		$dividend = new StockAssetDividend(
			$this->fixture->stock,
			new ImmutableDateTime('2025-05-25'),
			new ImmutableDateTime('2025-06-01'),
			null,
			CurrencyEnum::CZK,
			10,
			$this->now,
		);
		$this->em->persist($dividend);
		$this->em->persist(new StockAssetDividendRecord(
			$dividend,
			12,
			120,
			CurrencyEnum::CZK,
			null,
			null,
			$this->now,
			$owner,
		));
		$this->em->flush();
		$resolver = $this->getService(PortfolioGoalAverageDividendResolver::class);
		self::assertSame(10.0, $resolver->resolve($this->goals[0]));
		self::assertSame(0.0, $resolver->resolve($this->goals[1]));
		$this->now = new ImmutableDateTime('2026-07-01');
		self::assertSame(100 / 12, $resolver->resolve($this->goals[0]));
		self::assertSame(200 / 12, $resolver->resolve($this->goals[1]));
	}

	private function snapshot(AppAdmin $owner, string $date, int $invested, int $value): void
	{
		$time = new ImmutableDateTime($date);
		$record = new PortfolioStatisticRecord($owner, $time);
		$this->em->persist($record);
		foreach ([
			PortolioStatisticType::TOTAL_INVESTED_IN_CZK->value => $invested,
			PortolioStatisticType::TOTAL_VALUE_IN_CZK->value => $value,
		] as $type => $amount) {
			$this->em->persist(new PortfolioStatistic(
				$record,
				$time,
				DashboardValueGroupEnum::TOTAL_VALUES,
				$type,
				(string) $amount,
				'blue',
				null,
				null,
				PortolioStatisticType::from($type),
				PortfolioStatisticControlTypeEnum::SIMPLE_VALUE,
				null,
			));
		}
	}

	public function testDashboardLinksToTheActiveGoalOfTheCurrentUser(): void
	{
		$presenter = $this->createPresenter('Dashboard');
		$html = $this->renderDashboardGoals($presenter);
		$link = $presenter->link('PortfolioGoal:default#vyvoj', [
			'year' => 2026,
			'goalId' => $this->goals[0]->getId()->toString(),
		]);
		self::assertStringContainsString('href="' . htmlspecialchars($link) . '"', $html);
		self::assertStringNotContainsString($this->goals[1]->getId()->toString(), $html);
	}

	public function testDashboardShowsAnnualReturnAndTargetInsteadOfRelativeCompletion(): void
	{
		$goal = new PortfolioGoal(
			$this->fixture->admins[0],
			new ImmutableDateTime('2026-01-01'),
			new ImmutableDateTime('2026-12-31'),
			PortfolioGoalTypeEnum::ANNUAL_PERFORMANCE,
			5,
			null,
			$this->now,
		);
		$goal->start(0, -0.021, $this->now);
		$this->em->persist($goal);
		$this->em->flush();

		$html = $this->renderDashboardGoals($this->createPresenter('Dashboard'));
		self::assertStringContainsString('aria-valuetext="Aktuálně -0,02 %, start 0,00 %, cíl 5,00 %"', $html);
		self::assertStringContainsString('aria-valuenow="0"', $html);
		self::assertStringContainsString('5,02 p. b.', $html);
		self::assertStringNotContainsString('Letos', $html);
		self::assertStringNotContainsString('-0.42 %', $html);
		self::assertStringNotContainsString('-0,42 %', $html);
		self::assertMatchesRegularExpression('~Měsíční cíle.*Červen 2026.*Roční cíle.*Výkonnost portfolia~s', $html);
	}

	public function testPortfolioGoalPageRendersNamesUnitsPlanAndCalculatorLink(): void
	{
		$owner = $this->fixture->admins[0];
		$this->goals[0]->end(750.5, $this->now);
		$start = new ImmutableDateTime('2026-01-01');
		$end = new ImmutableDateTime('2026-12-31');
		$performance = new PortfolioGoal(
			$owner,
			$start,
			$end,
			PortfolioGoalTypeEnum::ANNUAL_PERFORMANCE,
			8,
			PortfolioGoalRepeatableEnum::YEARLY,
			$this->now,
			'My annual return',
		);
		$performance->start(0, -2, $this->now);
		$this->em->persist($performance);
		$this->em->persist(new PortfolioGoal(
			$owner,
			$start,
			$end,
			PortfolioGoalTypeEnum::PORTFOLIO_VALUE,
			30000,
			null,
			$this->now,
			'My scenario',
			(array) new FinancialIndependenceCalculationInput(1000, 100, 50, 6, 2, 0.3, 4, 1990, 80),
		));
		$this->em->flush();

		$html = $this->renderPage('PortfolioGoal', 'default');
		$list = HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector('nav[aria-label="Cíl v grafu"]');
		self::assertNotNull($list);
		self::assertSame('-2.00 %', $list->querySelector('[data-status="active"] strong')?->textContent);
		self::assertSame('750.50 CZK', $list->querySelector('[data-status="closed"] strong')?->textContent);
		self::assertSame('30 000.00 CZK', $list->querySelector('[data-status="planned"] strong')?->textContent);
		self::assertStringNotContainsString('-25,0 %', $list->textContent);
		self::assertStringContainsString('My annual return', $html);
		self::assertStringContainsString('10,00 p. b.', $html);
		self::assertStringContainsString('Tempo plnění', $html);
		self::assertStringContainsString('Otevřít scénář v kalkulačce', $html);
		self::assertStringNotContainsString($this->goals[1]->getId()->toString(), $html);
	}

	public function testGoalFormRendersNewTypesAndRepetitions(): void
	{
		$html = $this->renderPage('PortfolioGoal', 'edit');
		foreach (PortfolioGoalTypeEnum::cases() as $type) {
			self::assertStringContainsString($type->format(), $html);
		}

		self::assertStringContainsString('Čtvrtletně', $html);
		self::assertStringContainsString('Ročně', $html);
	}

	public function testCalculatorRendersPrefilledGoalForm(): void
	{
		$html = $this->renderPage('FinancialIndependence', 'default', [
			'targetMonthlyExpensesCzk' => 100,
			'monthlyContributionCzk' => 1000,
			'withdrawalRatePercentage' => 4,
		]);
		self::assertStringContainsString('Vytvořit cíl z tohoto scénáře', $html);
		self::assertStringContainsString('name="goal"', $html);
		self::assertStringContainsString('value="30000"', $html);
	}

	private function renderDashboardGoals(BaseAdminPresenter $presenter): string
	{
		$presenter->run(new Request('Admin:Dashboard', 'GET', ['action' => 'default']));
		$control = $presenter->getComponent('portfolioGoalControl');
		self::assertInstanceOf(PortfolioGoalControl::class, $control);
		return Helpers::capture($control->render(...));
	}

	/** @param array<string, int> $parameters */
	private function renderPage(string $name, string $action, array $parameters = []): string
	{
		$presenter = $this->createPresenter($name);
		$response = $presenter->run(new Request('Admin:' . $name, 'GET', ['action' => $action] + $parameters));
		self::assertInstanceOf(TextResponse::class, $response);
		$template = $response->getSource();
		self::assertInstanceOf(Template::class, $template);
		return $template->renderToString();
	}

	private function createPresenter(string $name): BaseAdminPresenter
	{
		$this->currentAdmin->setApiAppAdmin($this->fixture->admins[0]);
		$this->replaceService(ViteAssetsFactory::class, self::createStub(ViteAssetsFactory::class));
		$session = self::createStub(Session::class);
		$session->method('getSection')->willReturn(self::createStub(SessionSection::class));
		$this->replaceService(Session::class, $session);
		$this->replaceService(
			IRequest::class,
			new HttpRequest(new UrlScript('http://localhost/'), headers: ['Sec-Fetch-Site' => 'same-origin']),
		);
		$presenter = $this->getService(IPresenterFactory::class)->createPresenter('Admin:' . $name);
		self::assertInstanceOf(BaseAdminPresenter::class, $presenter);
		$presenter->autoCanonicalize = false;
		return $presenter;
	}

	public function testMissingCurrentUserDoesNotReadAllGoals(): void
	{
		$this->expectException(AppAdminNotLoggedInException::class);
		$this->getService(PortfolioGoalRepository::class)->findAll();
	}

	private function goal(AppAdmin $owner, PortfolioGoalRepeatableEnum|null $repeat = null): PortfolioGoal
	{
		$goal = new PortfolioGoal(
			$owner,
			new ImmutableDateTime('2026-06-01'),
			$repeat === null ? new ImmutableDateTime('2026-06-30') : new ImmutableDateTime('2026-06-07'),
			PortfolioGoalTypeEnum::TOTAL_DIVIDEND_AMOUNT,
			1000,
			$repeat,
			$this->now,
		);
		$this->em->persist($goal);
		return $goal;
	}

	private function assertNotFound(callable $attempt): void
	{
		try {
			$attempt();
		} catch (NoEntityFoundException) {
			return;
		}

		self::fail('A foreign goal must be inaccessible.');
	}

	/** @param class-string $type */
	private function replaceService(string $type, object $service): void
	{
		foreach ($this->container->findByType($type) as $name) {
			$this->container->removeService($name);
			$this->container->addService($name, $service);
		}
	}

}
