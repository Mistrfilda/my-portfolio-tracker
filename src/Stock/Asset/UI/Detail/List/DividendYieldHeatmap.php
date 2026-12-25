<?php

declare(strict_types = 1);

namespace App\Stock\Asset\UI\Detail\List;

final readonly class DividendYieldHeatmap
{

	/** @var array<int, int> */
	private array $levels;

	/**
	 * @param array<string, array{current: float, onCost: float}> $yields
	 */
	public function __construct(public array $yields)
	{
		$frequencies = [];
		foreach ($yields as $pair) {
			foreach ($pair as $yield) {
				$points = self::basisPoints($yield);
				if ($points > 0) {
					$frequencies[$points] = ($frequencies[$points] ?? 0) + 1;
				}
			}
		}

		// Rank both columns together. Tied percentages share the midpoint of their ranks.
		ksort($frequencies);
		$count = array_sum($frequencies);
		$below = 0;
		$levels = [];
		foreach ($frequencies as $points => $frequency) {
			$rank = ($below + $frequency / 2) / $count;
			$levels[$points] = match (true) {
				$rank < 0.1 => 0,
				$rank < 1 / 3 => 1,
				$rank <= 2 / 3 => 2,
				$rank <= 0.9 => 3,
				default => 4,
			};
			$below += $frequency;
		}

		$this->levels = $levels;
	}

	public function getLevel(float $yield): int|null
	{
		return $this->levels[self::basisPoints($yield)] ?? null;
	}

	private static function basisPoints(float $yield): int
	{
		return (int) round($yield * 100);
	}

}
