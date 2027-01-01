<?php

declare(strict_types = 1);

namespace App\Goal\UI\Control;

use App\Goal\PortfolioGoal;
use App\Goal\PortfolioGoalRepeatableEnum;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

final readonly class DashboardGoalGroup
{

	private const array MONTHS = [
		'Leden', 'Únor', 'Březen', 'Duben', 'Květen', 'Červen',
		'Červenec', 'Srpen', 'Září', 'Říjen', 'Listopad', 'Prosinec',
	];

	public string $title;

	public string $period;

	public string $remainingLabel;

	/** @var non-empty-list<DashboardGoalCard> */
	public array $cards;

	public int $completed;

	public int $days;

	public int $elapsedDays;

	public float $elapsedPercent;

	public int $ticks;

	/** @param non-empty-list<DashboardGoalCard> $cards */
	private function __construct(string $period, array $cards, ImmutableDateTime $now)
	{
		usort($cards, static fn (DashboardGoalCard $a, DashboardGoalCard $b): int => $a->order <=> $b->order);
		$this->cards = $cards;
		$this->completed = count(array_filter($cards, static fn (DashboardGoalCard $card): bool => $card->done));
		$goal = $cards[0]->goal;
		$start = $goal->getStartDate();
		$end = $goal->getEndDate();
		$this->days = (int) $start->diff($end->setTime(0, 0))->days + 1;
		$this->elapsedPercent = $goal->getPace($now)->elapsedPercent;
		$this->elapsedDays = (int) round($this->days * $this->elapsedPercent / 100);
		$this->ticks = $period === 'yearly' ? 12 : min(31, $this->days);
		$dates = $start->format('j. n. Y') . ' – ' . $end->format('j. n. Y');
		[$this->title, $this->period, $this->remainingLabel] = match ($period) {
			'monthly' => ['Měsíční cíle', self::MONTHS[$start->getMonth() - 1] . ' ' . $start->getYear(), 'Do konce měsíce'],
			'yearly' => ['Roční cíle', $start->format('Y'), 'Do konce roku'],
			default => ['Další cíle portfolia', $dates, 'Do konce období'],
		};
	}

	/**
	 * @param array<PortfolioGoal> $goals
	 * @return list<self>
	 */
	public static function fromGoals(array $goals, ImmutableDateTime $now): array
	{
		$periods = ['monthly' => [], 'yearly' => [], 'other' => []];
		foreach ($goals as $goal) {
			$start = $goal->getStartDate();
			$end = $goal->getEndDate();
			$period = match ($goal->getRepeatable()) {
				PortfolioGoalRepeatableEnum::MONTHLY => 'monthly',
				PortfolioGoalRepeatableEnum::YEARLY => 'yearly',
				null => match (true) {
					$goal->isCalendarYear() => 'yearly',
					$start->format('d') === '01' && $start->format('Y-m-t') === $end->format('Y-m-d') => 'monthly',
					default => 'other',
				},
				default => 'other',
			};
			// Only goals covering the same dates can share one elapsed-time marker.
			$key = $start->format('Y-m-d') . '/' . $end->format('Y-m-d');
			$periods[$period][$key][] = new DashboardGoalCard($goal);
		}

		$groups = [];
		foreach ($periods as $period => $byDate) {
			foreach ($byDate as $cards) {
				$groups[] = new self($period, $cards, $now);
			}
		}

		return $groups;
	}

	public function remainingTime(): string
	{
		$remaining = $this->days - $this->elapsedDays;
		return $remaining . match ($remaining) {
			1 => ' den',
			2, 3, 4 => ' dny',
			default => ' dní',
		};
	}

}
