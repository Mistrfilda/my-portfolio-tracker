<?php

declare(strict_types = 1);

namespace App\Goal\Resolver;

use App\Goal\PortfolioGoal;

interface PortfolioGoalResolver
{

	// Null means the measurement is unavailable. Keep the last known value.
	public function resolve(PortfolioGoal $portfolioGoal): float|null;

	public function canResolveType(PortfolioGoal $portfolioGoal): bool;

}
