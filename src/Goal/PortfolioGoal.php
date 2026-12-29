<?php

declare(strict_types = 1);

namespace App\Goal;

use App\Admin\AppAdmin;
use App\Currency\CurrencyEnum;
use App\Doctrine\CreatedAt;
use App\Doctrine\Entity;
use App\Doctrine\SimpleUuid;
use App\Doctrine\UpdatedAt;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Ramsey\Uuid\Uuid;

#[ORM\Entity]
#[ORM\Table('portfolio_goal')]
class PortfolioGoal implements Entity
{

	use SimpleUuid;
	use CreatedAt;
	use UpdatedAt;

	#[ORM\ManyToOne(targetEntity: AppAdmin::class)]
	#[ORM\JoinColumn(nullable: false)]
	private AppAdmin $appAdmin;

	#[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
	private ImmutableDateTime $startDate;

	#[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
	private ImmutableDateTime $endDate;

	#[ORM\Column(type: Types::STRING, enumType: PortfolioGoalTypeEnum::class)]
	private PortfolioGoalTypeEnum $type;

	#[ORM\Column(type: Types::FLOAT)]
	private float $valueAtStart;

	#[ORM\Column(type: Types::FLOAT)]
	private float $currentValue;

	#[ORM\Column(type: Types::FLOAT)]
	private float $valueAtEnd;

	#[ORM\Column(type: Types::FLOAT)]
	private float $goal;

	#[ORM\Column(type: Types::BOOLEAN)]
	private bool $active;

	/** @var array<string, float> */
	#[ORM\Column(type: Types::JSON)]
	private array $statistics;

	#[ORM\Column(type: Types::FLOAT, nullable: true)]
	private float|null $lastNotifiedPercentage;

	#[ORM\Column(type: Types::STRING, enumType: PortfolioGoalRepeatableEnum::class, nullable: true)]
	private PortfolioGoalRepeatableEnum|null $repeatable;

	#[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
	private string|null $name;

	/** @var array<string, int|float>|null */
	#[ORM\Column(type: Types::JSON, nullable: true)]
	private array|null $scenario;

	/** @var array{months: list<float>, remaining: float}|null */
	#[ORM\Column(type: Types::JSON, nullable: true)]
	private array|null $dividendPlan = null;

	#[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
	private bool $paceWarningSent = false;

	/** @param array<string, int|float>|null $scenario */
	public function __construct(
		AppAdmin $appAdmin,
		ImmutableDateTime $startDate,
		ImmutableDateTime $endDate,
		PortfolioGoalTypeEnum $type,
		float $goal,
		PortfolioGoalRepeatableEnum|null $repeatable,
		ImmutableDateTime $now,
		string|null $name = null,
		array|null $scenario = null,
	)
	{
		$this->id = Uuid::uuid4();
		$this->name = $name;
		$this->scenario = $scenario;
		$this->appAdmin = $appAdmin;
		$this->startDate = $startDate->setTime(0, 0);
		$this->endDate = $endDate->setTime(23, 59, 59);
		$this->type = $type;
		$this->goal = $goal;
		$this->active = false;
		$this->repeatable = $repeatable;
		$this->valueAtStart = 0;
		$this->currentValue = 0;
		$this->valueAtEnd = 0;
		$this->lastNotifiedPercentage = null;
		$this->statistics = [];
		$this->createdAt = $now;
		$this->updatedAt = $now;
	}

	public function getAppAdmin(): AppAdmin
	{
		return $this->appAdmin;
	}

	public function update(
		ImmutableDateTime $startDate,
		ImmutableDateTime $endDate,
		float $goal,
		PortfolioGoalRepeatableEnum|null $repeatable,
		ImmutableDateTime $now,
		string|null $name = null,
	): void
	{
		if (
			$this->goal !== $goal
			|| $this->startDate->format('Y-m-d') !== $startDate->format('Y-m-d')
			|| $this->endDate->format('Y-m-d') !== $endDate->format('Y-m-d')
		) {
			$this->paceWarningSent = false;
			$this->dividendPlan = null;
			$this->lastNotifiedPercentage = null;
		}

		$this->name = $name;
		$this->startDate = $startDate->setTime(0, 0);
		$this->endDate = $endDate->setTime(23, 59, 59);
		$this->goal = $goal;
		$this->repeatable = $repeatable;
		$this->updatedAt = $now;
	}

