<?php

declare(strict_types = 1);

namespace App\UI\Filter;

use App\Goal\PortfolioGoal;

class GoalValueFilter
{

	public static function format(float $value, PortfolioGoal $goal, bool $difference = false): string
	{
		if (!$goal->getType()->isPercentage()) {
			return CurrencyFilter::format($value, $goal->getCurrency());
		}

		return $difference ? number_format($value, 2, ',', ' ') . ' p. b.' : PercentageFilter::format($value);
	}

}