	public function start(
		float $valueAtStart,
		float $currentValue,
		ImmutableDateTime $now,
	): void
	{
		$this->valueAtStart = $valueAtStart;
		$this->currentValue = $currentValue;
		$this->valueAtEnd = $currentValue;
		$this->lastNotifiedPercentage = $this->getCompletionPercentage();
		$this->statistics[$now->format('Y-m-d')] = $currentValue;
		$this->active = true;
		$this->updatedAt = $now;
	}

	public function end(float $currentValue, ImmutableDateTime $now): void
	{
		$this->currentValue = $currentValue;
		$this->valueAtEnd = $currentValue;
		$this->statistics[$now->format('Y-m-d')] = $currentValue;
		$this->active = false;
		$this->updatedAt = $now;
	}

	public function endWithCurrentValue(ImmutableDateTime $now): void
	{
		$this->active = false;
		$this->updatedAt = $now;
	}

	public function updateCurrentValue(float $currentValue, ImmutableDateTime $now): void
	{
		$this->currentValue = $currentValue;
		$this->valueAtEnd = $currentValue;
		$this->statistics[min($now, $this->getEndDate())->format('Y-m-d')] = $currentValue;
		$this->updatedAt = $now;
	}

	public function getCompletionPercentage(): float
	{
		$totalGoal = $this->goal - $this->valueAtStart;
		if ($totalGoal <= 0) {
			return $this->goal > 0 ? $this->currentValue / $this->goal * 100 : 0;
		}

		return ($this->currentValue - $this->valueAtStart) / $totalGoal * 100;
	}

	public function getRemainingAmount(): float
	{
		return $this->goal - $this->currentValue;
	}

	public function getName(): string|null
	{
		return $this->name;
	}

	public function getTitle(): string
	{
		return $this->name ?? $this->type->format();
	}

	/** @return array<string, int|float>|null */
	public function getScenario(): array|null
	{
		return $this->scenario;
	}

	/** @param array{months: list<float>, remaining: float}|null $plan */
	public function setDividendPlan(array|null $plan): void
	{
		$this->dividendPlan = $plan;
	}

	public function getPace(ImmutableDateTime $date): PortfolioGoalPace
	{
		return new PortfolioGoalPace($this, $date, $this->dividendPlan);
	}

	public function hasSentPaceWarning(): bool
	{
		return $this->paceWarningSent;
	}

	public function markPaceWarningSent(): void
	{
		$this->paceWarningSent = true;
	}

	public function isCalendarYear(): bool
	{
		return $this->startDate->format('m-d') === '01-01'
			&& $this->endDate->format('m-d') === '12-31'
			&& $this->startDate->getYear() === $this->endDate->getYear();
	}

	public function getCurrency(): CurrencyEnum
	{
		return $this->type->getCurrency();
	}

	public function getRemainingDays(ImmutableDateTime $now): int
	{
		$remainingDays = $this->endDate->diff($now)->days;
		if ($remainingDays === false) {
			return 0;
		}

		return $remainingDays;
	}

	/**
	 * @return array<string, float>
	 */
	public function getStatistics(): array
	{
		return $this->statistics;
	}

	public function getStartDate(): ImmutableDateTime
	{
		return $this->startDate->setTime(0, 0);
	}

	public function getEndDate(): ImmutableDateTime
	{
		return $this->endDate->setTime(23, 59, 59);
	}

	public function getType(): PortfolioGoalTypeEnum
	{
		return $this->type;
	}

	public function getValueAtStart(): float
	{
		return $this->valueAtStart;
	}

	public function getCurrentValue(): float
	{
		return $this->currentValue;
	}

	public function getValueAtEnd(): float
	{
		return $this->valueAtEnd;
	}

	public function isActive(): bool
	{
		return $this->active;
	}

	public function isPlanned(): bool
	{
		// Older completed goals may predate daily statistics.
		return !$this->active && $this->statistics === [] && $this->valueAtStart === 0.0 && $this->valueAtEnd === 0.0;
	}

	public function canStartAutomatically(ImmutableDateTime $now): bool
	{
		$today = $now->setTime(0, 0);
		return $this->isPlanned() && $this->getStartDate() <= $today && $this->getEndDate() >= $today;
	}

	public function getGoal(): float
	{
		return $this->goal;
	}

	public function setGoal(float $goal): void
	{
		$this->goal = $goal;
	}

	public function getLastNotifiedPercentage(): float|null
	{
		return $this->lastNotifiedPercentage;
	}

	public function setLastNotifiedPercentage(float $lastNotifiedPercentage): void
	{
		$this->lastNotifiedPercentage = $lastNotifiedPercentage;
	}

	public function getRepeatable(): PortfolioGoalRepeatableEnum|null
	{
		return $this->repeatable;
	}

}
